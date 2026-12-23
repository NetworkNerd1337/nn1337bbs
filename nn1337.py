#!/usr/bin/env python3
"""NN1337 BBS terminal client - call the board from a real terminal emulator.

The BBS lives on ordinary web hosting, so it is only reachable over HTTPS (443). This client speaks the
same one-turn-per-request protocol as the web page and draws straight into your terminal.

    python3 nn1337.py                      # dial the default board
    python3 nn1337.py https://host/        # dial another instance (e.g. http://localhost:8000/)

Needs Python 3.8+ and nothing else. Use an 80x25 (or larger) UTF-8 terminal with ANSI colour.
Ctrl-C hangs up.
"""
import json
import os
import re
import sys
import time
import uuid
import urllib.error
import urllib.request

DEFAULT = "https://nn1337bbs.ryanthomashuff.com/"
# Only colour and cursor movement ever reach your terminal; anything else the server sends is dropped.
SAFE = re.compile(r"\x1b\[[0-9;]{0,16}[mHfABCDJKsu]")
TOKEN = re.compile(r"\x1b_([^\x1b]*)\x1b\\|\x1b\[[0-9;]*[A-Za-z]|\x1b.|[\x00-\x06\x0b\x0c\x0e-\x1a\x1c-\x1f\x7f-\x9f]")

try:
    import termios
    import tty

    def getch():
        fd = sys.stdin.fileno()
        old = termios.tcgetattr(fd)
        try:
            tty.setraw(fd)
            ch = os.read(fd, 8).decode("utf-8", "ignore")
        finally:
            termios.tcsetattr(fd, termios.TCSADRAIN, old)
        return ch
except ImportError:  # Windows
    import msvcrt

    os.system("")  # switches the console into ANSI mode

    def getch():
        ch = msvcrt.getwch()
        if ch in ("\x00", "\xe0"):
            msvcrt.getwch()
            return ""
        return ch


class Board:
    def __init__(self, base):
        self.api = base.rstrip("/") + "/api.php"
        self.base = base.rstrip("/") + "/"
        self.token = ""

    def _open(self, req):
        req.add_header("X-NN-Client", "cli")
        req.add_header("User-Agent", "nn1337-terminal/1.0")
        if self.token:
            req.add_header("X-NN-Session", self.token)
        try:
            return urllib.request.urlopen(req, timeout=30)
        except urllib.error.HTTPError as e:
            return e

    def turn(self, payload):
        req = urllib.request.Request(self.api, data=json.dumps(payload).encode(), headers={"Content-Type": "application/json"})
        return self._done(self._open(req))

    def upload(self, path):
        boundary = uuid.uuid4().hex
        with open(path, "rb") as f:
            data = f.read()
        name = os.path.basename(path).replace('"', "_")
        body = (f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\n'
                "Content-Type: application/octet-stream\r\n\r\n").encode() + data + f"\r\n--{boundary}--\r\n".encode()
        req = urllib.request.Request(self.api, data=body, headers={"Content-Type": f"multipart/form-data; boundary={boundary}"})
        return self._done(self._open(req))

    def _done(self, resp):
        res = json.loads(resp.read().decode("utf-8", "replace"))
        if res.get("token"):
            self.token = res["token"]
        return res

    def download(self, url, name):
        # The name comes from the server: never a dot-file, never a path, and never over an existing file.
        name = re.sub(r"[^A-Za-z0-9._-]", "_", os.path.basename(name)).lstrip(".") or "download.bin"
        stem, ext = os.path.splitext(name)
        n = 1
        while os.path.exists(name):
            name = "%s-%d%s" % (stem, n, ext)
            n += 1
        if not re.fullmatch(r"api\.php\?dl=[A-Za-z0-9]+", url):
            raise OSError("unexpected download address")
        resp = self._open(urllib.request.Request(self.base + url))
        with open(name, "xb") as f:
            f.write(resp.read())
        return name


def show(text):
    """Write server output, honouring the private pause marker ESC _ D<ms> ESC \\."""
    pos = 0
    out = sys.stdout
    for m in TOKEN.finditer(text):
        out.write(text[pos:m.start()])
        pos = m.end()
        if m.group(1) is not None:
            if m.group(1).startswith("D"):
                out.flush()
                time.sleep(min(5000, int(m.group(1)[1:] or 0)) / 1000)
        elif SAFE.fullmatch(m.group(0)):
            out.write(m.group(0))
    out.write(text[pos:])
    out.flush()


def read_line(maxlen, secret=False):
    buf = ""
    while True:
        ch = getch()
        if ch in ("\r", "\n"):
            sys.stdout.write("\r\n")
            sys.stdout.flush()
            return buf
        if ch == "\x03":
            raise KeyboardInterrupt
        if ch in ("\x7f", "\b"):
            if buf:
                buf = buf[:-1]
                sys.stdout.write("\b \b")
        else:
            for c in ch:
                if c >= " " and len(buf) < maxlen:
                    buf += c
                    sys.stdout.write("*" if secret else c)
        sys.stdout.flush()


def main():
    board = Board(sys.argv[1] if len(sys.argv) > 1 else DEFAULT)
    res = board.turn({"hello": True})
    while True:
        show(res.get("out", ""))
        if res.get("download"):
            try:
                show("\r\n [saved as %s]\r\n" % board.download(res["download"]["url"], res["download"]["name"]))
            except OSError as e:
                show("\r\n [download failed: %s]\r\n" % e)
        if res.get("bye"):
            show("\x1b[0m\r\n")
            return
        prompt = res.get("prompt") or {"mode": "pause"}
        mode = prompt.get("mode")
        if mode in ("key", "pause"):
            ch = getch()
            if ch == "\x03":
                raise KeyboardInterrupt
            res = board.turn({"input": "" if mode == "pause" or ch in ("\r", "\n") else ch[:1]})
        elif mode == "upload":
            path = os.path.expanduser(read_line(200).strip())
            res = board.upload(path) if path and os.path.isfile(path) else board.turn({"input": ""})
        else:
            res = board.turn({"input": read_line(int(prompt.get("max", 70)), mode == "pass")})


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        sys.stdout.write("\x1b[0m\r\n+++ATH0\r\nNO CARRIER\r\n")
    except (urllib.error.URLError, OSError, ValueError) as e:
        sys.stdout.write("\x1b[0m\r\nNO DIALTONE (%s)\r\n" % e)
