import { Module } from '@nestjs/common';
import { NotifyModule } from '../notify/notify.module';
import { ProgramModule } from '../program/program.module';
import { AnthologyAdminService } from './anthology-admin.service';
import { AwardsService } from './awards.service';
import { DeclarationService } from './declaration.service';
import { JudgeService } from './judge.service';
import { JudgingController } from './judging.controller';
import { JudgingBase } from './judging-base';
import { ResultsService } from './results.service';
import { RoundsService } from './rounds.service';

/**
 * Hakemlik ve sonuç (E3…E6): beyan ve kör puanlama (J-01…J-05), tur yönetimi (K-09), sonuç hesabı ve ilanı
 * (K-10), ödüller (K-11), yazarın puan dökümü (S-13). Okur tarafındaki ilan (O-15) okur modülündedir.
 */
@Module({
  imports: [ProgramModule, NotifyModule],
  controllers: [JudgingController],
  providers: [
    JudgingBase,
    DeclarationService,
    JudgeService,
    RoundsService,
    ResultsService,
    AwardsService,
    AnthologyAdminService,
  ],
})
export class JudgingModule {}
