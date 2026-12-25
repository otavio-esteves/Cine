import json
import math
import os
import re
import shutil
import stat
import time
from functools import lru_cache
from pathlib import Path
from uuid import UUID

from original_backup import ORIGINAL_NAMES, backup_verified

FILE_GROUPS = ("original", "playback", "light", "audio", "temporary", "other")
MASTER_HEADER = "#EXTM3U\n#EXT-X-VERSION:7\n#EXT-X-INDEPENDENT-SEGMENTS\n"
AUDIO_RENDITIONS = {"original": "audio", "surround": "surround"}
AUDIO_CODECS = {"eac3": "ec-3", "ac3": "ac-3", "aac": "mp4a.40.2"}


def file_group(parts):
    first, *rest = parts
    if any(part.startswith(".") for part in parts) or parts[-1].endswith((".part", ".tmp")):
        return "temporary"
    if not rest and first in ORIGINAL_NAMES:
        return "original"
    if first == "full" and rest:
        if rest[0] in ("original-audio", "surround-audio"):
            return "audio"
        return "light" if rest[0] == "adaptive" else "playback"
    if first in ("index.m3u8", "small.m3u8", "large.m3u8") or first.startswith(("small-", "large-")):
        return "playback"
    return "other"


def entry_status(path):
    info = path / "state.json"
    if info.is_symlink():
        return {"state": "unknown"}
    try:
        data = json.loads(info.read_text())
    except FileNotFoundError:
        return {"state": "waiting"}
    except (OSError, ValueError):
        return {"state": "unknown"}
    state = data.get("state") if isinstance(data, dict) else None
    return data if state in ("waiting", "processing", "processed", "failed") else {"state": "unknown"}


def nonempty_file(path):
    return not path.is_symlink() and path.is_file() and path.stat().st_size > 0


def complete_playlist(path, prefix):
    if path.parent.is_symlink() or not nonempty_file(path):
        return False
    lines = path.read_text().splitlines()
    if not lines or lines[0] != "#EXTM3U" or lines[-1] != "#EXT-X-ENDLIST":
        return False
    init_tags = [line for line in lines if line.startswith("#EXT-X-MAP:") or (line.startswith("#") and "URI=" in line)]
    if init_tags != [f'#EXT-X-MAP:URI="{prefix}-init.mp4"']:
        return False
    segment_pattern = re.compile(rf"{prefix}-[0-9]{{6}}\.m4s")
    segments = set()
    duration = None
    for line in lines[1:]:
        if line.startswith("#EXTINF:"):
            if duration is not None:
                return False
            duration = float(line.removeprefix("#EXTINF:").partition(",")[0])
        elif line and not line.startswith("#"):
            if (duration is None or not math.isfinite(duration) or duration <= 0
                    or not segment_pattern.fullmatch(line) or line in segments):
                return False
            if not nonempty_file(path.parent / line):
                return False
            segments.add(line)
            duration = None
    return bool(segments) and duration is None and nonempty_file(path.parent / f"{prefix}-init.mp4")


def master_variants(lines, expected_paths):
    variants = list(zip(lines[::2], lines[1::2]))
    if (len(lines) != 2 * len(expected_paths) or {path for _, path in variants} != expected_paths
            or any(not re.fullmatch(r"#EXT-X-STREAM-INF:BANDWIDTH=[1-9]\d*,AVERAGE-BANDWIDTH=[1-9]\d*,RESOLUTION=[1-9]\d*x[1-9]\d*", attrs)
                   for attrs, _ in variants)):
        raise ValueError("Manifesto de vídeo inválido.")
    return variants


def adaptive_variants(full):
    directory = full / "adaptive"
    if not directory.exists() and not directory.is_symlink():
        return []
    index = directory / "index.m3u8"
    if directory.is_symlink() or not nonempty_file(index):
        raise ValueError("Manifesto da qualidade leve indisponível.")
    header = MASTER_HEADER.splitlines()
    lines = index.read_text().splitlines()
    if lines[:len(header)] != header:
        raise ValueError("Cabeçalho do manifesto da qualidade leve inválido.")
    return master_variants(lines[len(header):], {"leve.m3u8", "original.m3u8"})


def audio_info(full, kind):
    folder = full / f"{kind}-audio"
    if not folder.exists() and not folder.is_symlink():
        return None
    path = folder / "info.json"
    if folder.is_symlink() or not nonempty_file(path):
        raise ValueError("Metadados de áudio indisponíveis.")
    info = json.loads(path.read_text())
    if (not isinstance(info, dict) or info.get("codec") not in AUDIO_CODECS.values()
            or any(type(info.get(key)) is not int or info[key] <= 0 for key in ("channels", "bandwidth"))
            or not isinstance(info.get("language"), str) or not re.fullmatch(r"[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*", info["language"])
            or not isinstance(info.get("video"), str)):
        raise ValueError("Metadados de áudio inválidos.")
    master_variants(info["video"].splitlines(), {"original.m3u8"})
    return info


def complete_playback(root):
    full = root / "full"
    try:
        if not complete_playlist(full / "index.m3u8", "full"):
            return False
        if adaptive_variants(full) and not complete_playlist(full / "adaptive/leve.m3u8", "leve"):
            return False
        for kind, prefix in AUDIO_RENDITIONS.items():
            if audio_info(full, kind) and not complete_playlist(full / f"{kind}-audio/{prefix}-track.m3u8", prefix):
                return False
    except (OSError, ValueError):
        return False
    return True


def scan_version(path, shared, backup_root):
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
    entry = entry_status(path)
    can_remove = (source is not None and entry["state"] == "processed" and (path / "full/index.m3u8").is_file()
                  and backup_verified(path, backup_root, entry.get("sha256"), f"source.{source}"))
    return {
        "id": path.name, "state": entry["state"], "format": source, "files": files, "bytes": sizes,
        "original_removable": can_remove,
    }, allocated


def inventory(root, backup_root):
    shared = set()
    entries = []
    allocated = 0
    for path in sorted(root.iterdir()):
        try:
            if str(UUID(path.name)) != path.name or path.is_symlink() or not path.is_dir():
                continue
        except ValueError:
            continue
        entry, size = scan_version(path, shared, backup_root)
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
def storage_snapshot(root, backup_root, _bucket):
    return json.dumps(inventory(root, backup_root)).encode()
