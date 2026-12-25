"""A private, disposable VOD provider for the Cine local audit."""
import errno
import hashlib
import hmac
import json
import math
import os
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import threading
import time
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from uuid import UUID, uuid4
from weakref import WeakValueDictionary

from original_backup import ORIGINAL_NAMES, backup_verified, verify_backup
from storage_inventory import (
    AUDIO_CODECS, AUDIO_RENDITIONS, MASTER_HEADER, adaptive_variants, audio_info, complete_playback,
    entry_status, master_variants, storage_snapshot,
)

ROOT = Path(os.environ.get("CINE_VOD_STORAGE_PATH", "/tmp/cine-vod"))
BACKUP_ROOT = Path(os.environ["CINE_VOD_BACKUP_PATH"]) if os.environ.get("CINE_VOD_BACKUP_PATH") else None
KEY = os.environ["CINE_VOD_KEY"].encode()
EVENT_KEY = os.environ["CINE_VOD_EVENT_KEY"].encode()
WORKER = threading.BoundedSemaphore(1)
ENCODER = threading.Lock()
OPERATIONS = WeakValueDictionary()
OPERATIONS_GUARD = threading.Lock()
CHUNK_LIMIT = 8 * 1024 * 1024
LIMIT = int(os.environ.get("CINE_VOD_UPLOAD_MAX_BYTES", CHUNK_LIMIT))
FULL_PLAYBACK = os.environ.get("CINE_VOD_FULL_PLAYBACK") == "true"
TRANSFER_BUFFER = 64 * 1024
LIGHT_RENDITIONS = {360: (360, 450), 240: (200, 260), 144: (110, 160)}
UPLOAD_FILES = {"video/mp4": "source.mp4", "video/x-matroska": "source.mkv", "video/matroska": "source.mkv"}
RECEIVED_NAMES = ("received.mkv", "received.mp4")
INPUT_FORMATS = {".mp4": "mov", ".mkv": "matroska"}
MATROSKA_HEADER = b"\x1a\x45\xdf\xa3"
FILES = {
    "index.m3u8": "application/vnd.apple.mpegurl",
    "small.m3u8": "application/vnd.apple.mpegurl",
    "large.m3u8": "application/vnd.apple.mpegurl",
    "original.m3u8": "application/vnd.apple.mpegurl",
    "leve.m3u8": "application/vnd.apple.mpegurl",
    "audio-original-index.m3u8": "application/vnd.apple.mpegurl",
    "audio-original-full.m3u8": "application/vnd.apple.mpegurl",
    "audio-original-light.m3u8": "application/vnd.apple.mpegurl",
    "audio-track.m3u8": "application/vnd.apple.mpegurl",
    "audio-init.mp4": "audio/mp4",
    "audio-surround-index.m3u8": "application/vnd.apple.mpegurl",
    "audio-surround-full.m3u8": "application/vnd.apple.mpegurl",
    "audio-surround-light.m3u8": "application/vnd.apple.mpegurl",
    "surround-track.m3u8": "application/vnd.apple.mpegurl",
    "surround-init.mp4": "audio/mp4",
    "full-init.mp4": "video/mp4",
    "leve-init.mp4": "video/mp4",
}
AUDIO_MASTERS = {f"audio-{kind}-{quality}.m3u8": (kind, path)
                 for kind in AUDIO_RENDITIONS
                 for quality, path in (("index", None), ("full", "original.m3u8"), ("light", "leve.m3u8"))}


def digest(key, value):
    return hmac.new(key, value, hashlib.sha256).hexdigest()


def asset(value):
    try:
        parsed = UUID(value)
        return ROOT / value if str(parsed) == value else None
    except ValueError:
        return None


def stage(root, state, checksum=None, progress=None, duration_seconds=None):
    temporary = root / "state.tmp"
    info = {"state": state, "sha256": checksum}
    if progress is not None:
        info["progress"] = progress
    if duration_seconds is not None:
        info["duration_seconds"] = duration_seconds
    temporary.write_text(json.dumps(info))
    temporary.replace(root / "state.json")


def status(root):
    path = root / "state.json"
    if path.exists():
        return json.loads(path.read_text())
    return {"state": "processing" if received_original(root) else "waiting"}


def receive(source, destination, length):
    while length:
        data = source.read(min(length, TRANSFER_BUFFER))
        if not data:
            raise OSError("incomplete")
        if destination is not None:
            destination.write(data)
        length -= len(data)


def received_original(root):
    return next((root / name for name in RECEIVED_NAMES if (root / name).is_file()), None)


def original_hash(source):
    with source.open("rb") as original:
        return hashlib.file_digest(original, "sha256").hexdigest()


def existing_original(root):
    matroska = root / "source.mkv"
    return matroska if matroska.is_file() else root / "source.mp4"


def operation(root):
    with OPERATIONS_GUARD:
        lock = OPERATIONS.get(root)
        if lock is None:
            lock = threading.Lock()
            OPERATIONS[root] = lock
        return lock


def deletion_marker(root):
    return ROOT / ".deleted" / root.name


def remove_stored_video(root):
    lock = operation(root)
    if not lock.acquire(blocking=False):
        return 409
    try:
        if root.is_symlink() or (root.exists() and not root.is_dir()):
            return 404
        state = entry_status(root)["state"]
        if state == "processing" or (state == "waiting" and received_original(root)):
            return 409
        if root.is_dir():
            marker = deletion_marker(root)
            marker.parent.mkdir(mode=0o700, exist_ok=True)
            # A browser may still hold an upload ticket for this version.
            marker.touch(exist_ok=True)
            shutil.rmtree(root)
        return 204
    except OSError:
        return 503
    finally:
        storage_snapshot.cache_clear()
        lock.release()


