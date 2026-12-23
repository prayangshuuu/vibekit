<?php

namespace App\Support\Ai;

use RuntimeException;

/** The provider was unreachable, busy or rate limiting. The same request may succeed shortly. */
class TransientProviderException extends RuntimeException {}
