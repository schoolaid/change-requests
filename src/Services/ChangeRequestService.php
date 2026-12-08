<?php

namespace Said\ChangeRequests\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Contracts\ContextResolverInterface;
use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\DataTransferObjects\ChangeRequestContext;
use Said\ChangeRequests\DataTransferObjects\Message;
use Said\ChangeRequests\Enums\ChangeRequestCategory;
use Said\ChangeRequests\Enums\ChangeRequestOrigin;
use Said\ChangeRequests\Enums\ChangeRequestPriority;
use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Exceptions\InvalidStatusTransitionException;
use Said\ChangeRequests\Exceptions\MissingOrganizationException;
use Said\ChangeRequests\Exceptions\UnknownOrganizationException;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;
use Said\ChangeRequests\Support\ImageStorage;
use Throwable;

class ChangeRequestService implements ChangeRequestServiceInterface
{
    /**
     * Claves de `metadata` que captura el cliente. `acceptanceCriteria` es
     * obligatorio (lo valida el FormRequest); el resto es opcional.
     */
    private const METADATA_KEYS = [
        'acceptanceCriteria',
        'reproSteps',
        'affectedArea',
        'affectedModule',
        'constraints',
    ];

    /**
     * Rol con el que se escriben los mensajes de `reply()` y `changeStatus()`. Cambia solo
     * en la copia que devuelve `withRole()`.
     */
    private MessageRole $role = MessageRole::Admin;

    public function __construct(
        private readonly ChangeRequestRepositoryInterface $repository,
        private readonly ContextResolverInterface $context,
        private readonly OrganizationDirectoryInterface $organizations,
    ) {
    }

    public function withRole(MessageRole $role): static
    {
        $copy = clone $this;
        $copy->role = $role;

        return $copy;
    }

    public function create(array $data, AccessMode $mode = AccessMode::Own): ChangeRequest
    {
        $context = $this->context->resolve();

        if (trim($context->sourceApp) === '') {
            throw new RuntimeException(
                'change-requests: source_app está vacío. Un ticket sin discriminador de app no es recuperable en la BD compartida.'
            );
        }

        [$organizationId, $organizationName] = $this->resolveOrganization($context, $data, $mode);

        $paths = ImageStorage::store($data['images'] ?? []);

        try {
            return $this->repository->create($this->originAttributes($data, $mode) + [
                'title' => $data['title'],
                'description' => $data['description'],
                'priority' => $data['priority'] ?? ChangeRequestPriority::Medium->value,
                'category' => $data['category'] ?? null,
                'status' => ChangeRequestStatus::Open->value,
                'metadata' => $this->buildMetadata($data),
                'images' => $paths === [] ? null : $paths,
                'source_app' => $context->sourceApp,
                'created_by_id' => $context->actorId,
                'created_by_name' => $context->actorName,
                'created_by_email' => $context->actorEmail,
                'school_id' => $organizationId,
                'school_name' => $organizationName,
                'last_actor' => MessageRole::Admin->value,
                'messages' => [],
            ]);
        } catch (Throwable $e) {
            ImageStorage::delete($paths);

            throw $e;
        }
    }

