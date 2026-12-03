# Cobros (appmoney)

Sistema simple de cobros de préstamos en cuotas. Laravel 12 + Bootstrap 5, mobile-first.
Especificación completa en [`docs/GUIA_SISTEMA_COBROS_SIMPLE.md`](docs/GUIA_SISTEMA_COBROS_SIMPLE.md).

## Despliegue (hosting con PHP 8.2+, MySQL y Composer)

```bash
git clone https://github.com/castrokof/appmoney.git && cd appmoney
composer install --no-dev --optimize-autoloader
cp .env.example .env   # editar: APP_ENV=production, APP_DEBUG=false, APP_URL, DB_*, ADMIN_*
php artisan key:generate
php artisan migrate --force --seed
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

- El document root del subdominio debe apuntar a `public/`.
- Los assets compilados (`public/build`) van en el repo: el hosting **no necesita Node**.
- Tras cambiar CSS/JS en local: `npm install && npm run build` y commitear `public/build`.
- Primer admin: se crea con `php artisan db:seed` usando `ADMIN_EMAIL` y `ADMIN_PASSWORD` del `.env`.

## Módulos

| Ruta | Quién | Qué hace |
|---|---|---|
| `/` | todos | Cobro de hoy: tarjetas con botón **Cobrar**, totales y caja |
| `/atrasados` | todos | Préstamos con cuotas vencidas |
| `/clientes` | todos | CRUD y búsqueda; orden de ruta |
| `/prestamos` | todos | Crear (con vista previa), detalle, cuotas, deshacer pagos, anular |
| `/pagos/{id}/recibo` | todos | Recibo del pago (sale solo al cobrar): WhatsApp, impresora Bluetooth, RawBT o PDF |
| `/gastos` | todos | Gastos del cobrador por mes |
| `/bases` | admin, empresa | Entregar base de dinero y ver la caja por cobrador |
| `/resumen` | admin, empresa | Cobrado por día/cobrador, total en la calle, atrasado |
| `/usuarios` | admin, empresa | Crear y desactivar usuarios |

Config: `COBROS_BLOQUEAR_SIN_BASE=true|false` en `.env` (rechazar o solo advertir cuando el préstamo supera la caja).

## Recibo de pago

Al registrar un pago se abre el recibo: fecha y hora, cliente y documento, la cuota pagada (ej. «Cuota 1 de 20»), el valor pagado y el cobrador (y «Renovación, sin efectivo» si aplica):

- **Enviar foto / PDF por WhatsApp**: arma la imagen (o un PDF de 58 mm) del recibo y abre Compartir del celular → WhatsApp → contacto. En computador, la descarga para adjuntarla.
- **o enviar como texto**: abre el chat del cliente con el recibo escrito; si no tiene teléfono, deja elegir el contacto.
- **Imprimir por Bluetooth**: Chrome en Android con impresora térmica BLE de 58 mm (ESC/POS). La impresora se recuerda.
- **Imprimir con RawBT**: para impresoras Bluetooth clásicas (la mayoría de las baratas); instalar la app RawBT y emparejar una vez.
- **iPhone**: Safari no tiene Bluetooth web; usar el navegador **Bluefy** (App Store) con impresora **BLE**. Las Bluetooth clásicas no funcionan con iPhone.
- **Imprimir / PDF**: impresión normal del navegador, ajustada a 58 mm.

`.env`: `COBROS_INDICATIVO` (57 por defecto) para los enlaces de WhatsApp.

## Pruebas

```bash
php artisan test
```
