<?php

namespace Said\ChangeRequests\Contracts;

use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;

interface ChangeRequestServiceInterface
{
    /**
     * En `Own` la organización sale del contexto (y sin ella no se crea); en `Said`, de
     * `organizationId` resuelto contra el directorio (sin él, ticket global).
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data, AccessMode $mode = AccessMode::Own): ChangeRequest;

    public function reply(string $uuid, string $body, MessageType $type, AccessMode $mode = AccessMode::Own): ChangeRequest;

    public function changeStatus(string $uuid, ChangeRequestStatus $target, AccessMode $mode = AccessMode::Own): ChangeRequest;
}
