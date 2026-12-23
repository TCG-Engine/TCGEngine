#!/usr/bin/env python3
"""STREAMING card-aware value model trainer (2026-12-22). Same model, split, gate and export as value_mlp_cards.py, but the packed chunks (value_pack_cards.py) are read ONE AT A
TIME: a 500k-game run is ~10M positions, more than the 15 GB the container has. Memory is bounded by one chunk (--chunk-rows at pack time) plus the validation rows (5% of the
training GAMES, held in memory). Early stopping is on whole held-out games, as in fit_cards(games=...): training stops at the best validation log-loss and keeps those weights.
    python3 SWUSim/DevTools/rl/value_mlp_cards_stream.py --data <cards chunks> --model <out.json> --report <out-report.json> --holdout-seeds s1,s2 --holdout-decks a,b \
        [--hidden 64,32] [--max-iter 30] [--alpha 1e-3] [--batch-size 2048] [--drop name,name]
fit_cards_stream / predict_stream are importable (value_test.py)."""
import argparse, json, os, sys
import numpy as np
import scipy.sparse as sp
from sklearn.neural_network import MLPClassifier
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from value_train import split_masks, metrics, calibration, behaviour, fit_logistic, predict, CONTROL, AGGRO
from value_mlp import select_columns
from value_mlp_cards import _dense, _inputs, predict_cards, to_json_cards
from value_pack_cards import iter_cards, load_cards   # load_cards is imported only so tests can prove it is never called


def fit_cards_stream(outdir, games, hs, hd, cols, hidden=(64, 32), max_iter=30, seed=1, alpha=1e-3, batch_size=2048, lr=1e-3, val_frac=0.05, train_seed_prefix=''):
    """train_seed_prefix: train (and draw the validation games) ONLY from games whose seed starts with it; evaluation elsewhere is untouched. '' = every non-held-out game."""
    man = json.load(open(os.path.join(outdir, 'manifest.json')))
    ok_game = np.array([g['seed'].startswith(train_seed_prefix) for g in games], bool)
    def train_rows(M):
        return split_masks(M, games, hs, hd)[0] & ok_game[M[:, 0]]
    width = man['cards'] * len(man['groups'])
    # Pass 1: standardisation over the TRAIN rows, the train game ids, and which (card, group) columns ever occur in training.
    n = 0; s1 = None; s2 = None; seen = np.zeros(width, bool); tgames = set()
    for X, M, C in iter_cards(outdir):
        tr = train_rows(M)
        if not tr.any():
            continue
        D = _dense(X[tr], cols)
        s1 = D.sum(0) if s1 is None else s1 + D.sum(0); s2 = (D * D).sum(0) if s2 is None else s2 + (D * D).sum(0); n += len(D)
        seen |= np.asarray((C[tr] != 0).sum(0)).ravel() > 0
        tgames.update(np.unique(M[tr, 0]).tolist())
    mean = s1 / n; std = np.sqrt(np.maximum(s2 / n - mean * mean, 0)); std[std < 1e-9] = 1.0
    rs = np.random.RandomState(seed)
    ug = np.array(sorted(tgames))
    vg = rs.choice(ug, max(1, int(round(len(ug) * val_frac))), replace=False)
    vset = set(int(g) for g in vg)
    # Validation rows (whole games), kept in memory.
    Zv, yv = [], []
    for X, M, C in iter_cards(outdir):
        tr = train_rows(M)
        vm = tr & np.isin(M[:, 0], list(vset))
        if vm.any():
            Zv.append(_inputs(X[vm], C[vm], mean, std, cols)); yv.append(M[vm, 3])
    Zv = sp.vstack(Zv).tocsr(); yv = np.concatenate(yv)
    clf = MLPClassifier(hidden_layer_sizes=tuple(hidden), activation='relu', solver='adam', alpha=alpha, batch_size=batch_size, learning_rate_init=lr, random_state=seed)
    best = float('inf'); best_ep = 0; bad = 0; W = B = None; epochs = 0
    nchunks = man['chunks']
    for ep in range(1, max_iter + 1):
        for ci in rs.permutation(nchunks):
            X, M, C = _load_chunk(outdir, int(ci), man)   # chunks in a fresh random order every epoch
            tr = train_rows(M)
            keep = np.where(tr & ~np.isin(M[:, 0], list(vset)))[0]
            if not len(keep):
                continue
            keep = rs.permutation(keep)
            Z = _inputs(X[keep], C[keep], mean, std, cols); y = M[keep, 3]
            for i in range(0, len(keep), batch_size):
                clf.partial_fit(Z[i:i + batch_size], y[i:i + batch_size], classes=np.array([0, 1]))
        p = np.clip(clf.predict_proba(Zv)[:, 1], 1e-7, 1 - 1e-7)
        ll = float(-np.mean(yv * np.log(p) + (1 - yv) * np.log(1 - p)))
        epochs = ep
        if ll < best - 1e-4:
            best, best_ep, bad = ll, ep, 0
            W = [w.copy() for w in clf.coefs_]; B = [b.copy() for b in clf.intercepts_]
        else:
            bad += 1
            if bad >= 3:
                break
    F = len(mean)
    W[0][F:][~seen] = 0.0   # never-trained (card, group) columns: no random-init noise
    return {'mean': mean, 'std': std, 'cols': cols, 'W': W, 'b': B, 'epochs': epochs, 'bestEpoch': best_ep, 'bestVal': best, 'valGames': sorted(vset), 'trainGames': len(tgames)}


def _load_chunk(outdir, ci, man):
    width = man['cards'] * len(man['groups'])
    z = np.load(os.path.join(outdir, f'chunk_{ci:04d}_C.npz'))
    return (np.load(os.path.join(outdir, f'chunk_{ci:04d}_X.npy')), np.load(os.path.join(outdir, f'chunk_{ci:04d}_M.npy')),
            sp.csr_matrix((z['data'], z['indices'], z['indptr']), shape=(len(z['indptr']) - 1, width)))


