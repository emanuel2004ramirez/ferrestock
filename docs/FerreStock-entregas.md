# FerreStock · Inventario y entregas

**Informe técnico · 12 de diciembre de 2026**
PHP 8.5.13, Laravel 13.46, Sanctum 4.5 y PHPUnit 12.5.48. El código está implementado y probado en SQLite. El esquema consolidado requiere una base nueva para reproducirse íntegramente.

## Arquitectura y alcance

Ya existían los catálogos compartidos por Blade y API, SKU permanente, asignación de operadores, existencias por tienda o bodega, movimientos, reservas, compras, cotizaciones, ventas, devoluciones, traslados y entregas parciales. DispatchService agrupaba reservas por punto y generaba referencia y public_id. La referencia se mantiene. El nuevo turno identifica al cliente en la fila y el código acredita la presentación del ticket ante un operador autorizado.

Las escrituras pasan por Operation, que abre una transacción y bloquea operation_mutex antes de autorizar con Actor. ModelBase exige ese contexto, registra responsables y alimenta audit_logs. Esta decisión conserva la serialización existente. El bloqueo global puede limitar el rendimiento a alto volumen. Mantenerlo hasta medir la contención y diseñar un orden de bloqueo por saldo y documento.

## Flujo de ventas, entregas y roles (13 de diciembre de 2026)

### Roles

| Rol | Alcance |
| --- | --- |
| root | Todo lo del administrador. Además, es el único que puede crear cuentas root, otorgar o quitar ese rol y modificar, desactivar o aprovisionar una cuenta root. Debe quedar al menos un root activo. |
| admin | Dueño: ventas, inventario, compras, reportes, usuarios y ubicaciones. No administra cuentas root. |
| cashier | Caja: registra clientes (no los edita), cotizaciones, ventas y cobros. Entrega despachos de tienda. |
| warehouse | Bodega: prepara, valida códigos y entrega solo en sus ubicaciones asignadas. |
| display | Pantalla de entregas: solo ve los turnos de sus ubicaciones asignadas y cierra sesión. Cualquier otra ruta web o API responde 403. |

Los administradores existentes conservan su rol y su contraseña. En una base existente:

```powershell
php artisan migrate
php artisan ferrestock:asignar-root correo-del-administrador@ejemplo.com
```

El primer root solo se asigna desde consola, a un administrador activo. Para una pantalla, crea un usuario con rol display en Usuarios y asígnalo en el personal de la ubicación. La migración del rol es incremental (no se editó la original) para no reconstruir una base con datos.

### Entrega inmediata o posterior

El cajero elige en el POS, por producto y ubicación, cuánto se lleva el cliente ahora y cuánto retira después. No depende del precio ni de la cantidad. Hay un solo cobro.

- `immediate_allocations[línea][ubicación]`: se reserva y se entrega en la misma operación. Solo tiendas. No genera turno ni aparece en la pantalla.
- `allocations[línea][ubicación]`: queda reservado, con un despacho y un turno por ubicación.
- `immediate=1` se mantiene para entregar todo en el momento. No se combina con `immediate_allocations`.

La venta muestra Entrega pendiente, parcial, entregada o cancelada. Disponible = físico - reservado - dañado. El cobro aumenta lo reservado; cada entrega reduce físico y reservado.

### Ticket y validación

Desde el recibo, el detalle de la venta o la cola se emite un ticket imprimible con ubicación, dirección, turno, referencia y un código de 16 caracteres válido por 24 horas. El código se muestra una sola vez. Emitir otro anula el anterior.

En Validar ticket (`/despachos/validar`, administración o bodega asignada) se escribe el código, con o sin guiones, se revisan los productos y se confirman las cantidades. El despacho debe estar listo o parcial. Cada entrega revoca el código; tras una parcial, la misma pantalla permite emitir uno nuevo para el saldo. Los tokens de 64 caracteres emitidos antes siguen siendo válidos hasta vencer.

### Pantalla de entregas

