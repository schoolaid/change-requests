<?php

namespace Said\ChangeRequests\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Alta en modo propio sin organización en el contexto: el ticket quedaría fuera del alcance de
 * todos los que lo ven en ese modo. Se responde con un 422 y no se reporta.
 */
class MissingOrganizationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('change-requests: el contexto no trae organización para crear el ticket.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => __('change-requests::messages.organizationRequired'),
        ], 422);
    }

    public function report(): bool
    {
        return false;
    }
}
