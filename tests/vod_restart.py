"""Run inside the local VOD image with synthetic media and private storage."""
import hashlib
import io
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

    received = service.asset(str(uuid4()))
    handler = object.__new__(service.Handler)
    content = (interrupted / "source.mkv").read_bytes()
    handler.rfile = io.BytesIO(content[:100])
    assert handler.receive_original(received, len(content), "source.mkv") == (422, None)
    assert service.status(received)["state"] == "waiting"
    handler.rfile = io.BytesIO(content)
    code, staged = handler.receive_original(received, len(content), "source.mkv")
    assert code == 202 and staged == received / "received.mkv"
    assert not (received / "state.json").exists()

    service.resume_uploads(list(service.interrupted_uploads()))
    assert service.status(interrupted) == {"state": "processed", "sha256": checksum, "duration_seconds": 8}
    assert service.status(received)["state"] == "waiting"
    handler.rfile = io.BytesIO(content)
    code, staged = handler.receive_original(received, len(content), "source.mkv")
    assert code == 202 and staged == received / "received.mkv"
    assert not (received / "state.json").exists()

    service.resume_uploads(list(service.interrupted_uploads()))
    assert service.status(interrupted) == {"state": "processed", "sha256": checksum, "duration_seconds": 8}
    assert service.status(received) == service.status(interrupted)
    assert (received / "source.mkv").is_file() and not staged.exists()
    assert (interrupted / "full/index.m3u8").is_file()
    assert service.status(missing)["state"] == "failed"
    assert service.status(partial)["state"] == "waiting"
    assert sorted(notifications) == sorted([missing.name, interrupted.name, received.name])
    assert not list(service.interrupted_uploads())
    print("Retomada do MKV, falha sem original e preservação de envio parcial verificadas.")

    lock = service.operation(interrupted)
    with lock:
        assert service.remove_stored_video(interrupted) == 409
    assert (interrupted / "source.mkv").is_file()
    assert service.remove_stored_video(interrupted) == 204
    assert not interrupted.exists() and service.deletion_marker(interrupted).is_file()
    assert (partial / "upload.part").is_file()
    assert service.remove_stored_video(interrupted) == 204
    outside = service.ROOT / "preserve"
    outside.mkdir()
    link = service.asset(str(uuid4()))
    link.symlink_to(outside, target_is_directory=True)
    assert service.remove_stored_video(link) == 404 and outside.is_dir()
    print("Exclusão de uma versão, repetição segura e proteção de arquivos em uso verificadas.")
