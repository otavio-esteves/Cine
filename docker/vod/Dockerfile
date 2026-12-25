FROM node:24.24.0-bookworm-slim@sha256:115c0283a4266dd3efe6c0cd3841738842d8fd66fb8b4fd2eebbaee2ff7d27b8
RUN apt-get update && apt-get install -y --no-install-recommends python3 ffmpeg && rm -rf /var/lib/apt/lists/*
WORKDIR /srv/vod
COPY service.py storage_inventory.py original_backup.py ./
USER node
CMD ["python3", "-u", "service.py"]
