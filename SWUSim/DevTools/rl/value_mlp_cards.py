#!/usr/bin/env python3
"""CARD-AWARE MLP value model (2026-12-21). Input = the dense board features + a SPARSE bag of the cards in play (value_pack_cards.py): which units each side has, upgrades,
my hand, leaders and bases. The first layer therefore holds one learned embedding per (card, group), so the model can tell a removal spell from a vanilla body — which the
aggregate-only value net could not (it lost every A/B, 2026-12-21). Same split, gate subsets and sign checks as value_mlp.py / value_train.py.
    python3 SWUSim/DevTools/rl/value_mlp_cards.py --data <cards chunks> --model <out.json> --report <out-report.json> --holdout-seeds v0136,... --holdout-decks a,b,c \
        [--hidden 64,32] [--max-iter 30] [--drop name,name]
A (card, group) column with no TRAINING occurrence keeps an all-zero embedding (no random-init noise on cards the model never saw). fit_cards / predict_cards / to_json_cards are
importable (value_test.py)."""
import argparse, json, os, sys
import numpy as np
import scipy.sparse as sp
from sklearn.neural_network import MLPClassifier
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from value_train import split_masks, metrics, calibration, behaviour, fit_logistic, predict, CONTROL, AGGRO
from value_mlp import select_columns
from value_pack_cards import load_cards


def _dense(Xd, cols):
    return np.asarray(Xd if cols is None else Xd[:, cols], np.float64)


def _inputs(Xd, C, mean, std, cols):
    return sp.hstack([sp.csr_matrix((_dense(Xd, cols) - mean) / std), C]).tocsr()


def fit_cards(Xd, C, y, cols, hidden=(64, 32), max_iter=30, seed=1, alpha=1e-5, batch_size=2048, lr=1e-3, games=None):
    """With `games` (the game id of every training row) the validation split holds out whole GAMES (5%) and training stops at the best validation log-loss, keeping those
    weights: rows of one game are near-duplicates, so a random-row split leaks and sklearn's own early stopping runs on far too long (2026-12-21: held-out-deck log-loss .996
    vs .52 for the aggregate model). Without `games` it is sklearn's early stopping, as before."""
    D = _dense(Xd, cols)
    mean = D.mean(0); std = D.std(0); std[std < 1e-9] = 1.0
    Z = _inputs(Xd, C, mean, std, cols); F = len(mean)
    extra = {}
    if games is None:
        clf = MLPClassifier(hidden_layer_sizes=tuple(hidden), activation='relu', solver='adam', alpha=alpha, batch_size=batch_size, learning_rate_init=lr,
                            max_iter=max_iter, early_stopping=True, validation_fraction=0.05, n_iter_no_change=3, random_state=seed)
        clf.fit(Z, y)
        W = [w.copy() for w in clf.coefs_]; B = [b.copy() for b in clf.intercepts_]; epochs = int(clf.n_iter_)
    else:
        rs = np.random.RandomState(seed)
        games = np.asarray(games); ug = np.unique(games)
        vg = rs.choice(ug, max(1, int(round(len(ug) * 0.05))), replace=False)
        vm = np.isin(games, vg)
        Ztr, ytr, Zva, yva = Z[~vm], np.asarray(y)[~vm], Z[vm], np.asarray(y)[vm]
        clf = MLPClassifier(hidden_layer_sizes=tuple(hidden), activation='relu', solver='adam', alpha=alpha, batch_size=batch_size, learning_rate_init=lr, random_state=seed)
        best = float('inf'); best_ep = 0; bad = 0; W = B = None; epochs = 0
        for ep in range(1, max_iter + 1):
            perm = rs.permutation(len(ytr))
            for i in range(0, len(perm), batch_size):
                ix = perm[i:i + batch_size]
                clf.partial_fit(Ztr[ix], ytr[ix], classes=np.array([0, 1]))
            p = np.clip(clf.predict_proba(Zva)[:, 1], 1e-7, 1 - 1e-7)
            ll = float(-np.mean(yva * np.log(p) + (1 - yva) * np.log(1 - p)))
            epochs = ep
            if ll < best - 1e-4:
                best, best_ep, bad = ll, ep, 0
                W = [w.copy() for w in clf.coefs_]; B = [b.copy() for b in clf.intercepts_]
            else:
                bad += 1
                if bad >= 3:
                    break
        extra = {'bestEpoch': best_ep, 'bestVal': best, 'valGames': [int(g) for g in vg]}
    seen = np.asarray((C != 0).sum(0)).ravel() > 0
    W[0][F:][~seen] = 0.0   # never-trained (card, group) columns: no random-init noise
    return {'mean': mean, 'std': std, 'cols': cols, 'W': W, 'b': B, 'epochs': epochs, **extra}


def predict_cards(Xd, C, model, cols=None):
    cols = model['cols'] if cols is None else cols
    h = _inputs(Xd, C, model['mean'], model['std'], cols) @ model['W'][0] + model['b'][0]
    for i in range(1, len(model['W'])):   # relu on every layer's output but the last
        h = np.maximum(h, 0.0) @ model['W'][i] + model['b'][i]
    return 1 / (1 + np.exp(-np.asarray(h)[:, 0]))


