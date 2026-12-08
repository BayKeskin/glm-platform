import { HttpException } from '@nestjs/common';

/** Kullanıcıya gösterilen iki cümlelik hata: ne oldu + ne yapılabilir. ErrorFilter ApiError biçimine çevirir. */
export function apiError(
  status: number,
  code: string,
  message: string,
  fields?: Record<string, string>,
): HttpException {
  return new HttpException({ code, message, fields }, status);
}
