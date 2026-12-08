import type { OidcScope } from '@qlm/contracts';

/** İzin ekranında kullanıcıya gösterilen sade açıklamalar (sürüm değişince `CONSENT_TEXT_VERSION` artar). */
export const CONSENT_TEXT_VERSION = '1';

export const SCOPE_LABEL: Record<OidcScope, string> = {
  openid: 'Hesabınızın bu uygulamaya özel kimliği (başka uygulamalarla eşleştirilemez)',
  nickname: 'Rumuzunuz',
  email: 'E-posta adresiniz',
  age_band: 'Yaş aralığınız (10-12, 13-17 ya da 18+); doğum tarihiniz paylaşılmaz',
  offline_access: 'Siz çevrimdışıyken de bu uygulamanın erişimini sürdürmesi',
  'competition_record:read': 'Yarışma kaydınız: eserleriniz, durumları ve sonuçları',
};

/** 18 yaş altı hesaplara yalnızca bu kapsamlar verilebilir (e-posta ve kayıt verisi hiçbir zaman). */
export const MINOR_SCOPES: readonly OidcScope[] = ['openid', 'nickname', 'age_band'];

export function ageBand(age: number): '10-12' | '13-17' | '18+' {
  return age >= 18 ? '18+' : age >= 13 ? '13-17' : '10-12';
}
