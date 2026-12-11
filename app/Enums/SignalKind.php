<?php

namespace App\Enums;

/**
 * The values of issue_signals.kind and of alert_rules.trigger. An alert rule
 * matches the signals of the same kind.
 */
enum SignalKind: string
{
    case NewIssue = 'new_issue';
    case Regression = 'regression';
    case Threshold = 'threshold';
}
