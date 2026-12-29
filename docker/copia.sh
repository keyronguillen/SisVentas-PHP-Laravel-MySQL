#!/usr/bin/env bash
# Copias de seguridad de la base de datos. Se usa desde el servicio "copias":
#   docker compose exec copias copia crear
#   docker compose exec copias copia lista
#   docker compose exec copias copia restaurar <archivo>
set -euo pipefail
umask 077

dir=/copias
keep=${COPIAS_DIARIAS:-30}
export MYSQL_PWD=$MYSQL_PASSWORD
connection=(-h db -u "$MYSQL_USER" --default-character-set=utf8mb4)

# Guarda la base en <nombre>.sql.gz. El archivo solo aparece si la copia está completa.
create() {
    local name=$1 partial
    partial=$(mktemp "$dir/.parcial-XXXXXX")

    if ! mysqldump "${connection[@]}" --single-transaction --no-tablespaces --set-gtid-purged=OFF \
        --skip-masking-policies --hex-blob --routines --triggers "$MYSQL_DATABASE" | gzip >"$partial" || ! complete "$partial"; then
        rm -f "$partial"
        echo "No se pudo hacer la copia." >&2
        return 1
    fi

    mv "$partial" "$dir/$name.sql.gz"
    echo "Copia guardada: $name.sql.gz"
}

# mysqldump escribe esta línea al final, solo si terminó bien.
complete() {
    gzip -t "$1" 2>/dev/null && [[ $(gzip -dc "$1" | tail -n 1) == '-- Dump completed'* ]]
}

# Sustituye todo el contenido de la base por el de la copia.
load() {
    mysql "${connection[@]}" -e "DROP DATABASE IF EXISTS \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\`" &&
        gzip -dc "$1" | mysql "${connection[@]}" "$MYSQL_DATABASE"
}

restore() {
    # Solo el nombre: la copia siempre está en la carpeta de copias.
    local file safety answer
    file=$dir/$(basename "$1")

    if [[ ! -f $file ]]; then
        echo "No existe la copia $(basename "$1"). Mira las disponibles con: copia lista" >&2
        return 1
    fi

    if ! complete "$file"; then
        echo "La copia está dañada o incompleta. No se ha cambiado nada." >&2
        return 1
    fi

    if [[ ${2:-} != --si ]]; then
        echo "Se reemplazarán TODOS los datos actuales por los de $(basename "$file")."
        read -rp "Escribe RESTAURAR para continuar: " answer
        if [[ $answer != RESTAURAR ]]; then
            echo "Cancelado. No se ha cambiado nada."
            return 1
        fi
    fi

    safety=antes-de-restaurar-$(date +%F-%H%M%S)
    # Sin esta copia no se sigue: es la única forma de volver atrás.
    create "$safety" || return 1

    if ! load "$file"; then
        echo "La restauración falló. Recupero los datos que había..." >&2
        load "$dir/$safety.sql.gz"
        echo "Se han recuperado los datos anteriores." >&2
        return 1
    fi

    echo "Restaurada $(basename "$file"). Los datos anteriores están en $safety.sql.gz."
    echo "Si la copia es de una versión anterior, ejecuta: docker compose exec app php artisan migrate --force"
}

# Hace la copia de hoy si falta y borra las diarias que sobran. Las demás no se tocan.
daily() {
    local name old
    name=diaria-$(date +%F)
    if [[ -f $dir/$name.sql.gz ]]; then return 0; fi

    create "$name" || return 1
    find "$dir" -maxdepth 1 -name 'diaria-????-??-??.sql.gz' -printf '%f\n' | sort -r | tail -n "+$((keep + 1))" |
        while read -r old; do rm -f "${dir:?}/$old"; done
}

case ${1:-} in
    crear) create "manual-$(date +%F-%H%M%S)" ;;
    lista) find "$dir" -maxdepth 1 -name '*.sql.gz' -printf '%TY-%Tm-%Td %TH:%TM  %7k KB  %f\n' | sort ;;
    restaurar) restore "${2:?Indica el archivo. Mira los disponibles con: copia lista}" "${3:-}" ;;
    vigilar)
        rm -f "$dir"/.parcial-*
        # El equipo puede pasar horas apagado o suspendido: se comprueba a menudo si falta la de hoy.
        while true; do
            daily || true
            sleep 600
        done
        ;;
    reciente) [[ -n $(find "$dir" -maxdepth 1 -name 'diaria-*.sql.gz' -mmin -1560 -print -quit) ]] ;;
    *)
        echo "Uso: copia crear | lista | restaurar <archivo>" >&2
        exit 2
        ;;
esac
