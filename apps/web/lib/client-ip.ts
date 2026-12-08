import { isIP } from 'node:net';
import { headers } from 'next/headers';

/**
 * Ziyaretçinin IP adresi: yalnızca TRUST_CLOUDFLARE=1 iken ve Cloudflare'in koyduğu CF-Connecting-IP
 * başlığından okunur. Sunucu yalnızca Cloudflare'den trafik kabul etmiyorsa bu başlık uydurulabilir;
 * bu yüzden ayar kapalıyken hiç okunmaz (docs/canliya-cikis.md).
 */
export async function clientIp(): Promise<string | null> {
  if (process.env.TRUST_CLOUDFLARE !== '1') return null;
  const ip = (await headers()).get('cf-connecting-ip')?.trim() ?? '';
  return isIP(ip) ? ip : null;
}
