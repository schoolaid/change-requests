<?php

namespace Said\ChangeRequests\Support;

use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\DataTransferObjects\Organization;

/**
 * Default sin organizaciones: en modo SAID solo se crean tickets globales hasta que la app
 * bindee su directorio.
 */
class NullOrganizationDirectory implements OrganizationDirectoryInterface
{
    public function search(?string $term = null, int $limit = 200): array
    {
        return [];
    }

    public function find(string $id): ?Organization
    {
        return null;
    }
}
