import type { Channel } from '@qlm/contracts';

export function ageOn(birth: Date, at = new Date()): number {
  let a = at.getUTCFullYear() - birth.getUTCFullYear();
  const m = at.getUTCMonth() - birth.getUTCMonth();
  if (m < 0 || (m === 0 && at.getUTCDate() < birth.getUTCDate())) a--;
  return a;
}

/** "ahmet@posta.com" → "a••••@posta.com"; "+905551112233" → "+90 5•• ••• •• 33". */
export function maskTarget(channel: Channel, target: string): string {
  if (channel === 'email') {
    const [u = '', d = ''] = target.split('@');
    return `${u.slice(0, 1)}${'•'.repeat(Math.max(3, u.length - 1))}@${d}`;
  }
  return `${target.slice(0, 3)} ${'•'.repeat(3)} ${'•'.repeat(3)} •• ${target.slice(-2)}`;
}

/** Telefonu E.164'e çevirir; çevrilemezse null. Ülke kodu yazılmamışsa bölgenin kodu (TR: +90) eklenir. */
export function normalizePhone(raw: string, regionCode: string): string | null {
  const digits = raw.replace(/[\s().-]/g, '');
  if (/^\+\d{8,15}$/.test(digits)) return digits;
  if (regionCode === 'TR') {
    const d = digits.replace(/^0/, '');
    if (/^5\d{9}$/.test(d)) return `+90${d}`;
  }
  return null;
}

export const normalizeEmail = (raw: string) => raw.trim().toLowerCase();

/** "Windows · Chrome" gibi kısa cihaz adı; ham kullanıcı aracısı saklanır ama gösterilmez. */
export function deviceLabel(ua: string | null): string {
  if (!ua) return 'Bilinmeyen cihaz';
  const os = /iPhone|iPad/.test(ua)
    ? 'iPhone'
    : /Android/.test(ua)
      ? 'Android'
      : /Windows/.test(ua)
        ? 'Windows'
        : /Mac OS/.test(ua)
          ? 'Mac'
          : /Linux/.test(ua)
            ? 'Linux'
            : 'Cihaz';
  const br = /Edg\//.test(ua)
    ? 'Edge'
    : /Firefox\//.test(ua)
      ? 'Firefox'
      : /Chrome\//.test(ua)
        ? 'Chrome'
        : /Safari\//.test(ua)
          ? 'Safari'
          : 'Tarayıcı';
  return `${os} · ${br}`;
}
