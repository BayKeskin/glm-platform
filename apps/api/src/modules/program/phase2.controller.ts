import { Body, Controller, Get, Param, Post, Query, UnauthorizedException } from '@nestjs/common';
import {
  type AnalyticsPage,
  AnalyticsQuery,
  AttendanceBody,
  type DataExportFile,
  LanguageBody,
  LanguageCheckBody,
  LanguageOpenBody,
  type LanguagesPage,
  type Ok,
  RegionBody,
  type RegisterResult,
  WorkshopBody,
  WorkshopCancelBody,
  WorkshopRecordingBody,
  type WorkshopsAdmin,
  type WorkshopsPage,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AnalyticsService } from './analytics.service';
import { LanguagesService } from './languages.service';
import { WorkshopService } from './workshop.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** Faz 2 program uçları: O-17 ve K-18 atölyeler, K-07 dil ve bölge, K-16 analiz. Görev denetimi servislerde. */
@Controller('v1')
export class Phase2ProgramController {
  constructor(
    private readonly workshops: WorkshopService,
    private readonly languages: LanguagesService,
    private readonly analytics: AnalyticsService,
  ) {}

  // ---- O-17
  @Get('workshops')
  list(@Session() s: SessionRef): Promise<WorkshopsPage> {
    return this.workshops.list(s?.accountId ?? null);
  }
  @Post('workshops/:workshopId/register')
  register(@Param('workshopId') id: string, @Session() s: SessionRef): Promise<RegisterResult> {
    return this.workshops.register(need(s), id);
  }
  @Post('workshops/:workshopId/unregister')
  unregister(@Param('workshopId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.workshops.unregister(need(s), id);
  }

  // ---- K-18
  @Get('admin/workshops')
  admin(@Session() s: SessionRef): Promise<WorkshopsAdmin> {
    return this.workshops.admin(need(s));
  }
  @Post('admin/workshops')
  create(@Body(new ZodPipe(WorkshopBody)) b: WorkshopBody, @Session() s: SessionRef): Promise<Ok> {
    return this.workshops.create(need(s), b);
  }
  @Post('admin/workshops/:workshopId/cancel')
  cancel(
    @Param('workshopId') id: string,
    @Body(new ZodPipe(WorkshopCancelBody)) b: WorkshopCancelBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.workshops.cancel(need(s), id, b.reason);
  }
  @Post('admin/workshops/:workshopId/recording')
  recording(
    @Param('workshopId') id: string,
    @Body(new ZodPipe(WorkshopRecordingBody)) b: WorkshopRecordingBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.workshops.recording(need(s), id, b.url);
  }
  @Post('admin/workshops/:workshopId/attendance')
  attendance(
    @Param('workshopId') id: string,
    @Body(new ZodPipe(AttendanceBody)) b: AttendanceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.workshops.attendance(need(s), id, b);
  }
  @Post('admin/workshops/:workshopId/complete')
  complete(@Param('workshopId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.workshops.complete(need(s), id);
  }

  // ---- K-07
  @Get('admin/languages')
  languagesPage(@Session() s: SessionRef): Promise<LanguagesPage> {
    return this.languages.page(need(s));
  }
  @Post('admin/languages')
  saveLanguage(
    @Body(new ZodPipe(LanguageBody)) b: LanguageBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.languages.saveLanguage(need(s), b);
  }
  @Post('admin/languages/:code/checks')
  languageCheck(
    @Param('code') code: string,
    @Body(new ZodPipe(LanguageCheckBody)) b: LanguageCheckBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.languages.check(need(s), code, b);
  }
  @Post('admin/languages/:code/open')
  languageOpen(
    @Param('code') code: string,
    @Body(new ZodPipe(LanguageOpenBody)) b: LanguageOpenBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.languages.open(need(s), code, b);
  }
  @Post('admin/regions')
  saveRegion(@Body(new ZodPipe(RegionBody)) b: RegionBody, @Session() s: SessionRef): Promise<Ok> {
    return this.languages.saveRegion(need(s), b);
  }
  @Post('admin/regions/:code/open')
  openRegion(@Param('code') code: string, @Session() s: SessionRef): Promise<Ok> {
    return this.languages.openRegion(need(s), code);
  }

  // ---- K-16
  @Get('admin/analytics')
  analyticsPage(
    @Query(new ZodPipe(AnalyticsQuery)) q: AnalyticsQuery,
    @Session() s: SessionRef,
  ): Promise<AnalyticsPage> {
    return this.analytics.page(need(s), q);
  }
  @Get('admin/analytics/export')
  analyticsExport(
    @Query(new ZodPipe(AnalyticsQuery)) q: AnalyticsQuery,
    @Session() s: SessionRef,
  ): Promise<DataExportFile> {
    return this.analytics.export(need(s), q);
  }
  @Post('admin/analytics/questions')
  questionExport(@Session() s: SessionRef): Promise<DataExportFile> {
    return this.analytics.exportQuestions(need(s));
  }
}
