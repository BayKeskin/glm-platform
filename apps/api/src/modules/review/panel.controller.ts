import {
  Body,
  Controller,
  Get,
  Header,
  NotFoundException,
  Param,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  DecisionBody,
  type DecisionContext,
  type DecisionResponse,
  GuideEntryBody,
  type GuidePage,
  GuideQuery,
  HandoffBody,
  type Metrics,
  MetricsQuery,
  type Ok,
  PassagesBody,
  type QueuePage,
  QueueQuery,
  type ReviewSubmission,
  SafeguardingNoticeBody,
  type TakeResponse,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { GuideService } from './guide.service';
import { MetricsService } from './metrics.service';
import { ReviewService } from './review.service';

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

/** Yayın paneli: Y-01, Y-02, Y-03, Y-10, Y-12. Görev denetimi servislerde yapılır (403). */
@Controller('v1/review')
export class PanelController {
  constructor(
    private readonly review: ReviewService,
    private readonly guide: GuideService,
    private readonly metrics: MetricsService,
  ) {}

  @Get('queue')
  queue(
    @Query(new ZodPipe(QueueQuery)) q: QueueQuery,
    @Session() s: SessionRef,
  ): Promise<QueuePage> {
    return this.review.queue(need(s), q);
  }

  @Post('queue/next')
  next(@Session() s: SessionRef): Promise<TakeResponse> {
    return this.review.next(need(s));
  }

  @Get('submissions/:id')
  detail(@Param('id') id: string, @Session() s: SessionRef): Promise<ReviewSubmission> {
    return this.review.detail(need(s), uuid(id));
  }

  @Post('submissions/:id/take')
  take(@Param('id') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.review.take(need(s), uuid(id));
  }

  @Post('submissions/:id/read-end')
  readEnd(@Param('id') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.review.readEnd(need(s), uuid(id));
  }

  @Put('submissions/:id/passages')
  passages(
    @Param('id') id: string,
    @Body(new ZodPipe(PassagesBody)) b: PassagesBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.review.passages(need(s), uuid(id), b);
  }

  @Post('submissions/:id/handoff')
  handoff(
    @Param('id') id: string,
    @Body(new ZodPipe(HandoffBody)) b: HandoffBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.review.handoff(need(s), uuid(id), b);
  }

  @Post('submissions/:id/safeguarding')
  safeguarding(
    @Param('id') id: string,
    @Body(new ZodPipe(SafeguardingNoticeBody)) b: SafeguardingNoticeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.review.safeguarding(need(s), uuid(id), b);
  }

  @Get('submissions/:id/decision')
  decisionContext(@Param('id') id: string, @Session() s: SessionRef): Promise<DecisionContext> {
    return this.review.decisionContext(need(s), uuid(id));
  }

  @Post('submissions/:id/decision')
  decide(
    @Param('id') id: string,
    @Body(new ZodPipe(DecisionBody)) b: DecisionBody,
    @Session() s: SessionRef,
  ): Promise<DecisionResponse> {
    return this.review.decide(need(s), uuid(id), b);
  }

  @Get('guide')
  guidePage(
    @Query(new ZodPipe(GuideQuery)) q: GuideQuery,
    @Session() s: SessionRef,
  ): Promise<GuidePage> {
    return this.guide.page(need(s), q);
  }

  @Post('guide/acknowledge')
  acknowledge(@Session() s: SessionRef): Promise<Ok> {
    return this.guide.acknowledge(need(s));
  }

  @Put('guide/entries')
  upsert(
    @Body(new ZodPipe(GuideEntryBody)) b: GuideEntryBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.guide.upsert(need(s), b);
  }

  @Get('metrics')
  metricsPage(
    @Query(new ZodPipe(MetricsQuery)) q: MetricsQuery,
    @Session() s: SessionRef,
  ): Promise<Metrics> {
    return this.metrics.metrics(need(s), q);
  }

  @Get('metrics/export')
  @Header('content-type', 'text/csv; charset=utf-8')
  @Header('content-disposition', 'attachment; filename="kuyruk-gostergeleri.csv"')
  export(
    @Query(new ZodPipe(MetricsQuery)) q: MetricsQuery,
    @Session() s: SessionRef,
  ): Promise<string> {
    return this.metrics.csv(need(s), q);
  }
}
