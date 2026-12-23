#!/usr/bin/env python3
"""Pack CARD-AWARE position logs (jobs mode --value-log-rate=R --value-log-cards) into chunks: dense features + a sparse card bag.
    python3 SWUSim/DevTools/rl/value_pack_cards.py --in <pos dir> --out <chunks dir>
Rows are {"s":seat,"f":[features],"c":{group:[card ids]}}; the last line of a game file is its result record (as value_pack.py). A game with no winner, a capped game,
or no logged rows is dropped and counted. Sparse column = card index * G + group index (G = number of groups), so the width never depends on how many cards a later game
introduces; counts are kept. Outputs: chunk_NNNN_X.npy (float32 features), chunk_NNNN_M.npy (int32 game, seat, round, label), chunk_NNNN_C.npz (CSR arrays),
vocab.json (card id -> index), games.json, manifest.json. load_cards() rebuilds one scipy CSR matrix + dense X + M for training."""
import argparse, json, os, sys
import numpy as np
import scipy.sparse as sp


def _game_files(indirs):
    """(directory, file name) for every .jsonl in one directory or a LIST of directories, in a stable order. The same file name in two directories stops the run: a game
    counted twice would silently skew the data."""
    indirs = [indirs] if isinstance(indirs, str) else list(indirs)
    seen = {}; out = []
    for d in indirs:
        for fn in sorted(os.listdir(d)):
            if not fn.endswith('.jsonl'):
                continue
            if fn in seen:
                sys.exit(f'[pack] {fn} is in both {seen[fn]} and {d} — a duplicated game')
            seen[fn] = d; out.append((d, fn))
    return out


def pack_cards(indir, outdir, chunk_rows=500000):
    os.makedirs(outdir, exist_ok=True)
    names = ver = groups = None
    vocab = {}
    games = []
    dropped = {'capped': 0, 'failed': 0, 'noResult': 0, 'noRows': 0}
    X, M, indptr, indices, data = [], [], [0], [], []
    chunk = 0; rows = 0

    def flush():
        nonlocal chunk, X, M, indptr, indices, data
        if not X:
            return
        np.save(os.path.join(outdir, f'chunk_{chunk:04d}_X.npy'), np.asarray(X, np.float32))
        np.save(os.path.join(outdir, f'chunk_{chunk:04d}_M.npy'), np.asarray(M, np.int32))
        np.savez(os.path.join(outdir, f'chunk_{chunk:04d}_C.npz'), indptr=np.asarray(indptr, np.int64), indices=np.asarray(indices, np.int32), data=np.asarray(data, np.float32))
        chunk += 1; X, M, indptr, indices, data = [], [], [0], [], []

    for d, fn in _game_files(indir):
        lines = open(os.path.join(d, fn)).read().splitlines()
        if not lines:
            dropped['noResult'] += 1; continue
        head, last = json.loads(lines[0]), json.loads(lines[-1])
        if 'names' not in head:   # no position was logged: the file is only the result record
            dropped['noRows'] += 1; continue
        if 'result' not in last:
            dropped['noResult'] += 1; continue
        if names is None:
            names, ver, groups = head['names'], head['featureVersion'], head['groups']
        elif head['names'] != names or head['featureVersion'] != ver or head['groups'] != groups:
            sys.exit(f'[pack] {fn}: names/version/groups differ from the first file — mixed collections')
        res = last['result']
        if not res or res.get('winner') not in (1, 2):
            dropped['noResult' if not res else 'failed'] += 1; continue
        if res.get('capped'):
            dropped['capped'] += 1; continue
        g = len(games)
        games.append({k: last[k] for k in ('deckA', 'deckB', 'styleA', 'styleB', 'seed')})
        G = len(groups)
        for line in lines[1:-1]:
            r = json.loads(line)
            seat = int(r['s']); f = r['f']
            X.append(f); M.append([g, seat, int(f[0]), 1 if res['winner'] == seat else 0])
            counts = {}
            for gi, grp in enumerate(groups):
                for cid in r['c'].get(grp, []):
                    ix = vocab.setdefault(cid, len(vocab))
                    counts[ix * G + gi] = counts.get(ix * G + gi, 0) + 1
            for c in sorted(counts):
                indices.append(c); data.append(counts[c])
            indptr.append(len(indices))
            rows += 1
            if len(X) >= chunk_rows:
                flush()
    flush()
    json.dump(games, open(os.path.join(outdir, 'games.json'), 'w'))
    json.dump(vocab, open(os.path.join(outdir, 'vocab.json'), 'w'))
    man = {'names': names, 'featureVersion': ver, 'groups': groups, 'rows': rows, 'chunks': chunk, 'games': len(games), 'cards': len(vocab), 'dropped': dropped}
    json.dump(man, open(os.path.join(outdir, 'manifest.json'), 'w'), indent=1)
    return man


def iter_cards(outdir):
    """Yield (dense features, meta, sparse card bag) ONE CHUNK at a time, in file order — for training sets too big to hold at once (value_mlp_cards_stream.py)."""
    man = json.load(open(os.path.join(outdir, 'manifest.json')))
    width = man['cards'] * len(man['groups'])
    for i in range(man['chunks']):
        z = np.load(os.path.join(outdir, f'chunk_{i:04d}_C.npz'))
        yield (np.load(os.path.join(outdir, f'chunk_{i:04d}_X.npy')), np.load(os.path.join(outdir, f'chunk_{i:04d}_M.npy')),
               sp.csr_matrix((z['data'], z['indices'], z['indptr']), shape=(len(z['indptr']) - 1, width)))


def load_cards(outdir):
    """(dense features float32 [rows,F], meta int32 [rows,4], sparse card bag CSR [rows, cards*groups]) over all chunks, in file order."""
    man = json.load(open(os.path.join(outdir, 'manifest.json')))
    width = man['cards'] * len(man['groups'])
    Xs, Ms, Cs = [], [], []
    for i in range(man['chunks']):
        Xs.append(np.load(os.path.join(outdir, f'chunk_{i:04d}_X.npy'))); Ms.append(np.load(os.path.join(outdir, f'chunk_{i:04d}_M.npy')))
        z = np.load(os.path.join(outdir, f'chunk_{i:04d}_C.npz'))
        Cs.append(sp.csr_matrix((z['data'], z['indices'], z['indptr']), shape=(len(z['indptr']) - 1, width)))
    return np.concatenate(Xs), np.concatenate(Ms), sp.vstack(Cs, format='csr')


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('--in', dest='indir', required=True, action='append', help='a pos directory; repeat for several')
    ap.add_argument('--out', required=True); ap.add_argument('--chunk-rows', type=int, default=500000)
    a = ap.parse_args()
    print(json.dumps({k: v for k, v in pack_cards(a.indir, a.out, a.chunk_rows).items() if k != 'names'}))
