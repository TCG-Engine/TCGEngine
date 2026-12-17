"""serve.py: the local helper the builder page calls. Started on a free port with a FIXTURE standing in for Vision (--fake-ocr), so the
contract and the security properties are tested without Apple Vision.

  python3 -m unittest discover -s DevTools/mock-reader/tests -p 'test_serve.py'
"""
import base64, http.client, io, json, os, socket, sys, threading, unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from PIL import Image  # noqa: E402
import cardsdata  # noqa: E402
import serve  # noqa: E402

FIX = os.path.join(HERE, 'fixtures')
GOOD = 'http://localhost:3400'


def png_b64(cid):
    buf = io.BytesIO()
    Image.open(cardsdata.image_path(cid)).convert('RGB').save(buf, 'PNG')
    return base64.b64encode(buf.getvalue()).decode()


class Server(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.srv = serve.make_server(0, fake_ocr=os.path.join(FIX, 'SOR_095.ocr.json'))
        cls.port = cls.srv.server_address[1]
        threading.Thread(target=cls.srv.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.srv.shutdown()
        cls.srv.server_close()

    def call(self, method, path, body=None, headers=None):
        c = http.client.HTTPConnection('127.0.0.1', self.port, timeout=20)
        c.request(method, path, body=body, headers=headers or {})
        r = c.getresponse()
        data = r.read()
        c.close()
        return r.status, dict((k.lower(), v) for k, v in r.getheaders()), data

    def read(self, payload, origin=GOOD):
        h = {'Content-Type': 'application/json'}
        if origin:
            h['Origin'] = origin
        return self.call('POST', '/read', json.dumps(payload), h)

    def test_health(self):
        s, h, b = self.call('GET', '/health')
        self.assertEqual(s, 200)
        self.assertTrue(json.loads(b)['ok'])

    def test_read_returns_the_reader_result_for_a_unit(self):
        s, h, b = self.read({'kind': 'unit', 'frontPng': png_b64('SOR_095')})
        self.assertEqual(s, 200, b)
        r = json.loads(b)
        self.assertEqual(r['fields']['title'], 'Battlefield Marine')
        self.assertEqual((r['fields']['cost'], r['fields']['power'], r['fields']['hp']), (2, 3, 3))
        self.assertIn('conf', r)
        self.assertIn('notes', r)

    def test_an_allowed_origin_gets_cors_and_a_foreign_one_does_not(self):
        s, h, b = self.read({'kind': 'unit', 'frontPng': png_b64('SOR_095')}, origin=GOOD)
        self.assertEqual(h.get('access-control-allow-origin'), GOOD)
        s, h, b = self.read({'kind': 'unit', 'frontPng': png_b64('SOR_095')}, origin='http://evil.example')
        self.assertNotIn('access-control-allow-origin', h)
        s, h, b = self.read({'kind': 'unit', 'frontPng': png_b64('SOR_095')}, origin=None)
        self.assertNotIn('access-control-allow-origin', h)

    def test_a_foreign_origin_cannot_use_it_at_all(self):
        s, h, b = self.read({'kind': 'unit', 'frontPng': png_b64('SOR_095')}, origin='http://evil.example')
        self.assertEqual(s, 403, 'the request itself is refused, not just the CORS header (a no-cors POST still reaches the handler)')

    def test_preflight(self):
        s, h, b = self.call('OPTIONS', '/read', headers={'Origin': GOOD, 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'content-type'})
        self.assertEqual(s, 204)
        self.assertEqual(h.get('access-control-allow-origin'), GOOD)
        self.assertIn('POST', h.get('access-control-allow-methods', ''))

    def test_oversize_body_is_413_without_reading_it(self):
        sock = socket.create_connection(('127.0.0.1', self.port), timeout=10)     # headers only: the 20 MB+ body is never sent
        sock.sendall(('POST /read HTTP/1.1\r\nHost: x\r\nOrigin: %s\r\nContent-Type: application/json\r\nContent-Length: %d\r\n\r\n' % (GOOD, serve.MAX_BODY + 10)).encode())
        status = sock.recv(4096).split(b'\r\n')[0]
        sock.close()
        self.assertIn(b'413', status)

    def test_malformed_json_and_bad_input_are_400_not_a_crash(self):
        self.assertEqual(self.call('POST', '/read', 'not json', {'Content-Type': 'application/json', 'Origin': GOOD})[0], 400)
        self.assertEqual(self.read({'kind': 'banana', 'frontPng': png_b64('SOR_095')})[0], 400)
        self.assertEqual(self.read({'kind': 'unit'})[0], 400)
        self.assertEqual(self.read({'kind': 'unit', 'frontPng': 'AAAA'})[0], 400)

    def test_unknown_path_is_404(self):
        self.assertEqual(self.call('GET', '/nope')[0], 404)

    def test_it_binds_loopback_only(self):
        self.assertEqual(self.srv.server_address[0], '127.0.0.1')
        try:                                        # the machine's LAN address, if it has one
            s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM); s.connect(('10.255.255.255', 1)); lan = s.getsockname()[0]; s.close()
        except OSError:
            self.skipTest('no LAN address to probe')
        if lan.startswith('127.'):
            self.skipTest('no LAN address to probe')
        with self.assertRaises(OSError):
            socket.create_connection((lan, self.port), timeout=2)


if __name__ == '__main__':
    unittest.main()
