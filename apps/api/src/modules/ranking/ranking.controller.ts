import { Body, Controller, Get, Param, Post, Query, UnauthorizedException } from '@nestjs/common';
import {
  ExcludeDayBody,
  FlagResultBody,
  type ListAudit,
  ListAuditQuery,
  type Ok,
  type Recomputed,
  RecomputePublishBody,
  RerunBody,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AuditService } from './audit.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** K-08: liste denetimi ve hile incelemesi. */
@Controller('v1/admin')
export class RankingController {
  constructor(private readonly audit: AuditService) {}

  @Get('lists')
  page(
    @Query(new ZodPipe(ListAuditQuery)) q: ListAuditQuery,
    @Session() s: SessionRef,
  ): Promise<ListAudit> {
    return this.audit.page(need(s), q);
  }
  @Post('lists/rerun')
  rerun(@Body(new ZodPipe(RerunBody)) b: RerunBody, @Session() s: SessionRef): Promise<Ok> {
    return this.audit.rerun(need(s), b);
  }
  @Post('lists/:listId/recompute')
  recompute(@Param('listId') id: string, @Session() s: SessionRef): Promise<Recomputed> {
    return this.audit.recompute(need(s), id);
  }
  @Post('recomputes/:recomputeId/publish')
  publish(
    @Param('recomputeId') id: string,
    @Body(new ZodPipe(RecomputePublishBody)) b: RecomputePublishBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.audit.publishRecompute(need(s), id, b);
  }
  @Post('flags/:flagId/result')
  result(
    @Param('flagId') id: string,
    @Body(new ZodPipe(FlagResultBody)) b: FlagResultBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.audit.result(need(s), id, b);
  }
  @Post('flags/:flagId/invalidate-votes')
  invalidate(@Param('flagId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.audit.invalidateVotes(need(s), id);
  }
  @Post('flags/:flagId/board')
  board(@Param('flagId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.audit.toBoard(need(s), id);
  }
  @Post('excluded-days')
  exclude(
    @Body(new ZodPipe(ExcludeDayBody)) b: ExcludeDayBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.audit.excludeDay(need(s), b);
  }
}
