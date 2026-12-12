# Arquitectura del curso

## Separación práctica de responsabilidades

Implementar clean code: nombres claros, métodos pequeños, validación explícita y una sola fuente para reglas de negocio. No confundirlo con imponer una implementación completa de Clean Architecture. Eloquent sigue siendo el ORM del curso; no agregar interfaces, DTO y repositorios sin una necesidad real.

Estructura orientativa para una entidad Producto (adaptar nombres y pluralización):

- app/Models/ModelBase.php y Producto.php.
- app/Http/Controllers/Web/ProductoController.php: vistas y redirecciones.
- app/Http/Controllers/Api/ProductoController.php: respuestas JSON.
- app/Http/Requests/Producto/StoreProductoRequest.php y UpdateProductoRequest.php: reglas y autorización.
- app/Http/Requests/Producto/IndexProductoRequest.php: q, page, per_page y filtros.
- app/Queries/ProductoQuery.php: consultas compartidas con filtros y paginación.
- app/Services/ProductoService.php: crear, actualizar, borrar y restaurar con transacciones cuando corresponda.
- app/Http/Resources/ProductoResource.php: representación explícita de datos si aporta claridad.
- resources/views/productos/index.blade.php, _tabla.blade.php, create.blade.php, edit.blade.php, show.blade.php y _form.blade.php.
- resources/js/listado-dinamico.js: mejora progresiva del listado SSR.
- routes/web.php, routes/api.php y docs/postman/coleccion.json.

Conservar clases ya existentes: extraer lógica gradualmente sin romper URLs, respuestas ni validaciones del curso. El servicio no devuelve vistas ni JSON y no recibe Request; recibe datos validados. El controlador decide el formato HTTP. Usar dependency injection del contenedor, no singletons globales para el actor.

## Contrato de listado

Aceptar q (string hasta 100), page (integer mínimo 1), per_page (10,15,25,50; default 15), y filtros explícitos. Usar orden estable por id. Si hay un campo estado/categoría, filtrar ese dominio; si no, usar fecha_desde/fecha_hasta sobre created_at sin inventar campos persistentes. Agrupar orWhere de búsqueda dentro de where(fn...), para que no escape a otros filtros o al alcance de autorización. Validar longitud y tipos; usar bindings Eloquent. Nunca usar entrada libre como nombre de columna u orden SQL. Cargar relaciones necesarias con with para evitar N+1.

Devolver LengthAwarePaginator desde la clase de consulta. Web renderiza la misma parcial; API conserva data, links y meta o el formato paginado del proyecto. withQueryString o appends solo con parámetros permitidos. Evitar alterar contratos ya consumidos sin explicarlo y actualizar Postman.

## Funcionalidades distintas del CRUD

Toda acción de negocio nueva (aprobar, inscribir, asignar, restaurar) exige una ruta API equivalente, autenticación, validación, autorización si aplica y lógica compartida con SSR. No publicar rutas generadas duplicadas fuera del grupo protegido. Un pivote no constituye por sí solo un módulo completo.

## Configuración y despliegue

Inspeccionar la versión detectada antes de usar APIs de Laravel. Trabajar con el lockfile; no actualizar dependencias por costumbre. Usar MySQL del proyecto; no imponer versión de PHP incompatible. Tailwind debe integrarse según su versión real. Mantener HTTPS, APP_DEBUG=false en producción, cookies seguras y secretos fuera del código. No desplegar sin instrucción del usuario. Sembrar admin/12345678 solo si fue autorizado para entorno local; nunca crear esas credenciales silenciosamente en producción.
