<?php

namespace Said\ChangeRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Said\ChangeRequests\DataTransferObjects\Message;
use Said\ChangeRequests\Support\ImageStorage;

class ChangeRequestResource extends JsonResource
{
    /**
     * El hilo viaja crudo (keys camelCase del DTO Message): escapar y renderizar
     * los saltos de línea es responsabilidad del cliente.
     *
     * Los adjuntos de un mensaje (`attachments`, paths) salen como URLs temporales, en el mismo
     * orden; un mensaje sin adjuntos sale sin la clave, igual que antes de 0.6.0.
     *
     * Si la app-agente dejó un enum fuera del vocabulario, se devuelve el valor
     * crudo de la BD y `allowedTransitions` queda vacío: desde un estado que
     * marketaid no entiende no se ofrece ningún movimiento.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'priority' => $this->priority?->value ?? $this->getAttributes()['priority'],
            'status' => $this->status?->value ?? $this->getAttributes()['status'],
            'allowedTransitions' => array_map(
                fn ($status) => $status->value,
                $this->status?->allowedTransitions() ?? [],
            ),
            'lastActor' => $this->last_actor?->value ?? $this->getAttributes()['last_actor'],
            'messages' => $this->messagesWithUrls(),
            'metadata' => $this->metadata,
            'images' => ImageStorage::temporaryUrls($this->images),
            'originType' => $this->origin_type?->value ?? ($this->getAttributes()['origin_type'] ?? null),
            'originId' => $this->origin_id,
            'organizationId' => $this->school_id,
            'organizationName' => $this->school_name,
            'createdById' => $this->created_by_id,
            'createdByName' => $this->created_by_name,
            'createdByEmail' => $this->created_by_email,
            'closedAt' => $this->closed_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Solo toca la clave `attachments`: el resto del mensaje viaja crudo, aunque traiga valores
     * que el DTO no reconoce. Sin disco no hay URLs que firmar y la clave no sale.
     *
     * @return array<int, mixed>
     */
    private function messagesWithUrls(): array
    {
        return array_map(function (mixed $message): mixed {
            if (! is_array($message) || ! array_key_exists('attachments', $message)) {
                return $message;
            }

            $urls = ImageStorage::temporaryUrls(Message::paths($message['attachments']));
            unset($message['attachments']);

            return $urls === [] ? $message : $message + ['attachments' => $urls];
        }, $this->messages ?? []);
    }
}
