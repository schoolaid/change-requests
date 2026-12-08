# Changelog

## 0.6.0 - 2026-12-08

### Añadido

- Adjuntos en las respuestas del hilo: `POST …/{uuid}/messages` (`ReplyChangeRequestRequest`, modo
  propio y SAID) acepta `multipart/form-data` con `attachments[]`, con las mismas reglas que
  `images.*` del alta (jpg, jpeg, png, webp o pdf; 5 MB; hasta `change-requests.images.max`) y el
  mismo disco, ruta y config (`change-requests.images.*`). Sin disco, `attachments` es 422.
- Cada mensaje de la columna `messages` puede llevar `attachments` (lista de paths). `ChangeRequestResource`
  (GET `/{uuid}`, POST `/{uuid}/messages`, PATCH `/{uuid}/status`) los sirve como URLs temporales
  (30 min) en el orden enviado, conservando la extensión. Sin migración.
- DTO `Message`: propiedad opcional `attachments`; `fromArray` la lee y `toArray` la emite solo si
  no está vacía. `Message::make()` acepta los paths como último argumento opcional.

### Cambios

- `body` pasa de `required` a `required_without:attachments`: se puede responder solo con archivos
  (el mensaje queda con `body: ""`). Sin texto ni archivos sigue siendo 422 en `body`. Responder
  solo con texto (JSON) no cambia.
- `ChangeRequestServiceInterface::reply()` gana un parámetro opcional al final,
  `array $attachments = []`. Quien **implemente** la interfaz (por ejemplo, un doble de pruebas)
  debe añadirlo; quien solo la llama, no tiene que cambiar nada.
- Los mensajes sin adjuntos se guardan y se sirven como antes, sin la clave `attachments`: el
  formato que escribe la app-agente sigue siendo válido.

## 0.5.0 - 2026-12-07

### Añadido

- El alta acepta PDF como adjunto: `images.*` admite `pdf` además de jpg, jpeg, png y webp, con los
  mismos límites (5 archivos, 5 MB cada uno, prohibido sin disco). La regla pasa de
  `image|mimes:jpg,jpeg,png,webp|max:5120` a `file|mimes:jpg,jpeg,png,webp,pdf|max:5120`; el tipo se
  sigue juzgando por el contenido. El PDF se guarda como `<hash>.pdf` y su URL temporal conserva la
  extensión. Los nombres no cambian (`images` en el request y en el recurso).

### Cambios

- El 422 de un archivo de tipo no permitido ahora sale de `mimes` («debe ser un archivo de tipo: jpg,
  jpeg, png, webp, pdf») en vez de `image` («debe ser una imagen»); la clave sigue siendo `images.N`.
- Quien muestre `images` debe contar con URLs de PDF, no solo de imágenes. Por eso es versión menor:
  una app en `^0.4` no lo recibe sin subir la restricción.

## 0.4.0 - 2026-12-02

### Añadido

- Soporte de Laravel 13 (`laravel/framework ^13.0`; dev: Testbench 11, Pest 4).
- Config `route.enabled` (`CR_ROUTES`, default `true`): en `false` no se registran las rutas del
  modo propio (`change-requests.*`). Las del modo SAID no cambian.

## 0.3.0 - 2026-11-29

### Añadido

- `ChangeRequestServiceInterface::withRole(MessageRole $role): static`: copia del servicio que
  escribe con ese rol. Quien implemente la interfaz debe añadirlo.
- `ChangeRequestOrigin::Said` (`said`) y `ChangeRequestOrigin::values()`. Un ticket creado en modo
  SAID sin `originType` explícito queda con origen `said`; en modo propio sigue `manual`.
- Filtros del listado `originType` (valor de `ChangeRequestOrigin`; 422 si es desconocido) y
  `updatedSince` (`Y-m-d H:i:s` en la zona canónica, `updated_at >=`), para quien recoge tickets.

### Cambios

- Los mensajes `status_change` llevan el rol de quien cambió el estado (antes siempre `admin`).

## 0.2.0 - 2026-11-28

### Cambios que rompen

- Quien implemente `AuthorizerInterface` debe añadir `canUpdate(mixed $user, ChangeRequest $model)`
  y `canManageAllOrganizations(mixed $user)`. El default del paquete devuelve `false` en la segunda:
  el modo SAID queda cerrado hasta que la app lo abra.
- En el modo propio, crear sin organización en el contexto ahora devuelve 422; desde código,
  `create()` lanza `MissingOrganizationException`.
- En el modo SAID, una organización desconocida (o un `organizationId` de tipo inválido, desde
  código) lanza `UnknownOrganizationException` (422, mensaje `organizationUnknown`); un id entero se
  convierte a cadena y se busca en el directorio.
- `ChangeRequestServiceInterface` gana `updateClassification()` y el parámetro `AccessMode $mode`.
- Los métodos de `ChangeRequestRepositoryInterface` ganan `AccessMode $mode`: quien la implemente
  debe añadirlo.
- `images` en la API ahora es una lista de URLs temporales (`[]` si no hay), no rutas ni `null`.

### Añadido

- Modo SAID: las seis rutas (más el PATCH) bajo `said_route` (apagado por defecto), con los tickets de todas las
  organizaciones, `OrganizationDirectoryInterface` y `ModuleCatalogInterface`.
- `PATCH {uuid}` (`change-requests.said.update`, solo SAID): cambia categoría y prioridad.
- Origen del ticket (`originType`/`originId`), fijado solo desde código.
- Imágenes al crear (`images.*`), con URLs temporales en la API.
- Zona horaria canónica (`timezone`) para fechas y mensajes.
- `.gitattributes`: `tests`, `phpunit.xml` y `.gitignore` no van en el archivo de distribución.

### Migraciones (a mano después del deploy)

- `2026_11_27_000000_add_images_to_change_requests_table`
- `2026_11_27_000001_add_origin_to_change_requests_table`

Ambas son aditivas y su `down()` es un no-op: la tabla es compartida.

## 0.1.0

Primera versión: modelo, repositorio, servicio, API HTTP y migraciones.
