#!/usr/bin/env python3
"""Tests for value_pack.py / value_train.py (spec 2026-09-19 §9).
    docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 python3 SWUSim/DevTools/rl/value_test.py"""
import json, os, sys, tempfile, shutil
import numpy as np
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import value_pack, value_train, value_mlp, value_pack_cards, value_mlp_cards, value_mlp_cards_stream

FAILS = 0
def check(ok, msg):
    global FAILS
    print(('PASS' if ok else 'FAIL') + ': ' + msg)
    FAILS += 0 if ok else 1

NAMES = ['round', 'my_hp_left', 'their_hp_left', 'x']
def write_game(d, name, rows, winner, capped=False, seed='v0001', a='control_a', b='aggro_b'):
    with open(os.path.join(d, name), 'w') as f:
        f.write(json.dumps({'h': 1, 'names': NAMES, 'featureVersion': 'abc123abc123'}) + '\n')
        for r in rows:
            f.write(json.dumps(r) + '\n')
        res = None if winner is None else {'winner': winner, 'capped': capped, 'rounds': 7}
        f.write(json.dumps({'result': res, 'deckA': a, 'deckB': b, 'styleA': 'softcontrol', 'styleB': 'softaggro', 'seed': seed}) + '\n')

tmp = tempfile.mkdtemp()
try:
    pos = os.path.join(tmp, 'pos'); os.makedirs(pos)
    write_game(pos, 'g1.jsonl', [[1, 1, 30, 20, 0.5], [2, 1, 20, 30, -0.5]], winner=1)
    write_game(pos, 'g2.jsonl', [[1, 2, 10, 25, 1.0]], winner=2, seed='v0002')
    write_game(pos, 'g3.jsonl', [[1, 3, 5, 5, 0.0]], winner=1, capped=True)
    write_game(pos, 'g4.jsonl', [[1, 3, 5, 5, 0.0]], winner=None)
    # A game that logged NO positions (sampling rate < 1 on a very short game) has no header line: its file is just the result record. Dropped and counted, not a crash.
    with open(os.path.join(pos, 'g5.jsonl'), 'w') as f:
        f.write(json.dumps({'result': {'winner': 1, 'capped': False, 'rounds': 2}, 'deckA': 'a', 'deckB': 'b', 'styleA': 'softcontrol', 'styleB': 'softaggro', 'seed': 'v0005'}) + '\n')
    out = os.path.join(tmp, 'chunks')
    value_pack.pack(pos, out, chunk_rows=2)
    man, games, chunks = value_train.load_chunks(out)
    X = np.concatenate([c[0] for c in chunks]); M = np.concatenate([c[1] for c in chunks])
    check(man['names'] == NAMES and man['featureVersion'] == 'abc123abc123', 'manifest carries names + version')
    check(man['rows'] == 3 and len(chunks) == 2, 'capped + no-result games dropped; 3 rows in 2 chunks of <= 2')
    check(man['dropped'] == {'capped': 1, 'failed': 0, 'noResult': 1, 'noRows': 1}, 'drop counts (incl. a game with no logged rows): %r' % man['dropped'])
    check(np.allclose(X[0], [1, 30, 20, 0.5]) and X.dtype == np.float32, 'round-trip: first row features exact')
    check(M[:, 3].tolist() == [1, 0, 0], 'labels: seat 1 won g1 (1), seat 2 lost g1 (0), seat 1 lost g2 (0)')
    check(games[M[2, 0]]['seed'] == 'v0002', 'game index resolves to its seed')

    # Recovery on synthetic data: y ~ Bernoulli(sigmoid(2*x0 - 1*x1)).
    rng = np.random.RandomState(0)
    Xs = rng.randn(40000, 3).astype(np.float32)
    y = (rng.rand(40000) < 1 / (1 + np.exp(-(2 * Xs[:, 0] - Xs[:, 1])))).astype(np.int32)
    Ms = np.zeros((40000, 4), np.int32); Ms[:, 3] = y
    ch = [(Xs[:20000], Ms[:20000]), (Xs[20000:], Ms[20000:])]
    masks = [np.ones(20000, bool), np.ones(20000, bool)]
    mean, std, w, b = value_train.fit_logistic(ch, masks, None, iters=12, l2=0.0)
    wr = w / std   # back to raw units
    check(abs(wr[0] - 2) < 0.15 and abs(wr[1] + 1) < 0.15 and abs(wr[2]) < 0.1, 'recovers known weights: %r' % wr)
    again = value_train.fit_logistic(ch, masks, None, iters=12, l2=0.0)
    check(all(np.array_equal(a, c) for a, c in zip((mean, std, w), again[:3])) and b == again[3], 'deterministic for a fixed seed')
    one = value_train.fit_logistic([(Xs, Ms)], [np.ones(40000, bool)], None, iters=12, l2=0.0)
    check(np.allclose(mean, one[0], atol=1e-5) and np.allclose(std, one[1], atol=1e-5), 'streaming standardisation == one-chunk standardisation')
    sub = value_train.fit_logistic(ch, masks, [0, 1], iters=12, l2=0.0)
    check(len(sub[2]) == 2 and abs(sub[2][0] / sub[1][0] - 2) < 0.15, 'column selection trains on the kept columns only')
    p = value_train.predict(Xs, mean, std, w, b)
    mt = value_train.metrics(p, y)
    check(0.0 < mt['logloss'] < 0.6 and mt['auc'] > 0.8, 'metrics sane: %r' % mt)
    check(abs(value_train.metrics(np.full(4, 0.5), np.array([0, 1, 0, 1]))['auc'] - 0.5) < 1e-9, 'AUC of a constant is 0.5')
    # BEHAVIOURAL check (gate clause 3, addendum 2): perturb, recompute dependents, compare P(win).
    BN = ['round', 'my_hp_left', 'my_hp_frac', 'their_pot_all', 'their_pot_x_early', 'their_clock', 'they_lethal_next',
          'their_max_threat', 'removal_x_threat', 'hand_removal', 'hpdiff_x_round']
    rows = np.array([[3, 10, 0.5, 4, 4, 3, 0, 4, 0, 0, -30],     # early, a threat
                     [8, 20, 1.0, 0, 0, 10, 0, 0, 0, 1, 80]], np.float32)   # no unguarded threat: excluded from 3a
    Xa, keep = value_train.perturb_threat(rows, BN)
    check(keep.tolist() == [True, False], '3a applies only where an unguarded threat exists')
    r = Xa[0]; ix = BN.index
    check((r[ix('their_max_threat')], r[ix('their_pot_all')], r[ix('their_pot_x_early')], r[ix('their_clock')]) == (5, 5, 5, 2),
          '3a recomputes threat, potential, early interaction and clock (ceil(10/5) = 2): %r' % r.tolist())
    Xb, keepb = value_train.perturb_my_hp(rows, BN)
    rb = Xb[0]
    check(rb[ix('my_hp_left')] == 11 and abs(rb[ix('my_hp_frac')] - 0.55) < 1e-6 and rb[ix('hpdiff_x_round')] == -27
          and rb[ix('their_clock')] == 3, '3b recomputes HP, fraction, interaction and their clock: %r' % rb.tolist())
    toy = lambda X: 1 / (1 + np.exp(-(0.1 * X[:, ix('my_hp_left')] - 0.3 * X[:, ix('their_max_threat')])))
    beh = value_train.behaviour(rows, BN, toy)
    check(beh['threat']['meanDelta'] < 0 and beh['myHp']['meanDelta'] > 0 and beh['threat']['n'] == 1, 'behaviour: %r' % beh)

    # MLP (value_mlp.py): learns an INTERACTION a logistic model cannot (y ~ sigmoid(3*x0*x1)), is deterministic for a fixed seed, and its exported weights
    # reproduce its own predictions with a plain-python forward pass (what the PHP evaluator will run).
    rng2 = np.random.RandomState(3)
    Xi = rng2.randn(30000, 3).astype(np.float32)
    yi = (rng2.rand(30000) < 1 / (1 + np.exp(-3 * Xi[:, 0] * Xi[:, 1]))).astype(np.int32)
    Mi = np.zeros((30000, 4), np.int32); Mi[:, 3] = yi
    chi = [(Xi[:15000], Mi[:15000]), (Xi[15000:], Mi[15000:])]
    mki = [np.ones(15000, bool), np.ones(15000, bool)]
    mdl = value_mlp.fit_mlp(chi, mki, None, hidden=(16, 8), max_iter=80, seed=1, batch_size=128, lr=1e-2)
    pm = value_mlp.predict_mlp(Xi, mdl)
    lm, ll = value_train.fit_logistic(chi, mki, None, iters=12, l2=0.0), None
    pl = value_train.predict(Xi, lm[0], lm[1], lm[2], lm[3])
    ceil = value_train.metrics(1 / (1 + np.exp(-3 * Xi[:, 0] * Xi[:, 1])), yi)['auc']   # the best any model can do here: the TRUE probabilities
    am, al = value_train.metrics(pm, yi)['auc'], value_train.metrics(pl, yi)['auc']
    check(am >= 0.5 + 0.8 * (ceil - 0.5) and al <= 0.5 + 0.2 * (ceil - 0.5), 'MLP reaches >= 80%% of the possible AUC gain on an interaction a logistic model cannot (<= 20%%): mlp %.3f, logistic %.3f, ceiling %.3f' % (am, al, ceil))
    mdl2 = value_mlp.fit_mlp(chi, mki, None, hidden=(16, 8), max_iter=80, seed=1, batch_size=128, lr=1e-2)
    check(all(np.array_equal(a, b) for a, b in zip(mdl['W'], mdl2['W'])), 'MLP deterministic for a fixed seed')
    ex = json.loads(json.dumps(value_mlp.to_json(mdl, ['a', 'b', 'c'], 'fv')))
    def fwd(x):   # the evaluator PHP will run: standardise, relu hidden layers, sigmoid out
        h = [(x[i] - ex['means'][i]) / ex['stds'][i] for i in range(len(x))]
        for li, (W, bb) in enumerate(zip(ex['layers'], ex['biases'])):
            z = [sum(h[i] * W[i][j] for i in range(len(h))) + bb[j] for j in range(len(bb))]
            h = [max(0.0, v) for v in z] if li < len(ex['layers']) - 1 else z
        return 1 / (1 + np.exp(-h[0]))
    check(all(abs(fwd(Xi[i].tolist()) - pm[i]) < 1e-5 for i in range(20)), 'exported weights reproduce predict_mlp with a plain forward pass')

    # Column dropping (value_mlp --drop): a model trained on a column subset ignores the other columns entirely, and its export names ONLY the kept features.
    Xd = np.concatenate([Xi, rng2.randn(30000, 1).astype(np.float32) * 100], axis=1)   # a 4th column of loud noise that must not matter once dropped
    chd = [(Xd[:15000], Mi[:15000]), (Xd[15000:], Mi[15000:])]
    mdd = value_mlp.fit_mlp(chd, mki, [0, 1, 2], hidden=(16, 8), max_iter=80, seed=1, batch_size=128, lr=1e-2)
    Xd2 = Xd.copy(); Xd2[:, 3] = 7.0
    check(np.array_equal(value_mlp.predict_mlp(Xd, mdd), value_mlp.predict_mlp(Xd2, mdd)), 'a model trained on columns [0,1,2] ignores column 3 at prediction time')
    exd = value_mlp.to_json(mdd, ['a', 'b', 'c'], 'fv')
    check(exd['names'] == ['a', 'b', 'c'] and len(exd['means']) == 3 and len(exd['layers'][0]) == 3, 'the export names only the kept features and sizes the first layer to them')
    check(value_mlp.select_columns(['a', 'b', 'c', 'd'], 'b,d') == [0, 2], 'select_columns drops the named features and keeps the rest in order')
    try:
        value_mlp.select_columns(['a', 'b'], 'zzz'); bad = False
    except SystemExit:
        bad = True
    check(bad, 'dropping an unknown feature name stops the run (a typo must not silently keep a feature)')

    # Card-aware packing (value_pack_cards.py): rows {"s","f","c"} -> dense features + a SPARSE card bag. Column = card index * G + group, so the width never depends on how many
    # cards a later game introduces; counts are kept (two copies = 2).
    G = ['mb', 'tb', 'mu', 'tu', 'mh', 'mlb', 'tlb']
    def write_cgame(d, name, rows, winner, seed='v0001', a='ctl', b='agg', capped=False):
        with open(os.path.join(d, name), 'w') as f:
            f.write(json.dumps({'h': 1, 'names': NAMES, 'featureVersion': 'abc123abc123', 'groups': G}) + '\n')
            for seat, feats, cards in rows:
                full = {g: [] for g in G}; full.update(cards)
                f.write(json.dumps({'s': seat, 'f': feats, 'c': full}) + '\n')
            f.write(json.dumps({'result': None if winner is None else {'winner': winner, 'capped': capped, 'rounds': 5}, 'deckA': a, 'deckB': b, 'styleA': 'softcontrol', 'styleB': 'softaggro', 'seed': seed}) + '\n')
    cpos = os.path.join(tmp, 'cpos'); os.makedirs(cpos)
    write_cgame(cpos, 'c1.jsonl', [(1, [1, 30, 20, 0.5], {'mb': ['U1', 'U1', 'U2'], 'tb': ['U3'], 'mh': ['H1']}), (2, [1, 20, 30, -0.5], {'mb': ['U3'], 'tb': ['U1', 'U1', 'U2']})], winner=1)
    write_cgame(cpos, 'c2.jsonl', [(1, [2, 10, 25, 1.0], {'mlb': ['L1', 'B1'], 'tu': ['UP1']})], winner=2, seed='v0002')
    # A game that logged no rows has NO header (the logger writes it with the first row): its file is only the result record.
    with open(os.path.join(cpos, 'c3.jsonl'), 'w') as f:
        f.write(json.dumps({'result': {'winner': 1, 'capped': False, 'rounds': 2}, 'deckA': 'a', 'deckB': 'b', 'styleA': 'softcontrol', 'styleB': 'softaggro', 'seed': 'v0003'}) + '\n')
    cout = os.path.join(tmp, 'cchunks')
    man2 = value_pack_cards.pack_cards(cpos, cout, chunk_rows=2)
    check(man2['groups'] == G and man2['rows'] == 3 and man2['games'] == 2 and man2['dropped']['noRows'] == 1, 'card pack manifest: groups, 3 rows from 2 games, the no-row game dropped: %r' % {k: man2[k] for k in ('rows', 'games', 'dropped')})
    vocab = json.load(open(os.path.join(cout, 'vocab.json')))
    check(sorted(vocab) == ['B1', 'H1', 'L1', 'U1', 'U2', 'U3', 'UP1'] and sorted(vocab.values()) == list(range(7)), 'vocab: every card id once, indexes 0..V-1: %r' % vocab)
    Xc, Mc, Cc = value_pack_cards.load_cards(cout)
    gi = {g: i for i, g in enumerate(G)}
    def col(card, group): return vocab[card] * len(G) + gi[group]
    row0 = Cc[0].toarray()[0]
    check(row0[col('U1', 'mb')] == 2 and row0[col('U2', 'mb')] == 1 and row0[col('U3', 'tb')] == 1 and row0[col('H1', 'mh')] == 1 and row0.sum() == 5, 'row 0 (seat 1 view): counts per card and group: %r' % row0[row0 > 0].tolist())
    row1 = Cc[1].toarray()[0]
    check(row1[col('U3', 'mb')] == 1 and row1[col('U1', 'tb')] == 2 and row1.sum() == 4, 'row 1 (seat 2 view) swaps my/their: sum %s' % row1.sum())
    check(np.allclose(Xc[0], [1, 30, 20, 0.5]) and Mc[:, 3].tolist() == [1, 0, 0], 'dense features and labels line up with the sparse rows: %r' % Mc[:, 3].tolist())
    check(Cc.shape == (3, 7 * len(G)), 'the sparse matrix is rows x (cards * groups): %r' % (Cc.shape,))

    # Card-aware MLP (value_mlp_cards.py): the outcome depends on a card's IDENTITY — which the dense features cannot see — so only working card embeddings can learn it.
    import scipy.sparse as sps
    rng3 = np.random.RandomState(5)
    n3 = 20000; V = 6; Gn = 7
    Xd3 = rng3.randn(n3, 3).astype(np.float32)                         # dense features: pure noise here
    rows_, cols_ = [], []
    good = rng3.rand(n3) < 0.5; slot = rng3.randint(0, V - 1, n3)      # cards 0..4 are bystanders; card 5 ("the bomb") is in my units (group 0) iff `good`
    for i in range(n3):
        cols_.append(slot[i] * Gn + 0); rows_.append(i)                  # a random bystander in my units
        if good[i]: cols_.append(5 * Gn + 0); rows_.append(i)
    C3 = sps.csr_matrix((np.ones(len(rows_), np.float32), (rows_, cols_)), shape=(n3, V * Gn))
    y3 = (rng3.rand(n3) < np.where(good, 0.85, 0.15)).astype(np.int32)
    M3 = np.zeros((n3, 4), np.int32); M3[:, 3] = y3
    tr = np.arange(n3) < 15000
    m3 = value_mlp_cards.fit_cards(Xd3[tr], C3[tr], y3[tr], None, hidden=(8,), max_iter=60, seed=1, batch_size=128, lr=1e-2)
    pc = value_mlp_cards.predict_cards(Xd3[~tr], C3[~tr], m3)
    pbase = value_train.fit_logistic([(Xd3[tr], M3[tr])], [np.ones(15000, bool)], None, iters=12, l2=0.0)
    pb = value_train.predict(Xd3[~tr], *pbase[:4])
    ceil3 = value_train.metrics(np.where(good[~tr], 0.85, 0.15), y3[~tr])['auc']
    ac, ab = value_train.metrics(pc, y3[~tr])['auc'], value_train.metrics(pb, y3[~tr])['auc']
    check(ac >= 0.5 + 0.9 * (ceil3 - 0.5) and ab < 0.55, 'card embeddings learn a card-identity signal the dense features cannot: cards %.3f vs dense-only %.3f (ceiling %.3f)' % (ac, ab, ceil3))
    # Cards never seen in training have zero weights (no random-init noise at evaluation).
    Cun = sps.csr_matrix((np.ones(1, np.float32), ([0], [3 * Gn + 2])), shape=(1, V * Gn))   # card 3 in group 2: never trained on
    m3b = value_mlp_cards.fit_cards(Xd3[tr], C3[tr][:, :], y3[tr], None, hidden=(8,), max_iter=5, seed=1, batch_size=128, lr=1e-2)
    check(np.all(m3b['W'][0][len(m3b['mean']) + 3 * Gn + 2] == 0), 'a (card, group) column with no training occurrence has an all-zero embedding')
    ex3 = json.loads(json.dumps(value_mlp_cards.to_json_cards(m3, ['a', 'b', 'c'], 'fv', ['g0', 'g1', 'g2', 'g3', 'g4', 'g5', 'g6'], {'c%d' % i: i for i in range(V)})))
    def fwd3(x, cards):   # cards: {(cardId, groupIndex): count}; the evaluator PHP will run
        h = [ex3['biases'][0][j] for j in range(len(ex3['biases'][0]))]
        for i in range(len(x)):
            z = (x[i] - ex3['means'][i]) / ex3['stds'][i]
            for j in range(len(h)): h[j] += z * ex3['layers'][0][i][j]
        for (cid, g), cnt in cards.items():
            for gi, w in ex3['cards'].get(cid, []):
                if gi == g:
                    for j in range(len(h)): h[j] += cnt * w[j]
        h = [max(0.0, v) for v in h]
        for li in range(1, len(ex3['layers'])):
            W, bb = ex3['layers'][li], ex3['biases'][li]
            z = [sum(h[i] * W[i][j] for i in range(len(h))) + bb[j] for j in range(len(bb))]
            h = [max(0.0, v) for v in z] if li < len(ex3['layers']) - 1 else z
        return 1 / (1 + np.exp(-h[0]))
    ok3 = True
    for i in range(15000, 15020):
        cards = {('c%d' % (cj // Gn), cj % Gn): 1 for cj in C3[i].indices}
        ok3 = ok3 and abs(fwd3(Xd3[i].tolist(), cards) - pc[i - 15000]) < 1e-5
    check(ok3, 'exported card weights reproduce predict_cards with a plain forward pass over (dense, card bag)')

    # Game-level early stopping (value_mlp_cards.fit_cards(..., games=array)): rows of one game are near-duplicates, so a random-row validation split leaks and training never stops
    # in time. With `games` given, whole games are held out for validation (5%), training stops at the best validation log-loss and keeps THOSE weights.
    gid = np.repeat(np.arange(n3 // 20), 20)[:15000]                  # 20 rows per game on the 15,000 training rows
    mg = value_mlp_cards.fit_cards(Xd3[tr], C3[tr], y3[tr], None, hidden=(8,), max_iter=80, seed=1, batch_size=128, lr=1e-2, games=gid)
    check(mg['bestEpoch'] >= 1 and mg['bestEpoch'] <= mg['epochs'] <= 80 and np.isfinite(mg['bestVal']), 'game-level early stopping reports its best epoch and validation log-loss: %r' % ((mg['bestEpoch'], mg['epochs'], round(mg['bestVal'], 4)),))
    pg = value_mlp_cards.predict_cards(Xd3[~tr], C3[~tr], mg)
    check(value_train.metrics(pg, y3[~tr])['auc'] >= 0.5 + 0.9 * (ceil3 - 0.5), 'the game-level early-stopped model still learns the card signal: auc %.3f' % value_train.metrics(pg, y3[~tr])['auc'])
    mg2 = value_mlp_cards.fit_cards(Xd3[tr], C3[tr], y3[tr], None, hidden=(8,), max_iter=80, seed=1, batch_size=128, lr=1e-2, games=gid)
    check(all(np.array_equal(a, b) for a, b in zip(mg['W'], mg2['W'])), 'game-level early stopping is deterministic for a fixed seed')
    vm_rows = np.isin(gid, mg['valGames'])
    pv = np.clip(value_mlp_cards.predict_cards(Xd3[tr][vm_rows], C3[tr][vm_rows], mg), 1e-7, 1 - 1e-7); yv = y3[tr][vm_rows]
    check(abs(float(-np.mean(yv * np.log(pv) + (1 - yv) * np.log(1 - pv))) - mg['bestVal']) < 1e-6, 'the returned weights ARE the best epoch\'s: their validation log-loss equals the reported bestVal')
    gh = np.arange(15000) // 20 % 20 == 0                              # which training games the validation split must have held out
    check(len(mg['valGames']) > 0 and set(mg['valGames']).isdisjoint(set(gid[~np.isin(gid, mg['valGames'])])), 'validation games are whole games, disjoint from the training games')

    # Packing from SEVERAL directories (a 500k-game run lives in dozens of shard dirs): pack_cards accepts a list and gives exactly the rows, vocab and labels of one merged dir.
    cpos_a = os.path.join(tmp, 'cpos_a'); cpos_b = os.path.join(tmp, 'cpos_b'); cpos_m = os.path.join(tmp, 'cpos_merged')
    for d in (cpos_a, cpos_b, cpos_m): os.makedirs(d)
    write_cgame(cpos_a, 'a1.jsonl', [(1, [1, 30, 20, 0.5], {'mb': ['U1']}), (2, [1, 20, 30, -0.5], {'tb': ['U1']})], winner=1, seed='v0101')
    write_cgame(cpos_b, 'b1.jsonl', [(1, [2, 10, 25, 1.0], {'mb': ['U2'], 'mh': ['H9']})], winner=2, seed='v0102')
    for src, name in ((cpos_a, 'a1.jsonl'), (cpos_b, 'b1.jsonl')): shutil.copy(os.path.join(src, name), os.path.join(cpos_m, name))
    man_m = value_pack_cards.pack_cards(cpos_m, os.path.join(tmp, 'cm'), chunk_rows=2)
    man_l = value_pack_cards.pack_cards([cpos_a, cpos_b], os.path.join(tmp, 'cl'), chunk_rows=2)
    Xm, Mm, Cm = value_pack_cards.load_cards(os.path.join(tmp, 'cm')); Xl, Ml, Cl = value_pack_cards.load_cards(os.path.join(tmp, 'cl'))
    check(man_l['rows'] == man_m['rows'] == 3 and man_l['games'] == 2 and np.array_equal(Xm, Xl) and np.array_equal(Mm, Ml) and (Cm != Cl).nnz == 0, 'a list of directories packs the same rows, labels and sparse bag as one merged directory')
    check(json.load(open(os.path.join(tmp, 'cl', 'vocab.json'))) == json.load(open(os.path.join(tmp, 'cm', 'vocab.json'))), 'and the same vocabulary')
    dup = os.path.join(tmp, 'cpos_dup'); os.makedirs(dup); shutil.copy(os.path.join(cpos_a, 'a1.jsonl'), os.path.join(dup, 'a1.jsonl'))
    try:
        value_pack_cards.pack_cards([cpos_a, dup], os.path.join(tmp, 'cdup'), chunk_rows=2); dupbad = False
    except SystemExit:
        dupbad = True
    check(dupbad, 'the same game file name in two directories stops the run (a double count would silently skew the data)')

    # STREAMING trainer (value_mlp_cards_stream.py): a 500k-game run is ~10M positions, far over the 15 GB the container has, so training reads the packed chunks one at a time.
    # Synthetic games: a card (BOMB) in the seat's own units marks the eventual winner 80% of the time; the dense features are noise. load_cards (everything at once) is made to
    # RAISE during training, which proves nothing loads the whole dataset.
    srng = np.random.RandomState(9)
    spos = os.path.join(tmp, 'spos'); os.makedirs(spos)
    for gi in range(420):
        w = 1 + (gi % 2); rows = []
        for r in range(8):
            seat = 1 + (r % 2)
            card = ('BOMB' if srng.rand() < 0.8 else 'DUD') if seat == w else ('DUD' if srng.rand() < 0.8 else 'BOMB')
            rows.append((seat, [r + 1, float(srng.randn()), float(srng.randn()), float(srng.randn())], {'mb': [card, 'B%d' % srng.randint(0, 4)]}))
        write_cgame(spos, 'g%04d.jsonl' % gi, rows, winner=w, seed='vH' if gi % 7 == 0 else 'vT', a='dA', b='dB')
    sout = os.path.join(tmp, 'schunks')
    sman = value_pack_cards.pack_cards(spos, sout, chunk_rows=400)
    check(sman['chunks'] >= 6 and sman['rows'] == 420 * 8, 'the synthetic set spans several chunks: %r' % ((sman['chunks'], sman['rows']),))
    Xa, Ma, Ca = value_pack_cards.load_cards(sout)
    cat = [(X, M, C) for X, M, C in value_pack_cards.iter_cards(sout)]
    check(len(cat) == sman['chunks'] and np.array_equal(np.concatenate([c[0] for c in cat]), Xa) and np.array_equal(np.concatenate([c[1] for c in cat]), Ma) and (sps.vstack([c[2] for c in cat]) != Ca).nnz == 0,
          'iter_cards yields the chunks one by one; together they equal load_cards')
    sgames = json.load(open(os.path.join(sout, 'games.json')))
    real_load = value_pack_cards.load_cards
    def no_load(*a, **k): raise AssertionError('the streaming trainer loaded the WHOLE dataset')
    value_pack_cards.load_cards = no_load; value_mlp_cards_stream.load_cards = no_load
    try:
        ms = value_mlp_cards_stream.fit_cards_stream(sout, sgames, {'vH'}, set(), None, hidden=(8,), max_iter=40, seed=1, batch_size=64, lr=1e-2)
        ms2 = value_mlp_cards_stream.fit_cards_stream(sout, sgames, {'vH'}, set(), None, hidden=(8,), max_iter=40, seed=1, batch_size=64, lr=1e-2)
        streamed = True
    except AssertionError:
        streamed = False; ms = ms2 = None
    value_pack_cards.load_cards = real_load; value_mlp_cards_stream.load_cards = real_load
    check(streamed, 'training never loads the whole dataset (load_cards raising did not matter)')
    if streamed:
        hold = np.array([sgames[g]['seed'] == 'vH' for g in Ma[:, 0]])
        pst = value_mlp_cards.predict_cards(Xa[hold], Ca[hold], ms); yst = Ma[hold, 3]
        bomb_col = json.load(open(os.path.join(sout, 'vocab.json')))['BOMB'] * len(sman['groups'])
        ceil_s = value_train.metrics(np.where(Ca[hold][:, bomb_col].toarray().ravel() > 0, 0.8, 0.2), yst)['auc']
        a_s = value_train.metrics(pst, yst)['auc']
        check(a_s >= 0.5 + 0.85 * (ceil_s - 0.5), 'the streamed model learns the card signal on held-out games: auc %.3f (rule ceiling %.3f)' % (a_s, ceil_s))
        check(all(np.array_equal(a, b) for a, b in zip(ms['W'], ms2['W'])), 'streaming is deterministic for a fixed seed')
        vrows = np.isin(Ma[:, 0], ms['valGames'])
        pv = np.clip(value_mlp_cards.predict_cards(Xa[vrows], Ca[vrows], ms), 1e-7, 1 - 1e-7); yv = Ma[vrows, 3]
        check(abs(float(-np.mean(yv * np.log(pv) + (1 - yv) * np.log(1 - pv))) - ms['bestVal']) < 1e-6, "the returned weights ARE the best epoch's (validation log-loss == bestVal)")
        check(not np.isin(ms['valGames'], [g for g in range(len(sgames)) if sgames[g]['seed'] == 'vH']).any(), 'validation games are drawn from TRAINING games only (never the held-out seeds)')
        pp, yy, _ = value_mlp_cards_stream.predict_stream(sout, ms, lambda M: np.array([sgames[g]['seed'] == 'vH' for g in M[:, 0]]))
        check(np.allclose(pp, pst, atol=1e-9) and np.array_equal(yy, yst), 'predict_stream returns the same predictions and labels as predicting those rows in memory')

    # Train on ONE generator only (value_mlp_cards_stream --train-seed-prefix): the 500k run mixes plain-heuristic games (seeds p…) and net-on-both-seats games (seeds v…); training on
    # just one kind, while still evaluating on the same held-out rows, shows which data helps. The filter must apply to training AND to the validation games drawn from it.
    pre_games = json.load(open(os.path.join(sout, 'games.json')))
    for gi, g in enumerate(pre_games): g['seed'] = ('p' if gi % 2 == 0 else 'v') + g['seed'][1:]
    json.dump(pre_games, open(os.path.join(sout, 'games_prefixed.json'), 'w'))
    mp = value_mlp_cards_stream.fit_cards_stream(sout, pre_games, {'pH'}, set(), None, hidden=(8,), max_iter=10, seed=1, batch_size=64, lr=1e-2, train_seed_prefix='p')
    check(all(pre_games[g]['seed'].startswith('p') for g in mp['valGames']), 'with a seed-prefix filter, the validation games are drawn from that generator only')
    check(mp['trainGames'] == sum(1 for g in pre_games if g['seed'].startswith('p') and g['seed'] != 'pH'), 'only games with that prefix (and not held out) are trained on: %r' % mp['trainGames'])
    mall = value_mlp_cards_stream.fit_cards_stream(sout, pre_games, {'pH'}, set(), None, hidden=(8,), max_iter=10, seed=1, batch_size=64, lr=1e-2)
    check(mall['trainGames'] > mp['trainGames'], 'without the filter every non-held-out game is trained on (%d > %d)' % (mall['trainGames'], mp['trainGames']))
finally:
    shutil.rmtree(tmp)
print('\n' + ('ALL PASS' if FAILS == 0 else f'{FAILS} FAILED'))
sys.exit(1 if FAILS else 0)
