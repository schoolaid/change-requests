<?php

namespace Said\ChangeRequests\Contracts;

interface ModuleCatalogInterface
{
    /**
     * Valores válidos de `affectedModule` con su etiqueta. Vacío: el campo queda libre.
     *
     * @return list<array{value: string, label: string}>
     */
    public function modules(): array;
}
