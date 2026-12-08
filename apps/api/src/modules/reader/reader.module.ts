import { Module } from '@nestjs/common';
import { ArchiveService } from './archive.service';
import { AuthorService } from './author.service';
import { BadgeService } from './badge.service';
import { CommentService } from './comment.service';
import { DiscoveryService } from './discovery.service';
import { HomeService } from './home.service';
import { Phase3ReaderService } from './phase3.service';
import { ProgressService } from './progress.service';
import { ReaderController } from './reader.controller';
import { ReaderBase } from './reader-base';
import { ResultsService } from './results.service';
import { ShelfService } from './shelf.service';
import { VoteService } from './vote.service';
import { WorkService } from './work.service';

/**
 * Okuma, oy, yorum, takip, kitaplık ve yazar profili. Kural: bu modüldeki her sorgu Kysely<ReaderView> ile yapılır; works,
 * work_parts ve part_revisions tablolarına doğrudan erişilmez (yayımlanmamış içerik sızamaz).
 * Tek istisna ReaderBase.viewerAge: yaş sınırı için hesabın doğum tarihi.
 */
@Module({
  controllers: [ReaderController],
  providers: [
    HomeService,
    ReaderBase,
    DiscoveryService,
    WorkService,
    ProgressService,
    VoteService,
    CommentService,
    ShelfService,
    AuthorService,
    ResultsService,
    BadgeService,
    ArchiveService,
    Phase3ReaderService,
  ],
  exports: [ReaderBase],
})
export class ReaderModule {}
