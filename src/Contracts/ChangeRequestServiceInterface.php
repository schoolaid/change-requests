<?php

namespace Said\ChangeRequests\Contracts;

use Said\ChangeRequests\Enums\ChangeRequestCategory;
use Said\ChangeRequests\Enums\ChangeRequestPriority;
use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;

interface ChangeRequestServiceInterface
{
    /**
     * Copia inmutable del servicio cuyos `reply()` y `changeStatus()` escriben el mensaje con
     * ese rol (y dejan `last_actor` en él). Sin `withRole`, el rol es `admin`.
     */
    public function withRole(MessageRole $role): static;

    /**
     * En `Own` la organización sale del contexto (y sin ella no se crea); en `Said`, de
     * `organizationId` resuelto contra el directorio (sin él, ticket global).
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data, AccessMode $mode = AccessMode::Own): ChangeRequest;

    /**
     * `$attachments` (desde 0.6.0) son archivos ya validados: se guardan en el disco de
     * `change-requests.images` y el mensaje lleva sus paths. Si el append falla, se borran.
     *
     * @param array<int, \Illuminate\Http\UploadedFile> $attachments
     */
    public function reply(
        string $uuid,
        string $body,
        MessageType $type,
        AccessMode $mode = AccessMode::Own,
        array $attachments = [],
    ): ChangeRequest;

    public function changeStatus(string $uuid, ChangeRequestStatus $target, AccessMode $mode = AccessMode::Own): ChangeRequest;

    /**
     * Reclasifica sin tocar el hilo, el estado ni el turno: solo asigna los valores no nulos.
     */
    public function updateClassification(
        string $uuid,
        ?ChangeRequestCategory $category,
        ?ChangeRequestPriority $priority,
        AccessMode $mode,
    ): ChangeRequest;
}
