<?php

namespace App\Auth;

/** Çözülmüş oturum. sessionId null ise geliştirme oturumudur. */
final class SessionRef
{
    public function __construct(
        public readonly string $accountId,
        public readonly ?string $sessionId,
        public readonly string $status,
    ) {}

    /** Etkin ya da askıdaki (yalnızca okuyabilen) hesap: okur ekranları bunu kullanır. */
    public function isMember(): bool
    {
        return $this->status === 'active' || $this->status === 'suspended';
    }
}
