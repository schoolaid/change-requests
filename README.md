# schoolaid/change-requests

Solicitudes de cambio de las apps de SAID (MarketAid, SchoolAid): modelo, enums, DTOs, repositorio,
servicio, API HTTP, migraciones y traducciones sobre la tabla compartida `change_requests`, que
también lee la app-agente. Namespace `Said\ChangeRequests`. Laravel 11 y 12, PHP ^8.3.

Cada app ve solo sus tickets (`source_app`) y, en el modo propio, solo los de la organización del
contexto (`school_id`); sin organización, la consulta no devuelve nada.

## Instalación

```json
"repositories": {
    "change-requests": { "type": "vcs", "url": "https://github.com/schoolaid/change-requests" }
},
"require": {
    "schoolaid/change-requests": "^0.2.0"
}
```

El paquete **no** se descubre solo. Registra `Said\ChangeRequests\ChangeRequestsServiceProvider`
en la lista de providers de la app, **después** del provider que bindea tus implementaciones:
el paquete usa `bindIf`, así que la tuya gana solo si ya está registrada.

| Contrato | Para qué | Default del paquete |
|---|---|---|
| `Contracts\ContextResolverInterface` | Quién actúa, desde qué app y qué organización | `Support\DefaultContextResolver` (sin organización: no ve nada) |
| `Contracts\AuthorizerInterface` | Ver, crear, responder, cambiar estado, editar la clasificación (`canUpdate`) y abrir el modo SAID (`canManageAllOrganizations`) | `Support\AllowAuthenticatedAuthorizer`: todo permitido a un usuario autenticado, salvo `canManageAllOrganizations`, que es `false` |
| `Contracts\OrganizationDirectoryInterface` | Las organizaciones de la app (`search`, `find`), que el modo SAID elige al crear y filtrar | `Support\NullOrganizationDirectory` (vacío: en modo SAID solo se crean tickets globales) |
| `Contracts\ModuleCatalogInterface` | Valores válidos de `affectedModule` con su etiqueta | `Support\ModuleCatalog` (subdirectorios de `modules_path`; si no existe, el campo es libre) |

`canManageAllOrganizations` es `false` por defecto: **el modo SAID está cerrado hasta que la app
bindee su propio authorizer** que lo abra.

## Modos

- **Propio** (`/web-api/change-requests`): cada organización ve y crea solo lo suyo; la organización
  sale del contexto. Sin organización, crear devuelve 422 y listar no devuelve nada.
  `organizationId` en el body se rechaza (422) al crear y se ignora como filtro del índice.
- **SAID** (`said_route.enabled`, apagado por defecto): las mismas seis rutas bajo otro prefijo, con
  los tickets de todas las organizaciones de la app. Pasan por `EnsureSaidMode`, que exige
  `canManageAllOrganizations`. Aquí `organizationId` (resuelto contra el directorio; sin él, ticket
  global) sirve para crear y para filtrar. Solo en este modo existe `PATCH {uuid}`
  (`change-requests.said.update`), que cambia únicamente `category` y `priority` sin tocar el hilo,
  el estado ni el turno (`canUpdate`). Una organización que el directorio no conoce responde 422
  con `organizationUnknown` («La organización elegida no existe.») en `message` y en
  `errors.organizationId`. El catálogo SAID lista como máximo 200 organizaciones
  (`search(null, 200)`).

## Configuración

`php artisan vendor:publish --tag=change-requests-config` copia `config/change-requests.php`
(prefijo y middleware de las rutas, `said_route`, `source_app`, `images`, `timezone`, `per_page`,
`modules_path`).

`mergeConfigFrom` mezcla solo el primer nivel: si la app publica o sobrescribe `said_route` o
`images`, debe poner el arreglo **completo** (todas sus llaves), o pierde los defaults de las demás.

### Rutas del modo propio

`route.enabled` (`CR_ROUTES`, default `true`). En `false` no se registran las rutas
`change-requests.*` del modo propio (para apps sin modo propio, como SchoolAid); las de
`said_route` no cambian. Si la app sobrescribe `route`, que ponga el arreglo completo.

### Rutas SAID

`said_route` (`CR_SAID_ROUTES`, default `false`; `CR_SAID_ROUTE_PREFIX`, default
`web-api/said/change-requests`; `middleware`, default `['web', 'auth']`).

### Imágenes y PDF

`images`: `disk` (`CR_IMAGES_DISK`, default `s3`), `path` (`CR_IMAGES_PATH`, default
`uploads/change-requests`), `max` (5) y `url_minutes` (30). Se adjuntan al crear. La BD guarda los
paths; la API devuelve URLs temporales que duran `url_minutes`. Con `disk = null` los adjuntos
nuevos se prohíben (422) y la API devuelve `images: []`.

