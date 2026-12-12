# Preparación inicial del proyecto

## Alcance y consentimiento

Ejecutar después de la respuesta afirmativa a la pregunta inicial o una petición explícita equivalente. Instalar una skill y preparar Laravel son acciones diferentes. Inspeccionar composer.json/lock, versión PHP, rutas, User, migraciones y autenticación antes de modificar. Adaptar todo a la versión instalada; consultar documentación oficial correspondiente, no asumir un comando universal.

## Secuencia

1. Localizar el proyecto y comprobar dependencias y estado de la base. Preservar código y secretos. Si faltan PHP, Composer, conexión o permisos, preparar archivos posibles y declarar lo pendiente; no afirmar «listo» sin pruebas.
2. Crear o completar app/Models/ModelBase.php desde assets/ModelBase.php, con SoftDeletes y auditoría. Leer auditoria-relaciones.md. No añadir esos campos a User automáticamente: mantener Authenticatable y HasApiTokens. Las futuras entidades tendrán campos de auditoría en sus propias migraciones. No crear Persona sin solicitud.
3. Habilitar API y Sanctum si faltan. En versiones compatibles evaluar php artisan install:api; inspeccionar ayuda y archivos antes/después, porque puede ofrecer ejecutar migraciones. No aceptar restauraciones destructivas ni migraciones ajenas automáticamente. En versiones diferentes usar la instalación oficial compatible. Reutilizar una configuración existente; no duplicar rutas ni dependencias.
4. Registrar routes/api.php según versión y conservar prefijo /api. Configurar HasApiTokens en User, login API público limitado a 6/min, me/logout bajo auth:sanctum y throttle:60,1. Login con Hash::check, validación, error genérico y token personal de dos horas; logout revoca solo el token actual. No registrar un CRUD público. Mantener JSON 401/422 y no filtrar contraseñas ni tokens internos.
5. Preparar login/logout Blade con sesión, regeneración de sesión al entrar, invalidación y regeneración CSRF al salir; proteger área privada con auth. Reutilizar autenticación existente sin instalar scaffolding que sobrescriba vistas. Usar campos reales de users (email o username), password hash y formularios @csrf. No crear registro público, roles ni un admin predeterminado sin solicitud. Preguntar por seeder/factory antes de crear usuarios de prueba; reutilizar un usuario real o dejar instrucciones de alta segura.
6. Añadir pruebas relevantes: login válido/inválido, límite de intentos, me sin token 401, me con token válido, logout revoca token, sesión y acceso web. Ejecutar en base de pruebas aislada, no en la base del estudiante ni producción. Verificar route:list y dependencias. Preparar Postman de autenticación con token vacío y documentación local.
7. Aplicar únicamente migraciones nuevas pendientes de esta preparación cuando la base objetivo sea local de desarrollo identificada, no haya migraciones ajenas pendientes y la ejecución esté autorizada dentro del alcance; si el comando necesita una decisión sobre datos, pedirla. Nunca migrate:fresh automático. Una migración original ya ejecutada no se vuelve a aplicar por editarla.
8. Entregar estado comprobado de cada punto y comandos pendientes. Guardar una breve sección «Base ISC305» en README del proyecto con versión/configuración y pruebas, sin secretos. Usar evidencia en archivos para reconocer siguientes activaciones; no depender solo de una marca para declarar correcto el proyecto.

## Siguiente funcionalidad

Primero leer la migración de la entidad. Si falta, pedir nombre de tabla, campos/tipos/reglas y claves foráneas (tabla, columna y cardinalidad). Crear la migración original con auditoría y softDeletes y después generar modelo heredado, relaciones, validaciones, servicio, SSR y API protegida. Preguntar por seeder/factory según SKILL.md. No pedir de nuevo información ya presente.
