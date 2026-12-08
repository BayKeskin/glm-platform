import {
  Body,
  Controller,
  Delete,
  Get,
  Param,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  type ArchivePage,
  ArchiveQuery,
  type AuthorPage,
  type BadgesPage,
  CommentBody,
  type CommentsPage,
  Corner,
  CornerPage,
  CornerQuery,
  type HomeIssue,
  HomeQuery,
  IsoDate,
  type LibraryPage,
  ListPage,
  ListQuery,
  type LittlePensPage,
  LittlePensQuery,
  type Ok,
  type PartMediaList,
  PartPage,
  ProgressBody,
  type ProgressResponse,
  type PublicResults,
  ReadingBreak,
  ResultsQuery,
  ThemePage,
  Uuid,
  VoteBody,
  type VoteView,
  type WorkCritiques,
  WorkPage,
  type WorkTranslation,
} from '@qlm/contracts';
import { z } from 'zod';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { ArchiveService } from './archive.service';
import { AuthorService } from './author.service';
import { BadgeService } from './badge.service';
import { CommentService } from './comment.service';
import { DiscoveryService } from './discovery.service';
import { HomeService } from './home.service';
import { Phase3ReaderService } from './phase3.service';
import { ProgressService } from './progress.service';
import { ReaderBase } from './reader-base';
import { ResultsService } from './results.service';
import { ShelfService } from './shelf.service';
import { VoteService } from './vote.service';
import { WorkService } from './work.service';

const PartNo = z.coerce.number().int().positive();
const PenName = z.string().min(1).max(60);
const ok: Ok = { ok: true };
const need = <T>(s: T | null): T => {
  if (!s) throw new UnauthorizedException();
  return s;
};

@Controller('v1')
export class ReaderController {
  constructor(
    private readonly base: ReaderBase,
    private readonly home: HomeService,
    private readonly discovery: DiscoveryService,
    private readonly works: WorkService,
    private readonly progress: ProgressService,
    private readonly votes: VoteService,
    private readonly comments: CommentService,
    private readonly shelf: ShelfService,
    private readonly authors: AuthorService,
    private readonly results: ResultsService,
    private readonly badges: BadgeService,
    private readonly archives: ArchiveService,
    private readonly phase3: Phase3ReaderService,
  ) {}

