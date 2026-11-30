<?php

namespace Said\ChangeRequests\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Said\ChangeRequests\Contracts\ContextResolverInterface;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;

class ChangeRequestRepository implements ChangeRequestRepositoryInterface
{
    public function __construct(private readonly ContextResolverInterface $context)
    {
    }

    public function paginate(array $filters, int $perPage, AccessMode $mode = AccessMode::Own): LengthAwarePaginator
    {
        $query = $this->baseQuery($mode);

        if ($mode === AccessMode::Said && ! empty($filters['organizationId'])) {
            $query->where('school_id', $filters['organizationId']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (! empty($filters['lastActor'])) {
            $query->where('last_actor', $filters['lastActor']);
        }

        if (! empty($filters['originType'])) {
            // Falla cerrado: sin la columna (migración pendiente) no hay coincidencias.
            if (Schema::connection(config('change-requests.connection'))->hasColumn('change_requests', 'origin_type')) {
                $query->where('origin_type', $filters['originType']);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (! empty($filters['updatedSince'])) {
            // `updated_at` se guarda en la zona canónica y el corte llega ya en esa zona.
            $query->where('updated_at', '>=', $filters['updatedSince']);
        }

        if (! empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';

            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('title', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        return $query->orderBy($column, $direction)->paginate($perPage);
    }

    public function findByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest
    {
        return $this->baseQuery($mode)->where('uuid', $uuid)->first();
    }

    public function lockByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest
    {
        return $this->baseQuery($mode)->where('uuid', $uuid)->lockForUpdate()->first();
    }

    /**
     * Estampa `source_app` desde el contexto, ignorando lo que traiga el array:
     * la frontera de aislamiento la impone el repositorio, no el caller.
     */
    public function create(array $attributes): ChangeRequest
    {
        $attributes['source_app'] = $this->context->resolve()->sourceApp;

        return ChangeRequest::query()->create($attributes);
    }

    /**
     * Toda lectura y todo bloqueo pasan por acá: el scope no es opcional ni
     * configurable desde el request. La BD es compartida con otras apps
     * (`source_app`) y, dentro de esta app, con todas las organizaciones
     * (`school_id` = la organización del contexto, el tenant activo).
     *
     * En `Own`, sin organización en el contexto la consulta no devuelve nada:
     * falla cerrado en vez de abrir los tickets de todas las organizaciones.
     * En `Said` (lo abre `EnsureSaidMode`) no filtra por organización, pero
     * `source_app` se aplica igual: ningún modo cruza de app.
     * `create()` no la usa; estampa el scope directamente antes de insertar.
     */
    private function baseQuery(AccessMode $mode): Builder
    {
        $context = $this->context->resolve();

        $query = ChangeRequest::query()->where('source_app', $context->sourceApp);

        if ($mode === AccessMode::Said) {
            return $query;
        }

        if ($context->organizationId === null || $context->organizationId === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('school_id', $context->organizationId);
    }
}
