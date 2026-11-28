<?php

namespace Said\ChangeRequests\Support;

use Illuminate\Http\Request;

/**
 * Alcance de una petición: `Own` ve solo la organización del contexto; `Said` ve todas las
 * organizaciones de su `source_app` (nunca otra app).
 *
 * Vive solo en el atributo del request (lo pone `EnsureSaidMode`), nunca en un singleton ni en
 * un static: con Octane el worker sobrevive a la petición y el modo se filtraría a la siguiente.
 */
enum AccessMode: string
{
    case Own = 'own';
    case Said = 'said';

    public const ATTRIBUTE = 'change-requests.mode';

    /**
     * Sin atributo, `Own`: el modo amplio solo existe si el middleware lo abrió.
     */
    public static function fromRequest(Request $request): self
    {
        $mode = $request->attributes->get(self::ATTRIBUTE);

        return $mode instanceof self ? $mode : self::Own;
    }
}
