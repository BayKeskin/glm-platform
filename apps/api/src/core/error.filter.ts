import { randomUUID } from 'node:crypto';
import {
  type ArgumentsHost,
  Catch,
  type ExceptionFilter,
  HttpException,
  Logger,
} from '@nestjs/common';
import type { ApiError } from '@qlm/contracts';
import type { Response } from 'express';

const messages: Record<number, string> = {
  400: 'Gönderilen bilgilerde bir sorun var. Alanları gözden geçirip yeniden deneyin.',
  401: 'Bu işlem için giriş yapmanız gerekiyor.',
  403: 'Bu sayfayı görme yetkiniz yok.',
  404: 'Aradığınız sayfa bulunamadı.',
  409: 'Bu işlem şu anda yapılamıyor. Sayfayı yenileyip yeniden deneyin.',
  429: 'Çok fazla deneme yapıldı. Biraz bekleyip yeniden deneyin.',
};

/** Bütün hatalar sözleşmedeki ApiError biçiminde döner; beklenmeyen hatada olay numarası verilir. */
@Catch()
export class ErrorFilter implements ExceptionFilter {
  private readonly log = new Logger('Hata');
  catch(err: unknown, host: ArgumentsHost) {
    const res = host.switchToHttp().getResponse<Response>();
    if (err instanceof HttpException) {
      const status = err.getStatus();
      const r = err.getResponse() as {
        code?: string;
        fields?: Record<string, string>;
        message?: string;
      };
      const body: ApiError = {
        error: {
          code: r.code ?? (status === 404 ? 'not_found' : status === 403 ? 'forbidden' : 'error'),
          message: r.message ?? messages[status] ?? 'Bir sorun oluştu.',
          fields: r.fields,
        },
      };
      res.status(status).json(body);
      return;
    }
    const incident = randomUUID().slice(0, 8);
    this.log.error(`olay ${incident}`, err instanceof Error ? err.stack : String(err));
    const body: ApiError = {
      error: {
        code: 'internal',
        message: 'Bir sorun oluştu. Biraz sonra yeniden deneyin.',
        incident,
      },
    };
    res.status(500).json(body);
  }
}
