#!/usr/bin/env bash
# Envía el análisis + coverage.xml a SonarQube.
# Requiere SONAR_TOKEN (y opcionalmente SONAR_HOST_URL) en .env.
# Usa sonar-scanner local si existe; si no, la imagen Docker oficial.
set -euo pipefail

cd "$(dirname "$0")"

env_value() {
    awk -F= -v key="$1" '$1 == key { sub(/^[^=]*=/, ""); gsub(/^"|"$/, ""); print; exit }' .env 2>/dev/null || true
}

SONAR_TOKEN="${SONAR_TOKEN:-$(env_value SONAR_TOKEN)}"
SONAR_HOST_URL="${SONAR_HOST_URL:-$(env_value SONAR_HOST_URL)}"
SONAR_HOST_URL="${SONAR_HOST_URL:-http://localhost:9000}"

if [[ -z "$SONAR_TOKEN" ]]; then
    echo "SONAR_TOKEN no definido en .env" >&2
    exit 1
fi

if [[ ! -f coverage.xml ]]; then
    echo "Aviso: coverage.xml no existe. Ejecuta 'composer test' antes para enviar cobertura." >&2
fi

if command -v sonar-scanner >/dev/null 2>&1; then
    sonar-scanner -Dsonar.host.url="$SONAR_HOST_URL" -Dsonar.token="$SONAR_TOKEN"
else
    DOCKER_HOST_URL="${SONAR_HOST_URL/localhost/host.docker.internal}"
    DOCKER_HOST_URL="${DOCKER_HOST_URL/127.0.0.1/host.docker.internal}"
    docker run --rm \
        -e SONAR_HOST_URL="$DOCKER_HOST_URL" \
        -e SONAR_TOKEN="$SONAR_TOKEN" \
        -v "$(pwd):/usr/src" \
        sonarsource/sonar-scanner-cli
fi