def stored_original(root):
    sources = []
    for filename in ORIGINAL_NAMES:
        source = root / filename
        try:
            info = source.lstat()
        except FileNotFoundError:
            continue
        if not stat.S_ISREG(info.st_mode):
            raise ValueError("Original inválido.")
        sources.append(source)
    if len(sources) > 1:
        raise ValueError("A versão tem mais de um original.")
    return next(iter(sources), None)


def verify_stored_backup(root):
    if root is None or root.is_symlink() or not root.is_dir():
        raise ValueError("Versão indisponível.")
    info = entry_status(root)
    if info["state"] != "processed" or not info.get("sha256"):
        raise ValueError("O vídeo precisa estar processado para conferir sua cópia.")
    source = stored_original(root)
    if source is None:
        raise ValueError("Original indisponível.")
    verify_backup(root, BACKUP_ROOT, source.name, info["sha256"])


def remove_stored_original(root):
    lock = operation(root)
    if not lock.acquire(blocking=False):
        return 409
    try:
        if root.is_symlink() or not root.is_dir():
            return 404
        info = entry_status(root)
        if info["state"] != "processed":
            return 409
        source = stored_original(root)
        if not backup_verified(root, BACKUP_ROOT, info.get("sha256"), source.name if source else None):
            return 412
        if not complete_playback(root):
            return 409
        if source:
            source.unlink()
        return 204
    except (ValueError, FileNotFoundError):
        return 409
    except OSError:
        return 503
    finally:
        storage_snapshot.cache_clear()
        lock.release()


def input_options(source):
    return ["-protocol_whitelist", "file,pipe", "-f", INPUT_FORMATS[source.suffix]]


def full_playback(root, source, prepared=None, progress=None):
    destination = root / "full"
    if (destination / "index.m3u8").is_file():
        return
    with tempfile.TemporaryDirectory(prefix=".full-", dir=root) as temporary:
        output = Path(temporary) / "full"
        if prepared is not None:
            shutil.copytree(prepared, output, copy_function=os.link)
        else:
            output.mkdir()
            package_full_video(source, output, progress)
        output.rename(destination)


def run_conversion(command, timeout, progress, duration, begin, end):
    if progress is None or not math.isfinite(duration) or duration <= 0:
        subprocess.run(command, check=True, timeout=timeout)
        return

    progress(begin)
    command = [command[0], "-nostats", "-stats_period", "2", "-progress", "pipe:1", *command[1:]]
    with subprocess.Popen(command, stdout=subprocess.PIPE, text=True) as process:
        def read_progress():
            last = begin
            for line in process.stdout:
                key, _, value = line.strip().partition("=")
                if key != "out_time_us" or not value.lstrip("-").isdigit():
                    continue
                percent = min(end, begin + int(int(value) / (duration * 1_000_000) * (end - begin)))
                if percent > last:
                    try:
                        progress(percent)
                    except OSError:
                        continue
                    last = percent

        reader = threading.Thread(target=read_progress, daemon=True)
        reader.start()
        try:
            code = process.wait(timeout=timeout)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
            raise
        finally:
            reader.join()
        if code:
            raise subprocess.CalledProcessError(code, command)


def package_full_video(source, output, progress=None):
    metadata = json.loads(subprocess.check_output([
        "ffprobe", "-v", "error", *input_options(source),
        "-show_entries", "stream=codec_type,codec_name,profile,pix_fmt,channels,channel_layout:stream_disposition=attached_pic:format=duration",
        "-of", "json", str(source),
    ], timeout=30))
    tracks = metadata.get("streams", [])
    video = next((track for track in tracks if track["codec_type"] == "video" and not track.get("disposition", {}).get("attached_pic")), None)
    if video is None:
        raise ValueError("O original não contém uma faixa de vídeo.")
    audio = next((track for track in tracks if track["codec_type"] == "audio"), None)
    if video.get("codec_name") == "h264" and video.get("pix_fmt") in ("yuv420p", "yuvj420p"):
        video_options = ["-c:v", "copy"]
    else:
        video_options = [
            "-vf", "scale=trunc(iw/2)*2:trunc(ih/2)*2", "-pix_fmt", "yuv420p",
            "-c:v", "libx264", "-preset", "veryfast", "-crf", "18", "-threads:v", "1",
            "-force_key_frames", "expr:gte(t,n_forced*4)",
        ]
    try:
        duration = float(metadata.get("format", {}).get("duration", 0))
    except (TypeError, ValueError):
        duration = 0
    timeout = max(180, duration * 2 + 120) if math.isfinite(duration) and duration > 0 else 86400
    ffmpeg = ["ffmpeg", "-nostdin", "-loglevel", "error", "-max_alloc", "67108864", "-threads", "1"]
    video_input = [*input_options(source), "-i", str(source)]
    inputs = video_input
    audio_map = "0:a:0?"
    sound = output / "audio.m4a"
    video_start = 0
    try:
        if audio is not None and not (audio.get("codec_name") == "aac" and audio.get("profile") == "LC"
                                      and audio.get("channel_layout") in ("mono", "stereo")):
            # Encoding audio in the HLS muxing pass can put packets in later video segments.
            # Pad gaps from packet timestamps, even when the container reports an audio start of zero.
            video_start = 45
            run_conversion([
                *ffmpeg, "-copyts", "-start_at_zero", *video_input, "-map", "0:a:0",
                "-af", "aresample=async=1:first_pts=0",
                "-c:a", "aac", "-ac", "1" if audio.get("channels") == 1 else "2", "-b:a", "192k",
                "-avoid_negative_ts", "disabled", str(sound),
            ], timeout, progress, duration, 0, video_start)
            inputs = [*video_input, "-i", str(sound)]
            audio_map = "1:a:0"
        run_conversion([
            *ffmpeg, *inputs, "-map", "0:V:0", "-map", audio_map,
            *video_options, "-c:a", "copy", "-f", "hls", "-hls_time", "4", "-hls_playlist_type", "vod",
            "-hls_segment_type", "fmp4", "-hls_flags", "independent_segments",
            "-hls_fmp4_init_filename", "full-init.mp4", "-hls_segment_filename", str(output / "full-%06d.m4s"),
            str(output / "index.m3u8"),
        ], timeout, progress, duration, video_start, 99)
    finally:
        sound.unlink(missing_ok=True)
    playlist = (output / "index.m3u8").read_text()
    if "#EXTINF:" not in playlist or "#EXT-X-ENDLIST" not in playlist:
        raise ValueError("A versão completa não gerou uma playlist válida.")


