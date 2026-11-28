<?php

namespace Said\ChangeRequests\DataTransferObjects;

final class Organization
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
    ) {
    }
}
