# SisVentas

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
| Apagar (conserva los datos) | `docker compose down` |
| Ver registros | `docker compose logs -f app` |
| Aplicar migraciones | `docker compose exec app php artisan migrate` |
| Pruebas | `docker compose exec app php artisan test` |
| Formato del código | `docker compose exec app vendor/bin/pint` |
| Análisis estático | `docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G` |

`docker compose down -v` borra también la base de datos.

**MySQL Workbench:** host `127.0.0.1`, puerto `3306`, usuario y contraseña de `.env`
(`DB_USERNAME`, `DB_PASSWORD`). Si el puerto está ocupado, define `DB_PORT_LOCAL` en `.env`.

## Imagen de producción

```powershell
docker build --target production -t sisventas .
```

Incluye el código y los assets compilados, y se ejecuta sin root. La configuración se pasa
por variables de entorno.

## Fases

- [x] 0. Base: Laravel, Livewire, MySQL y Docker
- [x] 1. Acceso: usuarios, roles e interfaz en español
- [x] 2. Catálogo: categorías, artículos, clientes y proveedores
- [x] 3. Compras
- [x] 4. Ventas
- [x] 5. Panel, código de barras, PDF, moneda e impuestos
- [ ] 6. Nube, GitHub Actions y DevSecOps
- [ ] 7. Kubernetes (opcional)
