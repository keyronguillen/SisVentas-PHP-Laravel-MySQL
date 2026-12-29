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
| Administrador | Todo, incluidos los usuarios, los ajustes, corregir o anular ventas, reembolsar y anular pagos |
| Vendedor | Clientes, ventas y cobros |
| Almacén | Categorías, artículos, proveedores, compras y sus pagos |

Se definen en `app/Enums/Role.php`. Los usuarios se desactivan, no se borran, para conservar
quién hizo cada operación.

## Adaptarlo a tu país

El administrador cambia en la pantalla **Ajustes** el nombre del negocio, la moneda, el impuesto general,
la zona horaria, el papel de los PDF, el aviso de reposición y los datos fiscales. Los valores `SISVENTAS_*` de `.env` solo
se usan hasta que guarda esa pantalla por primera vez.

Lo demás se define en `config/sisventas.php`:

- **Monedas disponibles:** `currencies`.
- **Comprobantes y notas:** `receipt_types` y `note_types`.
- **Documentos de clientes y proveedores:** `document_types`.
- **Formas de pago y unidades:** `payment_methods` y `units`.

### Datos fiscales

Al elegir **Costa Rica** en Ajustes, el sistema usa sus tipos de cédula, tarifas del IVA, SINPE Móvil y
el código CABYS de cada artículo, y valida sus formatos. Otro país se añade en `config/fiscal.php`.

Cada artículo puede tener su propio impuesto; si no, usa el general. Los comprobantes se numeran por
tipo, sucursal y caja (`001-00001-0000000001`). Esa numeración es interna: **todavía no se emiten
facturas electrónicas** ni se envía nada a Hacienda.

### Pagos y crédito

Una venta al contado admite hasta cuatro formas de pago, que deben sumar el total. A crédito hace falta
un cliente y una fecha límite; el anticipo es opcional y el plazo que se propone es `credit_days`.

Los abonos se registran en el detalle de la venta, y **Por cobrar** reúne lo pendiente, lo vencido y lo que
hay que devolver. Cada pago tiene su recibo para imprimir. Si una nota o una anulación deja dinero a favor
del cliente, el administrador registra el reembolso ahí mismo. Un pago anotado por error se anula, no se borra.

En efectivo se puede escribir con cuánto pagó el cliente: el sistema calcula el vuelto y lo imprime en el recibo.
En la caja solo cuenta lo cobrado, no lo recibido.

Las compras funcionan igual: al contado o a crédito, con sus pagos en el detalle de la compra. **Por pagar**
reúne lo que debes, lo vencido y lo que un proveedor te debe devolver por una compra anulada. Si pagas en
efectivo con la caja abierta, puedes marcar que sale de ella y se anota la salida.

### Caja

En **Caja** se abre el turno con un fondo inicial. Los cobros y reembolsos se le suman solos, y se anotan a
mano las entradas y salidas de efectivo que no son ventas. Al cerrar se cuenta cada forma de pago: si algo no
cuadra hay que explicarlo. Una caja cerrada no se reabre ni cambia.

Abrirla no es obligatorio: con la caja cerrada se puede vender, pero ese cobro no entra en ningún arqueo.
Hay una caja abierta por cada sucursal y terminal de Ajustes.

### Documentos y notas

Cada venta emite un documento con su propia copia de los datos del negocio, el cliente y los artículos.
La aplicación no permite cambiarlo ni borrarlo, y avisa si alguien lo altera en la base de datos. Los
errores se corrigen desde el detalle de la venta, solo el administrador:

| Motivo | Documento | Stock |
|---|---|---|
| Devolución de mercancía | Nota de crédito | Vuelve, salvo que se indique lo contrario |
| Rebaja o cobro de más | Nota de crédito | No cambia |
| Cargo o cobro de menos | Nota de débito | No cambia |
| Anular la venta | Nota de crédito por lo que quede | Vuelve |

Las ventas anteriores a la numeración no tienen documento: solo se pueden anular, y sin nota.
`demo:borrar` es la única excepción: elimina los documentos de las ventas de ejemplo.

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
30 últimas diarias; las que hagas a mano no se borran nunca. Incluyen las fotos de los artículos, que se
guardan en la base de datos reducidas a 600 píxeles.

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
- [ ] 7. Facturación: datos fiscales (hecho), documentos y notas (hecho), factura electrónica de Costa Rica
- [ ] 8. Kubernetes (opcional)