def playback_video(playlist):
    probe = json.loads(subprocess.check_output([
        "ffprobe", "-v", "error", "-protocol_whitelist", "file,crypto,data", "-select_streams", "v:0",
        "-show_entries", "stream=width,height,start_time:format=duration", "-of", "json", str(playlist),
    ], timeout=30))
    return probe["streams"][0], float(probe["format"]["duration"])


def playlist_segments(playlist):
    text = playlist.read_text()
    if "#EXT-X-ENDLIST" not in text:
        raise ValueError("A versão de reprodução ainda não está completa.")
    return [(float(duration), (playlist.parent / filename).stat().st_size)
            for duration, filename in re.findall(r"(?m)^#EXTINF:([0-9.]+),[^\n]*\n([a-z]+-[0-9]{6}\.m4s)$", text)]


def variant_line(segments, video, name):
    peak = math.ceil(max(size * 8 / duration for duration, size in segments))
    average = math.ceil(sum(size * 8 for _, size in segments) / sum(duration for duration, _ in segments))
    return f"#EXT-X-STREAM-INF:BANDWIDTH={peak},AVERAGE-BANDWIDTH={average},RESOLUTION={video['width']}x{video['height']}\n{name}\n"


def audio_start(source, timeout):
    packets = subprocess.check_output([
        "ffprobe", "-v", "error", *input_options(source), "-select_streams", "a:0",
        "-show_entries", "packet=pts_time,duration_time", "-of", "csv=p=0", str(source),
    ], timeout=timeout).decode().splitlines()
    start = end = None
    for packet in packets:
        position, duration, *_ = packet.split(",")
        position, duration = float(position), float(duration)
        if not math.isfinite(position + duration) or (end is not None and abs(position - end) > 0.085):
            return None
        if start is None:
            start = position
        end = position + duration
    return start


def pad_dolby_start(source, path, audio, start, layout, timeout):
    codec = audio["codec_name"]
    rate = int(audio["sample_rate"])
    tags = audio.get("tags", {})
    bitrate = audio.get("bit_rate") or tags.get("BPS-eng") or tags.get("BPS") or "384000"
    ffmpeg = ["ffmpeg", "-nostdin", "-v", "error"]
    frames = round(start * rate / 1536)
    # Prefix compatible silent frames, then copy the original packets verbatim.
    with path.open("wb") as output:
        subprocess.run([
            *ffmpeg, "-f", "lavfi", "-i", f"anullsrc=r={rate}:cl={layout}",
            "-c:a", codec, "-b:a", str(int(bitrate)), "-frames:a", str(frames), "-f", codec, "pipe:1",
        ], stdout=output, check=True, timeout=timeout)
        subprocess.run([
            *ffmpeg, *input_options(source), "-i", str(source), "-map", "0:a:0", "-c:a", "copy", "-f", codec, "pipe:1",
        ], stdout=output, check=True, timeout=timeout)


def source_audio(source):
    probe = json.loads(subprocess.check_output([
        "ffprobe", "-v", "error", *input_options(source), "-select_streams", "a:0",
        "-show_entries", "stream=codec_name,profile,channels,sample_rate,bit_rate:stream_tags=language,BPS,BPS-eng",
        "-of", "json", str(source),
    ], timeout=30))
    return next(iter(probe["streams"]), None)


def publish_audio(full, output, playlist, destination, video, audio, codec):
    segments = playlist_segments(playlist)
    if not segments:
        raise ValueError("A faixa de áudio não gerou segmentos.")
    language = audio.get("tags", {}).get("language", "")
    info = {
        "codec": codec, "channels": audio["channels"],
        "language": language if re.fullmatch(r"[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*", language) else "und",
        "bandwidth": math.ceil(max(size * 8 / length for length, size in segments)),
        "video": variant_line(playlist_segments(full / "index.m3u8"), video, "original.m3u8"),
    }
    (output / "info.json").write_text(json.dumps(info))
    try:
        output.rename(destination)
    except OSError:
        if not destination.is_dir():
            raise


