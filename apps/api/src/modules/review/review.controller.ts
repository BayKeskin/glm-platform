import { Body, Controller, Get, Post, Query, UnauthorizedException } from '@nestjs/common';
import { type Ok, ReportBody, type ReportContext, ReportContextQuery } from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { ReportService } from './report.service';

const need = <T>(s: T | null): T => {
  if (!s) throw new UnauthorizedException();
  return s;
};

@Controller('v1/reports')
export class ReviewController {
  constructor(private readonly reports: ReportService) {}

  /** O-09 */
  @Get('context')
  context(
    @Query(new ZodPipe(ReportContextQuery)) q: ReportContextQuery,
    @Session() s: SessionRef,
  ): Promise<ReportContext> {
    return this.reports.context(q, need(s).accountId);
  }

  @Post()
  create(@Body(new ZodPipe(ReportBody)) body: ReportBody, @Session() s: SessionRef): Promise<Ok> {
    return this.reports.create(body, need(s).accountId);
  }
}
