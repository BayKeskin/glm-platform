import { Module } from '@nestjs/common';
import { ReaderBase } from '../reader/reader-base';
import { SearchController } from './search.controller';
import { SearchService } from './search.service';

/** Arama ve keşif. Yalnızca ReaderView kullanır (ReaderBase üzerinden). */
@Module({ controllers: [SearchController], providers: [ReaderBase, SearchService] })
export class SearchModule {}
