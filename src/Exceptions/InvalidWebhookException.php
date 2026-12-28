<?php

namespace Darory\Dov\Exceptions;

use RuntimeException;

/**
 * The webhook was not signed by DOV with your secret, is too old, or is not a DOV webhook.
 */
class InvalidWebhookException extends RuntimeException {}
