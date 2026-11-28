<?php

namespace Said\ChangeRequests\Exceptions;

use RuntimeException;

/**
 * Alta en modo propio sin organización en el contexto: el ticket quedaría fuera del alcance de
 * todos los que lo ven en ese modo. El provider la responde con un 422.
 */
class MissingOrganizationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('change-requests: el contexto no trae organización para crear el ticket.');
    }
}
