<?php

namespace Said\ChangeRequests\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;

interface ChangeRequestRepositoryInterface
{
    /**
     * `organizationId` solo se aplica en `Said`; en `Own` manda la organización del contexto.
     *
     * @param array{status?: string, priority?: string, lastActor?: string, search?: string, sort?: string, organizationId?: string} $filters
     */
    public function paginate(array $filters, int $perPage, AccessMode $mode = AccessMode::Own): LengthAwarePaginator;

    public function findByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest;

    public function lockByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest;

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): ChangeRequest;
}
