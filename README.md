# qLm Platform

qLm, yazar ve okur için edebiyat platformudur; Tefrika onun üzerinde çalışan yıllık temalı yazı programıdır.
Uygulama PHP 8.3 + Laravel 13 + MySQL/MariaDB ile yazılmıştır (`php/`) ve bir PHP barındırmasında (CyberPanel)
SSH'sız çalışır.

- Kurulum (CyberPanel ekranlarıyla): [docs/php-kurulum.md](docs/php-kurulum.md)
- Canlıya çıkış denetim listesi ve güvenlik ayarları: [docs/canliya-cikis.md](docs/canliya-cikis.md)
- Geliştirme kuralları: [CLAUDE.md](CLAUDE.md) ve [php/CLAUDE.md](php/CLAUDE.md)
- Geçiş planı ve dilim notları: [docs/php-gecis-plani.md](docs/php-gecis-plani.md) · Kararlar: [docs/kararlar.md](docs/kararlar.md)
- Tasarım tuvali: https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y

## Hızlı başlangıç

```bash
cd php && cp .env.example .env && composer install && php artisan key:generate
php artisan qlm:migrate --fresh && php artisan db:seed --class=DevSeeder
php artisan serve        # http://localhost:8000
```

Ana sayfa (O-01) örnek veriyle 12 Mart 2027 sayısını gösterir. Giriş yapmış görünüm için:
http://localhost:8000/dev/oturum?rumuz=serpil

Sürüm paketi: `scripts/php-paket.sh <sürüm>` ya da `php-v<sürüm>` etiketi (GitHub Actions zip'i Releases'a koyar; sürüm önce arayüzden açıldıysa zip ona eklenir. Var olan bir etiket için: Actions > PHP > Run workflow).
