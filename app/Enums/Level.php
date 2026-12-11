<?php

namespace App\Enums;

/**
 * The values of issues.level, events.level, and the level of the normalized
 * event (docs/event-model.md). The order is from the most severe to the least
 * severe.
 */
enum Level: string
{
    case Fatal = 'fatal';
    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';
    case Debug = 'debug';
}
