<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Ampliación de inventario y entregas

Consulta el [informe de arquitectura, esquema y pruebas](docs/FerreStock-entregas.md) antes de integrar el POS y los despachos. Los ejemplos de API están en la [colección Postman](docs/postman/FerreStock-auth.postman_collection.json). Para cargar catálogos, cuentas y datos de presentación, consulta [la guía de carga inicial](docs/FerreStock-seeders.md). Las instalaciones nuevas crean las columnas directamente en sus tablas originales.

## Base ISC305 de FerreStock

FerreStock usa Laravel 13, Blade y Sanctum. Las dependencias instaladas requieren PHP 8.4.1 o superior. En Windows, antepone la carpeta de esa versión al PATH de la sesión para que Composer y Artisan usen el mismo PHP. Habilita `pdo_mysql` para el proyecto y `pdo_sqlite` para las pruebas.

### Inicio local

1. Inicia Docker Desktop y arranca tu contenedor de MySQL si está detenido. Ejecuta `docker ps -a` para identificarlo y revisar el puerto publicado.
2. Si Laravel se ejecuta en Windows, usa `DB_HOST=127.0.0.1` y asigna a `DB_PORT` el puerto publicado en Windows. Por ejemplo, si Docker muestra `127.0.0.1:3307->3306/tcp`, usa `DB_PORT=3307`. Configura el nombre de la base y las credenciales de ese contenedor en `.env`. Si aún no existe la base, créala con `CREATE DATABASE IF NOT EXISTS ferrestock_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` desde MySQL Workbench o el cliente MySQL.
3. Ejecuta `composer install` y `php artisan migrate` sobre la base de desarrollo.
4. Si la base local todavía está vacía, ejecuta `php artisan tinker` y crea tu cuenta con el bloque de abajo. El modelo aplica el hash al guardar la contraseña.
5. Ejecuta `php artisan serve` y abre `http://127.0.0.1:8000/login`. Ingresa con el correo de tu cuenta.

```php
App\Models\User::create([
    'name' => \Laravel\Prompts\text('Nombre', required: true),
    'email' => \Laravel\Prompts\text('Correo', required: true),
    'password' => \Laravel\Prompts\password('Contraseña', required: true),
]);
```

### Autenticación

| Método y ruta | Resultado |
| --- | --- |
| `GET /login` y `POST /login` | Formulario Blade y autenticación por sesión |
| `GET /inicio` | Pantalla privada después de iniciar sesión |
| `POST /logout` | Cierra la sesión web |
| `POST /api/login` | Recibe `email` y `password` y emite un token Bearer válido por dos horas |
| `GET /api/me` | Devuelve el usuario autenticado |
| `POST /api/logout` | Revoca el token utilizado y devuelve 204 |

El login web y el login API tienen límites independientes de seis solicitudes por minuto. Importa [FerreStock-auth.postman_collection.json](docs/postman/FerreStock-auth.postman_collection.json) y configura `base_url`, `email` y `password` en un entorno local de Postman. El login copia el token a la variable `token` de ese entorno y el logout la limpia.

### Auditoría y pruebas

Las nuevas entidades de negocio deben extender `App\Models\ModelBase` y sus migraciones deben incluir `created_by`, `updated_by`, `deleted_by`, fechas de creación y actualización, y `softDeletes()`. El modelo base obtiene al responsable de la sesión o del token autenticado. Estos campos guardan quién creó el registro y quién hizo la última actualización o eliminación. Las eliminaciones y restauraciones auditadas deben ejecutarse con instancias recuperadas y bloqueadas dentro de una transacción. `User` conserva su función de autenticación.

`php artisan test` usa SQLite en memoria para verificar el acceso web, el límite de intentos, la expiración del token y su revocación.

## Catálogo en línea y solicitudes de cotización

- `/catalogo` es público: busca productos, filtra por categoría y marca, muestra precio y nivel de existencias (sin cantidades).
- El visitante arma «Mi lista» y la envía con nombre y teléfono. No se cobra nada en línea.
- Caja y administración la atienden en **Solicitudes en línea**: crean la cotización (queda por aprobar en el POS) o la descartan.
- Cotizada la solicitud, **Enviar por WhatsApp** abre el chat con el mensaje y un enlace firmado a la cotización, que se puede guardar como PDF. El enlace solo abre si el sistema está publicado. `STORE_COUNTRY_CODE` (504) se antepone a los teléfonos de 8 dígitos.
- En el punto de venta se busca la cotización del cliente por nombre, teléfono o número.
- API: `GET /api/tienda/productos`, `POST /api/tienda/solicitudes` (públicas) y `/api/solicitudes` (con token).
- Requiere `php artisan migrate` y `npm run build`. El botón de WhatsApp aparece al definir `STORE_WHATSAPP` en `.env`.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
