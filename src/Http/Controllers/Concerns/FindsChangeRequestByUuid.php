<?php

namespace Said\ChangeRequests\Http\Controllers\Concerns;

use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;

/**
 * El ticket de `{uuid}` dentro del alcance del repositorio en el modo de la petición (su
 * `source_app` siempre; la organización del contexto en `Own`), o 404. Lo comparten
 * los controllers que reciben el uuid en la ruta.
 *
 * @property-read ChangeRequestRepositoryInterface $repository
 */
trait FindsChangeRequestByUuid
{
    private function findChangeRequestOrFail(string $uuid, AccessMode $mode): ChangeRequest
    {
        $model = $this->repository->findByUuid($uuid, $mode);

        abort_if($model === null, 404);

        return $model;
    }
}
