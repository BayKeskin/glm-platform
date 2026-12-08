import {
  Body,
  Controller,
  Get,
  NotFoundException,
  Param,
  Post,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  AppealEscalateBody,
  type AppealList,
  AppealResultBody,
  type AppealReview,
  type BoardCase,
  BoardFinalizeBody,
  type BoardFinalizeResponse,
  type BoardList,
  BoardListQuery,
  BoardRecuseBody,
  BoardVoteBody,
  CommentBanBody,
  CommentDecisionBody,
  type CommentQueue,
  type Ok,
  type ReportQueue,
  ReportResolveBody,
  SafeguardingNoticeBody,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AppealReviewService } from './appeal-review.service';
import { BoardService } from './board.service';
import { CommentModerationService } from './comment-moderation.service';
import { ReportQueueService } from './report-queue.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};
/** Geçersiz kimlik veritabanına gitmeden 404 olur. */
const uuid = (v: string): string => {
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(v))
    throw new NotFoundException();
  return v;
};

/** Yayın paneli, dilim 7: Y-04, Y-05 (kurul), Y-06 (itiraz), Y-07 (yorum), Y-08 (şikâyet). Görev denetimi servislerde (403). */
@Controller('v1/review')
export class BoardController {
  constructor(
    private readonly board: BoardService,
    private readonly appeals: AppealReviewService,
    private readonly comments: CommentModerationService,
    private readonly reports: ReportQueueService,
  ) {}

  @Get('board')
  boardList(
    @Query(new ZodPipe(BoardListQuery)) q: BoardListQuery,
    @Session() s: SessionRef,
  ): Promise<BoardList> {
    return this.board.list(need(s), q);
  }

  @Get('board/:caseId')
  boardCase(@Param('caseId') id: string, @Session() s: SessionRef): Promise<BoardCase> {
    return this.board.get(need(s), uuid(id));
  }

  @Post('board/:caseId/vote')
  vote(
    @Param('caseId') id: string,
    @Body(new ZodPipe(BoardVoteBody)) b: BoardVoteBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.board.vote(need(s), uuid(id), b);
  }

  @Post('board/:caseId/recuse')
  recuse(
    @Param('caseId') id: string,
    @Body(new ZodPipe(BoardRecuseBody)) b: BoardRecuseBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.board.recuse(need(s), uuid(id), b);
  }

  @Post('board/:caseId/finalize')
  finalize(
    @Param('caseId') id: string,
    @Body(new ZodPipe(BoardFinalizeBody)) b: BoardFinalizeBody,
    @Session() s: SessionRef,
  ): Promise<BoardFinalizeResponse> {
    return this.board.finalize(need(s), uuid(id), b);
  }

  @Get('appeals')
  appealList(@Session() s: SessionRef): Promise<AppealList> {
    return this.appeals.list(need(s));
  }

  @Get('appeals/:appealId')
  appeal(@Param('appealId') id: string, @Session() s: SessionRef): Promise<AppealReview> {
    return this.appeals.get(need(s), uuid(id));
  }

  @Post('appeals/:appealId/result')
  appealResult(
    @Param('appealId') id: string,
    @Body(new ZodPipe(AppealResultBody)) b: AppealResultBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.appeals.result(need(s), uuid(id), b);
  }

  @Post('appeals/:appealId/escalate')
  appealEscalate(
    @Param('appealId') id: string,
    @Body(new ZodPipe(AppealEscalateBody)) b: AppealEscalateBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.appeals.escalate(need(s), uuid(id), b);
  }

  @Get('comments')
  commentQueue(@Session() s: SessionRef): Promise<CommentQueue> {
    return this.comments.queue(need(s));
  }

  @Post('comments/:commentId/decision')
  commentDecide(
    @Param('commentId') id: string,
    @Body(new ZodPipe(CommentDecisionBody)) b: CommentDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.decide(need(s), uuid(id), b);
  }

  @Post('comments/:commentId/ban')
  commentBan(
    @Param('commentId') id: string,
    @Body(new ZodPipe(CommentBanBody)) b: CommentBanBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.ban(need(s), uuid(id), b);
  }

  @Post('comments/:commentId/safeguarding')
  commentSafeguarding(
    @Param('commentId') id: string,
    @Body(new ZodPipe(SafeguardingNoticeBody)) b: SafeguardingNoticeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.safeguarding(need(s), uuid(id), b);
  }

  @Get('reports')
  reportQueue(@Session() s: SessionRef): Promise<ReportQueue> {
    return this.reports.queue(need(s));
  }

  @Post('reports/resolve')
  reportResolve(
    @Body(new ZodPipe(ReportResolveBody)) b: ReportResolveBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.reports.resolve(need(s), b);
  }
}