def to_json_cards(model, names, feature_version, groups, vocab):
    """First layer split in two: `layers[0]` = the dense rows [feature][hidden]; `cards` = {cardId: [[groupIndex, [hidden weights]], ...]} for every (card, group) with
    non-zero weights. Forward: h = b0 + sum dense*layers[0] + sum count*cards[card][group]; relu; then the remaining layers; sigmoid on the single output."""
    F = len(model['mean']); G = len(groups)
    inv = {i: c for c, i in vocab.items()}
    W0 = model['W'][0]; cards = {}
    for col in range(W0.shape[0] - F):
        w = W0[F + col]
        if np.any(w != 0):
            cards.setdefault(inv[col // G], []).append([col % G, w.tolist()])
    return {'version': 'swu-value-mlp-cards-v1', 'featureVersion': feature_version, 'names': names, 'groups': groups, 'means': model['mean'].tolist(), 'stds': model['std'].tolist(),
            'layers': [W0[:F].tolist()] + [w.tolist() for w in model['W'][1:]], 'biases': [b.tolist() for b in model['b']], 'cards': cards}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--data', required=True); ap.add_argument('--model', required=True); ap.add_argument('--report', required=True)
    ap.add_argument('--holdout-seeds', required=True); ap.add_argument('--holdout-decks', required=True)
    ap.add_argument('--hidden', default='64,32'); ap.add_argument('--max-iter', type=int, default=30); ap.add_argument('--seed', type=int, default=1)
    ap.add_argument('--drop', default=''); ap.add_argument('--alpha', type=float, default=1e-5)
    ap.add_argument('--game-val', action='store_true', help='hold out whole games for early stopping (recommended)')
    a = ap.parse_args()
    man = json.load(open(os.path.join(a.data, 'manifest.json'))); games = json.load(open(os.path.join(a.data, 'games.json')))
    vocab = json.load(open(os.path.join(a.data, 'vocab.json')))
    X, M, C = load_cards(a.data)
    names = man['names']; cols = select_columns(names, a.drop); used = [names[i] for i in cols]
    hs, hd = set(a.holdout_seeds.split(',')), set(a.holdout_decks.split(','))
    train, gate, held = split_masks(M, games, hs, hd)
    hidden = tuple(int(h) for h in a.hidden.split(','))
    model = fit_cards(X[train], C[train], M[train, 3], cols, hidden, a.max_iter, a.seed, alpha=a.alpha, games=(M[train, 0] if a.game_val else None))
    fn = lambda m: predict_cards(X[m], C[m], model)
    iHm, iHt, iR = names.index('my_hp_left'), names.index('their_hp_left'), names.index('round')
    def base_X(Z):
        d = np.asarray(Z[:, iHm], np.float64) - np.asarray(Z[:, iHt], np.float64); r = np.asarray(Z[:, iR], np.float64)
        return np.stack([d, r, d * r], 1)
    bm, bs, bw, bb = fit_logistic([(base_X(X), M)], [train], None)
    bfn = lambda m: predict(base_X(X[m]), bm, bs, bw, bb)
    sel = np.array([(games[g]['styleA'] if s == 1 else games[g]['styleB']) in CONTROL and (games[g]['styleB'] if s == 1 else games[g]['styleA']) in AGGRO for g, s in zip(M[:, 0], M[:, 1])])
    rep = {'hidden': list(hidden), 'epochs': model['epochs'], 'cards': man['cards'], 'dropped': [n for n in names if n not in used],
           'rows': {'train': int(train.sum()), 'gate': int(gate.sum()), 'heldDecks': int(held.sum())}}
    for label, m in (('gate', gate), ('gate_cva', gate & sel), ('heldDecks', held)):
        rep[label] = {'model': metrics(fn(m), M[m, 3]), 'baseline': metrics(bfn(m), M[m, 3])}
        if label == 'gate':
            rep['calibration'] = calibration(fn(m), M[m, 3])
    Cg = C[gate]
    rep['behaviour'] = behaviour(np.asarray(X[gate]), names, lambda Z: predict_cards(Z, Cg, model))
    rel = lambda k: 1 - rep[k]['model']['logloss'] / rep[k]['baseline']['logloss']
    rep['gate_verdict'] = {'rel_gate': rel('gate'), 'rel_gate_cva': rel('gate_cva'), 'calibrated': all(abs(pr - ob) <= 0.05 for pr, ob, _ in rep['calibration']),
                           'behaviour_ok': rep['behaviour']['threat']['meanDelta'] < 0 and rep['behaviour']['myHp']['meanDelta'] > 0}
    json.dump(to_json_cards(model, used, man['featureVersion'], man['groups'], vocab), open(a.model, 'w'))
    json.dump(rep, open(a.report, 'w'), indent=1)
    print(json.dumps(rep['gate_verdict']))
    for k in ('gate', 'gate_cva', 'heldDecks'):
        print(k, 'cards-mlp', {x: round(v, 4) for x, v in rep[k]['model'].items()}, 'baseline logloss', round(rep[k]['baseline']['logloss'], 4))
    print('behaviour', rep['behaviour'], 'epochs', model['epochs'], 'cards', man['cards'])


if __name__ == '__main__':
    main()