`/pantalla/{ubicación}` muestra turno, estado y nombre de la ubicación y consulta `GET /api/turnos/{ubicación}` cada 5 segundos. No muestra clientes, precios, productos ni número de venta. La página exige sesión display o administración. La API de turnos ya era pública. Solo aparecen los turnos activos del día; un turno entregado desaparece.

## Esquema consolidado

| Tabla | Cambios y motivo |
| --- | --- |
| products | image_path VARCHAR(255) opcional. La URL se calcula según el disco. |
| presentations | barcode VARCHAR(64) opcional con UNIQUE global para búsqueda exacta y protección en papelera. |
| storage_bins, nueva | id, location_id, code VARCHAR(67), aisle, shelf, level y position de hasta 16 caracteres. UNIQUE(location_id, code) permite repetir coordenadas en puntos diferentes. |
| bin_allocations, nueva | id, stock_id, storage_bin_id, quantity DECIMAL(18,4) sin signo. UNIQUE(stock_id, storage_bin_id) evita pares repetidos y permite consultar el desglose por saldo. |
| dispatches | queue_date DATE, queue_number INT sin signo y closed_at DATETIME. UNIQUE(location_id, queue_date, queue_number) sirve para numerar y ordenar cada fila diaria. |
| dispatches | qr_token_hash CHAR(64) único para validar por igualdad, qr_expires_at y qr_revoked_at DATETIME. |

Las columnas añadidas a tablas existentes aceptan NULL. Los despachos históricos mantienen su referencia sin recibir turnos retroactivos. Cada tabla nueva incluye created_by, updated_by, deleted_by, created_at, updated_at y deleted_at. Las FK de negocio restringen el borrado físico. Una Location tiene muchas StorageBin. Un Stock representa un producto en un punto y puede distribuirse entre muchas StorageBin mediante BinAllocation. Cada asignación pertenece a un Stock y una StorageBin. La pertenencia al mismo punto y el límite agregado se validan en el servicio. Una escritura SQL directa podría omitirlos.

## Contratos para próximos módulos

### Productos y presentaciones

- Catalog y SaveCatalogRequest reciben image por multipart. Para reemplazar, envía POST con _method=PATCH a /api/catalogos/productos/{id}. ProductImage valida contenido, extensión y tamaño. PRODUCT_IMAGE_MAX_KB vale 5120 de forma predeterminada. Formatos JPEG, PNG y WebP. El disco product_images sirve la carpeta storage/app/public/catalog bajo /media. Ajusta APP_URL al servidor local. CatalogResource devuelve image_url o null.
- Cada archivo tiene nombre aleatorio. La aplicación borra el archivo nuevo si la transacción revierte y retira el anterior tras confirmar. La papelera mantiene el archivo. Un fallo del almacenamiento tras confirmar queda registrado y puede requerir limpieza. Para usar PRODUCT_IMAGE_DISK=s3 habrá que instalar el adaptador correspondiente, configurar acceso de lectura y copiar los objetos conservando las rutas. S3 queda sin probar.
- Envía barcode como texto en el catálogo de presentaciones. Barcode normaliza a mayúsculas y valida el dígito de control en números de 8, 12 y 13 dígitos. Para internos usa letras, números, guion, punto o guion bajo y empieza por letra o número. Barcode::internal propone un valor FS- aleatorio. Catalog valida la unicidad al guardarlo.
- GET /api/catalogos/presentaciones/barras/{barcode} devuelve la línea calculada para una presentación activa. El POS podrá capturar el valor del teclado hasta Enter y usar product_id, presentation_id, factor y unit_price. Para cambiar cantidades, recalcular mediante LinePricing.

### Medidas y existencias

Decimal y LinePricing siguen operando con BCMath. Enviar enteros o cadenas decimales. Cantidad y factor se almacenan con cuatro decimales. La multiplicación se calcula con ocho y se rechaza si no cabe exactamente en cuatro. Se validan tanto la divisibilidad de la presentación como la de la unidad base. La presentación debe pertenecer al producto. Por ejemplo, si la base es metro, un centímetro usa factor 0.0100. El catálogo debe definir equivalencias correctas. No hay inferencia automática de dimensiones físicas.

