# Carga inicial de FerreStock

## Dos modalidades

| Modalidad | Comando | Qué carga |
| --- | --- | --- |
| Operativa | `php artisan db:seed` | Unidades, categorías, marcas, tienda y bodegas con sus posiciones, cliente de mostrador, administrador y personal |
| Presentación | `php artisan db:seed --class=DemoSeeder` | Lo anterior más 100 productos, presentaciones, fotografías, 15 proveedores, 29 clientes y existencias |

`db:seed` nunca carga datos ficticios. Ejecutar cualquiera de los dos varias veces no duplica ni sobrescribe: un registro cuyo código ya existe (incluso en la papelera) se deja como está, y un producto con saldos o movimientos no recibe existencias otra vez.

`FerreStockDemoSeeder` es aparte: arma un escenario de ventas y despachos para las pruebas y ya no se ejecuta con `db:seed`.

## Cuentas y contraseñas

Las contraseñas solo se leen de variables de entorno (`SEED_ADMIN_PASSWORD`, `SEED_CAJA01_PASSWORD`, ...; ver `.env.example`). Deben tener 12 caracteres o más y ser distintas entre sí.

| Cuenta (correo = usuario@`SEED_EMAIL_DOMAIN`) | Nombre ficticio | Rol | Bodega |
| --- | --- | --- | --- |
| admin | Administrador General | admin | todas |
| caja01, caja02 | Carlos Mendoza, María Hernández | cashier | sin asignación (el sistema solo asigna bodegas al rol warehouse) |
| bodega01, bodega02 | José Martínez, Luis Rodríguez | warehouse | BOD-001 |
| bodega03, bodega04 | Daniel López, Fernando García | warehouse | BOD-002 |
| pantalla01 | Pantalla de entregas | display | TDA-001 |

- Sin administrador y sin `SEED_ADMIN_PASSWORD`, la carga se detiene. Si ya hay un administrador activo, se conserva.
- Una cuenta de personal sin contraseña se crea **deshabilitada**. Para entregarla a la persona real:

```bash
php artisan ferrestock:habilitar-usuario bodega01@ferrestock.test
```

El comando pide nombre, correo y contraseña reales (no se muestra al escribirla) y habilita la cuenta.

## Local

Con las migraciones ya aplicadas, añade las variables `SEED_*` a tu `.env` y ejecuta:

```bash
php artisan config:clear
php artisan db:seed                      # operativo
php artisan db:seed --class=DemoSeeder   # presentación completa
```

## AWS (Ubuntu Server)

En el `.env` del servidor: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con la dirección pública (de ahí salen las URL de las imágenes) y las variables `SEED_*`.

```bash
cd /var/www/ferrestock            # ajusta a tu ruta
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache          # después de editar .env, o las variables no se leen
php artisan db:seed --force       # instalación real
```

Para la presentación académica, añade `SEED_DEMO_ALLOWED=true` al `.env` y ejecuta:

```bash
php artisan config:cache
php artisan db:seed --class=DemoSeeder --force
```

Al terminar, borra las contraseñas `SEED_*_PASSWORD`, deja `SEED_DEMO_ALLOWED=false` y vuelve a ejecutar `php artisan config:cache`.

Ejecuta los comandos con el usuario del servidor web (por ejemplo `sudo -u www-data php artisan ...`) para que las imágenes en `storage/app/public/catalog` queden con los permisos correctos. No hace falta `storage:link`: se sirven por la ruta `/media`.

### Amazon S3

El código usa Laravel Storage, así que basta configurar el disco. Falta el paquete del controlador, que hoy no está instalado:

```bash
composer require league/flysystem-aws-s3-v3 "^3.25"
```

Luego `PRODUCT_IMAGE_DISK=s3` y las variables `AWS_*`. El bucket debe permitir lectura pública de los objetos `products/`.

## Fotografías

Están en `database/seeders/assets/products/` (WebP, máximo 800 px), así que la carga no necesita Internet. `manifest.json` indica para cada una su origen, autor, licencia y atribución. Las licencias CC BY y CC BY-SA **exigen mencionar al autor** si las imágenes se publican.

## Datos ilustrativos

Precios y costos en lempiras son de referencia, no verificados. Proveedores y clientes son ficticios y usan correos `@example.test`. Los códigos de barras son internos (EAN-13 con prefijo 20), no de fabricante. El costo de cada producto queda registrado en las compras recibidas que crean el inventario inicial.
