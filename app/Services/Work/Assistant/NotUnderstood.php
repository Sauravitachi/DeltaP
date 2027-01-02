<?php

namespace App\Services\Work\Assistant;

use RuntimeException;

/**
 * The assistant needs the person to say something differently. The message tells them what.
 */
class NotUnderstood extends RuntimeException {}