  /** O-05: yayımlanmış çeviriler (dil seçeneği) */
  @Get('works/:workId/translations')
  workTranslations(
    @Param('workId', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<WorkTranslation[]> {
    return this.phase3.translations(id, s?.accountId ?? null);
  }

  /** O-06: bölümün medyası */
  @Get('works/:workId/parts/:partNo/media')
  partMedia(
    @Param('workId', new ZodPipe(Uuid)) id: string,
    @Param('partNo', new ZodPipe(PartNo)) partNo: number,
    @Session() s: SessionRef,
  ): Promise<PartMediaList> {
    return this.phase3.partMedia(id, partNo, s?.accountId ?? null);
  }

  /** O-05: eleştiriler sekmesi */
  @Get('works/:workId/critiques')
  workCritiques(
    @Param('workId', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<WorkCritiques> {
    return this.phase3.critiques(id, s?.accountId ?? null);
  }

  /** O-14 */
  @Get('me/badges')
  getBadges(@Session() s: SessionRef): Promise<BadgesPage> {
    return this.badges.page(need(s).accountId);
  }

  /** O-16 */
  @Get('archive')
  getArchive(@Query(new ZodPipe(ArchiveQuery)) q: ArchiveQuery): Promise<ArchivePage> {
    return this.archives.archive(q);
  }

  /** O-18 */
  @Get('little-pens')
  getLittlePens(@Query(new ZodPipe(LittlePensQuery)) q: LittlePensQuery): Promise<LittlePensPage> {
    return this.archives.littlePens(q);
  }

  /** O-15 */
  @Get('results')
  getResults(@Query(new ZodPipe(ResultsQuery)) q: ResultsQuery): Promise<PublicResults> {
    return this.results.page(q);
  }

  /** O-01 */
  @Get('home')
  getHome(
    @Query(new ZodPipe(HomeQuery)) q: HomeQuery,
    @Session() s: SessionRef,
  ): Promise<HomeIssue> {
    return this.home.issue(q, s?.accountId ?? null);
  }

  /** O-02 */
  @Get('theme')
  theme(): Promise<ThemePage> {
    return this.discovery.theme();
  }

  /** O-03 */
  @Get('corners/:corner')
  corner(
    @Param('corner', new ZodPipe(Corner)) corner: Corner,
    @Query(new ZodPipe(CornerQuery)) q: CornerQuery,
    @Session() s: SessionRef,
  ): Promise<CornerPage> {
    return this.discovery.corner(corner, q, s?.accountId ?? null);
  }

  /** O-04 */
  @Get('lists/:date')
  list(
    @Param('date', new ZodPipe(IsoDate)) date: string,
    @Query(new ZodPipe(ListQuery)) q: ListQuery,
    @Session() s: SessionRef,
  ): Promise<ListPage> {
    return this.discovery.list(q.corner, date, q, s?.accountId ?? null);
  }

  /** O-05 */
  @Get('works/:workId')
  work(
    @Param('workId', new ZodPipe(Uuid)) workId: string,
    @Session() s: SessionRef,
  ): Promise<WorkPage> {
    return this.works.work(workId, s?.accountId ?? null);
  }

  /** O-06 */
  @Get('works/:workId/parts/:partNo')
  part(
    @Param('workId', new ZodPipe(Uuid)) workId: string,
    @Param('partNo', new ZodPipe(PartNo)) partNo: number,
    @Session() s: SessionRef,
  ): Promise<PartPage> {
    return this.works.part(workId, partNo, s?.accountId ?? null);
  }

  /** O-06: çocuk hesabında günlük okuma süresi (mola ekranı) */
  @Get('me/reading-break')
  readingBreak(@Session() s: SessionRef): Promise<ReadingBreak> {
    return this.base.readingBreak(s?.accountId ?? null);
  }

  /** O-06: okuma sinyalleri */
  @Post('parts/:partId/progress')
  record(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Body(new ZodPipe(ProgressBody)) body: ProgressBody,
    @Session() s: SessionRef,
  ): Promise<ProgressResponse> {
    return this.progress.record(partId, need(s).accountId, body);
  }

  /** O-07 */
  @Get('parts/:partId/vote')
  voteState(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Session() s: SessionRef,
  ): Promise<VoteView> {
    return this.votes.view(partId, s?.accountId ?? null);
  }

  @Post('parts/:partId/vote')
  vote(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Body(new ZodPipe(VoteBody)) body: VoteBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.votes.submit(partId, need(s).accountId, body);
  }

  @Delete('parts/:partId/vote')
  voteWithdraw(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.votes.withdraw(partId, need(s).accountId);
  }

  /** O-08 */
  @Get('parts/:partId/comments')
  commentList(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Session() s: SessionRef,
  ): Promise<CommentsPage> {
    return this.comments.list(partId, s?.accountId ?? null);
  }

  @Post('parts/:partId/comments')
  commentWrite(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Body(new ZodPipe(CommentBody)) body: CommentBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.write(partId, need(s).accountId, body);
  }

  @Delete('parts/:partId/comments')
  commentDelete(
    @Param('partId', new ZodPipe(Uuid)) partId: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.comments.remove(partId, need(s).accountId);
  }

  /** O-05, O-11: takip ve okuma listesi */
  @Put('works/:workId/follow')
  follow(@Param('workId', new ZodPipe(Uuid)) id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.shelf.follow(id, need(s).accountId, true);
  }

  @Delete('works/:workId/follow')
  unfollow(@Param('workId', new ZodPipe(Uuid)) id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.shelf.follow(id, need(s).accountId, false);
  }

  @Put('works/:workId/reading-list')
  listAdd(@Param('workId', new ZodPipe(Uuid)) id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.shelf.readingList(id, need(s).accountId, true);
  }

  @Delete('works/:workId/reading-list')
  listRemove(
    @Param('workId', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.shelf.readingList(id, need(s).accountId, false);
  }

  /** O-11 */
  @Get('me/library')
  library(@Session() s: SessionRef): Promise<LibraryPage> {
    return this.shelf.library(need(s).accountId);
  }

  /** O-12 */
  @Get('authors/:penName')
  author(
    @Param('penName', new ZodPipe(PenName)) penName: string,
    @Session() s: SessionRef,
  ): Promise<AuthorPage> {
    return this.authors.author(penName, s?.accountId ?? null);
  }

  /** D5: yorumları gizle (yalnızca engelleyen etkilenir) */
  @Put('authors/:penName/block')
  block(
    @Param('penName', new ZodPipe(PenName)) penName: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.shelf.block(penName, need(s).accountId, true);
  }

  @Delete('authors/:penName/block')
  unblock(
    @Param('penName', new ZodPipe(PenName)) penName: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.shelf.block(penName, need(s).accountId, false);
  }
}
