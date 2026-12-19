import array
import subprocess
import tempfile
from pathlib import Path

from service import package_full_video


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