def prepare_original_audio(root, source, audio):
    full = root / "full"
    destination = full / "original-audio"
    if destination.is_dir() or not audio:
        return
    codec = audio["codec_name"]
    channels = audio.get("channels", 0)
    if codec not in AUDIO_CODECS or (codec == "aac" and (audio.get("profile") != "LC" or channels <= 2)):
        return
    video, duration = playback_video(full / "index.m3u8")
    timeout = max(180, duration * 2 + 120)
    start = audio_start(source, timeout)
    padding_layout = {1: "mono", 2: "stereo", 6: "5.1(side)"}.get(channels) if codec in ("eac3", "ac3") else None
    if start is None or start < -0.085 or (start > 0.085 and padding_layout is None):
        return
    with tempfile.TemporaryDirectory(prefix=".original-audio-", dir=full) as temporary:
        output = Path(temporary) / "original-audio"
        output.mkdir()
        playlist = output / "audio-track.m3u8"
        inputs = [*input_options(source), "-i", str(source)]
        if start > 0.085:
            padded = Path(temporary) / f"padded.{codec}"
            pad_dolby_start(source, padded, audio, start, padding_layout, timeout)
            inputs = ["-protocol_whitelist", "file", "-f", codec, "-i", str(padded)]
        subprocess.run([
            "ffmpeg", "-nostdin", "-v", "error", *inputs,
            "-map", "0:a:0", "-c:a", "copy", "-f", "hls", "-hls_time", "4", "-hls_playlist_type", "vod",
            "-hls_segment_type", "fmp4", "-hls_segment_options", "movflags=+delay_moov",
            "-hls_fmp4_init_filename", "audio-init.mp4", "-hls_segment_filename", str(output / "audio-%06d.m4s"),
            str(playlist),
        ], check=True, timeout=timeout)
        publish_audio(full, output, playlist, destination, video, audio, AUDIO_CODECS[codec])


def prepare_surround_audio(root, source, audio):
    full = root / "full"
    destination = full / "surround-audio"
    if destination.is_dir() or not audio or audio.get("channels") not in (6, 8):
        return
    if audio["codec_name"] == "aac" and (full / "original-audio").is_dir():
        return
    video, duration = playback_video(full / "index.m3u8")
    with tempfile.TemporaryDirectory(prefix=".surround-audio-", dir=full) as temporary:
        output = Path(temporary) / "surround-audio"
        output.mkdir()
        playlist = output / "surround-track.m3u8"
        layout = "5.1" if audio["channels"] == 6 else "7.1"
        subprocess.run([
            "ffmpeg", "-nostdin", "-v", "error", "-copyts", "-start_at_zero", *input_options(source), "-i", str(source),
            "-map", "0:a:0", "-af", f"aresample=async=1:first_pts=0,channelmap=channel_layout={layout}",
            "-c:a", "aac", "-aac_coder", "fast", "-ar", "48000",
            "-b:a", "512k" if audio["channels"] == 6 else "640k", "-avoid_negative_ts", "disabled",
            "-f", "hls", "-hls_time", "4", "-hls_playlist_type", "vod", "-hls_segment_type", "fmp4",
            "-hls_fmp4_init_filename", "surround-init.mp4", "-hls_segment_filename", str(output / "surround-%06d.m4s"),
            str(playlist),
        ], check=True, timeout=max(180, duration * 2 + 120))
        publish_audio(full, output, playlist, destination, video, audio, AUDIO_CODECS["aac"])


def add_audio_renditions(root, source, prepare_tracks=(prepare_original_audio, prepare_surround_audio)):
    try:
        audio = source_audio(source)
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        print(f"Não foi possível identificar a faixa de áudio: {error}", file=sys.stderr)
        return
    for prepare in prepare_tracks:
        try:
            prepare(root, source, audio)
        except (OSError, ValueError, subprocess.SubprocessError) as error:
            print(f"Não foi possível preparar a faixa de áudio: {error}", file=sys.stderr)


def audio_master(full, name, adaptive=None):
    available = {}
    for kind in AUDIO_RENDITIONS:
        try:
            if info := audio_info(full, kind):
                available[kind] = info
        except (OSError, ValueError):
            continue
    if not available:
        return None
    header = MASTER_HEADER
    if name == "index.m3u8":
        for kind, info in available.items():
            header += f'#EXT-X-SESSION-DATA:DATA-ID="com.cine.{kind}-audio",VALUE="{info["codec"]},{info["channels"]}"\n'
        info = next(iter(available.values()))
    else:
        kind, selected = AUDIO_MASTERS[name]
        info = available.get(kind)
        if info is None:
            return None
    if adaptive is None:
        adaptive = adaptive_variants(full)
    variants = adaptive or master_variants(info["video"].splitlines(), {"original.m3u8"})
    if name == "index.m3u8":
        return (header + "".join(f"{attributes}\n{path}\n" for attributes, path in variants)).encode()
    if selected is not None and not any(path == selected for _, path in variants):
        return None
    label, audio_path = ("Áudio original", "audio-track.m3u8") if kind == "original" else ("AAC multicanal", "surround-track.m3u8")
    audio = (f'#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID="{kind}",NAME="{label}",LANGUAGE="{info["language"]}",'
             f'DEFAULT=YES,AUTOSELECT=YES,CHANNELS="{info["channels"]}",URI="{audio_path}"\n')
    result = []
    for attributes, path in variants:
        if selected is not None and path != selected:
            continue
        init = full / ("full-init.mp4" if path == "original.m3u8" else "adaptive/leve-init.mp4")
        _, marker, config = init.read_bytes().partition(b"avcC\x01")
        if marker and len(config) >= 3:
            attributes += f',CODECS="avc1.{config[:3].hex()},{info["codec"]}"'
        attributes = re.sub(r"((?:AVERAGE-)?BANDWIDTH)=(\d+)",
                            lambda match: f"{match[1]}={int(match[2]) + info['bandwidth']}", attributes)
        result.extend((attributes + f',AUDIO="{kind}"', path))
    return (header + audio + "\n".join(result) + "\n").encode()


