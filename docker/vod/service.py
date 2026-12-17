"""A private, disposable VOD provider for the Cine local audit."""
import hashlib
import hmac
import json
import os
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from uuid import UUID, uuid4


ROOT = Path("/tmp/cine-vod")
KEY = os.environ["CINE_VOD_KEY"].encode()
EVENT_KEY = os.environ["CINE_VOD_EVENT_KEY"].encode()
WORKER = threading.BoundedSemaphore(1)
LIMIT = 8 * 1024 * 1024
FILES = {
    "index.m3u8": "application/vnd.apple.mpegurl",
    "small.m3u8": "application/vnd.apple.mpegurl",
    "large.m3u8": "application/vnd.apple.mpegurl",
}


def digest(key, value):
    return hmac.new(key, value, hashlib.sha256).hexdigest()


def asset(value):
    try:
        parsed = UUID(value)
        return ROOT / value if str(parsed) == value else None
    except ValueError:
        return None


def stage(root, state, checksum=None):
    temporary = root / "state.tmp"
    temporary.write_text(json.dumps({"state": state, "sha256": checksum}))
    temporary.replace(root / "state.json")


def status(root):
    path = root / "state.json"
    return json.loads(path.read_text()) if path.exists() else {"state": "waiting"}


def convert(root, source):
    with source.open("rb") as original:
        checksum = hashlib.file_digest(original, "sha256").hexdigest()
    for label, size in (("small", "192:108"), ("large", "384:216")):
        subprocess.run([
            "ffmpeg", "-nostdin", "-loglevel", "error", "-max_alloc", "67108864",
            "-protocol_whitelist", "file,pipe", "-f", "mov", "-i", str(source), "-t", "120",
            "-map", "0:v:0", "-map", "0:a:0?", "-vf", f"scale={size}:force_original_aspect_ratio=decrease",
            "-pix_fmt", "yuv420p", "-c:v", "libx264", "-preset", "ultrafast", "-threads", "1",
            "-g", "30", "-keyint_min", "30", "-sc_threshold", "0", "-c:a", "aac", "-b:a", "64k",
            "-f", "hls", "-hls_time", "1", "-hls_playlist_type", "vod",
            "-hls_segment_filename", str(root / f"{label}-%04d.ts"), str(root / f"{label}.m3u8"),
        ], check=True, timeout=75)
    (root / "index.m3u8").write_text(
        "#EXTM3U\n#EXT-X-VERSION:3\n"
        "#EXT-X-STREAM-INF:BANDWIDTH=280000\nsmall.m3u8\n"
        "#EXT-X-STREAM-INF:BANDWIDTH=560000\nlarge.m3u8\n"
    )
    stage(root, "processed", checksum)


def notify(version):
    body = json.dumps({"id": str(uuid4()), "version": version, "environment": "local"}).encode()
    timestamp = str(int(time.time()))
    request = urllib.request.Request("http://web:8080/webhooks/media/local", data=body, headers={
        "Content-Type": "application/json", "X-Cine-Timestamp": timestamp,
        "X-Cine-Signature": digest(EVENT_KEY, timestamp.encode() + b"." + body),
    })
    try:
        with urllib.request.urlopen(request, timeout=3):
            pass
    except OSError:
        pass  # The catalog polls the private status endpoint if delivery fails.


