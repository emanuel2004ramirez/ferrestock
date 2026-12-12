---
name: isc305
description: Crear o ampliar funcionalidades y CRUD de Laravel según ISC-305 Programación Web de UNAH Campus Choluteca. Usar al instalar o activar isc305, preparar el código base del proyecto o pedir entidades, migraciones, modelos, relaciones, pantallas Blade SSR, API, búsqueda, filtros, paginación, auditoría o borrado suave en un proyecto Laravel del curso. Generar interfaz SSR y API autenticada, herencia ModelBase, cardinalidades y documentación Postman; preguntar por seeders y factories.
---

# ISC305

Aplicar esta arquitectura al proyecto Laravel existente. Explicar en español los conceptos nuevos y mantener código legible para estudiantes. No depender de conectores, archivos de conversaciones previas ni herramientas exclusivas de un proveedor. Usar archivos locales y herramientas disponibles del agente. Las instrucciones explícitas del usuario prevalecen; explicar cualquier excepción a esta arquitectura.

## 0 Instalación y primer inicio

Al recibir el paquete con la petición de instalarlo, leer primero `INICIAR.md` de la raíz del paquete si está disponible. Instalar la carpeta completa en la ubicación admitida por la herramienta; respetar su mecanismo oficial y permisos. Comprobar archivos y cargar este SKILL.md en la misma conversación. No tratar el adjunto como autorización implícita sin petición de instalación. No prometer un hook universal: la activación inmediata se realiza siguiendo la instrucción del chat y leyendo la skill después de copiarla.

Tras instalar o en la primera activación de un proyecto sin base preparada, inspeccionar el proyecto en modo lectura y preguntar: «¿Deseas implementar el código base del proyecto con ModelBase, auditoría, SoftDeletes, API y seguridad con Sanctum, además del login web?». Esperar respuesta antes de modificar Laravel. Si ya lo autorizó expresamente, ejecutar sin repetir la pregunta. Una petición de instalar solamente no autoriza el código base. Si no existe proyecto accesible, preguntar su ubicación; no crear Laravel automáticamente ni afirmar que se instaló en la computadora desde un chat remoto sin acceso a ella.

Leer [preparación inicial](references/preparacion-inicial.md). Si responde no, registrar la decisión en el contexto y continuar cuando solicite funcionalidades; no insistir en cada mensaje. En proyectos ya preparados, comprobar la base y reutilizarla sin reinstalar ni volver a preguntar por lo correcto. No crear tablas de negocio durante este inicio.

## 1 Inspeccionar y concretar

1. Leer instrucciones del repositorio, composer.json/composer.lock, versión PHP/Laravel, rutas, migraciones, modelos y autenticación. Localizar la raíz real (puede estar en backend). No crear otro Laravel ni cambiar versiones sin necesidad.
2. Reutilizar ModelBase, User, AuthController, componentes Blade, Tailwind y convenciones existentes; no sobrescribirlos ciegamente. Mantener Persona(id, dni, nombre, fecha_nacimiento) cuando se continúe el ejemplo.
3. Partir de la migración original existente de la entidad: localizarla y leer nombre de tabla, campos, tipos, restricciones y claves foráneas junto con sus tablas destino. Si hay varias candidatas ambiguas, pedir cuál usar. Si no existe, pedir en una sola consulta el nombre de tabla, campos con tipos y reglas (nullable, unique, valores por defecto), claves foráneas con tabla/columna destino y cardinalidad/opcionalidad. No inventar campos ni relaciones; esperar la información indispensable antes de generar la migración y el CRUD. Si el pedido ya contiene todo, crear la migración create sin repetir preguntas. Confirmar reglas, búsqueda y filtro leyendo el pedido y código. Preguntar solo lo que falte y cambie el negocio. Si no hay filtro natural, ofrecer rango de fecha de creación en vez de inventar un estado.
4. Preguntar siempre, salvo respuesta explícita ya recibida para esta entidad: «¿Deseas generar seeder, factory, ambos o ninguno? Si deseas datos, ¿cuántos registros de prueba necesitas?». Esperar la respuesta para crear/ejecutar esos recursos; avanzar en el resto mientras tanto. El silencio no autoriza generarlos. Si la respuesta es ninguno, no crear datos ficticios.
5. Comunicar un plan concreto: archivos, migración original, relaciones, SSR, API, filtro y pruebas. No pedir otra aprobación rutinaria del plan.

Leer [arquitectura](references/arquitectura.md) para toda funcionalidad; [auditoría y relaciones](references/auditoria-relaciones.md) al tocar persistencia; [SSR y API](references/ssr-api.md) al generar pantallas o endpoints; [verificación](references/verificacion.md) antes de entregar. Adaptar los ejemplos de assets a la versión detectada; no copiarlos sobre archivos existentes sin comparar.

## 2 Estructura obligatoria

