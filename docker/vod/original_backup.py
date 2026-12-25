import hashlib
import json
import os
import stat
import tempfile
from pathlib import Path


ORIGINAL_NAMES = ("source.mp4", "source.mkv")
RECEIPT = ".original-backup.json"


def file_identity(info):
    return [info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_ctime_ns]


def backup_file(version, backup_root, filename):
    if backup_root is None or filename not in ORIGINAL_NAMES:
        raise ValueError("Configure o armazenamento de backup independente.")
    candidate = backup_root / version.name / filename
    info = candidate.lstat()
    if (candidate.parent.is_symlink() or not stat.S_ISREG(info.st_mode)
            or not info.st_size or info.st_dev == version.stat().st_dev):
        raise ValueError("A cópia deve ser um arquivo regular em outro sistema de arquivos.")
    return candidate, file_identity(info)


def verify_backup(version, backup_root, filename, checksum):
    candidate, identity = backup_file(version, backup_root, filename)
    with candidate.open("rb") as copy:
        if (file_identity(os.fstat(copy.fileno())) != identity
                or hashlib.file_digest(copy, "sha256").hexdigest() != checksum
                or backup_file(version, backup_root, filename)[1] != identity):
            raise ValueError("A cópia difere do original processado ou foi alterada durante a conferência.")
    receipt = {"filename": filename, "sha256": checksum, "file": identity}
    with tempfile.TemporaryDirectory(prefix=".backup-", dir=version) as temporary:
        staged = Path(temporary) / RECEIPT
        staged.write_text(json.dumps(receipt))
        staged.replace(version / RECEIPT)


def backup_verified(version, backup_root, checksum, filename=None):
    if backup_root is None or not checksum:
        return False
    try:
        receipt = json.loads((version / RECEIPT).read_text())
        if not isinstance(receipt, dict):
            return False
        expected = receipt.get("filename")
        if filename is not None and expected != filename:
            return False
        _, identity = backup_file(version, backup_root, expected)
        return receipt == {"filename": expected, "sha256": checksum, "file": identity}
    except (OSError, ValueError):
        return False