    /**
     * El origen se escribe solo si la columna existe: las migraciones se corren
     * a mano después del deploy y el código nuevo sirve antes sobre el esquema viejo.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function originAttributes(array $data, AccessMode $mode): array
    {
        $schema = Schema::connection(config('change-requests.connection'));

        if (! $schema->hasColumn('change_requests', 'origin_type')) {
            return [];
        }

        // Un originType explícito siempre gana; si no, el modo SAID marca `said`.
        $type = $data['originType']
            ?? ($mode === AccessMode::Said ? ChangeRequestOrigin::Said : ChangeRequestOrigin::Manual);

        return [
            'origin_type' => $type instanceof ChangeRequestOrigin ? $type->value : (string) $type,
            'origin_id' => isset($data['originId']) ? (string) $data['originId'] : null,
        ];
    }

    public function reply(
        string $uuid,
        string $body,
        MessageType $type,
        AccessMode $mode = AccessMode::Own,
        array $attachments = [],
    ): ChangeRequest {
        $context = $this->context->resolve();

        // Fuera de la transacción, como en `create()`: subir archivos no debe alargar el lock.
        $paths = ImageStorage::store($attachments);

        try {
            return $this->transaction(function () use ($uuid, $body, $type, $context, $mode, $paths): ChangeRequest {
                $model = $this->lockOrFail($uuid, $mode);

                $this->appendMessage(
                    $model,
                    Message::make($this->role, $type, $body, $context->actorName, $paths),
                );

                $model->save();

                return $model;
            });
        } catch (Throwable $e) {
            ImageStorage::delete($paths);

            throw $e;
        }
    }

    public function changeStatus(string $uuid, ChangeRequestStatus $target, AccessMode $mode = AccessMode::Own): ChangeRequest
    {
        $context = $this->context->resolve();

        return $this->transaction(function () use ($uuid, $target, $context, $mode): ChangeRequest {
            $model = $this->lockOrFail($uuid, $mode);
            $current = $model->status;

            if ($current === null || ! $current->canTransitionTo($target)) {
                throw new InvalidStatusTransitionException($current, $target);
            }

            $model->status = $target;

            if ($target->isTerminal()) {
                $model->closed_at = now(ChangeRequest::canonicalTimezone());
            }

            $this->appendMessage($model, Message::make(
                $this->role,
                MessageType::StatusChange,
                // Locale fijo 'es': este body se persiste y lo leen otras apps.
                __('change-requests::messages.statusChanged', [
                    'from' => $current->label('es'),
                    'to' => $target->label('es'),
                ], 'es'),
                $context->actorName,
            ));

            $model->save();

            return $model;
        });
    }

    public function updateClassification(
        string $uuid,
        ?ChangeRequestCategory $category,
        ?ChangeRequestPriority $priority,
        AccessMode $mode,
    ): ChangeRequest {
        return $this->transaction(function () use ($uuid, $category, $priority, $mode): ChangeRequest {
            $model = $this->lockOrFail($uuid, $mode);

            if ($category !== null) {
                $model->category = $category->value;
            }

            if ($priority !== null) {
                $model->priority = $priority;
            }

            $model->save();

            return $model;
        });
    }

    /**
     * El append sobre la columna JSON es read-modify-write: sin el lock, una
     * escritura concurrente (panel de schoolaid o la app-agente) pierde mensajes.
     */
    private function transaction(callable $callback): ChangeRequest
    {
        return DB::connection(config('change-requests.connection'))->transaction($callback);
    }

    /**
     * En `Own`, la organización del contexto; sin ella no hay alta (falla cerrado, como las
     * lecturas). En `Said`, la que eligió quien crea, con id y nombre del directorio; sin
     * `organizationId`, el ticket es global (`null`/`null`).
     *
     * @param array<string, mixed> $data
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveOrganization(ChangeRequestContext $context, array $data, AccessMode $mode): array
    {
        if ($mode === AccessMode::Own) {
            if ($context->organizationId === null || $context->organizationId === '') {
                throw new MissingOrganizationException();
            }

            return [$context->organizationId, $context->organizationName];
        }

        $organizationId = $data['organizationId'] ?? null;

        if ($organizationId === null || $organizationId === '') {
            return [null, null];
        }

        if (! is_string($organizationId) && ! is_int($organizationId)) {
            throw new UnknownOrganizationException();
        }

        $organization = $this->organizations->find((string) $organizationId);

        if ($organization === null) {
            throw new UnknownOrganizationException();
        }

        return [$organization->id, $organization->name];
    }

    private function lockOrFail(string $uuid, AccessMode $mode): ChangeRequest
    {
        $model = $this->repository->lockByUuid($uuid, $mode);

        if ($model === null) {
            throw (new ModelNotFoundException())->setModel(ChangeRequest::class, [$uuid]);
        }

        return $model;
    }

    private function appendMessage(ChangeRequest $model, Message $message): void
    {
        $model->messages = [...($model->messages ?? []), $message->toArray()];
        $model->last_actor = $message->role;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function buildMetadata(array $data): array
    {
        $metadata = [];

        foreach (self::METADATA_KEYS as $key) {
            $value = $data[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $metadata[$key] = trim($value);
            }
        }

        return $metadata;
    }
}
