"""Run inside the local VOD image with synthetic media and private storage."""
import hashlib
import io
import shutil
import tempfile
from pathlib import Path
from uuid import uuid4

import service
from storage_inventory import complete_playback, inventory

with tempfile.TemporaryDirectory() as temporary, tempfile.TemporaryDirectory(dir="/dev/shm") as backup_storage:
    service.ROOT = Path(temporary)
    independent_backup = Path(backup_storage)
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
        assert service.remove_stored_original(interrupted) == 409
    assert (interrupted / "source.mkv").is_file()

    assert service.remove_stored_original(partial) == 409
    source = interrupted / "source.mkv"
    assert service.remove_stored_original(interrupted) == 412
    assert source.is_file()
    service.BACKUP_ROOT = service.ROOT / "backup"
    same_disk = service.BACKUP_ROOT / interrupted.name
    same_disk.mkdir(parents=True)
    shutil.copyfile(source, same_disk / source.name)
    try:
        service.verify_stored_backup(interrupted)
        raise AssertionError("O backup no mesmo sistema de arquivos foi aceito.")
    except ValueError:
        pass

    service.BACKUP_ROOT = independent_backup
    backup = independent_backup / interrupted.name / source.name
    backup.parent.mkdir()
    shutil.copyfile(source, backup)
    with backup.open("r+b") as copy:
        copy.write(b"alterado")
    try:
        service.verify_stored_backup(interrupted)
        raise AssertionError("A cópia com checksum divergente foi aceita.")
    except ValueError:
        pass
    shutil.copyfile(source, backup)
    service.verify_stored_backup(interrupted)
    entry = next(row for row in inventory(service.ROOT, independent_backup)["entries"] if row["id"] == interrupted.name)
    assert entry["original_removable"]
    with backup.open("r+b") as copy:
        copy.write(b"alterado")
    assert service.remove_stored_original(interrupted) == 412 and source.is_file()
    shutil.copyfile(source, backup)
    service.verify_stored_backup(interrupted)

    full = interrupted / "full"
    segment = next(full.glob("full-*.m4s"))
    hidden = segment.with_suffix(".part")
    segment.rename(hidden)
    assert service.remove_stored_original(interrupted) == 409
    assert (interrupted / "source.mkv").is_file()
    hidden.rename(segment)
    master = full / "adaptive/index.m3u8"
    master_content = master.read_text()
    master.write_text(master_content.replace("leve.m3u8", "ausente.m3u8"))
    assert service.remove_stored_original(interrupted) == 409 and source.is_file()
    master.write_text(master_content)
    before = {path: path.read_bytes() for path in full.rglob("*") if path.is_file()}
    assert service.remove_stored_original(interrupted) == 204
    assert service.remove_stored_original(interrupted) == 204
    assert not (interrupted / "source.mkv").exists() and not service.deletion_marker(interrupted).exists()
    assert service.status(interrupted) == {"state": "processed", "sha256": checksum, "duration_seconds": 8}
    assert all(path.read_bytes() == data for path, data in before.items())
    service.prepare_existing_full_playback([interrupted.name])

    with tempfile.TemporaryDirectory() as recovery:
        active_root = service.ROOT
        service.ROOT = Path(recovery)
        try:
            with backup.open("rb") as copy:
                service.restore_original(interrupted.name, checksum, copy)
            restored = service.asset(interrupted.name)
            assert service.status(restored) == service.status(interrupted)
            assert complete_playback(restored)
        finally:
            service.ROOT = active_root

    service.stage(partial, "processed", checksum)
    (partial / "source.mp4").write_bytes(b"original")
    (partial / "large.m3u8").write_text("#EXTM3U\n#EXTINF:8.0,\nlarge-0000.ts\n#EXT-X-ENDLIST\n")
    assert service.remove_stored_original(partial) == 412 and (partial / "source.mp4").is_file()
    print("Backup independente, exclusão controlada e restauração do HLS em volume vazio verificadas.")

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
