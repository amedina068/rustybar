<?php

namespace App\Alerts;

use RuntimeException;

/**
 * The URL of a channel does not pass the checks of WebhookUrl. The message
 * is safe to show to the user.
 */
class WebhookUrlRefused extends RuntimeException {}
