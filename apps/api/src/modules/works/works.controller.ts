import {
  Body,
  Controller,
  Delete,
  Get,
  NotFoundException,
  Param,
  ParseIntPipe,
  Patch,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  AppealBody,
  type AppealForm,
  type AuthorComments,
  AuthorCommentsQuery,
  type AuthorReviewStatus,
  CreateWorkBody,
  type CreateWorkResponse,
  type EditorState,
  type Ok,
  PatchWorkBody,
  ReplyBody,
  RetireBody,
  type RetireContext,
  type RetireResponse,
  SaveDraftBody,
  type SaveDraftResponse,
  ScheduleBody,
  ScriptureQuery,
  type ScriptureResults,
  StatsQuery,
  type StudioHome,
  type StudioWork,
  SubmitBody,
  type SubmitCheck,
  type SubmitResponse,
  TypoFixBody,
  type TypoFixState,
  type WizardOptions,
  type WorkCalendar,
  type WorkStats,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AppealService } from './appeal.service';
import { AuthorCommentsService } from './author-comments.service';
import { CalendarService } from './calendar.service';
import { DraftService } from './draft.service';
import { RetireService } from './retire.service';
import { ReviewStatusService } from './review-status.service';
import { StatsService } from './stats.service';
import { StudioService } from './studio.service';
import { SubmitService } from './submit.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** Yazar stüdyosu: S-01 … S-05, S-08. Her uç nokta oturumdaki yazarın kendi eseriyle sınırlıdır. */
@Controller('v1/studio')
export class WorksController {
  constructor(
    private readonly studio: StudioService,
    private readonly drafts: DraftService,
    private readonly submits: SubmitService,
    private readonly calendars: CalendarService,
    private readonly reviews: ReviewStatusService,
    private readonly stats: StatsService,
    private readonly comments: AuthorCommentsService,
    private readonly appeals: AppealService,
    private readonly retires: RetireService,
  ) {}

  @Get()
  home(@Session() s: SessionRef): Promise<StudioHome> {
    return this.studio.home(need(s));
  }

  @Get('options')
  options(@Session() s: SessionRef): Promise<WizardOptions> {
    return this.studio.options(need(s));
  }

  @Get('scripture')
  scripture(
    @Query(new ZodPipe(ScriptureQuery)) q: ScriptureQuery,
    @Session() s: SessionRef,
  ): Promise<ScriptureResults> {
    need(s);
    return this.drafts.scripture(q);
  }

  @Post('works')
  create(
    @Body(new ZodPipe(CreateWorkBody)) b: CreateWorkBody,
    @Session() s: SessionRef,
  ): Promise<CreateWorkResponse> {
    return this.studio.create(need(s), b);
  }

  @Get('works/:workId')
  work(@Param('workId') id: string, @Session() s: SessionRef): Promise<StudioWork> {
    return this.studio.work(need(s), uuid(id));
  }

  @Patch('works/:workId')
  patch(
    @Param('workId') id: string,
    @Body(new ZodPipe(PatchWorkBody)) b: PatchWorkBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.studio.patch(need(s), uuid(id), b);
  }

  @Get('works/:workId/calendar')
  calendar(@Param('workId') id: string, @Session() s: SessionRef): Promise<WorkCalendar> {
    return this.calendars.calendar(need(s), uuid(id));
  }