def adaptive_playback(root, prepared=None):
    full = root / "full"
    destination = full / "adaptive"
    if (destination / "index.m3u8").is_file():
        return
    original = full / "index.m3u8"
    video, duration = playback_video(original)
    height = next((target for target in LIGHT_RENDITIONS if target < video["height"]), None)
    if height is None:
        return

    with tempfile.TemporaryDirectory(prefix=".adaptive-", dir=full) as temporary:
        output = Path(temporary) / "adaptive"
        reusable = prepared / "adaptive" if prepared is not None else None
        if reusable is not None and (reusable / "index.m3u8").is_file():
            shutil.copytree(reusable, output, copy_function=os.link)
        else:
            output.mkdir()
            package_light_video(original, output, video, duration, height)
        output.rename(destination)


def package_light_video(original, output, video, duration, height):
    reference = playlist_segments(original)
    if not reference:
        raise ValueError("A versão principal não contém segmentos de vídeo.")
    # Allow for rounding in the playlist when selecting the frame at each boundary.
    boundary = float(video["start_time"]) - 0.002
    keyframes = []
    for length, _ in reference[:-1]:
        boundary += length
        keyframes.append(f"{boundary:.6f}")
    cuts = ",".join(keyframes)
    if len(cuts) < 100_000:
        force = ["-force_key_frames", cuts] if cuts else []
        segment_time = "0.001"
    else:
        # Keep the command within the operating system's argument length limit.
        force = ["-force_key_frames", "source"]
        segment_time = "4"
    threads = os.environ.get("CINE_VOD_RENDITION_THREADS", "1")
    device = os.environ.get("CINE_VOD_VAAPI_DEVICE")
    if device:
        width = max(2, round(video["width"] * height / video["height"] / 2) * 2)
        decoder = ["-vaapi_device", device, "-hwaccel", "vaapi", "-hwaccel_output_format", "vaapi"]
        encoder = ["-vf", f"scale_vaapi=w={width}:h={height}:format=nv12", "-c:v", "h264_vaapi"]
    else:
        decoder = ["-threads", threads]
        encoder = ["-vf", f"scale=-2:{height}:flags=fast_bilinear", "-pix_fmt", "yuv420p",
                   "-c:v", "libx264", "-preset", "ultrafast", "-threads:v", threads, "-sc_threshold", "0"]
    light = output / "leve.m3u8"
    bitrate, maximum = LIGHT_RENDITIONS[height]
    subprocess.run([
        "ffmpeg", "-nostdin", "-loglevel", "error", "-max_alloc", "67108864", *decoder,
        "-protocol_whitelist", "file,crypto,data", "-copyts", "-i", str(original),
        "-map", "0:v:0", "-map", "0:a:0?", *encoder, "-c:a", "copy", "-g", "2400", "-bf", "0",
        *force, "-fps_mode", "passthrough", "-enc_time_base:v", "-1",
        "-b:v", f"{bitrate}k", "-maxrate", f"{maximum}k", "-bufsize", f"{2 * maximum}k",
        "-f", "hls", "-hls_time", segment_time, "-hls_playlist_type", "vod",
        "-hls_segment_type", "fmp4", "-hls_flags", "independent_segments",
        "-hls_fmp4_init_filename", "leve-init.mp4", "-hls_segment_filename", str(output / "leve-%06d.m4s"),
        str(light),
    ], check=True, timeout=max(180, duration * 2 + 120))
    write_adaptive_master(original, output, video, reference)


def rendition_end(playlist, prefix, count):
    directory = playlist.parent
    init = directory / f"{prefix}-init.mp4"
    last = directory / f"{prefix}-{count - 1:06d}.m4s"
    data = json.loads(subprocess.check_output([
        "ffprobe", "-v", "error", "-protocol_whitelist", "file,concat",
        "-show_entries", "stream=index,codec_type:packet=stream_index,pts_time,duration_time",
        "-of", "json", f"concat:{init}|{last}",
    ], timeout=30))
    streams = {stream["index"]: stream["codec_type"] for stream in data["streams"]}
    ends = {}
    for packet in data.get("packets", ()):
        if "pts_time" not in packet:
            continue
        stream = streams[packet["stream_index"]]
        end = float(packet["pts_time"]) + float(packet.get("duration_time", 0))
        if math.isfinite(end):
            ends[stream] = max(end, ends.get(stream, end))
    return ends


def write_adaptive_master(original, output, video, reference):
    light = output / "leve.m3u8"
    alternative = playlist_segments(light)
    light_video, _ = playback_video(light)
    drift = float(video["start_time"]) - float(light_video["start_time"])
    if not reference or len(reference) != len(alternative) or abs(drift) > 0.085:
        raise ValueError("As versões de reprodução não têm a mesma linha do tempo.")
    for (source_length, _), (light_length, _) in zip(reference[:-1], alternative[:-1]):
        drift += source_length - light_length
        if abs(drift) > 0.085:
            raise ValueError("Os segmentos das duas qualidades não estão alinhados.")
    drift += reference[-1][0] - alternative[-1][0]
    if abs(drift) > 0.085:
        # The final EXTINF may differ after muxing even when both tracks end at the same PTS.
        original_end = rendition_end(original, "full", len(reference))
        light_end = rendition_end(light, "leve", len(alternative))
        if ("video" not in original_end or original_end.keys() != light_end.keys()
                or any(abs(end - light_end[track]) > 0.085 for track, end in original_end.items())):
            raise ValueError("As versões de reprodução terminam em posições diferentes.")
    (output / "index.m3u8").write_text(
        MASTER_HEADER + variant_line(alternative, light_video, "leve.m3u8")
        + variant_line(reference, video, "original.m3u8"),
    )


