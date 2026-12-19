"""Run inside the local VOD image with synthetic media and private storage."""
import hashlib
import tempfile
from pathlib import Path
from uuid import uuid4

import service

with tempfile.TemporaryDirectory() as temporary:
    service.ROOT = Path(temporary)
    service.FULL_PLAYBACK = True
    notifications = []
    service.notify = notifications.append

    reference = str(uuid4())
    service.fixture(reference, "source.mkv")
    original = service.asset(reference) / "source.mkv"
    checksum = hashlib.sha256(original.read_bytes()).hexdigest()

    interrupted = service.asset(str(uuid4()))
    interrupted.mkdir()
    original.rename(interrupted / "source.mkv")
    service.stage(interrupted, "processing", progress=42)
    missing = service.asset(str(uuid4()))
    missing.mkdir()
    service.stage(missing, "processing")
    partial = service.asset(str(uuid4()))
    partial.mkdir()
    (partial / "upload.part").touch()

    service.resume_uploads(list(service.interrupted_uploads()))
    assert service.status(interrupted) == {"state": "processed", "sha256": checksum}
    assert (interrupted / "full/index.m3u8").is_file()
    assert service.status(missing)["state"] == "failed"
    assert service.status(partial)["state"] == "waiting"
    assert sorted(notifications) == sorted([missing.name, interrupted.name])
    assert not list(service.interrupted_uploads())
    print("Retomada do MKV, falha sem original e preservação de envio parcial verificadas.")
