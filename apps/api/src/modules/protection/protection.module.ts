import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { DefaultMailer, Mailer } from '../../core/mailer';
import { NotifyModule } from '../notify/notify.module';
import { ProgramModule } from '../program/program.module';
import { ContentActions } from '../review/content-actions';
import { AuditLogService } from './audit-log.service';
import { CopyrightService } from './copyright.service';
import { DataRequestsService } from './data-requests.service';
import { ProtectionController } from './protection.controller';
import { SafeguardingService } from './safeguarding.service';
import { SanctionsService } from './sanctions.service';

/**
 * Koruma ve kayıt (F6, F7, C7): koruma vakaları (K-12), veri talepleri ve telif (K-13), yaptırımlar (K-14),
 * denetim kaydı (K-15). Çalışan dakikada bir acil koruma vakasını yükseltir ve süresi biten askıyı kaldırır;
 * PROTECTION_WORKER=0 ile kapatılır.
 */
@Module({
  imports: [ProgramModule, NotifyModule],
  controllers: [ProtectionController],
  providers: [
    SafeguardingService,
    DataRequestsService,
    CopyrightService,
    SanctionsService,
    AuditLogService,
    ContentActions,
    { provide: Mailer, useClass: DefaultMailer },
  ],
})
export class ProtectionModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  private busy = false;
  constructor(
    private readonly safeguarding: SafeguardingService,
    private readonly sanctions: SanctionsService,
  ) {}
  onModuleInit() {
    if (!config.protectionWorker) return;
    this.timer = setInterval(() => {
      if (this.busy) return;
      this.busy = true;
      Promise.all([this.safeguarding.escalateDue(), this.sanctions.expireDue()])
        .catch((e) => new Logger('Koruma').error(`Çalışma başarısız: ${e}`))
        .finally(() => {
          this.busy = false;
        });
    }, 60_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
