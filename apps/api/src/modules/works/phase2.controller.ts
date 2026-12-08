import { Body, Controller, Get, Param, Post, UnauthorizedException } from '@nestjs/common';
import {
  type AnthologyInvitation,
  AnthologyResponseBody,
  type ApplicationPage,
  ApplyBody,
  type ApplyResponse,
  LittlePenBody,
  LittlePenConsentBody,
  type LittlePenConsentPage,
  LittlePenResubmitBody,
  type LittlePensSubmitPage,
  type Ok,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { uuid } from '../program/admin-base';
import { AnthologyService } from './anthology.service';
import { ApplicationsService } from './applications.service';
import { LittlePensService } from './little-pens.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** Faz 2 stüdyo uçları: S-12 başvuru, S-14 antoloji izni, V-05 Küçük Kalemler ve velinin onay sayfası. */
@Controller('v1')
export class Phase2WorksController {
  constructor(
    private readonly applications: ApplicationsService,
    private readonly anthology: AnthologyService,
    private readonly littlePens: LittlePensService,
  ) {}

  // ---- S-12
  @Get('studio/applications')
  applicationPage(@Session() s: SessionRef): Promise<ApplicationPage> {
    return this.applications.page(need(s));
  }
  @Post('studio/applications')
  apply(
    @Body(new ZodPipe(ApplyBody)) b: ApplyBody,
    @Session() s: SessionRef,
  ): Promise<ApplyResponse> {
    return this.applications.apply(need(s), b);
  }
  @Post('studio/applications/:applicationId/withdraw')
  withdraw(@Param('applicationId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.applications.withdraw(need(s), uuid(id));
  }

  // ---- S-14
  @Get('studio/anthology/:invitationId')
  invitation(
    @Param('invitationId') id: string,
    @Session() s: SessionRef,
  ): Promise<AnthologyInvitation> {
    return this.anthology.invitation(need(s), id);
  }
  @Post('studio/anthology/:invitationId')
  respond(
    @Param('invitationId') id: string,
    @Body(new ZodPipe(AnthologyResponseBody)) b: AnthologyResponseBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.anthology.respond(need(s), id, b);
  }
  @Post('studio/anthology/:invitationId/withdraw')
  anthologyWithdraw(@Param('invitationId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.anthology.withdraw(need(s), id);
  }

  // ---- V-05
  @Get('little-pens/mine')
  mine(@Session() s: SessionRef): Promise<LittlePensSubmitPage> {
    return this.littlePens.page(need(s));
  }
  @Post('little-pens')
  submit(
    @Body(new ZodPipe(LittlePenBody)) b: LittlePenBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.littlePens.submit(need(s), b);
  }
  @Post('little-pens/:workId/resubmit')
  resubmit(
    @Param('workId') id: string,
    @Body(new ZodPipe(LittlePenResubmitBody)) b: LittlePenResubmitBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.littlePens.resubmit(need(s), uuid(id), b.text);
  }
  @Post('little-pens/:workId/withdraw')
  littlePenWithdraw(@Param('workId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.littlePens.withdraw(need(s), uuid(id));
  }
  @Get('little-pens/consent/:token')
  consent(@Param('token') token: string, @Session() s: SessionRef): Promise<LittlePenConsentPage> {
    return this.littlePens.consentPage(token, s?.accountId ?? null);
  }
  @Post('little-pens/consent/:token')
  decide(
    @Param('token') token: string,
    @Body(new ZodPipe(LittlePenConsentBody)) b: LittlePenConsentBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.littlePens.decide(token, b.approve, s?.accountId ?? null);
  }
}
