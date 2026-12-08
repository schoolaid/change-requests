<?php

namespace Said\ChangeRequests\DataTransferObjects;

use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Models\ChangeRequest;

final class Message
{
    /**
     * @param list<string> $attachments Paths en el disco de `change-requests.images` (nunca URLs).
     */
    public function __construct(
        public readonly MessageRole $role,
        public readonly MessageType $type,
        public readonly string $body,
        public readonly string $authorName,
        public readonly string $at,
        public readonly array $attachments = [],
    ) {
    }

    /**
     * `at` va en la zona canónica (`change-requests.timezone`), igual que lo escribe la app-agente.
     *
     * @param list<string> $attachments
     */
    public static function make(
        MessageRole $role,
        MessageType $type,
        string $body,
        string $authorName,
        array $attachments = [],
    ): self {
        return new self(
            $role,
            $type,
            $body,
            $authorName,
            now(ChangeRequest::canonicalTimezone())->toDateTimeString(),
            $attachments,
        );
    }

    /**
     * Un mensaje sin `attachments` (todos los anteriores a 0.6.0 y los que escribe la app-agente)
     * es válido; las entradas que no son strings se descartan.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            MessageRole::from((string) $data['role']),
            MessageType::from((string) $data['type']),
            (string) $data['body'],
            (string) ($data['authorName'] ?? ''),
            (string) ($data['at'] ?? ''),
            self::paths($data['attachments'] ?? null),
        );
    }

    /**
     * Paths válidos de un `attachments` crudo de la columna `messages`.
     *
     * @return list<string>
     */
    public static function paths(mixed $attachments): array
    {
        if (! is_array($attachments)) {
            return [];
        }

        return array_values(array_filter($attachments, fn ($path) => is_string($path) && $path !== ''));
    }

    /**
     * `attachments` sale solo si hay adjuntos: un mensaje sin archivos se guarda como antes de 0.6.0.
     *
     * @return array{role: string, type: string, body: string, authorName: string, at: string, attachments?: list<string>}
     */
    public function toArray(): array
    {
        $data = [
            'role' => $this->role->value,
            'type' => $this->type->value,
            'body' => $this->body,
            'authorName' => $this->authorName,
            'at' => $this->at,
        ];

        if ($this->attachments !== []) {
            $data['attachments'] = array_values($this->attachments);
        }

        return $data;
    }
}
