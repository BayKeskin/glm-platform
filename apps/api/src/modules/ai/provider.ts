import { config } from '../../core/config';

export type AiRequest = { system: string; user: string; maxTokens: number };
export type AiResult = { text: string; tokensIn: number; tokensOut: number };

/** Sağlayıcı yanıt veremedi (ağ, zaman aşımı, 5xx). Yeniden denenir. */
export class AiError extends Error {}
/** Sağlayıcı içeriği işlemeyi reddetti. Yeniden denenmez. */
export class AiRefused extends Error {}
/** Sağlayıcı yapılandırılmamış. Yeniden denenmez. */
export class AiUnavailable extends Error {}

export interface AiProvider {
  readonly name: string;
  readonly model: string;
  complete(req: AiRequest): Promise<AiResult>;
}

export const AI_PROVIDER = Symbol('AI_PROVIDER');

export class NoProvider implements AiProvider {
  readonly name = 'none';
  readonly model = 'none';
  complete(): Promise<AiResult> {
    return Promise.reject(new AiUnavailable('Yapay zekâ sağlayıcısı yapılandırılmamış.'));
  }
}

/** Anthropic Messages API; yalnızca ağ çağrısı yapar, geçit dışında kullanılmaz. */
export class AnthropicProvider implements AiProvider {
  readonly name = 'anthropic';
  constructor(
    private readonly key: string,
    readonly model: string,
  ) {}

  async complete(req: AiRequest): Promise<AiResult> {
    let res: Response;
    try {
      res = await fetch('https://api.anthropic.com/v1/messages', {
        method: 'POST',
        headers: {
          'content-type': 'application/json',
          'x-api-key': this.key,
          'anthropic-version': '2023-06-01',
        },
        body: JSON.stringify({
          model: this.model,
          max_tokens: req.maxTokens,
          system: req.system,
          messages: [{ role: 'user', content: req.user }],
        }),
        signal: AbortSignal.timeout(60_000),
      });
    } catch (e) {
      throw new AiError(`Ağ hatası: ${(e as Error).message}`);
    }
    if (!res.ok) throw new AiError(`Sağlayıcı ${res.status} döndürdü.`);
    const j = (await res.json()) as {
      stop_reason?: string;
      content?: { type: string; text?: string }[];
      usage?: { input_tokens?: number; output_tokens?: number };
    };
    if (j.stop_reason === 'refusal') throw new AiRefused('Sağlayıcı içeriği işlemeyi reddetti.');
    const text = (j.content ?? []).map((c) => (c.type === 'text' ? (c.text ?? '') : '')).join('');
    return { text, tokensIn: j.usage?.input_tokens ?? 0, tokensOut: j.usage?.output_tokens ?? 0 };
  }
}

export function providerFromConfig(): AiProvider {
  return config.aiProvider === 'anthropic' && config.anthropicApiKey
    ? new AnthropicProvider(config.anthropicApiKey, config.aiModel)
    : new NoProvider();
}