def predict_stream(outdir, model, mask_fn, collect_inputs=False):
    """Predictions and labels for the rows `mask_fn(M)` selects, one chunk at a time. With collect_inputs also the selected dense rows and card bags (small subsets only)."""
    ps, ys, Xs, Cs = [], [], [], []
    for X, M, C in iter_cards(outdir):
        m = mask_fn(M)
        if m.any():
            ps.append(predict_cards(X[m], C[m], model)); ys.append(M[m, 3])
            if collect_inputs:
                Xs.append(X[m]); Cs.append(C[m])
    p = np.concatenate(ps) if ps else np.zeros(0); y = np.concatenate(ys) if ys else np.zeros(0, np.int32)
    return (p, y, (np.concatenate(Xs), sp.vstack(Cs).tocsr()) if collect_inputs and Xs else None)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--data', required=True); ap.add_argument('--model', required=True); ap.add_argument('--report', required=True)
    ap.add_argument('--holdout-seeds', required=True); ap.add_argument('--holdout-decks', required=True)
    ap.add_argument('--hidden', default='64,32'); ap.add_argument('--max-iter', type=int, default=30); ap.add_argument('--seed', type=int, default=1)
    ap.add_argument('--alpha', type=float, default=1e-3); ap.add_argument('--batch-size', type=int, default=2048); ap.add_argument('--drop', default='')
    ap.add_argument('--train-seed-prefix', default='', help="train only on games whose seed starts with this (e.g. p = plain-heuristic games, v = net-on-both-seats games)")
    a = ap.parse_args()
    man = json.load(open(os.path.join(a.data, 'manifest.json'))); games = json.load(open(os.path.join(a.data, 'games.json'))); vocab = json.load(open(os.path.join(a.data, 'vocab.json')))
    names = man['names']; cols = select_columns(names, a.drop); used = [names[i] for i in cols]
    hs, hd = set(a.holdout_seeds.split(',')), set(a.holdout_decks.split(','))
    hidden = tuple(int(h) for h in a.hidden.split(','))
    model = fit_cards_stream(a.data, games, hs, hd, cols, hidden, a.max_iter, a.seed, a.alpha, a.batch_size, train_seed_prefix=a.train_seed_prefix)
    print(f"trained: epochs {model['epochs']}, best epoch {model['bestEpoch']}, best val logloss {model['bestVal']:.4f}", flush=True)
    iHm, iHt, iR = names.index('my_hp_left'), names.index('their_hp_left'), names.index('round')
    def base_X(Z):
        d = np.asarray(Z[:, iHm], np.float64) - np.asarray(Z[:, iHt], np.float64); r = np.asarray(Z[:, iR], np.float64)
        return np.stack([d, r, d * r], 1)
    bch, masks = [], []
    for X, M, C in iter_cards(a.data):
        bch.append((base_X(X), M)); masks.append(split_masks(M, games, hs, hd)[0])
    bm, bs, bw, bb = fit_logistic(bch, masks, None)
    def style_ok(M):
        return np.array([(games[g]['styleA'] if s == 1 else games[g]['styleB']) in CONTROL and (games[g]['styleB'] if s == 1 else games[g]['styleA']) in AGGRO for g, s in zip(M[:, 0], M[:, 1])])
    sel = {'gate': lambda M: split_masks(M, games, hs, hd)[1], 'gate_cva': lambda M: split_masks(M, games, hs, hd)[1] & style_ok(M), 'heldDecks': lambda M: split_masks(M, games, hs, hd)[2]}
    rep = {'hidden': list(hidden), 'epochs': model['epochs'], 'bestEpoch': model['bestEpoch'], 'cards': man['cards'], 'dropped': [n for n in names if n not in used], 'rows': {}}
    gate_in = None
    for label, fn in sel.items():
        collect = label == 'gate'
        p, y, inp = predict_stream(a.data, model, fn, collect_inputs=collect)
        pb = []
        for X, M, C in iter_cards(a.data):
            m = fn(M)
            if m.any(): pb.append(predict(base_X(X[m]), bm, bs, bw, bb))
        pb = np.concatenate(pb)
        rep['rows'][label] = int(len(y)); rep[label] = {'model': metrics(p, y), 'baseline': metrics(pb, y)}
        if label == 'gate':
            rep['calibration'] = calibration(p, y); gate_in = inp
    Xg, Cg = gate_in
    rep['behaviour'] = behaviour(np.asarray(Xg), names, lambda Z: predict_cards(Z, Cg, model))
    rel = lambda k: 1 - rep[k]['model']['logloss'] / rep[k]['baseline']['logloss']
    rep['gate_verdict'] = {'rel_gate': rel('gate'), 'rel_gate_cva': rel('gate_cva'), 'calibrated': all(abs(pr - ob) <= 0.05 for pr, ob, _ in rep['calibration']),
                           'behaviour_ok': rep['behaviour']['threat']['meanDelta'] < 0 and rep['behaviour']['myHp']['meanDelta'] > 0}
    json.dump(to_json_cards(model, used, man['featureVersion'], man['groups'], vocab), open(a.model, 'w'))
    json.dump(rep, open(a.report, 'w'), indent=1)
    print(json.dumps(rep['gate_verdict']))
    for k in ('gate', 'gate_cva', 'heldDecks'):
        print(k, 'stream-mlp', {x: round(v, 4) for x, v in rep[k]['model'].items()}, 'baseline logloss', round(rep[k]['baseline']['logloss'], 4))
    print('behaviour', rep['behaviour'])


if __name__ == '__main__':
    main()
