#!/usr/bin/env python3
"""Small MLP value model (2026-12-21) — the next model class after value_ceiling.py showed trees clearly beating the logistic model (AUC .858 vs .813 on
the 2026-12-20 pilot): interactions matter. Same split, same gate subsets and the same behavioural sign checks as value_train.py, so the numbers compare
directly. Exports plain weights (a few thousand multiply-adds) for a PHP evaluator; no ML library is needed at play time.
    python3 SWUSim/DevTools/rl/value_mlp.py --data <chunks> --model <out.json> --report <out-report.json> --holdout-seeds v0136,... --holdout-decks a,b,c \
        [--hidden 64,32] [--max-iter 30] [--max-train 2000000]
fit_mlp / predict_mlp / to_json are importable (value_test.py)."""
import argparse, json, os, sys
import numpy as np
from sklearn.neural_network import MLPClassifier
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from value_train import load_chunks, split_masks, metrics, calibration, behaviour, fit_logistic, predict, _collect, _cols, CONTROL, AGGRO


def fit_mlp(chunks, masks, cols, hidden=(64, 32), max_iter=30, seed=1, alpha=1e-5, batch_size=2048, lr=1e-3, max_train=None):
    """Trains on the masked rows. Features are standardised with the TRAIN mean/std (stored in the model). Deterministic for a fixed seed."""
    Xs, ys = [], []
    for (X, M), m in zip(chunks, masks):
        if m.any():
            Xs.append(_cols(X, cols)[m]); ys.append(np.asarray(M[m, 3]))
    X = np.concatenate(Xs); y = np.concatenate(ys)
    if max_train and len(X) > max_train:
        keep = np.random.RandomState(seed).choice(len(X), max_train, replace=False)
        X, y = X[keep], y[keep]
    mean = X.mean(0); std = X.std(0); std[std < 1e-9] = 1.0
    clf = MLPClassifier(hidden_layer_sizes=tuple(hidden), activation='relu', solver='adam', alpha=alpha, batch_size=batch_size, learning_rate_init=lr,
                        max_iter=max_iter, early_stopping=True, validation_fraction=0.05, n_iter_no_change=3, random_state=seed)
    clf.fit((X - mean) / std, y)
    return {'mean': mean, 'std': std, 'cols': cols, 'W': [w.copy() for w in clf.coefs_], 'b': [b.copy() for b in clf.intercepts_], 'epochs': int(clf.n_iter_)}


def select_columns(names, drop):
    """Column indexes kept after dropping the comma-separated feature names in `drop`. An unknown name stops the run: a typo must not silently keep a feature."""
    dropped = [d for d in (drop or '').split(',') if d]
    unknown = sorted(set(dropped) - set(names))
    if unknown:
        raise SystemExit(f'[mlp] --drop names not in the data: {unknown}')
    return [i for i, n in enumerate(names) if n not in dropped]


def predict_mlp(X, model, cols=None):
    cols = model['cols'] if cols is None else cols
    h = (_cols(X, cols) - model['mean']) / model['std']
    n = len(model['W'])
    for i, (W, b) in enumerate(zip(model['W'], model['b'])):
        h = h @ W + b
        if i < n - 1:
            h = np.maximum(h, 0.0)
    return 1 / (1 + np.exp(-h[:, 0]))


