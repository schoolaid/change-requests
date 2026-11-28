<?php

namespace Said\ChangeRequests\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Support\AccessMode;
use Symfony\Component\HttpFoundation\Response;

/**
 * Abre el modo SAID para la petición: solo quien gestiona todas las organizaciones pasa.
 */
class EnsureSaidMode
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(AuthorizerInterface::class)->canManageAllOrganizations($request->user()), 403);

        $request->attributes->set(AccessMode::ATTRIBUTE, AccessMode::Said);

        return $next($request);
    }
}
