import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { NotificationsController, NotifyController } from './notify.controller';
import { NotifyService } from './notify.service';

/**
 * Bildirim tercihleri (H-13), bildirim merkezi (O-13) ve kuyruk. Kuyruk çalışanı dakikada bir
 * vadesi gelen bildirimleri kademeli gönderir; ayrı bir çalışan sürecinde NOTIFY_WORKER=0 ile kapatılır.
 */
@Module({
  controllers: [NotifyController, NotificationsController],
  providers: [NotifyService],
  exports: [NotifyService],
})
export class NotifyModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  constructor(private readonly notify: NotifyService) {}
  onModuleInit() {
    if (!config.notifyWorker) return;
    this.timer = setInterval(() => {
      this.notify
        .dispatchDue()
        .catch((e) => new Logger('Bildirim').error(`Kuyruk çalışması başarısız: ${e}`));
    }, 60_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
