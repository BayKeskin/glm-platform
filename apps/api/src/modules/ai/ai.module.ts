import { Global, Module } from '@nestjs/common';
import { AiGateway } from './ai.gateway';
import { CommentScreener } from './comment-screener';
import { AI_PROVIDER, providerFromConfig } from './provider';

/** Yapay zekâ geçidi: dışarıdan yalnızca AiGateway kullanılır. */
@Global()
@Module({
  providers: [{ provide: AI_PROVIDER, useFactory: providerFromConfig }, AiGateway, CommentScreener],
  exports: [AiGateway, CommentScreener],
})
export class AiModule {}