def preview(root, source, progress=None):
    duration = 0
    if progress is not None:
        result = subprocess.check_output([
            "ffprobe", "-v", "error", *input_options(source), "-show_entries", "format=duration",
            "-of", "default=nw=1:nk=1", str(source),
        ], timeout=30)
        try:
            duration = min(float(result.strip()), 120)
        except ValueError:
            pass
    for label, size, begin, end in (("small", "192:108", 0, 50), ("large", "384:216", 50, 99)):
        run_conversion([
            "ffmpeg", "-nostdin", "-loglevel", "error", "-max_alloc", "67108864",
            *input_options(source), "-i", str(source), "-t", "120",
            "-map", "0:V:0", "-map", "0:a:0?", "-vf", f"scale={size}:force_original_aspect_ratio=decrease:force_divisible_by=2",
            "-pix_fmt", "yuv420p", "-c:v", "libx264", "-preset", "ultrafast", "-threads", "1",
            "-g", "30", "-keyint_min", "30", "-sc_threshold", "0", "-c:a", "aac", "-ac", "2", "-b:a", "64k",
            "-f", "hls", "-hls_time", "1", "-hls_playlist_type", "vod",
            "-hls_segment_filename", str(root / f"{label}-%04d.ts"), str(root / f"{label}.m3u8"),
        ], 75, progress, duration, begin, end)
    (root / "index.m3u8").write_text(
        "#EXTM3U\n#EXT-X-VERSION:3\n"
        "#EXT-X-STREAM-INF:BANDWIDTH=280000\nsmall.m3u8\n"
        "#EXT-X-STREAM-INF:BANDWIDTH=560000\nlarge.m3u8\n"
    )


def playback_duration(root):
    playlist = root / "full" / "index.m3u8"
    try:
        text = (playlist if playlist.is_file() else root / "large.m3u8").read_text()
    except (OSError, UnicodeError):
        return None
    if "#EXT-X-ENDLIST" not in text:
        return None
    duration = sum(float(value) for value in re.findall(r"(?m)^#EXTINF:([0-9]+(?:\.[0-9]+)?),", text))
    return max(1, round(duration)) if 0 < duration <= 86400 else None


def convert(root, source, progress=None):
    checksum = original_hash(source)
    if FULL_PLAYBACK:
        full_playback(root, source, progress=progress)
        add_audio_renditions(root, source, (prepare_original_audio,))
    else:
        preview(root, source, progress)
    stage(root, "processed", checksum, duration_seconds=playback_duration(root))


def add_playback_variants(root):
    if FULL_PLAYBACK:
        try:
            adaptive_playback(root)
        except (OSError, ValueError, subprocess.SubprocessError) as error:
            print(f"Não foi possível gerar a qualidade leve: {error}", file=sys.stderr)
        add_audio_renditions(root, existing_original(root), (prepare_surround_audio,))


def prepare_existing_full_playback(versions):
    roots = [asset(version) for version in versions] if versions else sorted(ROOT.iterdir())
    prepared = {}
    for root in roots:
        if root is None or asset(root.name) is None or status(root)["state"] != "processed":
            continue
        source = existing_original(root)
        if not source.is_file() and complete_playback(root):
            adaptive_playback(root)
            continue
        checksum = status(root)["sha256"]
        if not checksum or original_hash(source) != checksum:
            raise ValueError(f"O original de {root.name} difere do arquivo processado.")
        full_playback(root, source, prepared.get(checksum))
        add_audio_renditions(root, source)
        adaptive_playback(root, prepared.get(checksum))
        prepared[checksum] = root / "full"
        print(f"Reprodução completa preparada para {root.name}.", flush=True)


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


def finish(root, source, lock):
    try:
        try:
            with ENCODER:
                if source.name in RECEIVED_NAMES:
                    stage(root, "processing")
                    source = source.rename(root / f"source{source.suffix}")
                convert(root, source, lambda percent: stage(root, "processing", progress=percent))
        except (OSError, ValueError, subprocess.SubprocessError):
            stage(root, "failed")
            return
        finally:
            WORKER.release()
            notify(root.name)
        with ENCODER:
            add_playback_variants(root)
    finally:
        lock.release()


def interrupted_uploads():
    # Only a fully received original can enter processing. Leave partial uploads alone.
    for root in sorted(ROOT.iterdir()):
        if asset(root.name) is None or not root.is_dir() or root.is_symlink():
            continue
        try:
            if status(root)["state"] == "processing":
                yield root
        except (OSError, ValueError, KeyError) as error:
            print(f"Estado indisponível para {root.name}: {error}", file=sys.stderr)


