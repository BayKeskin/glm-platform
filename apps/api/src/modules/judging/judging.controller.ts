import {
  Body,
  Controller,
  Get,
  Param,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  AccuracyVerdictBody,
  AnnounceBody,
  type AnthologyAdmin,
  AnthologyBody,
  ApproveBody,
  type AwardsPage,
  ComputeBody,
  ContributorAdjustBody,
  type DataExportFile,
  DeclarationBody,
  type DeclarationPage,
  type DeclarationSearch,
  DeclarationSearchQuery,
  DeliveryBody,
  type DistributeResponse,
  type FinalPage,
  type JudgeHome,
  type JudgeWork,
  JudgeWorkQuery,
  MinutesBody,
  type MyResults,
  type Ok,
  PanelBody,
  ReasonBody,
  ReassignBody,
  RecusalDecisionBody,
  RecuseBody,
  type RecuseResponse,
  ResultAppealBody,
  type ResultBreakdown,
  type ResultsPage,
  RevokeAwardBody,
  RoundBody,
  type RoundsPage,
  ScoreBody,
  ScoreDraftBody,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AnthologyAdminService } from './anthology-admin.service';
import { AwardsService } from './awards.service';
import { DeclarationService } from './declaration.service';
import { JudgeService } from './judge.service';
import { ResultsService } from './results.service';
import { RoundsService } from './rounds.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** J-01…J-05, K-09…K-11, S-13. Görev denetimi servislerde (403); yönetim yazmaları denetim kaydına düşer. */
@Controller('v1')
export class JudgingController {
  constructor(
    private readonly decl: DeclarationService,
    private readonly judge: JudgeService,
    private readonly rounds: RoundsService,
    private readonly results: ResultsService,
    private readonly awards: AwardsService,
    private readonly anthologies: AnthologyAdminService,
  ) {}

