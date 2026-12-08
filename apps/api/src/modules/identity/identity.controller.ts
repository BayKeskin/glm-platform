import {
  Body,
  Controller,
  Delete,
  Get,
  Headers,
  Param,
  Patch,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  AccountPatch,
  type AccountSettings,
  ChallengeBody,
  type ChallengeInfo,
  ConsentBody,
  type ConsentResponse,
  ContactChangeBody,
  type DataOverview,
  DataOverviewQuery,
  DataRequestBody,
  type GuardianApprovals,
  type GuardianConsentPage,
  GuardianDecisionBody,
  type GuardianDecisionResponse,
  GuardianInviteBody,
  type GuardianInviteState,
  type GuardianPanel,
  GuardianRequestDecisionBody,
  GuardianRevokeBody,
  LoginBody,
  type LoginResponse,
  type MeResponse,
  type Ok,
  PasswordChangeBody,
  PasswordResetBody,
  PasswordResetConfirmBody,
  type PendingConsents,
  type PenNameCheck,
  PenNameCheckQuery,
  ProfileBody,
  type RegionsResponse,
  RegisterBody,
  type RegisterResponse,
  type SuspensionInfo,
  Uuid,
  VerifyBody,
  type VerifyResponse,
  WaitlistBody,
} from '@qlm/contracts';
import { Onboarding, type OnboardingRef, Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AuthService } from './auth.service';
import { DataService } from './data.service';
import { GuardianService } from './guardian.service';
import { IdentityService } from './identity.service';
import { ProfileService } from './profile.service';

const ok: Ok = { ok: true };
const need = <T>(s: T | null): T => {
  if (!s) throw new UnauthorizedException();
  return s;
};

@Controller('v1')
export class IdentityController {
  constructor(
    private readonly identity: IdentityService,
    private readonly auth: AuthService,
    private readonly profile: ProfileService,
    private readonly guardian: GuardianService,
    private readonly data: DataService,
  ) {}

  @Get('me')
  async me(@Session() session: SessionRef): Promise<MeResponse> {
    return { viewer: session ? await this.identity.viewer(session.accountId) : null };
  }

  // --- H-01
  @Get('regions')
  regions(): Promise<RegionsResponse> {
    return this.auth.regions();
  }

  @Post('regions/:code/waitlist')
  async waitlist(
    @Param('code') code: string,
    @Body(new ZodPipe(WaitlistBody)) b: WaitlistBody,
  ): Promise<Ok> {
    await this.auth.waitlist(code, b.email);
    return ok;
  }

  // --- H-02, H-03, H-10
  @Post('auth/register')
  register(@Body(new ZodPipe(RegisterBody)) b: RegisterBody): Promise<RegisterResponse> {
    return this.auth.register(b);
  }

  @Post('auth/verify')
  verify(
    @Body(new ZodPipe(VerifyBody)) b: VerifyBody,
    @Onboarding() who: OnboardingRef,
    @Headers('user-agent') ua?: string,
  ): Promise<VerifyResponse> {
    return this.auth.verify(b, who, ua ?? null);
  }

  @Get('auth/challenges/:id')
  challenge(@Param('id', new ZodPipe(Uuid)) id: string): Promise<ChallengeInfo> {
    return this.auth.challengeInfo(id);
  }

  @Post('auth/resend')
  resend(@Body(new ZodPipe(ChallengeBody)) b: { challengeId: string }): Promise<ChallengeInfo> {
    return this.auth.resend(b.challengeId);
  }

  @Post('auth/login')
  login(
    @Body(new ZodPipe(LoginBody)) b: LoginBody,
    @Headers('user-agent') ua?: string,
  ): Promise<LoginResponse> {
    return this.auth.login(b, ua ?? null);
  }

  @Post('auth/logout')
  async logout(@Onboarding() who: OnboardingRef): Promise<Ok> {
    await this.auth.logout(who?.sessionId ?? null);
    return ok;
  }

  // --- H-11
  @Post('auth/password-reset')
  async passwordReset(
    @Body(new ZodPipe(PasswordResetBody)) b: { identifier: string },
  ): Promise<Ok> {
    await this.auth.requestPasswordReset(b.identifier);
    return ok;
  }

  @Post('auth/password-reset/confirm')
  async passwordResetConfirm(
    @Body(new ZodPipe(PasswordResetConfirmBody)) b: PasswordResetConfirmBody,
  ): Promise<Ok> {
    await this.auth.confirmPasswordReset(b.token, b.password);
    return ok;
  }

  // --- H-08, H-09 (kayıt süren hesaplar da çağırır)
  @Get('profile/pen-name')
  penName(
    @Query(new ZodPipe(PenNameCheckQuery)) q: { name: string },
    @Onboarding() who: OnboardingRef,
  ): Promise<PenNameCheck> {
    return this.profile.checkPenName(q.name, need(who).accountId);
  }

  @Put('me/profile')
  async putProfile(
    @Body(new ZodPipe(ProfileBody)) b: ProfileBody,
    @Onboarding() who: OnboardingRef,
  ): Promise<Ok> {
    await this.profile.saveProfile(need(who).accountId, b);
    return ok;
  }

