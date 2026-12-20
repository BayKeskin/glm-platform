<?php

namespace App\Support;

use RuntimeException;

/**
 * Kullanıcıya gösterilen iki cümlelik hata: ne oldu + ne yapılabilir. Ekranlarda formun üstünde,
 * JSON uçlarında { error: { code, message, fields } } olarak döner.
 */
class ApiError extends RuntimeException
{
    /** @param array<string,string> $fields */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        /** Ekrana giden ek bilgi (ör. rumuz önerileri); JSON yanıtında da döner. */
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    /** Giderme yolu (Gap kataloğu): [anahtar, ekran parametreleri, sorgu]. Formun üstünde hatanın altında gösterilir. */
    public ?array $gap = null;

    /** Hataya giderme yolu ekler: ekranda "ne yapılabilir" cümlesinin yanında ilgili ekrana bağlantı çıkar. */
    public function withGap(string $key, array $params = [], array $query = []): self
    {
        $this->gap = [$key, $params, $query];

        return $this;
    }

    /** @param array<string,string> $fields */
    public static function make(int $status, string $code, string $message, array $fields = [], array $extra = []): self
    {
        return new self($status, $code, $message, $fields, $extra);
    }

    public static function notFound(?string $message = null): self
    {
        return new self(404, 'not_found', $message ?? 'Aradığınız sayfa bulunamadı. Bağlantıyı denetleyip yeniden deneyin.');
    }

    public static function forbidden(?string $message = null): self
    {
        return new self(403, 'forbidden', $message ?? 'Bu sayfayı görme yetkiniz yok. Yetkiniz olması gerekiyorsa yöneticinize yazın.');
    }

    public static function unauthorized(): self
    {
        return new self(401, 'unauthorized', 'Bu işlem için giriş yapmanız gerekiyor. Giriş yapıp yeniden deneyin.');
    }

    /** @return array{error: array{code:string, message:string, fields?: array<string,string>}} */
    public function toArray(): array
    {
        $e = ['code' => $this->errorCode, 'message' => $this->getMessage()];
        if ($this->fields) {
            $e['fields'] = $this->fields;
        }
        if ($this->gap) {
            $e['gap'] = $this->gap[0];
        }

        return ['error' => $e + $this->extra];
    }
}
