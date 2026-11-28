<?php

namespace Said\ChangeRequests\Enums;

/**
 * De dónde nace un ticket. Solo lo fija código (por ejemplo las tools del
 * asistente); la API HTTP siempre crea tickets `manual`.
 */
enum ChangeRequestOrigin: string
{
    case Manual = 'manual';
    case Assistant = 'assistant';
    case Feedback = 'feedback';
}