Los importes usan dos decimales. Para precios y brutos positivos, se suma 0.005 y se trunca a centavos antes de descontar. Los documentos conservan precio, factor, cantidad y etiqueta originales. Dos cajas de doce reservan 24 unidades aunque cambie el catálogo.

BinService usa cantidades base. El administrador crea posiciones con POST /api/ubicaciones/{location}/posiciones. El operador asignado o administrador puede consultar GET /api/ubicaciones/{location}/productos/{product}/posiciones y ejecutar POST en el mismo prefijo terminado en /mover. Enviar from, to, quantity y una key por operación. Un extremo nulo representa el saldo sin ubicar. Un traslado entre bodegas debe usar TransferService.

- Saldo sin ubicar = physical menos la suma de asignaciones. La disponibilidad sigue siendo physical menos reserved menos damaged. El desglose describe existencias físicas e incluye material reservado o dañado.
- Las entradas quedan sin ubicar. Las salidas consumen posiciones por antigüedad de la asignación y luego saldo sin ubicar. Inventory::apply aplica esa regla para toda disminución física. El bodeguero debe seguir ese orden. Queda pendiente capturar una posición específica al retirar, diferenciar dañados por posición y conciliar diferencias físicas.
- Las fábricas producen atributos para combinar con padres reales mediante los servicios. FerreStockDemoSeeder incorpora una posición y un código para instalaciones demo nuevas. El guardado repetido omite escenarios ya sembrados. No se sembraron datos en desarrollo.

### Turnos y QR

SaleService devuelve punto, fecha y número por despacho. DispatchService asigna el siguiente número bajo bloqueo con la fecha de America/Tegucigalpa. Cada punto empieza en 1 por día. El flujo es pending → preparing → ready → partial o delivered. Las parciales admiten más entregas. Si se libera todo sin entregar, el despacho pasa a cancelled. Si ya hubo entrega y se cancela el resto, conserva delivered. La reasignación puede exigir preparar de nuevo. Las horas y actores se conservan en dispatches, deliveries y audit_logs.

GET /api/turnos/{location} es público y limitado. Devuelve únicamente number, status y location para turnos activos del día. Los pendientes de días anteriores siguen en la consulta interna. PickupChanged usa ShouldDispatchAfterCommit. La pantalla de entregas consulta por intervalos y no depende de ese evento. No se instaló Reverb.

Las demás rutas nuevas requieren Sanctum. El código de entrega tiene 16 caracteres aleatorios (sin I, L, O ni U). DispatchQr guarda SHA-256 y establece 24 horas de vigencia. Usar HTTPS y evitar registrar los cuerpos con tokens.

| Operación | Contrato |
| --- | --- |
| Emitir o renovar | POST /api/despachos/{id}/qr; en web, POST /despachos/{id}/ticket. Administración, caja u operador asignado. Devuelve el token una vez e invalida el anterior. |
| Revocar | DELETE /api/despachos/{id}/qr; en web, DELETE /despachos/{id}/ticket. Administración u operador asignado. |
| Revisar | POST /api/despachos/qr/validar con token. Solo administración u operador asignado. Devuelve líneas y cantidades pendientes sin realizar una entrega. |
| Confirmar | POST /api/despachos/qr/confirmar con token, key y quantities indexadas por ID de línea del despacho, expresadas en unidades base. |

La confirmación bloquea el despacho y delega en DispatchService::deliver. Registra quién entregó y cuándo, actualiza reservas e inventario y revoca el token. Una entrega parcial requiere emitir otro QR para el saldo. El flujo manual existente sigue disponible. La colección Postman incluye 11 solicitudes nuevas y variables sin secretos. No se ejecutó con el cliente Postman.

### Cola de despachos, entregas y ticket público

