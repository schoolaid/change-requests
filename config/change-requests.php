<?php

return [
    /**
     * Nombre de la conexión Laravel. Si la app ya declara una conexión con este
     * nombre en config/database.php, el paquete NO la pisa.
     */
    'connection' => env('CR_CONNECTION', 'change_requests'),

    'database' => [
        'driver' => env('CR_DB_DRIVER', 'mysql'),
        'host' => env('CR_DB_HOST', '127.0.0.1'),
        'port' => env('CR_DB_PORT', '3306'),
        'database' => env('CR_DB_DATABASE', 'orchestrator'),
        'username' => env('CR_DB_USERNAME', 'root'),
        'password' => env('CR_DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'prefix_indexes' => true,
        'strict' => true,
        'engine' => null,
    ],

    /**
     * Discriminador de app en la tabla compartida. Sin esto un ticket es
     * irrecuperable: no se sabe qué app lo originó.
     */
    'source_app' => env('CR_SOURCE_APP', 'marketaid'),

    /**
     * Rutas del modo propio. `enabled` en false las apaga (apps que solo usan el modo SAID);
     * las de `said_route` no dependen de esto.
     */
    'route' => [
        'enabled' => env('CR_ROUTES', true),
        'prefix' => env('CR_ROUTE_PREFIX', 'web-api/change-requests'),
        'middleware' => ['web', 'auth'],
    ],

    /**
     * Rutas del modo SAID: las mismas seis bajo otro prefijo, con los tickets de todas las
     * organizaciones de esta app. Apagadas por defecto; además pasan por `EnsureSaidMode`.
     */
    'said_route' => [
        'enabled' => env('CR_SAID_ROUTES', false),
        'prefix' => env('CR_SAID_ROUTE_PREFIX', 'web-api/said/change-requests'),
        'middleware' => ['web', 'auth'],
    ],

    /**
     * Imágenes adjuntas al crear. En la BD se guardan los paths bajo `path` del disco; la API
     * devuelve URLs temporales. Con `disk` vacío no se aceptan imágenes nuevas.
     */
    'images' => [
        'disk' => env('CR_IMAGES_DISK', 's3'),
        'path' => env('CR_IMAGES_PATH', 'uploads/change-requests'),
        'max' => 5,
        'url_minutes' => 30,
    ],

    /**
     * Zona horaria canónica de la tabla compartida: created_at, updated_at, closed_at y
     * messages[].at se escriben y se leen en esta zona, sea cual sea el `app.timezone` de la app.
     */
    'timezone' => env('CR_TIMEZONE', 'America/Guatemala'),

    'per_page' => 25,

    /**
     * Directorio cuyos subdirectorios son los slugs válidos de `affectedModule`.
     * Si no existe, el campo acepta cualquier string.
     */
    'modules_path' => base_path('docs/modules'),
];
