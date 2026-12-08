import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { NotifyModule } from '../notify/notify.module';
import { AdminBase } from './admin-base';
import { AnalyticsService } from './analytics.service';
import { DashboardService } from './dashboard.service';
import { LanguagesService } from './languages.service';
import { LegalService } from './legal.service';
import { Phase2ProgramController } from './phase2.controller';
import { ProgramController } from './program.controller';
import { RulesService } from './rules.service';
import { ScriptureService } from './scripture.service';
import { SeasonService } from './season.service';
import { ThemeService } from './theme.service';
import { WorkshopService } from './workshop.service';

/**
 * Program ve sezon yönetimi (F1, F5, F8). Takvim çalışanı dakikada bir sınırı geçen sezonu bir sonraki
 * döneme geçirir ve okur döneminde "tamamlanmadı" eserleri işler (B7); SEASON_WORKER=0 ile kapatılır.
 */
@Module({
  imports: [NotifyModule],
  controllers: [ProgramController, Phase2ProgramController],
  providers: [
    AdminBase,
    DashboardService,
    SeasonService,
    ThemeService,
    RulesService,
    LegalService,
    ScriptureService,
    WorkshopService,
    LanguagesService,
    AnalyticsService,
  ],
  exports: [AdminBase, SeasonService, RulesService],
})
export class ProgramModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  private busy = false;
  constructor(private readonly seasons: SeasonService) {}
  onModuleInit() {
    if (!config.seasonWorker) return;
    this.timer = setInterval(() => {
      if (this.busy) return;
      this.busy = true;
      this.seasons
        .advanceDue()
        .catch((e) => new Logger('Sezon').error(`Takvim çalışması başarısız: ${e}`))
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
