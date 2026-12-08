import { timingSafeEqual } from 'node:crypto';
import { isIP } from 'node:net';
import { createParamDecorator, type ExecutionContext } from '@nestjs/common';
import type { Request } from 'express';
import { config } from './config';

const same = (a: string, b: string) => {
  const x = Buffer.from(a);
  const y = Buffer.from(b);
  return x.length === y.length && timingSafeEqual(x, y);
};

/**
 * İsteğin ziyaretçi IP'si. Web sunucusu (Cloudflare'in CF-Connecting-IP başlığından okuyup) x-qlm-client-ip
 * ile iletir; bu başlık yalnızca iç anahtar (x-qlm-internal) doğruysa kabul edilir. Aksi halde bağlantının
 * kendi adresi döner. Hız sınırı Cloudflare'dedir; bu değer günlük ve ileride hesap dışı sınırlar içindir.
 */
export function clientIp(
  h: Record<string, string | string[] | undefined>,
  remote: string | undefined,
  key = config.internalApiKey,
): string | null {
  const given = h['x-qlm-client-ip'];
  const auth = h['x-qlm-internal'];
  if (key && typeof given === 'string' && typeof auth === 'string' && same(auth, key)) {
    const ip = given.trim();
    if (isIP(ip)) return ip;
  }
  return remote ?? null;
}

/** Denetleyicide: login(@ClientIp() ip: string | null) */
export const ClientIp = createParamDecorator((_: unknown, ctx: ExecutionContext) => {
  const req = ctx.switchToHttp().getRequest<Request>();
  return clientIp(req.headers, req.socket.remoteAddress);
});
