#!/usr/bin/env bash
# Adds Docker's official apt repository and installs Docker Engine with Compose on Ubuntu 24.04.
# Run on a NEW VPS; review the Docker official docs before using on an existing server.
set -euo pipefail
if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
  echo 'Нужны права root: sudo bash scripts/install-docker-prereqs-ubuntu24.sh' >&2
  exit 1
fi
. /etc/os-release
if [[ "$ID" != 'ubuntu' || "$VERSION_ID" != '24.04' ]]; then
  echo 'Этот скрипт рассчитан на Ubuntu 24.04. Для другой ОС: https://docs.docker.com/engine/install/' >&2
  exit 1
fi
if docker compose version >/dev/null 2>&1; then
  echo 'Docker Compose уже установлен.'
  exit 0
fi
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y ca-certificates curl
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
cat > /etc/apt/sources.list.d/docker.sources <<EOF2
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: ${UBUNTU_CODENAME:-$VERSION_CODENAME}
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF2
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
systemctl enable --now docker
docker compose version
echo 'Docker Engine и Compose установлены. Далее: sudo bash scripts/install-vps-docker.sh'
