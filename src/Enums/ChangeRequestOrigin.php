<?php

namespace Said\ChangeRequests\Enums;

/**
 * De dónde nace un ticket. Solo lo fija código (por ejemplo las tools del
 * asistente); la API HTTP crea tickets `manual`, o `said` si se crean en modo SAID.
 */
enum ChangeRequestOrigin: string
{
    case Manual = 'manual';
    case Assistant = 'assistant';
    case Feedback = 'feedback';
    case Said = 'said';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
