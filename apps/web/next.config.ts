import type { NextConfig } from 'next';
import createNextIntlPlugin from 'next-intl/plugin';

// Kök dizindeki .env dosyası (API_URL, DEV_AUTH) web için de geçerlidir.
try {
  process.loadEnvFile(new URL('../../.env', import.meta.url));
} catch {
  // .env yoksa ortam değişkenleri ya da varsayılanlar kullanılır
}

const withNextIntl = createNextIntlPlugin('./i18n/request.ts');

const config: NextConfig = {
  transpilePackages: ['@qlm/ui'],
  reactStrictMode: true,
  poweredByHeader: false,
  // Kurulum paketi (deploy/Dockerfile) tek başına çalışan çıktı ister; geliştirmede kapalı.
  ...(process.env.NEXT_STANDALONE === '1'
    ? {
        output: 'standalone' as const,
        outputFileTracingRoot: new URL('../..', import.meta.url).pathname,
      }
    : {}),
  // Ortak kimlik (G5): sağlayıcının protokol uçları (/oidc/auth, /oidc/token, /oidc/jwks …) API'dedir; tarayıcı yalnızca
  // web'i görür. Etkileşim sayfası /oidc/etkilesim/[uid] web'in kendi sayfasıdır: devingen sayfa yolları yönlendirmeden
  // sonra eşlendiği için bu yol yönlendirmeden açıkça çıkarılır.
  async rewrites() {
    const api = process.env.API_URL ?? 'http://localhost:4000';
    return [{ source: '/oidc/:path((?!etkilesim/).*)', destination: `${api}/oidc/:path` }];
  },
};

export default withNextIntl(config);
