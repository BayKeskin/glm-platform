import type { IncomingMessage } from 'node:http';
import {
  Body,
  Controller,
  Get,
  Param,
  Post,
  Put,
  Query,
  Req,
  Res,
  UnauthorizedException,
} from '@nestjs/common';
import {
  type ContributionsPage,
  ContributorAcceptBody,
  ContributorInviteBody,
  ContributorSharesBody,
  type ContributorsPage,
  CritiqueBody,
  type CritiqueDesk,
  CritiqueEditBody,
  CritiqueReplyBody,
  MediaAttachBody,
  MediaLinkBody,
  MediaOrderBody,
  type MediaPage,
  MediaUploadBody,
  type MediaUploadState,
  type Ok,
  TranslationClaimBody,
  type TranslationClaimResponse,
  TranslationGrantBody,
  type TranslationPage,
  TranslationRevokeBody,
} from '@qlm/contracts';
import type { Response } from 'express';
import { z } from 'zod';
import { apiError } from '../../core/api-error';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { uuid } from '../program/admin-base';
import { ContributorsService } from './contributors.service';
import { CritiqueService } from './critique.service';
import { MediaService } from './media.service';
import { TranslationService } from './translation.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};
const Offset = z.object({ offset: z.coerce.number().int().min(0) });
/** Bir parçanın en büyük boyutu; daha büyüğü istemcide bölünür. */
const CHUNK_MAX = 8 * 1024 * 1024;

async function readBody(req: IncomingMessage): Promise<Buffer> {
  const parts: Buffer[] = [];
  let n = 0;
  for await (const c of req) {
    const b = c as Buffer;
    n += b.length;
    if (n > CHUNK_MAX)
      throw apiError(
        413,
        'chunk_too_large',
        'Parça çok büyük. Dosya daha küçük parçalarla gönderilmeli.',
      );
    parts.push(b);
  }
  return Buffer.concat(parts);
}

/** Faz 3 stüdyo uçları: S-16 çeviri, S-17 medya, eleştirmen masası ve eser yazarının yanıtı. */
@Controller('v1')
export class Phase3WorksController {
  constructor(
    private readonly translations: TranslationService,
    private readonly media: MediaService,
    private readonly critiques: CritiqueService,
    private readonly contributors: ContributorsService,
  ) {}

