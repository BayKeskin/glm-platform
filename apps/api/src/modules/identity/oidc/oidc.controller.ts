import type { IncomingMessage, ServerResponse } from 'node:http';
import {
  Body,
  Controller,
  Get,
  Headers,
  Param,
  Post,
  Query,
  Req,
  Res,
  UnauthorizedException,
} from '@nestjs/common';
import {
  ApiKeyBody,
  type ApiKeyCreated,
  type CompetitionRecord,
  ConnectionClosedBody,
  type ConnectionsPage,
  InteractionConfirmBody,
  type InteractionResult,
  type InteractionView,
  OAuthClientBody,
  type OAuthClientCreated,
  OAuthClientStatusBody,
  type OAuthClientsPage,
  type Ok,
  type OpenCatalogPage,
  OpenCatalogQuery,
} from '@qlm/contracts';
import { apiError } from '../../../core/api-error';
import { Session, type SessionRef } from '../../../core/auth';
import { ZodPipe } from '../../../core/zod.pipe';
import { uuid } from '../../program/admin-base';
import { OidcService } from './oidc.service';
import { OidcAdminService } from './oidc-admin.service';
import { OpenApiService } from './open-api.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/**
 * Ortak kimlik (G5) API uçları. Protokol uçları (`/oidc/auth`, `/oidc/token`, `/oidc/jwks` …) sağlayıcı
 * kütüphanesindedir. Buradakiler: etkileşim (giriş ve izin) JSON uçları, bağlı uygulamalar, istemci kaydı (Üstad),
 * dış anahtarlarla kişisel olmayan veri ve jetonla kullanıcının kendi yarışma kaydı.
 */
@Controller('v1')
export class OidcController {
  constructor(
    private readonly oidc: OidcService,
    private readonly admin: OidcAdminService,
    private readonly open: OpenApiService,
  ) {}

  // ---- etkileşim: web sayfası, tarayıcının çerezlerini bu uçlara aktarır (API tarayıcıya açık değildir)
  @Get('oidc/interactions/current')
  interaction(
    @Session() s: SessionRef,
    @Req() req: IncomingMessage,
    @Res({ passthrough: true }) res: ServerResponse,
  ): Promise<InteractionView> {
    return this.oidc.interaction(need(s), req, res);
  }
  @Post('oidc/interactions/current/confirm')
  confirm(
    @Body(new ZodPipe(InteractionConfirmBody)) _b: InteractionConfirmBody,
    @Session() s: SessionRef,
    @Req() req: IncomingMessage,
    @Res({ passthrough: true }) res: ServerResponse,
  ): Promise<InteractionResult> {
    return this.oidc.confirm(need(s), req, res);
  }
  @Post('oidc/interactions/current/abort')
  abort(
    @Session() s: SessionRef,
    @Req() req: IncomingMessage,
    @Res({ passthrough: true }) res: ServerResponse,
  ): Promise<InteractionResult> {
    need(s);
    return this.oidc.abort(req, res);
  }

  // ---- bağlı uygulamalar
  @Get('account/connections')
  connections(@Session() s: SessionRef): Promise<ConnectionsPage> {
    return this.oidc.connections(need(s));
  }
  @Post('account/connections/:clientId/revoke')
  revoke(@Param('clientId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.oidc.revoke(need(s), uuid(id));
  }

  // ---- istemci kaydı (Üstad)
  @Get('admin/oauth-clients')
  clients(@Session() s: SessionRef): Promise<OAuthClientsPage> {
    return this.admin.page(need(s));
  }
  @Post('admin/oauth-clients')
  createClient(
    @Body(new ZodPipe(OAuthClientBody)) b: OAuthClientBody,
    @Session() s: SessionRef,
  ): Promise<OAuthClientCreated> {
    return this.admin.create(need(s), b);
  }
  @Post('admin/oauth-clients/:clientId/status')
  clientStatus(
    @Param('clientId') id: string,
    @Body(new ZodPipe(OAuthClientStatusBody)) b: OAuthClientStatusBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.admin.setStatus(need(s), id, b);
  }
  @Post('admin/oauth-clients/:clientId/keys')
  createKey(
    @Param('clientId') id: string,
    @Body(new ZodPipe(ApiKeyBody)) b: ApiKeyBody,
    @Session() s: SessionRef,
  ): Promise<ApiKeyCreated> {
    return this.admin.createKey(need(s), id, b);
  }
  @Post('admin/api-keys/:keyId/revoke')
  revokeKey(@Param('keyId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.admin.revokeKey(need(s), id);
  }

  // ---- açık arayüz
  @Get('open/catalog')
  async catalog(
    @Query(new ZodPipe(OpenCatalogQuery)) q: OpenCatalogQuery,
    @Headers('authorization') auth: string | undefined,
  ): Promise<OpenCatalogPage> {
    await this.admin.authKey(auth, 'catalog:read');
    return this.open.catalog(q);
  }
  @Post('open/connections/closed')
  async closed(
    @Body(new ZodPipe(ConnectionClosedBody)) b: ConnectionClosedBody,
    @Headers('authorization') auth: string | undefined,
  ): Promise<Ok> {
    const k = await this.admin.authKey(auth, 'connections:close');
    return this.oidc.connectionClosed(k.clientId, b.sub);
  }
  @Get('open/me/competition-record')
  async record(@Headers('authorization') auth: string | undefined): Promise<CompetitionRecord> {
    const t = await this.oidc.bearer(auth);
    if (!t.scopes.includes('competition_record:read'))
      throw apiError(
        403,
        'scope',
        'Bu jetonun yarışma kaydını okuma kapsamı yok. Kullanıcıdan bu izni isteyin.',
      );
    return this.open.competitionRecord(t.accountId);
  }
}
