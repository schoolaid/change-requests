<?php

namespace Said\ChangeRequests\Contracts;

use Said\ChangeRequests\Models\ChangeRequest;

interface AuthorizerInterface
{
    public function canViewAny(mixed $user): bool;

    public function canView(mixed $user, ChangeRequest $model): bool;

    public function canCreate(mixed $user): bool;

    public function canReply(mixed $user, ChangeRequest $model): bool;

    public function canChangeStatus(mixed $user, ChangeRequest $model): bool;

    public function canUpdate(mixed $user, ChangeRequest $model): bool;

    /**
     * Abre el modo SAID: ver y gestionar los tickets de todas las organizaciones de la app.
     */
    public function canManageAllOrganizations(mixed $user): bool;
}