  @Get('works/:workId/parts/:partNo')
  editor(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<EditorState> {
    return this.drafts.state(need(s), uuid(id), n);
  }

  @Put('works/:workId/parts/:partNo/draft')
  saveDraft(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Body(new ZodPipe(SaveDraftBody)) b: SaveDraftBody,
    @Session() s: SessionRef,
  ): Promise<SaveDraftResponse> {
    return this.drafts.save(need(s), uuid(id), n, b);
  }

  @Delete('works/:workId/parts/:partNo')
  deleteDraft(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.drafts.remove(need(s), uuid(id), n);
  }

  @Get('works/:workId/parts/:partNo/submit')
  submitCheck(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<SubmitCheck> {
    return this.submits.check(need(s), uuid(id), n);
  }

  @Post('works/:workId/parts/:partNo/submit')
  submit(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Body(new ZodPipe(SubmitBody)) b: SubmitBody,
    @Session() s: SessionRef,
  ): Promise<SubmitResponse> {
    return this.submits.submit(need(s), uuid(id), n, b);
  }

  @Post('works/:workId/parts/:partNo/withdraw')
  withdraw(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.submits.withdraw(need(s), uuid(id), n);
  }

  /** S-06 */
  @Get('works/:workId/parts/:partNo/review')
  reviewStatus(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<AuthorReviewStatus> {
    return this.reviews.status(need(s), uuid(id), n);
  }

  /** S-07 */
  @Get('works/:workId/parts/:partNo/typo-fix')
  typoFix(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<TypoFixState> {
    return this.reviews.typoFix(need(s), uuid(id), n);
  }

  @Post('works/:workId/parts/:partNo/typo-fix')
  submitTypoFix(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Body(new ZodPipe(TypoFixBody)) b: TypoFixBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.reviews.submitTypoFix(need(s), uuid(id), n, b);
  }

  @Put('works/:workId/parts/:partNo/schedule')
  reschedule(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Body(new ZodPipe(ScheduleBody)) b: ScheduleBody,
    @Session() s: SessionRef,
  ): Promise<SubmitResponse> {
    return this.submits.reschedule(need(s), uuid(id), n, b);
  }

  @Delete('works/:workId/parts/:partNo/schedule')
  cancelSchedule(
    @Param('workId') id: string,
    @Param('partNo', ParseIntPipe) n: number,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.submits.cancelSchedule(need(s), uuid(id), n);
  }

  // ---- dilim 7: S-09, S-10, S-11, S-15
  @Get('works/:workId/stats')
  workStats(
    @Param('workId') workId: string,
    @Query(new ZodPipe(StatsQuery)) q: StatsQuery,
    @Session() s: SessionRef,
  ): Promise<WorkStats> {
    return this.stats.stats(need(s), uuid(workId), q);
  }

  @Get('comments')
  authorComments(
    @Query(new ZodPipe(AuthorCommentsQuery)) q: AuthorCommentsQuery,
    @Session() s: SessionRef,
  ): Promise<AuthorComments> {
    return this.comments.list(need(s), q);
  }

  @Post('comments/:commentId/reply')
  reply(
    @Param('commentId') id: string,
    @Body(new ZodPipe(ReplyBody)) b: ReplyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.reply(need(s), uuid(id), b);
  }

  @Post('comments/:commentId/hide-commenter')
  hideCommenter(@Param('commentId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.comments.hideCommenter(need(s), uuid(id));
  }

  @Get('appeals/:subjectId')
  appealForm(@Param('subjectId') id: string, @Session() s: SessionRef): Promise<AppealForm> {
    return this.appeals.form(need(s), uuid(id));
  }

  @Post('appeals/:subjectId')
  appealFile(
    @Param('subjectId') id: string,
    @Body(new ZodPipe(AppealBody)) b: AppealBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.appeals.file(need(s), uuid(id), b);
  }

  @Post('appeals/:subjectId/withdraw')
  appealWithdraw(@Param('subjectId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.appeals.withdraw(need(s), uuid(id));
  }

  @Get('works/:workId/retire')
  retireContext(@Param('workId') id: string, @Session() s: SessionRef): Promise<RetireContext> {
    return this.retires.context(need(s), uuid(id));
  }

  @Post('works/:workId/retire')
  retire(
    @Param('workId') id: string,
    @Body(new ZodPipe(RetireBody)) b: RetireBody,
    @Session() s: SessionRef,
  ): Promise<RetireResponse> {
    return this.retires.retire(need(s), uuid(id), b);
  }
}

/** Geçersiz kimlik veritabanına gitmeden 404 olur. */
function uuid(v: string): string {
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(v))
    throw new NotFoundException();
  return v;
}
