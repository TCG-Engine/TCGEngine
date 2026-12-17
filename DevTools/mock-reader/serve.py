#!/usr/bin/env python3
"""The mock-card reader helper: a tiny local HTTP server the builder page calls. macOS (needs Apple Vision via `swift`).

  python3 DevTools/mock-reader/serve.py [--port 5810]

  GET  /health   → {"ok": true, "vision": bool}
  POST /read     ← {"kind": "unit|unit_pilot|event|upgrade|token_unit|base|leader_front|leader_back",
                    "frontPng": base64, "backPng": base64 (leaders, optional)}   — the FRAMED canvases the page rendered
                 → {"fields", "conf", "layout", "suggestedKind", "notes"}   (reader.read_card)

Security: binds 127.0.0.1 only; a request that carries an Origin other than the builder page's (http://localhost:3400, http://127.0.0.1:3400)
is refused 403 (CORS alone would not stop a cross-site form post); bodies over 20 MB are refused 413; Vision is run with an argument list,
never a shell.
"""
import argparse, base64, binascii, io, json, os, sys, tempfile
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import reader  # noqa: E402
import vision  # noqa: E402

DEFAULT_PORT = 5810
MAX_BODY = 20 * 1024 * 1024
KINDS = {'unit', 'unit_pilot', 'event', 'upgrade', 'token_unit', 'base', 'leader_front', 'leader_back'}
ALLOWED_ORIGINS = {'http://localhost:3400', 'http://127.0.0.1:3400'}


def _decode(b64):
    try:
        img = Image.open(io.BytesIO(base64.b64decode(b64, validate=True)))
        img.load()
        return img.convert('RGB')
    except (binascii.Error, ValueError, OSError):
        raise ValueError('not a valid base64 image')


def _ocr(img, fake_ocr, crop=None):
    if fake_ocr:
        with open(fake_ocr) as f:
            return json.load(f)
    with tempfile.TemporaryDirectory() as td:
        p = os.path.join(td, 'card.png')
        img.save(p, 'PNG')
        return vision.run(p, crop=crop, scale=4 if crop else None)


def read_card(payload, known, fake_ocr=None):
    kind = payload.get('kind')
    if kind not in KINDS:
        raise ValueError('unknown kind %r' % (kind,))
    if not payload.get('frontPng'):
        raise ValueError('frontPng is required')
    front = _decode(payload['frontPng'])
    back = _decode(payload['backPng']) if payload.get('backPng') else None
    ocr = _ocr(front, fake_ocr)
    zone_ocr = None
    if kind == 'leader_front' and not fake_ocr:    # the pre-SKY N/M pair needs a 4x re-read of its small zone
        z = reader.ZONES['leader_front_old']['zones']['powerHp']
        zone_ocr = {'powerHp': _ocr(front, None, crop=(z['x'], z['y'], z['w'], z['h']))}
    back_ocr = _ocr(back, fake_ocr) if back is not None else None
    return reader.read_card(ocr, kind, known, back_ocr=back_ocr, image=front, back_image=back, zone_ocr=zone_ocr)


def make_server(port, fake_ocr=None, allowed_origins=None):
    known = reader.load_known()
    origins = set(allowed_origins) if allowed_origins is not None else set(ALLOWED_ORIGINS)

    class Handler(BaseHTTPRequestHandler):
        server_version = 'MockReader/1'

        def log_message(self, *a):
            pass

        def _origin_ok(self):
            o = self.headers.get('Origin')
            return o is None or o in origins

        def _send(self, status, obj=None, body=None):
            data = body if body is not None else json.dumps(obj).encode()
            self.send_response(status)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Content-Length', str(len(data)))
            o = self.headers.get('Origin')
            if o is not None and o in origins:
                self.send_header('Access-Control-Allow-Origin', o)
                self.send_header('Vary', 'Origin')
            self.end_headers()
            self.wfile.write(data)

        def do_OPTIONS(self):
            if not self._origin_ok() or self.headers.get('Origin') is None:
                return self._send(403, {'error': 'origin not allowed'})
            self.send_response(204)
            self.send_header('Access-Control-Allow-Origin', self.headers['Origin'])
            self.send_header('Access-Control-Allow-Methods', 'POST, GET, OPTIONS')
            self.send_header('Access-Control-Allow-Headers', 'content-type')
            self.send_header('Access-Control-Max-Age', '600')
            self.send_header('Content-Length', '0')
            self.end_headers()

        def do_GET(self):
            if self.path == '/health':
                return self._send(200, {'ok': True, 'vision': bool(fake_ocr) or vision.available()})
            self._send(404, {'error': 'not found'})

        def do_POST(self):
            if self.path != '/read':
                return self._send(404, {'error': 'not found'})
            try:
                n = int(self.headers.get('Content-Length', '0'))
            except ValueError:
                return self._send(400, {'error': 'bad Content-Length'})
            if n > MAX_BODY:                        # never read it: refuse straight away and drop the connection
                self.close_connection = True
                return self._send(413, {'error': 'body too large'})
            if not self._origin_ok():
                left = n                            # a refused request still has its body on the wire: drain it (without keeping it) before replying
                while left > 0:
                    chunk = self.rfile.read(min(65536, left))
                    if not chunk:
                        break
                    left -= len(chunk)
                return self._send(403, {'error': 'origin not allowed'})
            try:
                payload = json.loads(self.rfile.read(n) or b'{}')
                if not isinstance(payload, dict):
                    raise ValueError('body must be an object')
                result = read_card(payload, known, fake_ocr)
            except ValueError as e:
                return self._send(400, {'error': str(e)})
            except RuntimeError as e:             # Vision failed: say so, the form still works by hand
                return self._send(502, {'error': 'the reader could not run: %s' % e})
            self._send(200, result)

    return ThreadingHTTPServer(('127.0.0.1', port), Handler)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=DEFAULT_PORT)
    ap.add_argument('--fake-ocr', help='TESTS ONLY: answer every read with this OCR fixture instead of running Vision')
    a = ap.parse_args()
    srv = make_server(a.port, fake_ocr=a.fake_ocr)
    print('mock reader on http://127.0.0.1:%d  (Vision: %s)  — Ctrl-C to stop' % (srv.server_address[1], 'fixture' if a.fake_ocr else ('yes' if vision.available() else 'NOT FOUND')))
    try:
        srv.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == '__main__':
    main()