La cola, la preparación y la entrega manual usan DispatchService y Queries::pending, igual en Blade y en la API. Los permisos se evalúan por ubicación: administración opera todo, caja solo despachos de tienda y bodega solo las ubicaciones que tiene asignadas. Un operador ajeno recibe 403 al filtrar por esa ubicación, y la cola no le muestra sus despachos.

| Operación | Web | API | Notas |
| --- | --- | --- | --- |
| Cola | GET /despachos | GET /api/despachos | Filtros location_id, status y q (referencia, turno o número de venta). 25 por página, búsqueda con espera de 300 ms. |
| Preparar | POST /despachos/{id}/preparar | POST /api/despachos/{id}/preparar | pending → preparing. |
| Marcar listo | POST /despachos/{id}/listo | POST /api/despachos/{id}/listo | preparing → ready. |
| Entregar | POST /despachos/{id}/entregas | POST /api/despachos/{id}/entregas | quantities por ID de línea del despacho, en unidad base, más request_key o el encabezado Idempotency-Key. Admite entregas parciales y finales. |
| POS con entrega inmediata | POST /pos/{id}/confirmar | POST /api/pos/{id}/confirmar | immediate_allocations entrega en el momento una parte y allocations deja el resto por retirar; immediate=1 entrega todo. Lo inmediato solo sale de tienda. También aplica al convertir una cotización. |
| Ticket público | GET /ticket/{public_id} | GET /api/tickets/{public_id} | Sin sesión, limitada a 60 por minuto. Devuelve solo referencia, estado, ubicación y turno. Un identificador desconocido o con formato inválido responde 404. |

Una línea de otro despacho, una cantidad que supere lo pendiente o una clave de reintento reutilizada con otros datos responden 422 sin modificar existencias. Repetir la misma clave con los mismos datos devuelve la entrega original sin duplicarla. El identificador público de 48 caracteres hexadecimales no aparece en los recursos de la API interna ni en la auditoría.

## Traslados entre ubicaciones

| Acción | Web | API | Quién |
| --- | --- | --- | --- |
| Listar y consultar | GET /traslados, GET /traslados/{id} | GET /api/traslados, GET /api/traslados/{id} | Administración; bodega solo traslados de sus ubicaciones. Caja no tiene acceso. |
| Solicitar | POST /traslados | POST /api/traslados | Administración. |
| Preparar y despachar | POST /traslados/{id}/preparar y /despachar | igual con prefijo /api | Administración u operador del origen. |
| Recibir | POST /traslados/{id}/recepciones | POST /api/traslados/{id}/recepciones | Administración u operador del destino. |
| Retorno o pérdida | POST /traslados/{id}/diferencias | POST /api/traslados/{id}/diferencias | Administración. |
| Cancelar | POST /traslados/{id}/cancelar | POST /api/traslados/{id}/cancelar | Administración, solo en estado solicitado o en preparación. |

Todas las escrituras exigen request_key o el encabezado Idempotency-Key. Preparar reserva en el origen; despachar descuenta el físico del origen y deja la mercancía en tránsito; recibir suma al destino solo lo recibido; un retorno la devuelve al origen y una pérdida la da de baja sin mover existencias. Cada línea expone solicitado, despachado, en tránsito, recibido y resuelto. Las respuestas con permiso insuficiente son 403 y las violaciones de regla, 422.

## Reasignaciones, anulaciones y devoluciones

| Acción | Web | API | Quién |
| --- | --- | --- | --- |
| Listar y consultar ventas | GET /ventas, GET /ventas/{id} | GET /api/ventas, GET /api/ventas/{id} | Administración y caja. |
| Reasignar reserva pendiente | POST /ventas/{id}/reasignaciones | igual con prefijo /api | Administración y caja. |
| Cancelar unidades pendientes | POST /ventas/{id}/cancelaciones | igual con prefijo /api | Administración. Requiere motivo. |
| Anular venta sin entregas | POST /ventas/{id}/anular | igual con prefijo /api | Administración. Requiere motivo. |
| Devolver desde una entrega | POST /ventas/{id}/devoluciones | igual con prefijo /api | Administración. Requiere motivo. |

