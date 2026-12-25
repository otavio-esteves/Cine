import array
import json
import subprocess
import tempfile
from pathlib import Path

from service import (
    adaptive_playback, add_audio_renditions, audio_master, package_full_video,
    playback_video, playlist_segments, write_adaptive_master,
)
from storage_inventory import complete_playback


with tempfile.TemporaryDirectory() as temporary:
    root = Path(temporary)
    source = root / "delayed-audio.mkv"
    output = root / "full"
    output.mkdir()
    subprocess.run([
        "ffmpeg", "-nostdin", "-v", "error",
        "-f", "lavfi", "-i", "color=size=320x180:rate=24:duration=12",
        "-itsoffset", "8.5", "-f", "lavfi", "-i", "sine=frequency=440:sample_rate=48000:duration=3.5",
        "-map", "0:v:0", "-map", "1:a:0", "-c:v", "libx264", "-threads:v", "1",
        "-g", "96", "-c:a", "eac3", str(source),
    ], timeout=30, check=True)
    package_full_video(source, output)

    samples = array.array("h", subprocess.check_output([
        "ffmpeg", "-nostdin", "-v", "error", "-i", str(output / "index.m3u8"),
        "-map", "0:a:0", "-ac", "1", "-ar", "8000", "-f", "s16le", "pipe:1",
    ], timeout=30))
    start = next((index / 8000 for index, sample in enumerate(samples) if abs(sample) > 400), None)
    assert start is not None and abs(start - 8.5) < 0.1, f"Início do áudio incorreto: {start}"
    assert len(samples) >= 11.9 * 8000, "A duração do áudio empacotado está incompleta."
    print(f"Áudio HLS inicia em {start:.3f} s, preservando o intervalo do MKV.")
    add_audio_renditions(root, source)
    original_samples = array.array("h", subprocess.check_output([
        "ffmpeg", "-nostdin", "-v", "error", "-i", str(output / "original-audio/audio-track.m3u8"),
        "-map", "0:a:0", "-ac", "1", "-ar", "8000", "-f", "s16le", "pipe:1",
    ], timeout=30))
    original_start = next((index / 8000 for index, sample in enumerate(original_samples) if abs(sample) > 400), None)
    assert original_start is not None and abs(original_start - 8.5) < 0.1, f"Início do Dolby incorreto: {original_start}"

    source = root / "surround.mkv"
    subprocess.run([
        "ffmpeg", "-nostdin", "-v", "error", "-f", "lavfi", "-i", "color=size=320x180:rate=24:duration=8",
        "-f", "lavfi", "-i", "anullsrc=r=48000:cl=5.1", "-t", "8",
        "-c:v", "libx264", "-threads:v", "1", "-g", "96", "-c:a", "eac3", "-b:a", "384k", str(source),
    ], timeout=30, check=True)
    surround_root = root / "surround"
    full = surround_root / "full"
    full.mkdir(parents=True)
    package_full_video(source, full)
    add_audio_renditions(surround_root, source)
    audio = full / "original-audio/audio-track.m3u8"
    assert audio.is_file()
    base = ["ffmpeg", "-nostdin", "-v", "error"]
    copy = ["-map", "0:a:0", "-c:a", "copy", "-f", "hash", "pipe:1"]
    assert subprocess.check_output(base + ["-i", str(source)] + copy, timeout=30) == subprocess.check_output(
        base + ["-i", str(audio)] + copy, timeout=30)
    assert b'VALUE="ec-3,6"' in audio_master(full, "index.m3u8")
    master = audio_master(full, "audio-original-index.m3u8")
    assert b'CHANNELS="6"' in master and b",ec-3" in master and b"original.m3u8" in master
    master = audio_master(full, "audio-surround-index.m3u8")
    assert b'CHANNELS="6"' in master and b",mp4a.40.2" in master and b"surround-track.m3u8" in master
    compatible = json.loads(subprocess.check_output([
        "ffprobe", "-v", "error", "-select_streams", "a:0", "-show_entries", "stream=channels,channel_layout",
        "-of", "json", str(full / "surround-audio/surround-init.mp4"),
    ], timeout=30))
    assert compatible["streams"] == [{"channels": 6, "channel_layout": "5.1"}]
    assert complete_playback(surround_root)
    metadata = full / "original-audio/info.json"
    info = metadata.read_text()
    metadata.write_text('{"codec": "ec-3"')
    assert not complete_playback(surround_root)
    assert b"original.m3u8" in audio_master(full, "index.m3u8")
    assert audio_master(full, "audio-original-index.m3u8") is None
    metadata.write_text(info)
    assert complete_playback(surround_root)
    print("Dolby Digital Plus 5.1 empacotado sem alteração dos pacotes de áudio.")

    irregular_root = root / "irregular"
    full = irregular_root / "full"
    full.mkdir(parents=True)
    source = irregular_root / "source.mp4"
    subprocess.run([
        "ffmpeg", "-nostdin", "-v", "error",
        "-f", "lavfi", "-i", "testsrc2=size=384x216:rate=24:duration=31",
        "-f", "lavfi", "-i", "sine=frequency=440:sample_rate=48000:duration=31",
        "-c:v", "libx264", "-preset", "ultrafast", "-threads:v", "1", "-g", "2400", "-sc_threshold", "0",
        "-force_key_frames", "0,5.958333,8,12,20,23.958333,25,29.958333",
        "-c:a", "aac", str(source),
    ], timeout=120, check=True)
    package_full_video(source, full)
    reference = playlist_segments(full / "index.m3u8")
    assert len(reference) >= 4 and min(length for length, _ in reference[:-1]) < 3.5
    adaptive_playback(irregular_root)
    light = playlist_segments(full / "adaptive/leve.m3u8")
    assert len(light) == len(reference)
    video, _ = playback_video(full / "index.m3u8")
    last_length, last_size = reference[-1]
    reference[-1] = (last_length + 0.125, last_size)
    write_adaptive_master(full / "index.m3u8", full / "adaptive", video, reference)
    print("A qualidade leve preserva os segmentos irregulares e os tempos finais de áudio e vídeo.")
