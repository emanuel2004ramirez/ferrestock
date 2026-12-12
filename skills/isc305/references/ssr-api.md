# SSR, listados y API

## Listado SSR accesible

Implementar formulario GET con q, al menos un filtro de negocio o fecha y per_page. Renderizar el listado completo con Blade en la primera visita y una parcial _tabla con filas y enlaces de paginación para solicitudes AJAX. Los enlaces/formularios deben seguir funcionando sin JS. Todas las tablas de registros siguen el mismo patrón, incluida papelera y las de relaciones.

Usar assets/listado-dinamico.js como base; adaptar atributos al proyecto. La parcial debe contener tabla, estado vacío, total y links; situarla dentro de [data-list-region]. El formulario [data-list-form] tiene data-region con el ID de esa región, un input type=search name=q, un control de filtro y un submit. Agregar [data-list-status] con aria-live=polite FUERA de la región reemplazada; botón limpiar que restablece filtros y página. Evitar que los campos pierdan foco al actualizar la tabla.

Debounce 300 ms, AbortController y contador de petición para descartar respuestas antiguas; cancelar también al cambiar criterios antes del próximo envío. Cambiar filtros/búsqueda vuelve a página 1. Conservar parámetros en links y estado de URL; atender popstate. No incrustar JSON sin escape ni usar HTML construido desde entradas del usuario. Blade escapa con {{ }}. Solo insertar la parcial HTML generada y autenticada por el servidor. Manejar errores y expiración de sesión sin dejar un indicador de carga permanente.

El controlador index obtiene paginator de la clase de consulta y devuelve view('entidades._tabla', ...) cuando $request->ajax(), o la vista completa en las demás solicitudes. La respuesta es text/html y no JSON. Protegerla con auth y validarla igual que la visita normal. Buscar por campos definidos, agrupar OR y conservar filtros de autorización. No llamar a una API pública desde el navegador ni almacenar un Bearer para alimentar esta tabla.

## Contrato API protegido

Todo CRUD: GET colección paginada/filtrable, GET detalle, POST crear, PUT o PATCH según contrato explícito, DELETE suave; papelera/restaurar y demás acciones creadas también se exponen con protección. POST restore es aceptable si se documenta. Evitar colisiones entre /papelera y /{id}: registrar rutas estáticas primero y whereNumber para ID entero.

```php
Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    // Rutas concretas API por entidad, sin duplicados públicos.
});
```

Laravel añade /api al archivo api.php: no repetirlo. Conservar contratos y límites del proyecto. Si se utiliza apiResource, añadir explícitamente las rutas de papelera/restauración necesarias. No crear resource web en api.php. Adaptar instalación/registro a la versión real.

Respuestas: 200 consulta/edición/restauración; 201 creación; 204 sin cuerpo al eliminar; 401 sin autenticar; 403 sin permiso; 404 inexistente/no activo; 422 validación; 429 limitación. JSON solo con campos previstos, sin password/tokens internos. La colección usa Accept: application/json y Content-Type JSON en escrituras.

## Autenticación compartida sin mezclar modos

Reutilizar HasApiTokens en User. Login API valida username/password, Hash::check, devuelve error genérico y crea un PAT Sanctum con expiración finita (dos horas como la guía). Nunca devolver password. Mantener POST /login público y limitado (6/min en la práctica), GET /me y POST /logout protegidos. Logout Bearer revoca currentAccessToken; no invalida automáticamente todos los tokens. No renovar tokens indefinidamente sin decisión.

Para Blade usar login de sesión con Auth::attempt (campo según esquema), session()->regenerate al entrar; logout web con invalidate y regenerateToken. Formularios con @csrf y métodos spoof cuando corresponda. No quitar CSRF del sitio para resolver un 419 de API.

Sanctum puede autenticar cookies y tokens: probar Bearer en Postman sin cookies heredadas. Para SPA propia futura preferir cookies/CSRF; no cambiar SSR a SPA. Identificar al actor con Auth::id() tras middleware. Autenticación no es autorización: reutilizar políticas; si todo usuario autenticado tiene acceso, declararlo y verificarlo en pruebas sin inventar roles. Si se añaden policies, aplicar tanto en web como API y configurar authorize de Form Requests; no dejar el false generado por defecto.

## Postman obligatorio

Crear/actualizar JSON válido con schema v2.1, variables base_url y token vacío; token en Authorization como Bearer por variable. Incluir login/me/logout, listados con q, filtros, page y per_page, show, create, update, delete y acciones adicionales. Carpetas por entidad, descripciones, cuerpos representativos y ejemplos de errores. No guardar un token real ni una contraseña de producción. Datos demo únicamente si el usuario los autorizó. Añadir instrucciones para obtener el token y pegarlo o un test script explícito para capturarlo tras login exitoso. Las pruebas Postman no reemplazan las pruebas de aplicación.

## Fuentes

https://laravel.com/docs/13.x/sanctum
https://laravel.com/docs/13.x/pagination
https://laravel.com/docs/13.x/validation