Todas las escrituras exigen request_key o Idempotency-Key. La devolución indica la entrega original, la ubicación que recibe y, por línea, cantidad y estado (fit o damaged); la apta vuelve a existencia disponible y la dañada se registra como dañada. El reembolso, completo o menor, se reparte entre los pagos originales en orden y nunca supera lo aplicado por pago ni el valor devuelto. Una devolución mayor a lo entregado, una línea de otra entrega o una anulación con entregas responden 422 sin modificar existencias. Las cancelaciones, devoluciones y reembolsos se conservan y se muestran en el detalle de la venta.

## Reportes

| Reporte | Web | API | Quién |
| --- | --- | --- | --- |
| Ventas por fechas | GET /reportes/ventas | GET /api/reportes/ventas | Administración y caja. |
| Productos más vendidos | GET /reportes/productos-mas-vendidos | GET /api/reportes/productos-mas-vendidos | Administración y caja. |
| Existencias por ubicación | GET /reportes/existencias | GET /api/reportes/existencias | Administración, caja y bodega (solo ubicaciones asignadas). |

Reglas, también visibles en cada pantalla y en el campo rules de la API: entran las ventas confirmadas cuya fecha de confirmación cae en el rango, con días inclusivos en hora de Tegucigalpa; borradores y anuladas no suman al bruto ni al neto, y las anuladas se informan aparte. Bruto es el total de esas ventas; reembolsos es el dinero devuelto a sus pagos originales, separado en devoluciones y cancelaciones; neto es bruto menos reembolsos. En productos más vendidos las unidades netas descuentan canceladas y devueltas, y el valor acreditado es proporcional al subtotal, por lo que puede diferir de lo reembolsado cuando una devolución se reembolsó por menos. Los filtros (fechas, orden, límite, búsqueda, ubicación, bajo mínimo y página) se validan y aplican en el servidor.

## Asistente inteligente (Gemini)

El asistente reemplaza al simulado. Gemini interpreta la consulta y elige herramientas; Laravel valida el rol, ejecuta Queries y los servicios, y devuelve los resultados para que Gemini los explique. No hay SQL ni acceso directo a datos, y la única escritura es el borrador de cotización, que exige que el usuario pulse Confirmar.

| Qué | Web | API |
| --- | --- | --- |
| Pantalla y sugerencias | GET /asistente | GET /api/asistente |
| Consulta | POST /asistente/mensajes | POST /api/asistente/mensajes |
| Confirmar borrador de cotización | POST /asistente/confirmar | POST /api/asistente/confirmar |
| Nueva conversación | DELETE /asistente | no aplica (sin estado) |

Configuración en .env (ver .env.example): AI_ENABLED, AI_PROVIDER, GEMINI_API_KEY, GEMINI_MODEL, GEMINI_TIMEOUT, AI_RATE_PER_MINUTE y AI_RATE_PER_DAY. Modelo por defecto: gemini-3.8-flash. La clave solo se envía en el encabezado x-goog-api-key desde el servidor. Con AI_ENABLED=false, sin clave o con la cuota agotada, el asistente informa el problema y el resto de los módulos no cambia. Para cambiar de proveedor se implementa App\FerreStock\Ai\AIProvider y se registra en config/assistant.php. Los términos de búsqueda comunes en Honduras están en config/assistant.php (synonyms) y deben validarse con el negocio.

## Evidencia y límites

