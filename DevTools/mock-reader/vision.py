"""Run ocr.swift (Apple Vision) on a PNG file. macOS only. Returns the parsed JSON ({'width','height','lines':[…]}) or raises RuntimeError."""
import json, os, subprocess

HERE = os.path.dirname(os.path.abspath(__file__))
OCR = os.path.join(HERE, 'ocr.swift')


def available():
    try:
        return subprocess.run(['swift', '--version'], capture_output=True, timeout=20).returncode == 0
    except (OSError, subprocess.TimeoutExpired):
        return False


def run(png_path, crop=None, scale=None, timeout=180):
    cmd = ['swift', OCR, png_path]                      # an argument LIST: nothing the caller supplies reaches a shell
    if crop:
        cmd += ['--crop', ','.join('%.4f' % v for v in crop)]
    if scale:
        cmd += ['--scale', str(scale)]
    try:
        out = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
    except (OSError, subprocess.TimeoutExpired) as e:
        raise RuntimeError('Vision could not run: %s' % e)
    try:
        d = json.loads(out.stdout)
    except ValueError:
        raise RuntimeError('Vision gave no JSON: %s' % (out.stderr or out.stdout)[:200])
    if 'error' in d:
        raise RuntimeError(d['error'])
    return d
