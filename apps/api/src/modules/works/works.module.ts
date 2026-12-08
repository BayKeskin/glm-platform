import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { DefaultMailer, Mailer } from '../../core/mailer';
import { IdentityModule } from '../identity/identity.module';
import { NotifyModule } from '../notify/notify.module';
import { AnthologyService } from './anthology.service';
import { AppealService } from './appeal.service';
import { ApplicationsService } from './applications.service';
import { AuthorCommentsService } from './author-comments.service';
import { CalendarService } from './calendar.service';
import { ContributorsService } from './contributors.service';
import { CritiqueService } from './critique.service';
import { DraftService } from './draft.service';
import { LittlePensService } from './little-pens.service';
import { MediaService } from './media.service';
import { Phase2WorksController } from './phase2.controller';
import { Phase3WorksController } from './phase3.controller';
import { RetireService } from './retire.service';
import { ReviewStatusService } from './review-status.service';
import { StatsService } from './stats.service';
import { StudioService } from './studio.service';
import { SubmitService } from './submit.service';
import { TranslationService } from './translation.service';
import { WorksController } from './works.controller';
import { WorksBase } from './works-base';

/**
 * Yazar stüdyosu: eser başlatma (B1), bölüm yazma ve gönderme (B2, B3), düzenli yayın (B6), beyan güncelleme (B13).
 * Zamanlı gönderim çalışanı dakikada bir saati gelen bölümleri gönderir; ayrı bir süreçte STUDIO_WORKER=0 ile kapatılır.
 * Bu modül yazarın kendi eserini okur; okur tarafının ReaderView kuralı burada geçerli değildir.
 */
@Module({
  imports: [IdentityModule, NotifyModule],
  controllers: [WorksController, Phase2WorksController, Phase3WorksController],
  providers: [
    WorksBase,
    StudioService,
    DraftService,
    SubmitService,
    CalendarService,
    ReviewStatusService,
    StatsService,
    AuthorCommentsService,
    AppealService,
    RetireService,
    ApplicationsService,
    AnthologyService,
    LittlePensService,
    TranslationService,
    MediaService,
    ContributorsService,
    CritiqueService,
    { provide: Mailer, useClass: DefaultMailer },
  ],
  exports: [SubmitService],
})
export class WorksModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  constructor(
    private readonly submits: SubmitService,
    private readonly translations: TranslationService,
    private readonly media: MediaService,
  ) {}
  onModuleInit() {
    if (!config.studioWorker) return;
    this.timer = setInterval(() => {
      this.submits
        .runDue()
        .catch((e) => new Logger('Gönderim').error(`Zamanlı gönderim çalışması başarısız: ${e}`));
      this.translations
        .lapseDue()
        .catch((e) => new Logger('Çeviri').error(`Üstlenme süresi kontrolü başarısız: ${e}`));
      this.media
        .processDue()
        .catch((e) => new Logger('Medya').error(`Bekleyen dosya işleme başarısız: ${e}`));
    }, 60_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
