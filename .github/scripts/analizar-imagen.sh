#!/usr/bin/env bash
# Falla si la imagen tiene vulnerabilidades altas o críticas que ya tienen arreglo.
# Uso: analizar-imagen.sh <imagen>
set -euo pipefail

# Trivy 0.77.0
trivy=aquasec/trivy@sha256:6c905f47039ccead7e05e9c452b9a880e02d5a410d7eb6b70fa71fd9f7f54a36

# La imagen se le pasa como archivo, para no darle acceso a Docker.
docker save "$1" | docker run --rm -i --entrypoint sh "$trivy" -c \
    'cat > /tmp/image.tar && trivy image --input /tmp/image.tar --scanners vuln --severity HIGH,CRITICAL --ignore-unfixed --exit-code 1 --no-progress'
