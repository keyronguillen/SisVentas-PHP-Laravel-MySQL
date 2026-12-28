#!/bin/sh
# Instala las dependencias de Node si cambiaron y arranca Vite.
set -e
if ! cmp -s package-lock.json node_modules/.package-lock.copy; then
    npm ci
    cp package-lock.json node_modules/.package-lock.copy
fi
exec npm run dev