def finish(root, source):
    try:
        convert(root, source)
    except (OSError, subprocess.SubprocessError):
        stage(root, "failed")
    finally:
        notify(root.name)
        WORKER.release()


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_args):
        pass  # Authorization material lives in the local delivery path.

    def packet(self, code, body=b"", content_type="application/json"):
        self.send_response(code)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store, private")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()
        if body:
            self.wfile.write(body)

    def signed(self, parts, scope):
        if len(parts) != (5 if scope == "play" else 4) or parts[0] != scope:
            return None
        _, version, expiration, signature, *_ = parts
        root = asset(version)
        if (root is None or not re.fullmatch(r"[0-9]{1,12}", expiration)
                or int(expiration) <= time.time() or not re.fullmatch(r"[a-f0-9]{64}", signature)):
            return None
        message = f"{scope}|{version}|{expiration}".encode()
        return root if hmac.compare_digest(signature, digest(KEY, message)) else None

    def do_GET(self):
        parts = self.path.removeprefix("/").split("/")
        if len(parts) == 3 and parts[:2] == ["internal", "status"]:
            root = asset(parts[2])
            if root is None or not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + KEY.decode()):
                self.packet(404)
                return
            self.packet(200, json.dumps(status(root)).encode())
            return
        root = self.signed(parts, "play")
        if root is None:
            self.packet(404)
            return
        name = parts[4]
        mime = FILES.get(name)
        if mime is None and re.fullmatch(r"(small|large)-[0-9]{4}\.ts", name):
            mime = "video/mp2t"
        if mime is None or status(root)["state"] != "processed" or not (root / name).is_file():
            self.packet(404)
            return
        auth = urllib.request.Request(f"http://web:8080/__cine/vod/allowed/{root.name}",
                                      headers={"Authorization": "Bearer " + KEY.decode()})
        try:
            with urllib.request.urlopen(auth, timeout=3) as response:
                if response.status != 204:
                    self.packet(404)
                    return
        except OSError:
            self.packet(404)
            return
        self.packet(200, (root / name).read_bytes(), mime)

    def do_PUT(self):
        parts = self.path.removeprefix("/").split("/")
        root = self.signed(parts, "upload")
        if root is None:
            self.packet(404)
            return
        length = self.headers.get("Content-Length", "")
        if not length.isdecimal() or not 1 <= int(length) <= LIMIT or self.headers.get_content_type() != "video/mp4":
            self.packet(422)
            return
        if not WORKER.acquire(blocking=False):
            self.packet(429)
            return
        try:
            root.mkdir(mode=0o700)
        except FileExistsError:
            WORKER.release()
            self.packet(409)
            return
        source = root / "source.mp4"
        try:
            self.connection.settimeout(15)
            with source.open("xb") as stream:
                remaining = int(length)
                while remaining:
                    data = self.rfile.read(min(remaining, 64 * 1024))
                    if not data:
                        raise OSError("incomplete")
                    stream.write(data)
                    remaining -= len(data)
            stage(root, "processing")
        except OSError:
            stage(root, "failed")
            WORKER.release()
            self.packet(422)
            return
        threading.Thread(target=finish, args=(root, source), daemon=True).start()
        self.packet(202)


def fixture(version):
    root = asset(version)
    if root is None:
        raise ValueError("Invalid fixture identifier")
    root.mkdir(mode=0o700, exist_ok=True)
    source = root / "source.mp4"
    subprocess.run([
        "ffmpeg", "-nostdin", "-y", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc2=size=384x216:rate=30",
        "-f", "lavfi", "-i", "sine=frequency=330", "-t", "8", "-c:v", "libx264", "-threads", "1",
        "-pix_fmt", "yuv420p", "-c:a", "aac", str(source),
    ], check=True, timeout=30)
    convert(root, source)


def restore_original(version, expected_hash):
    data = sys.stdin.buffer.read(LIMIT + 1)
    root = asset(version)
    if root is None or not data or len(data) > LIMIT or hashlib.sha256(data).hexdigest() != expected_hash:
        raise ValueError("Invalid restored original")
    root.mkdir(mode=0o700)
    source = root / "source.mp4"
    source.write_bytes(data)
    convert(root, source)


if __name__ == "__main__":
    ROOT.mkdir(mode=0o700, exist_ok=True)
    if len(sys.argv) > 1 and sys.argv[1] == "fixture":
        for version in sys.argv[2:]:
            fixture(version)
    elif len(sys.argv) == 4 and sys.argv[1] == "restore-original":
        restore_original(sys.argv[2], sys.argv[3])
    else:
        ThreadingHTTPServer(("0.0.0.0", 8099), Handler).serve_forever()