def to_json(model, names, feature_version):
    """Weights as [in][out] lists. Forward pass: standardise, relu on hidden layers, sigmoid on the one output."""
    return {'version': 'swu-value-mlp-v1', 'featureVersion': feature_version, 'names': names, 'means': model['mean'].tolist(), 'stds': model['std'].tolist(),
            'layers': [w.tolist() for w in model['W']], 'biases': [b.tolist() for b in model['b']]}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--data', required=True); ap.add_argument('--model', required=True); ap.add_argument('--report', required=True)
    ap.add_argument('--holdout-seeds', required=True); ap.add_argument('--holdout-decks', required=True)
    ap.add_argument('--hidden', default='64,32'); ap.add_argument('--max-iter', type=int, default=30); ap.add_argument('--max-train', type=int, default=2000000)
    ap.add_argument('--seed', type=int, default=1)
    # Features to leave out (comma-separated names). Within-round state (ready units/resources, to_act, initiative, passed) rewards doing NOTHING when the model
    # ranks candidate moves (2026-09-19 @value v1, 2026-12-21 @valuenet), so a move-ranking model drops them.
    ap.add_argument('--drop', default='')
    a = ap.parse_args()
    man, games, chunks = load_chunks(a.data)
    names = man['names']
    hs, hd = set(a.holdout_seeds.split(',')), set(a.holdout_decks.split(','))
    sp = [split_masks(M, games, hs, hd) for _, M in chunks]
    train = [s[0] for s in sp]; gate = [s[1] for s in sp]; held = [s[2] for s in sp]
    hidden = tuple(int(h) for h in a.hidden.split(','))
    cols = select_columns(names, a.drop)
    used = [names[i] for i in cols]
    model = fit_mlp(chunks, train, cols, hidden, a.max_iter, a.seed, max_train=a.max_train)
    fn = lambda X: predict_mlp(X, model)
    iHm, iHt, iR = names.index('my_hp_left'), names.index('their_hp_left'), names.index('round')
    def base_X(X):
        d = np.asarray(X[:, iHm], np.float64) - np.asarray(X[:, iHt], np.float64); r = np.asarray(X[:, iR], np.float64)
        return np.stack([d, r, d * r], 1)
    bch = [(base_X(X), M) for X, M in chunks]
    bm, bs, bw, bb = fit_logistic(bch, train, None)
    base_fn = lambda X: predict(base_X(X), bm, bs, bw, bb)
    cva = []
    for (X, M), g in zip(chunks, gate):
        sel = np.array([(games[gi]['styleA'] if seat == 1 else games[gi]['styleB']) in CONTROL and
                        (games[gi]['styleB'] if seat == 1 else games[gi]['styleA']) in AGGRO for gi, seat in zip(M[:, 0], M[:, 1])])
        cva.append(g & sel)
    rep = {'hidden': list(hidden), 'epochs': model['epochs'], 'dropped': [n for n in names if n not in used], 'rows': {'train': int(sum(m.sum() for m in train)), 'gate': int(sum(m.sum() for m in gate)),
                                                                        'heldDecks': int(sum(m.sum() for m in held))}}
    for label, masks in (('gate', gate), ('gate_cva', cva), ('heldDecks', held)):
        pm, y = _collect(chunks, masks, fn); pb, _ = _collect(chunks, masks, base_fn)
        rep[label] = {'model': metrics(pm, y), 'baseline': metrics(pb, y)}
        if label == 'gate':
            rep['calibration'] = calibration(pm, y)
    Xg = np.concatenate([np.asarray(X[m]) for (X, _), m in zip(chunks, gate) if m.any()])
    rep['behaviour'] = behaviour(Xg, names, lambda Z: predict_mlp(Z, model))
    rel = lambda k: 1 - rep[k]['model']['logloss'] / rep[k]['baseline']['logloss']
    rep['gate_verdict'] = {'rel_gate': rel('gate'), 'rel_gate_cva': rel('gate_cva'), 'calibrated': all(abs(pr - ob) <= 0.05 for pr, ob, _ in rep['calibration']),
                           'behaviour_ok': rep['behaviour']['threat']['meanDelta'] < 0 and rep['behaviour']['myHp']['meanDelta'] > 0}
    json.dump(to_json(model, used, man['featureVersion']), open(a.model, 'w'))
    json.dump(rep, open(a.report, 'w'), indent=1)
    print(json.dumps(rep['gate_verdict']))
    for k in ('gate', 'gate_cva', 'heldDecks'):
        print(k, 'mlp', {x: round(v, 4) for x, v in rep[k]['model'].items()}, 'baseline logloss', round(rep[k]['baseline']['logloss'], 4))
    print('behaviour', rep['behaviour'], 'epochs', model['epochs'])


if __name__ == '__main__':
    main()