- PHPUnit sobre SQLite en memoria con entorno testing y configuración equivalente de sesión, cola y caché. 67 pruebas, 66 aprobadas, 829 aserciones, cero fallos. Una omitida por requerir la restricción ck_stocks en InnoDB. Se usó el ejecutable de PHPUnit con --no-configuration por un error de lectura del bootstrap en Windows.
- Antes de la consolidación se aplicaron las seis migraciones en un archivo SQLite temporal. La prueba de procesos concurrentes con transacciones IMMEDIATE comprobó exclusión de la última unidad, una única entrega manual, números distintos para dos ventas y una sola confirmación por QR. SQLite y los bloqueos de InnoDB tienen semánticas diferentes.
- 27 rutas API registradas. Pint pasó tras formatear copias temporales y volver a verificar los archivos del proyecto. Se validó el JSON de la colección.
- MySQL 8.0.44, ferrestock_db, InnoDB, utf8mb4_unicode_ci. Se consultó el esquema y se verificaron 45 migraciones registradas. Las cinco migraciones antiguas separadas de infraestructura tienen guardas shouldRun y sus tablas ya existen. Se revisó la generación de SQL sin ejecutarlo con la gramática de MySQL y versión 8.0.44. Docker denegó acceso desde la terminal y Artisan agotó el tiempo de conexión a 127.0.0.1 en el puerto 3306. El acceso de lectura disponible no permite aplicar DDL.
- 13 de diciembre: 173 pruebas en MySQL 8.0 sobre la base desechable ferrestock_test, todas aprobadas (2780 aserciones), y tests/Support/verify-concurrency.php aprobado. La migración del rol se probó sobre usuarios existentes. ferrestock_db no se modificó.
- Recorrido en Edge sin interfaz: cobro mixto, turno en pantalla, ticket, validación parcial y cambios de estado.
- Sin verificar: impresión en papel, monitor real, lector físico y cliente Postman. No hay generación ni lectura de imagen QR.

### Verificación pendiente en MySQL

En una sesión PowerShell independiente, usar una base **exclusiva y desechable** llamada ferrestock_test, con la misma configuración de conexión y sin DB_URL que la sustituya. Las pruebas de Laravel reconstruyen la base de pruebas. Comprobar el nombre efectivo antes de ejecutarlas.

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='mysql'
$env:DB_DATABASE='ferrestock_test'
php artisan migrate --no-interaction
php vendor/bin/phpunit
php tests/Support/verify-concurrency.php
```

Una base existente conserva el esquema aplicado anteriormente. Para verificar la versión consolidada, utiliza una base nueva.

## Commits sugeridos

Los comandos agrupan los archivos modificados. Revisar cada selección con git diff --cached antes de confirmar. No se crearon commits.

```powershell
git add app/FerreStock/Barcode.php app/FerreStock/ProductImage.php app/FerreStock/Catalog.php app/FerreStock/LinePricing.php app/Models/Product.php app/Models/Presentation.php app/Http/Controllers/CatalogController.php app/Http/Requests/SaveCatalogRequest.php app/Http/Resources/CatalogResource.php config/filesystems.php database/migrations/2026_12_11_000009* database/migrations/2026_12_11_000016*
git commit -m "Incorporar imágenes de productos y códigos de barras por presentación"

git add app/FerreStock/BinService.php app/FerreStock/Inventory.php app/Models/BinAllocation.php app/Models/StorageBin.php app/Models/Stock.php app/Models/Location.php database/factories/BinAllocationFactory.php database/factories/StorageBinFactory.php database/migrations/2026_12_12_160336* database/migrations/2026_12_12_160337* database/seeders/FerreStockDemoSeeder.php tests/Feature/FerreStockTest.php
git commit -m "Distribuir existencias entre posiciones de bodega y verificar medidas"

git add app/Events/PickupChanged.php app/FerreStock/DispatchQr.php app/FerreStock/DispatchService.php app/FerreStock/Queries.php app/FerreStock/SaleService.php app/Models/Dispatch.php database/migrations/2026_12_11_000022* tests/Support/verify-concurrency.php
git commit -m "Numerar turnos por punto y validar entregas mediante QR"

git add app/Http/Controllers/Api/PickupController.php app/Http/Requests/PickupRequest.php bootstrap/app.php routes/api.php tests/Feature/PickupApiTest.php tests/Feature/ProductCatalogTest.php docs/postman/FerreStock-auth.postman_collection.json
git commit -m "Exponer y probar consultas de catálogo, posiciones y entregas"

git add README.md docs/FerreStock-entregas.md
git commit -m "Documentar arquitectura, esquema y verificación de entregas"
```
