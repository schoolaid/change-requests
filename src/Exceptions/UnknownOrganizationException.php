<?php

namespace Said\ChangeRequests\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Alta en modo SAID con una organización que el directorio no conoce, o con un id de tipo
 * inválido. Se responde como un error de validación (422) y no se reporta.
 */
class UnknownOrganizationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('change-requests: la organización elegida no existe en el directorio.');
    }

    public function render(Request $request): JsonResponse
    {
        $message = __('change-requests::messages.organizationUnknown');

        return response()->json([
            'message' => $message,
            'errors' => ['organizationId' => [$message]],
        ], 422);
    }

    public function report(): bool
    {
        return false;
    }
}
