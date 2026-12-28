#!/usr/bin/env bash
# Arranca la imagen de producción con un MySQL desechable, migra y abre la pantalla de acceso.
# Uso: probar-imagen.sh <imagen>
set -euo pipefail

image=$1
id=sisventas-prueba-$$
db=(MYSQL_DATABASE=prueba MYSQL_USER=prueba MYSQL_PASSWORD=prueba MYSQL_RANDOM_ROOT_PASSWORD=yes)
app=(APP_ENV=production APP_DEBUG=false "APP_KEY=base64:$(openssl rand -base64 32)" LOG_CHANNEL=stderr
    DB_CONNECTION=mysql "DB_HOST=$id-db" DB_DATABASE=prueba DB_USERNAME=prueba DB_PASSWORD=prueba)

cleanup() {
    code=$?
    if [ "$code" -ne 0 ]; then docker logs "$id-app" 2>&1 | tail -50 || true; fi
    docker rm -f "$id-app" "$id-db" >/dev/null 2>&1 || true
    docker network rm "$id" >/dev/null 2>&1 || true
    exit "$code"
}
trap cleanup EXIT

wait_for() {
    for _ in $(seq 60); do
        if "$@" >/dev/null 2>&1; then return 0; fi
        sleep 2
    done
    echo "Sin respuesta: $*" >&2
    return 1
}

docker network create "$id" >/dev/null
docker run -d --name "$id-db" --network "$id" "${db[@]/#/-e}" mysql:9.7 >/dev/null
docker run -d --name "$id-app" --network "$id" "${app[@]/#/-e}" "$image" >/dev/null

wait_for docker exec "$id-db" mysql -h127.0.0.1 -uprueba -pprueba -e 'SELECT 1' prueba
wait_for docker exec "$id-app" curl -fsS http://localhost:8000/up

docker exec "$id-app" php artisan migrate --force --seed --no-ansi >/dev/null
login=$(docker exec "$id-app" curl -fsS http://localhost:8000/login)
grep -q 'name="password"' <<<"$login"

user=$(docker exec "$id-app" id -u)
if [ "$user" -eq 0 ]; then echo "La imagen se ejecuta como root" >&2; exit 1; fi

echo "La imagen arranca, migra y muestra el acceso (usuario $user)."