  @Get('me/consents/pending')
  pending(@Onboarding() who: OnboardingRef): Promise<PendingConsents> {
    return this.profile.pendingConsents(need(who).accountId);
  }

  @Post('me/consents')
  consents(
    @Body(new ZodPipe(ConsentBody)) b: ConsentBody,
    @Onboarding() who: OnboardingRef,
  ): Promise<ConsentResponse> {
    return this.profile.consent(need(who).accountId, b);
  }

  // --- H-12
  @Get('me/account')
  account(@Onboarding() who: OnboardingRef): Promise<AccountSettings> {
    const w = need(who);
    return this.profile.settings(w.accountId, w.sessionId);
  }

  @Patch('me/account')
  async patchAccount(
    @Body(new ZodPipe(AccountPatch)) b: AccountPatch,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.profile.patchAccount(need(s).accountId, b);
    return ok;
  }

  @Post('me/password')
  async password(
    @Body(new ZodPipe(PasswordChangeBody)) b: PasswordChangeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    const n = need(s);
    await this.profile.changePassword(n.accountId, n.sessionId, b);
    return ok;
  }

  @Post('me/contact')
  contact(
    @Body(new ZodPipe(ContactChangeBody)) b: ContactChangeBody,
    @Session() s: SessionRef,
  ): Promise<ChallengeInfo> {
    return this.profile.changeContact(need(s).accountId, b);
  }

  @Delete('me/sessions/:id')
  async revoke(@Param('id', new ZodPipe(Uuid)) id: string, @Session() s: SessionRef): Promise<Ok> {
    await this.profile.revokeSession(need(s).accountId, id);
    return ok;
  }
  // --- H-05, H-06: çocuk (veli onayı bekleyen hesap oturumuyla)
  @Get('guardian/invite')
  inviteState(@Onboarding() who: OnboardingRef): Promise<GuardianInviteState> {
    return this.guardian.inviteState(need(who).accountId);
  }

  @Post('guardian/invite')
  invite(
    @Body(new ZodPipe(GuardianInviteBody)) b: GuardianInviteBody,
    @Onboarding() who: OnboardingRef,
  ): Promise<GuardianInviteState> {
    return this.guardian.invite(need(who).accountId, b);
  }

  @Post('guardian/invite/resend')
  resendInvite(@Onboarding() who: OnboardingRef): Promise<GuardianInviteState> {
    return this.guardian.resend(need(who).accountId);
  }

  @Post('guardian/invite/close-account')
  async closeAfterRejection(@Onboarding() who: OnboardingRef): Promise<Ok> {
    await this.guardian.closeAfterRejection(need(who).accountId);
    return ok;
  }

  // --- H-07: veli, bağlantı jetonuyla
  @Get('guardian/consent/:token')
  consentPage(
    @Param('token') token: string,
    @Session() s: SessionRef,
  ): Promise<GuardianConsentPage> {
    return this.guardian.consentPage(token, s?.accountId ?? null);
  }

  @Post('guardian/consent/:token')
  decide(
    @Param('token') token: string,
    @Body(new ZodPipe(GuardianDecisionBody)) b: GuardianDecisionBody,
    @Session() s: SessionRef,
  ): Promise<GuardianDecisionResponse> {
    return this.guardian.decide(token, b, s?.accountId ?? null);
  }

  // --- V-01, V-03
  @Get('guardian/panel')
  panel(@Session() s: SessionRef): Promise<GuardianPanel> {
    return this.guardian.panel(need(s).accountId);
  }

  @Get('guardian/approvals')
  approvals(@Session() s: SessionRef): Promise<GuardianApprovals> {
    return this.guardian.approvals(need(s).accountId);
  }

  @Post('guardian/requests/decision')
  async decideRequest(
    @Body(new ZodPipe(GuardianRequestDecisionBody)) b: GuardianRequestDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.guardian.decideRequest(need(s).accountId, b);
    return ok;
  }

  @Post('guardian/approvals/revoke')
  async revokeApproval(
    @Body(new ZodPipe(GuardianRevokeBody)) b: GuardianRevokeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.guardian.revoke(need(s).accountId, b);
    return ok;
  }

  // --- H-14, H-15
  @Get('me/data')
  dataOverview(
    @Query(new ZodPipe(DataOverviewQuery)) q: { child?: string },
    @Session() s: SessionRef,
  ): Promise<DataOverview> {
    return this.data.overview(need(s).accountId, q.child);
  }

  @Post('me/data-requests')
  async dataRequest(
    @Body(new ZodPipe(DataRequestBody)) b: DataRequestBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.data.request(need(s).accountId, b);
    return ok;
  }

  @Post('me/data-requests/:id/withdraw')
  async withdraw(
    @Param('id', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.data.withdraw(need(s).accountId, id);
    return ok;
  }

  @Post('me/consents/:id/revoke')
  async revokeConsent(
    @Param('id', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    await this.data.revokeConsent(need(s).accountId, id);
    return ok;
  }

  @Get('me/suspension')
  suspension(@Session() s: SessionRef): Promise<SuspensionInfo> {
    return this.data.suspension(need(s).accountId);
  }
}