Cada archivo de `images[]` puede ser jpg, jpeg, png, webp o pdf (desde 0.5.0), de 5 MB como máximo
(`ImageStorage::MIMES` y `ImageStorage::MAX_KILOBYTES`, no configurables). El tipo se juzga por el
contenido, no por el nombre. El campo y la clave del recurso se siguen llamando `images`. El archivo
se guarda como `<hash>.<extensión>` (la extensión sale del contenido), así que la URL temporal de un
PDF termina en `.pdf` antes de la query de la firma: quien la muestre puede deducir el tipo de ahí.
Un tipo no permitido o un archivo de más de 5 MB da 422 en `images.N`; más de `max` archivos, en
`images`.

### Adjuntos en las respuestas

Desde 0.6.0, `POST …/{uuid}/messages` (modo propio y SAID) acepta `multipart/form-data` con
`attachments[]`, además del JSON `{ body, type }` de siempre:

- `attachments`: hasta `images.max` archivos (5), cada uno con las mismas reglas que `images[]` del
  alta (jpg, jpeg, png, webp o pdf, 5 MB). Sin disco (`disk = null`) es 422 en `attachments`.
- `body` pasa a obligatorio solo sin archivos (`required_without:attachments`): se puede responder
  solo con archivos, y el mensaje se guarda con `body: ""`. Sin texto ni archivos, 422 en `body`.
- Errores: `attachments` (más de `max`, o archivos sin disco), `attachments.N` (tipo o tamaño del
  archivo N) y `body`.

Se guardan en el mismo disco y ruta que `images` (`change-requests.images.*`), y el mensaje de la
columna `messages` lleva sus **paths** en `attachments` (en el orden enviado). `ChangeRequestResource`
los sirve como `messages[].attachments: string[]` de URLs temporales (`url_minutes`), con la
extensión del archivo antes de la query. Un mensaje sin adjuntos (todos los anteriores a 0.6.0 y los
que escribe la app-agente) se guarda y se sirve sin la clave; sin disco, la clave tampoco sale.

Desde código: `reply($uuid, $body, $type, $mode, $attachments)`; los archivos se suben antes de la
transacción y se borran si el append falla, como en `create()`.

### Zona horaria

`timezone` (`CR_TIMEZONE`, default `America/Guatemala`): `created_at`, `updated_at`, `closed_at` y
`messages[].at` se escriben y se leen en esa zona, sea cual sea el `app.timezone` de la app. Elige
una zona sin horario de verano. Una app que consulte esta tabla con el query builder y un Carbon
debe convertirlo antes a esa zona.

### Origen

`originType` / `originId` dicen de dónde vino el ticket (manual por defecto). Solo los fija el
código que llama al servicio; nunca por HTTP. Se escriben una vez corrida la migración del origen
(el código tolera que la columna aún no exista).

Un ticket creado en modo SAID (`AccessMode::Said`) sin `originType` explícito queda con origen
`said`; en modo propio sigue `manual`. Un `originType` explícito siempre gana.

### Filtros del listado

Además de `status`, `priority`, `lastActor`, `search`, `sort` y `organizationId` (solo SAID), el
índice acepta:

- `originType`: uno de los valores de `ChangeRequestOrigin` (`manual`, `assistant`, `feedback`,
  `said`). Sin la columna `origin_type` (migración pendiente) no devuelve nada.
- `updatedSince`: `Y-m-d H:i:s` en la zona canónica (`timezone`); devuelve los tickets con
  `updated_at >=` ese corte, sin convertir de la zona de la app. Sirve para sondear lo reciente.

### Rol de quien escribe

`ChangeRequestServiceInterface::withRole(MessageRole $role)` devuelve una copia del servicio que
escribe sus mensajes con ese rol (por ejemplo `MessageRole::Agent` para la app-agente). Los
mensajes `status_change` llevan el rol de quien cambió el estado.

Conexión: el paquete declara la conexión `CR_CONNECTION` (default `change_requests`) desde
`CR_DB_DRIVER`, `CR_DB_HOST`, `CR_DB_PORT`, `CR_DB_DATABASE`, `CR_DB_USERNAME` y
`CR_DB_PASSWORD`, salvo que la app ya declare una conexión con ese nombre en
`config/database.php`. `CR_SOURCE_APP` es el discriminador de app en la tabla.

## Migraciones

La tabla es compartida: las migraciones son aditivas y con guardas (la 0.2.0 trae dos nuevas:
imágenes y origen), y se corren a mano después del deploy, sobre la conexión del paquete:

```bash
php artisan migrate --database=change_requests --path=vendor/schoolaid/change-requests/database/migrations/change_requests
```

Antes de correrlas: revisa cuántas filas tiene `change_requests` y que no haya transacciones largas
abiertas sobre ella, y fija `SET SESSION lock_wait_timeout = 5` en la sesión, porque la migración del
origen agrega un índice. Los `down()` son no-op a propósito (la tabla es compartida).

## Tests

```bash
composer install && vendor/bin/pest
```

Corren sobre SQLite en memoria (`tests/Helpers/ChangeRequestsDatabase.php`), nunca sobre la BD
compartida. Los tests que dependen de la app (tenencia, permisos, su resolver) viven en cada app.

## Versiones

Un cambio al paquete se publica con un tag nuevo (`vX.Y.Z`) y cada app sube su restricción.