  // ---- K-11 antoloji (E7)
  @Get('admin/seasons/:seasonId/anthologies')
  anthologyPage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<AnthologyAdmin> {
    return this.anthologies.page(need(s), id);
  }
  @Post('admin/seasons/:seasonId/anthologies')
  anthologyCreate(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(AnthologyBody)) b: AnthologyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.anthologies.create(need(s), id, b);
  }
  @Post('admin/anthologies/:anthologyId/printed')
  anthologyPrinted(@Param('anthologyId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.anthologies.printed(need(s), id);
  }
  @Get('admin/anthologies/:anthologyId/export')
  anthologyExport(
    @Param('anthologyId') id: string,
    @Session() s: SessionRef,
  ): Promise<DataExportFile> {
    return this.anthologies.export(need(s), id);
  }

  // ---- J-01
  @Get('judging/declaration')
  declaration(@Session() s: SessionRef): Promise<DeclarationPage> {
    return this.decl.page(need(s));
  }
  @Get('judging/declaration/search')
  declarationSearch(
    @Query(new ZodPipe(DeclarationSearchQuery)) q: DeclarationSearchQuery,
    @Session() s: SessionRef,
  ): Promise<DeclarationSearch> {
    return this.decl.search(need(s), q.q);
  }
  @Post('judging/declaration')
  sign(
    @Body(new ZodPipe(DeclarationBody)) b: DeclarationBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.decl.sign(need(s), b);
  }

  // ---- J-02…J-05
  @Get('judging')
  home(@Session() s: SessionRef): Promise<JudgeHome> {
    return this.judge.home(need(s));
  }
  @Get('judging/final')
  final(@Session() s: SessionRef): Promise<FinalPage> {
    return this.judge.final(need(s));
  }
  @Post('judging/final/:roundId/minutes')
  minutes(
    @Param('roundId') id: string,
    @Body(new ZodPipe(MinutesBody)) b: MinutesBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.judge.minutes(need(s), id, b);
  }
  @Get('judging/works/:blindCode')
  work(
    @Param('blindCode') code: string,
    @Query(new ZodPipe(JudgeWorkQuery)) q: JudgeWorkQuery,
    @Session() s: SessionRef,
  ): Promise<JudgeWork> {
    return this.judge.work(need(s), code, q.asama);
  }
  @Put('judging/works/:blindCode/draft')
  draft(
    @Param('blindCode') code: string,
    @Query(new ZodPipe(JudgeWorkQuery)) q: JudgeWorkQuery,
    @Body(new ZodPipe(ScoreDraftBody)) b: ScoreDraftBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.judge.draft(need(s), code, b, q.asama);
  }
  @Post('judging/works/:blindCode/score')
  score(
    @Param('blindCode') code: string,
    @Query(new ZodPipe(JudgeWorkQuery)) q: JudgeWorkQuery,
    @Body(new ZodPipe(ScoreBody)) b: ScoreBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.judge.submit(need(s), code, b, q.asama);
  }
  @Post('judging/works/:blindCode/recuse')
  recuse(
    @Param('blindCode') code: string,
    @Body(new ZodPipe(RecuseBody)) b: RecuseBody,
    @Session() s: SessionRef,
  ): Promise<RecuseResponse> {
    return this.judge.recuse(need(s), code, b);
  }

  // ---- K-09
  @Get('admin/seasons/:seasonId/judging')
  roundsPage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<RoundsPage> {
    return this.rounds.page(need(s), id);
  }
  @Post('admin/judging/rounds')
  roundSave(@Body(new ZodPipe(RoundBody)) b: RoundBody, @Session() s: SessionRef): Promise<Ok> {
    return this.rounds.save(need(s), b);
  }
  @Post('admin/judging/categories/:categoryId/panel')
  panel(
    @Param('categoryId') id: string,
    @Body(new ZodPipe(PanelBody)) b: PanelBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.panel(need(s), id, b);
  }
  @Post('admin/judging/categories/:categoryId/codes')
  codes(@Param('categoryId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.rounds.codes(need(s), id);
  }
  @Post('admin/judging/rounds/:roundId/distribute')
  distribute(@Param('roundId') id: string, @Session() s: SessionRef): Promise<DistributeResponse> {
    return this.rounds.distribute(need(s), id);
  }
  @Post('admin/judging/rounds/:roundId/open')
  open(@Param('roundId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.rounds.open(need(s), id);
  }
  @Post('admin/judging/rounds/:roundId/remind')
  remind(@Param('roundId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.rounds.remind(need(s), id);
  }
  @Post('admin/judging/rounds/:roundId/lock')
  lock(
    @Param('roundId') id: string,
    @Body(new ZodPipe(ReasonBody)) b: ReasonBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.lock(need(s), id, b);
  }
  @Post('admin/judging/assignments/:assignmentId/reassign')
  reassign(
    @Param('assignmentId') id: string,
    @Body(new ZodPipe(ReassignBody)) b: ReassignBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.reassign(need(s), id, b);
  }
  @Post('admin/judging/assignments/:assignmentId/unlock')
  unlock(
    @Param('assignmentId') id: string,
    @Body(new ZodPipe(ReasonBody)) b: ReasonBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.unlock(need(s), id, b);
  }
  @Post('admin/judging/assignments/:assignmentId/recusal')
  recusal(
    @Param('assignmentId') id: string,
    @Body(new ZodPipe(RecusalDecisionBody)) b: RecusalDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.recusal(need(s), id, b);
  }
  @Post('admin/judging/assignments/:assignmentId/accuracy')
  accuracy(
    @Param('assignmentId') id: string,
    @Body(new ZodPipe(AccuracyVerdictBody)) b: AccuracyVerdictBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rounds.accuracy(need(s), id, b);
  }

  // ---- K-10
  @Get('admin/seasons/:seasonId/results')
  resultsPage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<ResultsPage> {
    return this.results.page(need(s), id);
  }
  @Post('admin/results/appeals/:appealId')
  resultAppeal(
    @Param('appealId') id: string,
    @Body(new ZodPipe(ResultAppealBody)) b: ResultAppealBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.results.appeal(need(s), id, b);
  }
  @Post('admin/results/:categoryId/compute')
  compute(
    @Param('categoryId') id: string,
    @Body(new ZodPipe(ComputeBody)) b: ComputeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.results.compute(need(s), id, b);
  }
  @Post('admin/results/:categoryId/approve')
  approve(
    @Param('categoryId') id: string,
    @Body(new ZodPipe(ApproveBody)) b: ApproveBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.results.approve(need(s), id, b);
  }
  @Post('admin/results/:categoryId/announce')
  announce(
    @Param('categoryId') id: string,
    @Body(new ZodPipe(AnnounceBody)) b: AnnounceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.results.announce(need(s), id, b);
  }

  // ---- K-11
  @Get('admin/seasons/:seasonId/awards')
  awardsPage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<AwardsPage> {
    return this.awards.page(need(s), id);
  }
  @Post('admin/awards/:awardId/delivery')
  delivery(
    @Param('awardId') id: string,
    @Body(new ZodPipe(DeliveryBody)) b: DeliveryBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.awards.delivery(need(s), id, b);
  }
  @Post('admin/works/:workId/contributors/adjust')
  adjustContributors(
    @Param('workId') id: string,
    @Body(new ZodPipe(ContributorAdjustBody)) b: ContributorAdjustBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.awards.adjustShares(need(s), id, b);
  }
  @Post('admin/awards/:awardId/guardian-name')
  guardianName(@Param('awardId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.awards.guardianName(need(s), id);
  }
  @Post('admin/awards/:awardId/revoke')
  revoke(
    @Param('awardId') id: string,
    @Body(new ZodPipe(RevokeAwardBody)) b: RevokeAwardBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.awards.revoke(need(s), id, b);
  }

  // ---- S-13
  @Get('studio/works/:workId/result')
  breakdown(@Param('workId') id: string, @Session() s: SessionRef): Promise<ResultBreakdown> {
    return this.results.breakdown(need(s), id);
  }
  @Get('studio/results')
  mine(@Session() s: SessionRef): Promise<MyResults> {
    return this.results.mine(need(s));
  }
}