def resume_uploads(roots):
    for root in roots:
        source = received_original(root) or existing_original(root)
        WORKER.acquire()
        lock = operation(root)
        lock.acquire()
        try:
            finish(root, source, lock)
        except Exception as error:
            # finish releases WORKER even when the disk cannot record the failure.
            print(f"Falha na retomada de {root.name}: {error}", file=sys.stderr)


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_args):
        pass  # Authorization material lives in the local delivery path.

    def packet_headers(self, code, length, content_type):
        self.send_response(code)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(length))
        self.send_header("Cache-Control", "no-store, private")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()

    def packet(self, code, body=b"", content_type="application/json"):
        self.packet_headers(code, len(body), content_type)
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
        if parts == ["internal", "storage"]:
            if not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + KEY.decode()):
                self.packet(404)
                return
            try:
                payload = storage_snapshot(ROOT, BACKUP_ROOT, int(time.monotonic() // 10))
            except OSError:
                self.packet(503)
                return
            self.packet(200, payload, "application/json")
            return
        if len(parts) == 3 and parts[:2] == ["internal", "status"]:
            root = asset(parts[2])
            if root is None or not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + KEY.decode()):
                self.packet(404)
                return
            info = status(root)
            if info["state"] == "processed" and "duration_seconds" not in info:
                duration = playback_duration(root)
                if duration is not None:
                    info["duration_seconds"] = duration
            self.packet(200, json.dumps(info).encode())
            return
        root = self.signed(parts, "play")
        if root is None:
            self.packet(404)
            return
        name = parts[4]
        mime = FILES.get(name)
        segment = re.fullmatch(r"(?:full|leve|audio|surround)-[0-9]{6}\.m4s", name) is not None
        if segment:
            mime = "video/iso.segment"
        elif mime is None and re.fullmatch(r"(small|large)-[0-9]{4}\.ts", name):
            mime = "video/mp2t"
        path = root / name
        full = root / "full"
        master = None
        if name == "original.m3u8":
            path = full / "index.m3u8"
        elif name.startswith("leve"):
            path = root / "full" / "adaptive" / name
        elif name.startswith("full-") or (name == "index.m3u8" and (root / "full" / name).is_file()):
            path = root / "full" / name
        elif name.startswith("audio-"):
            path = full / "original-audio" / name
        elif name.startswith("surround-"):
            path = full / "surround-audio" / name
        if name == "index.m3u8" or name in AUDIO_MASTERS:
            try:
                adaptive = adaptive_variants(full)
            except (OSError, ValueError):
                adaptive = []
            if name == "index.m3u8" and adaptive:
                path = full / "adaptive/index.m3u8"
            try:
                master = audio_master(full, name, adaptive)
            except OSError:
                master = None
        if mime is None or status(root)["state"] != "processed" or (master is None and not path.is_file()):
            self.packet(404)
            return
        headers = {"Authorization": "Bearer " + KEY.decode()}
        auth = urllib.request.Request(f"http://web:8080/__cine/vod/allowed/{root.name}", headers=headers)
        try:
            with urllib.request.urlopen(auth, timeout=3) as response:
                if response.status != 204:
                    self.packet(404)
                    return
        except OSError:
            self.packet(404)
            return
        if master is not None:
            self.packet(200, master, mime)
            return
        try:
            payload = path.open("rb")
        except FileNotFoundError:
            self.packet(404)
            return
        with payload:
            self.packet_headers(200, os.fstat(payload.fileno()).st_size, mime)
            try:
                shutil.copyfileobj(payload, self.wfile, length=TRANSFER_BUFFER)
            except (BrokenPipeError, ConnectionResetError):
                pass

    def do_DELETE(self):
        parts = self.path.removeprefix("/").split("/")
        root = None
        if len(parts) >= 3 and parts[:2] == ["internal", "storage"] and parts[3:] in ([], ["original"]):
            root = asset(parts[2])
        if root is None or not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + KEY.decode()):
            self.packet(404)
            return
        remover = remove_stored_original if parts[3:] else remove_stored_video
        self.packet(remover(root))

    def do_PUT(self):
        parts = self.path.removeprefix("/").split("/")
        root = self.signed(parts, "upload")
        if root is None:
            self.packet(404)
            return
        length = self.headers.get("Content-Length", "")
        filename = UPLOAD_FILES.get(self.headers.get_content_type())
        if (not re.fullmatch(r"[0-9]{1,10}", length) or not 1 <= int(length) <= min(LIMIT, CHUNK_LIMIT)
                or filename is None):
            self.packet(422)
            return
        if not WORKER.acquire(blocking=False):
            self.packet(429)
            return
        lock = operation(root)
        if not lock.acquire(blocking=False):
            WORKER.release()
            self.packet(409)
            return
        source = None
        try:
            if deletion_marker(root).exists():
                self.packet(409)
                return
            self.connection.settimeout(15)
            content_range = self.headers.get("Content-Range")
            if content_range is None:
                code, source = self.receive_original(root, int(length), filename)
            else:
                code, source = self.receive_chunk(root, int(length), content_range, filename)
            if source is not None:
                try:
                    threading.Thread(target=finish, args=(root, source, lock), daemon=True).start()
                except RuntimeError:
                    source = None
                    stage(root, "failed")
                    code = 503
        finally:
            if source is None:
                lock.release()
                WORKER.release()
        self.packet(code)

    def receive_original(self, root, length, filename):
        partial = root / "direct-upload.part"
        try:
            root.mkdir(mode=0o700, exist_ok=True)
            if any(path != partial for path in root.iterdir()):
                return 409, None
            with partial.open("wb") as stream:
                receive(self.rfile, stream, length)
            source = partial.rename(root / f"received{Path(filename).suffix}")
        except OSError as error:
            return (507 if error.errno == errno.ENOSPC else 422), None
        return 202, source

    def receive_chunk(self, root, length, content_range, filename):
        bounds = re.fullmatch(r"bytes ([0-9]{1,19})-([0-9]{1,19})/([0-9]{1,19})", content_range)
        upload_id = self.headers.get("Upload-Id", "")
        if bounds is None or asset(upload_id) is None or LIMIT <= CHUNK_LIMIT:
            return 422, None
        start, end, total = map(int, bounds.groups())
        if (not 0 <= start <= end < total <= LIMIT or start % CHUNK_LIMIT != 0
                or end - start + 1 != length or length != min(CHUNK_LIMIT, total - start)):
            return 422, None

        name = f"{upload_id}-{total}" + (".mkv" if filename == "source.mkv" else "")
        source = root / filename
        completed = root / "upload-id"
        partial = root / f"{name}.part"
        try:
            state = status(root)["state"]
            if state != "waiting" or existing_original(root).exists():
                if (state in ("processing", "processed") and end + 1 == total
                        and completed.exists() and completed.read_text() == name):
                    receive(self.rfile, None, length)
                    return 202, None
                return 409, None
            if start == 0 and not partial.exists():
                stale_before = time.time() - 3600
                for part in ROOT.glob("*/*.part"):
                    if part.parent == root or part.stat().st_mtime < stale_before:
                        part.unlink()
                space = total * (2 if FULL_PLAYBACK else 1) + 256 * 1024 * 1024
                if shutil.disk_usage(ROOT).free < space:
                    return 507, None
                root.mkdir(mode=0o700, exist_ok=True)
                partial.touch(exist_ok=False)
            if not partial.exists():
                return 409, None
            offset = partial.stat().st_size
            if offset < start:
                return 409, None
            if offset < end + 1:
                with partial.open("r+b") as stream:
                    stream.seek(start)
                    try:
                        receive(self.rfile, stream, length)
                        stream.flush()
                    except OSError:
                        stream.truncate(start)
                        raise
            else:
                receive(self.rfile, None, length)
            if end + 1 < total:
                return 204, None
            completed.write_text(name)
            return 202, partial.replace(root / f"received{source.suffix}")
        except OSError as error:
            return (507 if error.errno == errno.ENOSPC else 503), None


