import { Body, Controller, Get, Param, Post, Query, UnauthorizedException } from '@nestjs/common';
import {
  type AuditExportFile,
  type AuditPage,
  AuditQuery,
  CopyrightDecideBody,
  CopyrightExplanationBody,
  CopyrightForwardBody,
  DataEraseBody,
  type DataExportFile,
  DataRemoveWorkBody,
  type DataRequestsPage,
  DataResolveBody,
  type Ok,
  SafeguardingCloseBody,
  SafeguardingContactBody,
  SafeguardingFreezeBody,
  type SafeguardingPage,
  SafeguardingQuery,
  SafeguardingReferBody,
  SafeguardingUpdateBody,
  SanctionApplyBody,
  SanctionLiftBody,
  type SanctionsPage,
  SanctionsQuery,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { AuditLogService } from './audit-log.service';
import { CopyrightService } from './copyright.service';
import { DataRequestsService } from './data-requests.service';
import { SafeguardingService } from './safeguarding.service';
import { SanctionsService } from './sanctions.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** K-12…K-15. Görev denetimi servislerde yapılır (403); yazma ve erişim işlemleri denetim kaydına düşer. */
@Controller('v1/admin')
export class ProtectionController {
  constructor(
    private readonly safeguarding: SafeguardingService,
    private readonly data: DataRequestsService,
    private readonly copyright: CopyrightService,
    private readonly sanctions: SanctionsService,
    private readonly audit: AuditLogService,
  ) {}

  // ---- K-12
  @Get('safeguarding')
  sgPage(
    @Query(new ZodPipe(SafeguardingQuery)) q: SafeguardingQuery,
    @Session() s: SessionRef,
  ): Promise<SafeguardingPage> {
    return this.safeguarding.page(need(s), q.vaka);
  }
  @Post('safeguarding/:caseId/claim')
  sgClaim(@Param('caseId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.safeguarding.claim(need(s), id);
  }
  @Post('safeguarding/:caseId/update')
  sgUpdate(
    @Param('caseId') id: string,
    @Body(new ZodPipe(SafeguardingUpdateBody)) b: SafeguardingUpdateBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.safeguarding.update(need(s), id, b);
  }
  @Post('safeguarding/:caseId/guardian-contact')
  sgContact(
    @Param('caseId') id: string,
    @Body(new ZodPipe(SafeguardingContactBody)) b: SafeguardingContactBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.safeguarding.guardianContact(need(s), id, b);
  }
  @Post('safeguarding/:caseId/refer')
  sgRefer(
    @Param('caseId') id: string,
    @Body(new ZodPipe(SafeguardingReferBody)) b: SafeguardingReferBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.safeguarding.refer(need(s), id, b);
  }
  @Post('safeguarding/:caseId/freeze')
  sgFreeze(
    @Param('caseId') id: string,
    @Body(new ZodPipe(SafeguardingFreezeBody)) b: SafeguardingFreezeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.safeguarding.freeze(need(s), id, b);
  }
  @Post('safeguarding/:caseId/close')
  sgClose(
    @Param('caseId') id: string,
    @Body(new ZodPipe(SafeguardingCloseBody)) b: SafeguardingCloseBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.safeguarding.close(need(s), id, b);
  }

  // ---- K-13
  @Get('data-requests')
  async requests(@Session() s: SessionRef): Promise<DataRequestsPage> {
    const me = need(s);
    const [d, claims] = await Promise.all([this.data.list(me), this.copyright.list()]);
    return { ...d, claims };
  }
  @Post('data-requests/:requestId/prepare')
  prepare(@Param('requestId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.data.prepare(need(s), id);
  }
  @Get('data-requests/:requestId/export')
  exportFile(@Param('requestId') id: string, @Session() s: SessionRef): Promise<DataExportFile> {
    return this.data.download(need(s), id);
  }
  @Post('data-requests/:requestId/resolve')
  resolve(
    @Param('requestId') id: string,
    @Body(new ZodPipe(DataResolveBody)) b: DataResolveBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.data.resolve(need(s), id, b);
  }
  @Post('data-requests/:requestId/erase')
  erase(
    @Param('requestId') id: string,
    @Body(new ZodPipe(DataEraseBody)) b: DataEraseBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.data.erase(need(s), id, b);
  }
  @Post('data-requests/:requestId/remove-work')
  removeWork(
    @Param('requestId') id: string,
    @Body(new ZodPipe(DataRemoveWorkBody)) b: DataRemoveWorkBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.data.removeWork(need(s), id, b);
  }
  @Post('copyright/:claimId/ask-author')
  askAuthor(@Param('claimId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.copyright.askAuthor(need(s), id);
  }
  @Post('copyright/:claimId/explanation')
  explanation(
    @Param('claimId') id: string,
    @Body(new ZodPipe(CopyrightExplanationBody)) b: CopyrightExplanationBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.copyright.explanation(need(s), id, b);
  }
  @Post('copyright/:claimId/decide')
  decide(
    @Param('claimId') id: string,
    @Body(new ZodPipe(CopyrightDecideBody)) b: CopyrightDecideBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.copyright.decide(need(s), id, b);
  }
  @Post('copyright/:claimId/forward')
  forward(
    @Param('claimId') id: string,
    @Body(new ZodPipe(CopyrightForwardBody)) b: CopyrightForwardBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.copyright.forward(need(s), id, b);
  }

  // ---- K-14
  @Get('sanctions')
  sanctionsPage(
    @Query(new ZodPipe(SanctionsQuery)) q: SanctionsQuery,
    @Session() s: SessionRef,
  ): Promise<SanctionsPage> {
    return this.sanctions.page(need(s), q.hesap);
  }
  @Post('sanctions')
  apply(
    @Body(new ZodPipe(SanctionApplyBody)) b: SanctionApplyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.sanctions.apply(need(s), b);
  }
  @Post('sanctions/:sanctionId/lift')
  lift(
    @Param('sanctionId') id: string,
    @Body(new ZodPipe(SanctionLiftBody)) b: SanctionLiftBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.sanctions.lift(need(s), id, b);
  }

  // ---- K-15
  @Get('audit-log')
  auditPage(
    @Query(new ZodPipe(AuditQuery)) q: AuditQuery,
    @Session() s: SessionRef,
  ): Promise<AuditPage> {
    return this.audit.page(need(s), q);
  }
  @Get('audit-log/export')
  auditExport(
    @Query(new ZodPipe(AuditQuery)) q: AuditQuery,
    @Session() s: SessionRef,
  ): Promise<AuditExportFile> {
    return this.audit.export(need(s), q);
  }
}
