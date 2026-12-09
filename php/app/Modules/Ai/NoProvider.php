<?php

namespace App\Modules\Ai;

class NoProvider extends AiProvider
{
    public function __construct()
    {
        parent::__construct('none', 'none');
    }

    public function complete(string $system, string $user, int $maxTokens, int $timeout = 60): array
    {
        throw new AiUnavailable('Yapay zekâ sağlayıcısı yapılandırılmamış.');
    }
}
