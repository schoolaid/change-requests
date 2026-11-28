# Changelog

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
