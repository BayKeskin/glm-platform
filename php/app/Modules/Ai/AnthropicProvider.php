<?php

namespace App\Modules\Ai;

use Illuminate\Support\Facades\Http;

/** Anthropic Messages API. */
class AnthropicProvider extends AiProvider
{
    public function __construct(private readonly string $key, string $model)
    {
        parent::__construct('anthropic', $model);
    }

    public function complete(string $system, string $user, int $maxTokens, int $timeout = 60): array
    {
        try {
            $res = Http::timeout($timeout)->withHeaders(['x-api-key' => $this->key, 'anthropic-version' => '2023-06-01'])
                ->post('https://api.anthropic.com/v1/messages', ['model' => $this->model, 'max_tokens' => $maxTokens,
                    'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]]);
        } catch (\Throwable $e) {
            throw new AiError('Ağ hatası: '.$e->getMessage());
        }
        if (! $res->successful()) {
            throw new AiError('Sağlayıcı '.$res->status().' döndürdü.');
        }
        $j = $res->json() ?? [];
        if (($j['stop_reason'] ?? null) === 'refusal') {
            throw new AiRefused('Sağlayıcı içeriği işlemeyi reddetti.');
        }
        $text = implode('', array_map(fn ($c) => ($c['type'] ?? '') === 'text' ? ($c['text'] ?? '') : '', $j['content'] ?? []));

        return ['text' => $text, 'tokensIn' => (int) ($j['usage']['input_tokens'] ?? 0), 'tokensOut' => (int) ($j['usage']['output_tokens'] ?? 0)];
    }
}
