import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { NotifyModule } from '../notify/notify.module';
import { ReaderBase } from '../reader/reader-base';
import { AppealReviewService } from './appeal-review.service';
import { ApplicationsBoardService } from './applications-board.service';
import { BoardController } from './board.controller';
import { BoardService } from './board.service';
import { CommentModerationService } from './comment-moderation.service';
import { ContentActions } from './content-actions';
import { CritiqueReviewService } from './critique-review.service';
import { GuideService } from './guide.service';
import { MetricsService } from './metrics.service';
import { PanelController } from './panel.controller';
import { Phase2ReviewController } from './phase2.controller';
import { ReportService } from './report.service';
import { ReportQueueService } from './report-queue.service';
import { ReviewController } from './review.controller';
import { ReviewService } from './review.service';
import { ReviewBase } from './review-base';
import { ScreeningService } from './screening.service';
import { SecondReviewService } from './second-review.service';
import { ShiftsService } from './shifts.service';

/**
 * Yayın denetimi. Okurun şikâyeti (D5), ön tarama işçisi (C1), editör kuyruğu ve kararlar (C2, C3),
 * Yayın Rehberi (C10) ve göstergeler. Ön tarama çalışanı 20 sn'de bir kuyruğa bakar ve süresi dolan
 * editör kilitlerini düşürür; ayrı bir süreçte SCREENING_WORKER=0 ile kapatılır.
 */
@Module({
  imports: [NotifyModule],
  controllers: [ReviewController, PanelController, BoardController, Phase2ReviewController],
  providers: [
    ReaderBase,
    ReportService,
    ReviewBase,
    ReviewService,
    GuideService,
    MetricsService,
    ScreeningService,
    ContentActions,
    AppealReviewService,
    BoardService,
    CommentModerationService,
    ReportQueueService,
    ApplicationsBoardService,
    SecondReviewService,
    ShiftsService,
    CritiqueReviewService,
  ],
  exports: [ScreeningService, ReviewBase],
})
export class ReviewModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  private busy = false;
  constructor(
    private readonly screening: ScreeningService,
    private readonly base: ReviewBase,
    private readonly second: SecondReviewService,
    private readonly shifts: ShiftsService,
  ) {}
  onModuleInit() {
    if (!config.screeningWorker) return;
    this.timer = setInterval(() => {
      if (this.busy) return;
      this.busy = true;
      Promise.all([
        this.screening.runDue(),
        this.base.releaseStale(),
        // C8 haftalık ikinci inceleme örneklemi ve F3 vardiyaya gelmeyen editör (saatte / beş dakikada bir bakar)
        this.second.sampleIfDue(),
        this.shifts.noShowTick(),
      ])
        .catch((e) => new Logger('Denetim').error(`Çalışma başarısız: ${e}`))
        .finally(() => {
          this.busy = false;
        });
    }, 20_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
