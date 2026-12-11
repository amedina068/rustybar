<?php

namespace App\Alerts;

use RuntimeException;

/**
 * A channel did not take a notification. The message is safe to show to the
 * user (see ChannelSenders::safeMessage). The previous exception holds the
 * full error for the log.
 */
class ChannelSendFailed extends RuntimeException {}
