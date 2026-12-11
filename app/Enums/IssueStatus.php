<?php

namespace App\Enums;

/**
 * The values of issues.status (docs/schema.md).
 */
enum IssueStatus: string
{
    case Unresolved = 'unresolved';
    case Resolved = 'resolved';
    case Muted = 'muted';
}