- Modelos Eloquent de negocio → `ModelBase` → `Model`, con SoftDeletes en la base y auditoría automática. User mantiene Authenticatable.
- Migraciones: id, campos de negocio, relaciones, `integer('created_by')`, `integer('deleted_by')->nullable()`, `integer('updated_by')->nullable()`, timestamps y softDeletes. Los tres responsables no son fillable ni input del cliente.
- Cardinalidades coherentes en esquema y modelos: hasOne/belongsTo con FK unique, hasMany/belongsTo con FK repetible, belongsToMany con pivote y unique compuesto. Explicar mínimos y máximos; no inventar relaciones.
- Form Requests para validación y autorización de transporte; clases de consulta para listados; servicio o acciones compartidas para escrituras; controladores web/API delgados. No duplicar reglas de negocio entre SSR y API. No imponer capas/repositories vacíos.
- Blade SSR con Tailwind si ya se utiliza; formularios accesibles, errores por campo, mensajes, confirmación al borrar y CSRF. No introducir Angular/React/SPA por defecto.
- Toda tabla de datos, incluso papelera y selectores tabulares: paginación del servidor, búsqueda al escribir con debounce, un filtro útil como mínimo y limpieza. Conservar búsqueda/filtro al paginar, volver a página 1 al cambiar criterios y manejar carga, error, vacío y respuestas fuera de orden. No usar get()->paginate ni traer toda la base para filtrar en JS.
- Toda entidad y funcionalidad creada debe tener endpoints de API correspondientes y documentación Postman. No dejar solo SSR ni exponer operaciones administrativas sin protección.
- Rutas web autenticadas con auth; API de negocio autenticada con auth:sanctum y limitación de solicitudes. Login API público y limitado, logout/me protegidos. Aplicar las políticas existentes; si no hay reglas de roles, declarar que todos los autenticados comparten acceso, sin fingir control por propietario.

## 3 Migraciones como en clase

Editar la migración original create de una tabla existente, no crear incrementales add_*. Crear migraciones create originales para tablas realmente nuevas y sus pivotes. Conservar nombres de archivo e historial del estudiante; ordenar las dependencias antes de ejecutar.

Distinguir escribir el esquema de aplicarlo: un archivo ya ejecutado no modifica por sí solo la tabla. Nunca ejecutar migrate:fresh, reset, rollback o borrados de datos sin autorización explícita para descartar esa base. Mostrar el comando y su impacto cuando la práctica requiera reconstrucción; continuar creando y verificando código sin bloquear por ello. Si hay datos que deben preservarse, explicar que aplicar la edición original requiere una estrategia acordada; no inventar autores históricos ni ejecutar un cambio destructivo. Mantener .env y secretos fuera del repositorio.

## 4 Auditoría y autenticación

Obtener el actor con Auth::id() o el contexto autenticado de Laravel después del middleware; para API es el usuario resuelto por Sanctum desde Bearer. No decodificar tokens ni aceptar usuario_id/created_by/updated_by/deleted_by del JSON para atribuir acciones. No duplicar el trait SoftDeletes en hijos. No llamar save() dentro de updating. Asignar updated_by en cada actualización.

Usar el patrón de `assets/ModelBase.php` y las transacciones descritas en la referencia. Conservar una base correcta ya instalada. Documentar que los campos guardan creador y últimos responsables, no un historial de todos los eventos. Las operaciones masivas/quiet omiten eventos: no usarlas para CRUD auditado. La pivote simple es una excepción explícita: si necesita responsable o SoftDeletes, convertirla en entidad de asociación auditada.

Para Postman usar tokens personales Sanctum; en Blade usar sesión y CSRF. No guardar tokens de la API en LocalStorage para resolver la búsqueda SSR. Si falta autenticación en un proyecto recién creado, implementarla o completar la configuración antes de declarar funcional el CRUD. No reinstalar una existente.

## 5 Construir, comprobar y explicar

1. Implementar persistencia y relaciones; después servicio/consulta y validación; después SSR y API con la misma lógica; después Postman y documentación.
2. Si se solicitaron seeder/factory, usar un actor de prueba real explícito y limitado al proceso CLI; garantizar relaciones válidas y datos reproducibles, sin desactivar eventos para ocultar problemas de auditoría. Nunca ejecutar seeders de pruebas en producción.
3. Verificar el checklist de la referencia con pruebas relevantes, la lista real de rutas y compilación del frontend cuando corresponda. No afirmar pruebas no ejecutadas ni compatibilidad ejecutada en los tres agentes.
4. Generar o actualizar colección Postman v2.1 con base_url, token vacío, carpetas por entidad, autenticación, CRUD, listados filtrables y errores; no incluir secretos. Documentar requisitos y pasos en README del proyecto.
5. Preparar commits pequeños por funcionalidad: ModelBase y auditoría, relaciones, crear, mostrar y buscar, actualizar, eliminar, API y documentación. No subir ni hacer push sin autorización vigente; si falta, dar comandos y nombres concretos. No agrupar todo en un único commit.
6. Entregar resumen de cambios, archivos, comandos pendientes, endpoints, pruebas ejecutadas y límites. Explicar qué hacen migración, modelo, cardinalidad y middleware al introducirlos. No finalizar con un CRUD parcial sin señalar exactamente qué falta.
