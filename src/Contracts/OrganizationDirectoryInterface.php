<?php

namespace Said\ChangeRequests\Contracts;

use Said\ChangeRequests\DataTransferObjects\Organization;

/**
 * Las organizaciones de la app (markets, escuelas): las elige el modo SAID al crear y filtrar.
 */
interface OrganizationDirectoryInterface
{
    /**
     * @return list<Organization>
     */
    public function search(?string $term = null, int $limit = 200): array;

    public function find(string $id): ?Organization;
}
