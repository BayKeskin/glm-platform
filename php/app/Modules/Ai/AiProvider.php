<?php

namespace App\Modules\Ai;

/** provider.ts: yalnızca ağ çağrısı yapar, geçit (AiGateway) dışında kullanılmaz. */
abstract class AiProvider
{
    public function __construct(public readonly string $name, public readonly string $model) {}

    /** @return array{text:string, tokensIn:int, tokensOut:int} */
    abstract public function complete(string $system, string $user, int $maxTokens, int $timeout = 60): array;

    public static function fromConfig(): self
    {
        $key = (string) config('qlm.anthropic_api_key');

        return config('qlm.ai_provider') === 'anthropic' && $key !== ''
            ? new AnthropicProvider($key, (string) config('qlm.ai_model'))
            : new NoProvider;
    }
}
