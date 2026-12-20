import json
import os
import shutil
import stat
import time
from functools import lru_cache
from pathlib import Path
from uuid import UUID


FILE_GROUPS = ("original", "playback", "light", "audio", "temporary", "other")


def file_group(parts):
    first, *rest = parts
    if any(part.startswith(".") for part in parts) or parts[-1].endswith((".part", ".tmp")):
        return "temporary"
    if not rest and first in ("source.mp4", "source.mkv"):
        return "original"
    if first == "full" and rest:
        if rest[0] in ("original-audio", "surround-audio"):
            return "audio"
        return "light" if rest[0] == "adaptive" else "playback"
    if first in ("index.m3u8", "small.m3u8", "large.m3u8") or first.startswith(("small-", "large-")):
        return "playback"
    return "other"


def entry_state(path):
    info = path / "state.json"
    if info.is_symlink():
        return "unknown"
    try:
        data = json.loads(info.read_text())
    except FileNotFoundError:
        return "waiting"
    except (OSError, ValueError):
        return "unknown"
    state = data.get("state") if isinstance(data, dict) else None
    return state if state in ("waiting", "processing", "processed", "failed") else "unknown"


def scan_version(path, shared):
    sizes = dict.fromkeys(FILE_GROUPS, 0)
    files = allocated = 0
    source = None
    for folder, _, names in os.walk(path):
        for name in names:
            item = Path(folder) / name
            try:
                info = item.stat(follow_symlinks=False)
            except FileNotFoundError:
                continue
            if not stat.S_ISREG(info.st_mode):
                continue
            group = file_group(item.relative_to(path).parts)
            sizes[group] += info.st_size
            files += 1
            if group == "original" and (source is None or name == "source.mkv"):
                source = item.suffix.removeprefix(".")
            if info.st_nlink > 1:
                key = (info.st_dev, info.st_ino)
                if key in shared:
                    continue
                shared.add(key)
            allocated += info.st_blocks * 512
    return {"id": path.name, "state": entry_state(path), "format": source, "files": files, "bytes": sizes}, allocated


def inventory(root):
    shared = set()
    entries = []
    allocated = 0
    for path in sorted(root.iterdir()):
        try:
            if str(UUID(path.name)) != path.name or path.is_symlink() or not path.is_dir():
                continue
        except ValueError:
            continue
        entry, size = scan_version(path, shared)
        entries.append(entry)
        allocated += size
    volume = shutil.disk_usage(root)
    return {
        "sampled_at": int(time.time()),
        "volume": {"total": volume.total, "used": volume.used, "free": volume.free},
        "allocated": allocated,
        "entries": entries,
    }


@lru_cache(maxsize=1)
def storage_snapshot(root, _bucket):
    return json.dumps(inventory(root)).encode()
