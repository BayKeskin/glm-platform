import { Body, Controller, Get, Param, Post, Query, UnauthorizedException } from '@nestjs/common';
import {
  type ApplicationsBoard,
  ApplicationVerdictBody,
  AssignShiftBody,
  CritiqueDecisionBody,
  type CritiqueQueue,
  HandoverBody,
  type Ok,
  type SampleResult,
  SecondReviewBody,
  type SecondReviewPage,
  SecondReviewQuery,
  type ShiftsPage,
  ShiftsQuery,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { uuid } from '../program/admin-base';
import { ApplicationsBoardService } from './applications-board.service';
import { CritiqueReviewService } from './critique-review.service';
import { SecondReviewService } from './second-review.service';
import { ShiftsService } from './shifts.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** Faz 2 yayın paneli: Y-09 ikinci inceleme, Y-11 vardiya, Y-13 başvuru değerlendirme. Görev denetimi servislerde. */
@Controller('v1/review')
export class Phase2ReviewController {
  constructor(
    private readonly applications: ApplicationsBoardService,
    private readonly second: SecondReviewService,
    private readonly shifts: ShiftsService,
    private readonly critiques: CritiqueReviewService,
  ) {}

  // ---- G4
  @Get('critiques')
  critiqueQueue(@Session() s: SessionRef): Promise<CritiqueQueue> {
    return this.critiques.queue(need(s));
  }
  @Post('critiques/:critiqueId/decision')
  critiqueDecide(
    @Param('critiqueId') id: string,
    @Body(new ZodPipe(CritiqueDecisionBody)) b: CritiqueDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.critiques.decide(need(s), uuid(id), b);
  }

  // ---- Y-13
  @Get('applications')
  applicationsList(@Session() s: SessionRef): Promise<ApplicationsBoard> {
    return this.applications.list(need(s));
  }
  @Post('applications/:applicationId/verdict')
  verdict(
    @Param('applicationId') id: string,
    @Body(new ZodPipe(ApplicationVerdictBody)) b: ApplicationVerdictBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.applications.verdict(need(s), uuid(id), b);
  }
  @Post('applications/:applicationId/recuse')
  recuse(@Param('applicationId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.applications.recuse(need(s), uuid(id));
  }

  // ---- Y-09
  @Get('second-reviews')
  secondPage(
    @Query(new ZodPipe(SecondReviewQuery)) q: SecondReviewQuery,
    @Session() s: SessionRef,
  ): Promise<SecondReviewPage> {
    return this.second.page(need(s), q.id);
  }
  @Post('second-reviews/sample')
  sample(@Session() s: SessionRef): Promise<SampleResult> {
    return this.second.sampleNow(need(s));
  }
  @Post('second-reviews/:id')
  secondSave(
    @Param('id') id: string,
    @Body(new ZodPipe(SecondReviewBody)) b: SecondReviewBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.second.save(need(s), uuid(id), b);
  }

  // ---- Y-11
  @Get('shifts')
  shiftsPage(
    @Query(new ZodPipe(ShiftsQuery)) q: ShiftsQuery,
    @Session() s: SessionRef,
  ): Promise<ShiftsPage> {
    return this.shifts.page(need(s), q.hafta);
  }
  @Post('shifts')
  assign(
    @Body(new ZodPipe(AssignShiftBody)) b: AssignShiftBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.shifts.assign(need(s), b);
  }
  @Post('shifts/:shiftId/cancel')
  cancel(@Param('shiftId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.shifts.cancel(need(s), id);
  }
  @Post('shifts/:shiftId/handover')
  handover(
    @Param('shiftId') id: string,
    @Body(new ZodPipe(HandoverBody)) b: HandoverBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.shifts.handover(need(s), id, b.reason);
  }
  @Post('shifts/:shiftId/backup')
  backup(@Param('shiftId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.shifts.backup(need(s), id);
  }
}
