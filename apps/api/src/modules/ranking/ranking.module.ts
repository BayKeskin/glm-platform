import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { ProgramModule } from '../program/program.module';
import { AuditService } from './audit.service';
import { ListService } from './list.service';
import { RankingController } from './ranking.controller';

/**
 * Günlük liste hesabı (E1) ve liste denetimi (E2, K-08). Çalışan 10 dakikada bir bakar; programın saat
 * diliminde sabah 06:00'dan sonra önceki günün listelerini üretir. RANKING_WORKER=0 ile kapatılır.
 */
@Module({
  imports: [ProgramModule],
  controllers: [RankingController],
  providers: [ListService, AuditService],
  exports: [ListService],
})
export class RankingModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  private busy = false;
  constructor(private readonly lists: ListService) {}
  onModuleInit() {
    if (!config.rankingWorker) return;
    this.timer = setInterval(() => {
      if (this.busy) return;
      this.busy = true;
      this.lists
        .tick()
        .catch((e) => new Logger('Liste').error(`Çalışma başarısız: ${e}`))
        .finally(() => {
          this.busy = false;
        });
    }, 600_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