def fixture(version, filename):
    root = asset(version)
    if root is None:
        raise ValueError("Invalid fixture identifier")
    root.mkdir(mode=0o700, exist_ok=True)
    source = root / filename
    subprocess.run([
        "ffmpeg", "-nostdin", "-y", "-loglevel", "error", "-f", "lavfi", "-i", "testsrc2=size=384x216:rate=30",
        "-f", "lavfi", "-i", "sine=frequency=330", "-t", "8", "-c:v", "libx264", "-threads", "1",
        "-pix_fmt", "yuv420p", "-c:a", "libopus" if source.suffix == ".mkv" else "aac", str(source),
    ], check=True, timeout=30)
    convert(root, source)
    add_playback_variants(root)


def restore_original(version, expected_hash, original):
    root = asset(version)
    if root is None:
        raise ValueError("Invalid restored original")
    root.mkdir(mode=0o700)
    try:
        data = original.read(TRANSFER_BUFFER)
        source = root / ("source.mkv" if data.startswith(MATROSKA_HEADER) else "source.mp4")
        digest = hashlib.sha256()
        length = 0
        with source.open("xb") as destination:
            while data:
                length += len(data)
                if length > LIMIT:
                    raise ValueError("Invalid restored original")
                digest.update(data)
                destination.write(data)
                data = original.read(TRANSFER_BUFFER)
        if length == 0 or digest.hexdigest() != expected_hash:
            raise ValueError("Invalid restored original")
        convert(root, source)
        add_playback_variants(root)
    except (OSError, ValueError, subprocess.SubprocessError):
        shutil.rmtree(root)
        raise


if __name__ == "__main__":
    ROOT.mkdir(mode=0o700, exist_ok=True)
    if len(sys.argv) > 1 and sys.argv[1] in ("fixture", "fixture-mkv"):
        filename = "source.mkv" if sys.argv[1] == "fixture-mkv" else "source.mp4"
        for version in sys.argv[2:]:
            fixture(version, filename)
    elif len(sys.argv) == 4 and sys.argv[1] == "restore-original":
        restore_original(sys.argv[2], sys.argv[3], sys.stdin.buffer)
    elif len(sys.argv) == 3 and sys.argv[1] == "verify-backup":
        try:
            verify_stored_backup(asset(sys.argv[2]))
        except (OSError, ValueError) as error:
            sys.exit(str(error))
        print("Cópia independente conferida.")
    elif len(sys.argv) > 1 and sys.argv[1] == "prepare-full":
        prepare_existing_full_playback(sys.argv[2:])
    elif len(sys.argv) > 2 and sys.argv[1] == "prepare-audio":
        for version in sys.argv[2:]:
            root = asset(version)
            if root is None or status(root)["state"] != "processed":
                raise ValueError(f"Vídeo indisponível: {version}")
            add_audio_renditions(root, existing_original(root))
            print(f"Áudio original: {(root / 'full/original-audio').is_dir()}; "
                  f"AAC multicanal: {(root / 'full/surround-audio').is_dir()}", flush=True)
    else:
        with ThreadingHTTPServer(("0.0.0.0", 8099), Handler) as server:
            interrupted = list(interrupted_uploads())
            if interrupted:
                threading.Thread(target=resume_uploads, args=(interrupted,), daemon=True).start()
            server.serve_forever()
