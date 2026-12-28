# SisVentas

[![CI](https://github.com/keyronguillen/SisVentas-PHP-Laravel-MySQL/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/keyronguillen/SisVentas-PHP-Laravel-MySQL/actions/workflows/ci.yml)
[![Seguridad](https://github.com/keyronguillen/SisVentas-PHP-Laravel-MySQL/actions/workflows/seguridad.yml/badge.svg?branch=main)](https://github.com/keyronguillen/SisVentas-PHP-Laravel-MySQL/actions/workflows/seguridad.yml)

Sistema web de compras, ventas y almacén. Toma los módulos del curso
[Diseño Sistema web PHP con Laravel y MySQL](https://youtube.com/playlist?list=PLZPrWDz1MolrxS1uw-u7PrnK66DCFmhDR)
(Laravel 5.2, 2016) y los rehace con tecnología actual.

**Stack:** Laravel 13 · PHP 8.5 (FrankenPHP) · Livewire 4 · Flux UI · Tailwind 4 · MySQL 9.7 LTS · Docker

## Empezar

Solo necesitas Docker Desktop encendido.

```powershell
Copy-Item .env.example .env
docker compose up -d --build --wait
docker compose exec app php artisan migrate --seed
```

Abre <http://localhost:8000>. El último comando crea el administrador `admin@sisventas.test`
y muestra su contraseña, salvo que ya la hayas definido en `ADMIN_PASSWORD` dentro de `.env`.
El registro público está desactivado.

## Datos de ejemplo

Para ver el sistema con contenido: una tienda ficticia con 90 días de compras y ventas.

| Acción | Comando |
|---|---|
| Cargar | `docker compose exec app php artisan demo:cargar` |
| Borrar | `docker compose exec app php artisan demo:borrar` |

Solo se cargan si aún no hay compras ni ventas, para no mezclarse con tus cifras. Al borrarlos se
quitan también las operaciones que hayas hecho solo con artículos de ejemplo; todo lo demás se conserva.

## Roles

| Rol | Permisos |
|---|---|
| Administrador | Todo, incluidos los usuarios y la anulación de ventas |
| Vendedor | Clientes y ventas |
| Almacén | Categorías, artículos, proveedores y compras |

Se definen en `app/Enums/Role.php`. Los usuarios se desactivan, no se borran, para conservar
quién hizo cada operación.

## Adaptarlo a tu país

- **Moneda:** `SISVENTAS_CURRENCY` en `.env`, con el código ISO 4217 (`USD`, `PEN`, `CRC`, `MXN`...).
- **Nombre del negocio:** `SISVENTAS_BUSINESS_NAME`, para los comprobantes.
- **Papel de los PDF:** `SISVENTAS_PAPER`, `letter` (carta) o `a4`.
- **Aviso de reposición:** `SISVENTAS_LOW_STOCK`, unidades a partir de las que avisa el panel.
- **Impuesto:** `SISVENTAS_TAX_RATE`, en porcentaje. Se suma al precio de venta; en cada compra se puede cambiar.
- **Zona horaria:** `SISVENTAS_TIMEZONE`, por ejemplo `America/Lima`.
- **Comprobantes:** `receipt_types` en `config/sisventas.php`.
- **Documentos de clientes y proveedores:** `document_types` en `config/sisventas.php`.

## Uso diario

| Acción | Comando |
|---|---|
| Encender | `docker compose up -d` |
| Apagar (conserva los datos) | `docker compose stop` |
| Ver registros | `docker compose logs -f app` |
| Aplicar migraciones | `docker compose exec app php artisan migrate` |
| Pruebas | `docker compose exec app php artisan test` |
| Formato del código | `docker compose exec app vendor/bin/pint` |
| Análisis estático | `docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G` |

Una vez encendido, vuelve a arrancar solo cada vez que se abre Docker Desktop. Para que eso ocurra
al iniciar Windows, activa **Settings → General → Start Docker Desktop when you sign in**.

`docker compose down -v` borra también la base de datos.

## Copias de seguridad

Cada día que el equipo esté encendido se guarda una copia en la carpeta `copias`. Se conservan las
30 últimas diarias; las que hagas a mano no se borran nunca.

| Acción | Comando |
|---|---|
| Hacer una copia ahora | `docker compose exec copias copia crear` |
| Ver las copias | `docker compose exec copias copia lista` |
| Restaurar una | `docker compose exec copias copia restaurar <archivo>` |

Restaurar reemplaza todos los datos. Antes pide confirmación y guarda una copia de lo que había.

- **Protégete de un fallo del disco:** en `.env`, apunta `COPIAS_DIR` a una carpeta sincronizada
  (OneDrive, Google Drive) o a otro disco, y ejecuta `docker compose up -d`.
- **Guarda también tu `.env`** en un lugar privado. Sin su `APP_KEY` no funcionaría la verificación
  en dos pasos de los usuarios que la tengan activada.
- Las copias contienen datos de tus clientes y no están cifradas. Git las ignora: no las subas.

**MySQL Workbench:** host `127.0.0.1`, puerto `3306`, usuario y contraseña de `.env`
(`DB_USERNAME`, `DB_PASSWORD`). Si el puerto está ocupado, define `DB_PORT_LOCAL` en `.env`.

## Imagen de producción

```powershell
docker build --target production -t sisventas .
```

Incluye el código y los assets compilados, y se ejecuta sin root. La configuración se pasa
por variables de entorno.

## Pipelines

GitHub Actions los ejecuta en cada push a `main` y en cada pull request. Ninguno publica ni despliega.

| Pipeline | Qué comprueba |
|---|---|
| CI | Formato, análisis estático, pruebas en MySQL, y que la imagen de producción arranca sin vulnerabilidades graves con arreglo |
| Seguridad | Dependencias vulnerables, secretos en el historial y los propios pipelines. También cada lunes |

Dependabot propone cada semana las actualizaciones como pull requests. Las herramientas que
los pipelines ejecutan con `docker run` (Gitleaks, Actionlint, Zizmor y Trivy) se actualizan a mano.
También `vite-plus`, que debe subir a la vez que el alias `vite` de `package.json` (en sus dos apariciones).

## Fases

- [x] 0. Base: Laravel, Livewire, MySQL y Docker
- [x] 1. Acceso: usuarios, roles e interfaz en español
- [x] 2. Catálogo: categorías, artículos, clientes y proveedores
- [x] 3. Compras
- [x] 4. Ventas
- [x] 5. Panel, código de barras, PDF, moneda e impuestos
- [x] 6. GitHub Actions, DevSecOps y copias de seguridad
- [ ] 7. Kubernetes (opcional)
