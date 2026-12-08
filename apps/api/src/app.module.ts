import { type MiddlewareConsumer, Module, type NestModule } from '@nestjs/common';
import { SessionMiddleware } from './core/auth';
import { DbModule } from './core/db.module';
import { AiModule } from './modules/ai/ai.module';
import { HealthController } from './modules/health/health.controller';
import { IdentityModule } from './modules/identity/identity.module';
import { JudgingModule } from './modules/judging/judging.module';
import { NotifyModule } from './modules/notify/notify.module';
import { ProgramModule } from './modules/program/program.module';
import { ProtectionModule } from './modules/protection/protection.module';
import { RankingModule } from './modules/ranking/ranking.module';
import { ReaderModule } from './modules/reader/reader.module';
import { ReviewModule } from './modules/review/review.module';
import { RolesModule } from './modules/roles/roles.module';
import { SearchModule } from './modules/search/search.module';
import { WorksModule } from './modules/works/works.module';

@Module({
  imports: [
    DbModule,
    AiModule,
    IdentityModule,
    JudgingModule,
    NotifyModule,
    ProgramModule,
    ProtectionModule,
    RankingModule,
    ReaderModule,
    ReviewModule,
    RolesModule,
    SearchModule,
    WorksModule,
  ],
  controllers: [HealthController],
  providers: [SessionMiddleware],
})
export class AppModule implements NestModule {
  configure(consumer: MiddlewareConsumer) {
    consumer.apply(SessionMiddleware).forRoutes('*path');
  }
}
