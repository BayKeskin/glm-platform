<?php

namespace App\Modules\Ai;

use RuntimeException;

/** Sağlayıcı yanıt veremedi (ağ, zaman aşımı, 5xx). Yeniden denenir. */
class AiError extends RuntimeException {}
