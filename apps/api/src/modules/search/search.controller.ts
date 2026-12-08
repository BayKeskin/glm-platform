import { Controller, Get, Query } from '@nestjs/common';
import { SearchQuery, type SearchResult } from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { SearchService } from './search.service';

@Controller('v1')
export class SearchController {
  constructor(private readonly search: SearchService) {}

  /** O-10 */
  @Get('search')
  get(
    @Query(new ZodPipe(SearchQuery)) q: SearchQuery,
    @Session() s: SessionRef,
  ): Promise<SearchResult> {
    return this.search.search(q, s?.accountId ?? null);
  }
}
