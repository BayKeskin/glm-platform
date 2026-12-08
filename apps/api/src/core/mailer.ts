import { Injectable, Logger } from '@nestjs/common';
import { config } from './config';

export type Message = { channel: 'email' | 'phone'; to: string; subject: string; body: string };

/** Kod ve bağlantı gönderimi. Gerçek e-posta/SMS sağlayıcısı bu soyutlamanın arkasına bağlanır. */
export abstract class Mailer {
  abstract send(m: Message): Promise<void>;
}

/** Geliştirme: iletiyi günlüğe yazar. Canlıda sağlayıcı yapılandırılmadıkça gönderim hata verir (kodlar günlüğe sızmaz). */
@Injectable()
export class DefaultMailer extends Mailer {
  private readonly log = new Logger('Posta');
  async send(m: Message): Promise<void> {
    if (config.isProduction) throw new Error('E-posta/SMS sağlayıcısı yapılandırılmadı');
    this.log.log(`${m.channel} → ${m.to} · ${m.subject}\n${m.body}`);
  }
}