  // ---- ortak eser
  @Get('studio/works/:workId/contributors')
  contributorsPage(
    @Param('workId') id: string,
    @Session() s: SessionRef,
  ): Promise<ContributorsPage> {
    return this.contributors.page(need(s), uuid(id));
  }
  @Post('studio/works/:workId/contributors')
  contributorInvite(
    @Param('workId') id: string,
    @Body(new ZodPipe(ContributorInviteBody)) b: ContributorInviteBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.contributors.invite(need(s), uuid(id), b);
  }
  @Put('studio/works/:workId/contributors/shares')
  contributorShares(
    @Param('workId') id: string,
    @Body(new ZodPipe(ContributorSharesBody)) b: ContributorSharesBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.contributors.shares(need(s), uuid(id), b);
  }
  @Post('studio/works/:workId/contributors/:accountId/remove')
  contributorRemove(
    @Param('workId') id: string,
    @Param('accountId') accountId: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.contributors.remove(need(s), uuid(id), uuid(accountId));
  }
  @Get('studio/contributions')
  contributionsPage(@Session() s: SessionRef): Promise<ContributionsPage> {
    return this.contributors.mine(need(s));
  }
  @Post('studio/contributions/:workId/accept')
  contributionAccept(
    @Param('workId') id: string,
    @Body(new ZodPipe(ContributorAcceptBody)) b: ContributorAcceptBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.contributors.accept(need(s), uuid(id), b);
  }
  @Post('studio/contributions/:workId/decline')
  contributionDecline(@Param('workId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.contributors.decline(need(s), uuid(id));
  }
  @Post('studio/contributions/:workId/leave')
  contributionLeave(@Param('workId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.contributors.leaveSelf(need(s), uuid(id));
  }

  // ---- S-16
  @Get('studio/works/:workId/translations')
  translationPage(@Param('workId') id: string, @Session() s: SessionRef): Promise<TranslationPage> {
    return this.translations.page(need(s), uuid(id));
  }
  @Put('studio/works/:workId/translation-grant')
  grant(
    @Param('workId') id: string,
    @Body(new ZodPipe(TranslationGrantBody)) b: TranslationGrantBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.translations.grant(need(s), uuid(id), b);
  }
  @Post('studio/works/:workId/translation-revoke')
  revoke(
    @Param('workId') id: string,
    @Body(new ZodPipe(TranslationRevokeBody)) b: TranslationRevokeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.translations.revoke(need(s), uuid(id), b);
  }
  @Post('studio/translations/claim')
  claim(
    @Body(new ZodPipe(TranslationClaimBody)) b: TranslationClaimBody,
    @Session() s: SessionRef,
  ): Promise<TranslationClaimResponse> {
    return this.translations.claim(need(s), b);
  }
  @Post('studio/translations/:claimId/release')
  release(@Param('claimId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.translations.release(need(s), uuid(id));
  }

  // ---- S-17
  @Get('studio/media')
  mediaPage(@Session() s: SessionRef): Promise<MediaPage> {
    return this.media.page(need(s));
  }
  @Post('studio/media/uploads')
  start(
    @Body(new ZodPipe(MediaUploadBody)) b: MediaUploadBody,
    @Session() s: SessionRef,
  ): Promise<MediaUploadState> {
    return this.media.start(need(s), b);
  }
  @Get('studio/media/uploads/:mediaId')
  uploadState(@Param('mediaId') id: string, @Session() s: SessionRef): Promise<MediaUploadState> {
    return this.media.uploadState(need(s), uuid(id));
  }
  @Put('studio/media/uploads/:mediaId')
  async chunk(
    @Param('mediaId') id: string,
    @Query(new ZodPipe(Offset)) q: { offset: number },
    @Req() req: IncomingMessage,
    @Session() s: SessionRef,
  ): Promise<MediaUploadState> {
    const account = need(s);
    return this.media.chunk(account, uuid(id), q.offset, await readBody(req));
  }
  @Post('studio/media/link')
  link(
    @Body(new ZodPipe(MediaLinkBody)) b: MediaLinkBody,
    @Session() s: SessionRef,
  ): Promise<MediaUploadState> {
    return this.media.link(need(s), b);
  }
  @Post('studio/media/order')
  order(
    @Body(new ZodPipe(MediaOrderBody)) b: MediaOrderBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.media.order(need(s), b);
  }
  @Post('studio/media/:mediaId/reset')
  reset(@Param('mediaId') id: string, @Session() s: SessionRef): Promise<MediaUploadState> {
    return this.media.reset(need(s), uuid(id));
  }
  @Post('studio/media/:mediaId/remove')
  remove(@Param('mediaId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.media.remove(need(s), uuid(id));
  }
  @Post('studio/media/:mediaId/attach')
  attach(
    @Param('mediaId') id: string,
    @Body(new ZodPipe(MediaAttachBody)) b: MediaAttachBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.media.attach(need(s), uuid(id), b);
  }
  @Post('studio/media/:mediaId/detach')
  detach(
    @Param('mediaId') id: string,
    @Body(new ZodPipe(MediaAttachBody)) b: MediaAttachBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.media.detach(need(s), uuid(id), b);
  }
  /** O-06, S-17: dosya baytları. Yayımlanmışsa herkese, değilse sahibine. */
  @Get('media/:mediaId/file')
  async file(
    @Param('mediaId') id: string,
    @Session() s: SessionRef,
    @Res() res: Response,
  ): Promise<void> {
    const f = await this.media.file(s?.accountId ?? null, uuid(id));
    res.set({
      'content-type': f.mime,
      'content-length': String(f.size),
      'x-content-type-options': 'nosniff',
      'cache-control': 'private, max-age=300',
      'content-security-policy': "default-src 'none'; sandbox",
    });
    f.stream.on('error', () => res.destroy());
    f.stream.pipe(res);
  }

  // ---- G4
  @Get('studio/critiques')
  desk(@Session() s: SessionRef): Promise<CritiqueDesk> {
    return this.critiques.desk(need(s));
  }
  @Post('studio/critiques')
  critiqueCreate(
    @Body(new ZodPipe(CritiqueBody)) b: CritiqueBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.critiques.create(need(s), b);
  }
  @Put('studio/critiques/:critiqueId')
  critiqueEdit(
    @Param('critiqueId') id: string,
    @Body(new ZodPipe(CritiqueEditBody)) b: CritiqueEditBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.critiques.edit(need(s), uuid(id), b);
  }
  @Post('studio/critiques/:critiqueId/submit')
  critiqueSubmit(@Param('critiqueId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.critiques.submit(need(s), uuid(id));
  }
  @Post('studio/critiques/:critiqueId/reply')
  critiqueReply(
    @Param('critiqueId') id: string,
    @Body(new ZodPipe(CritiqueReplyBody)) b: CritiqueReplyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.critiques.reply(need(s), uuid(id), b);
  }
}
