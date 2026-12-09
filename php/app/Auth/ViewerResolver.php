<?php

namespace App\Auth;

/**
 * Oturumdan üst çubuk kullanıcısını kurar. Asıl hesap (görevler, unvan, 18 yaş altı rumuz kuralı) P2'de
 * Identity modülünde yazılır ve bu sınıfı değiştirir.
 */
class ViewerResolver
{
    public function resolve(SessionRef $s): ?Viewer
    {
        return null;
    }
}
