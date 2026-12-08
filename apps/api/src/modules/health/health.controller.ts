import { Controller, Get } from '@nestjs/common';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';

@Controller('v1/health')
export class HealthController {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}
  @Get()
  async get() {
    await sql`select 1`.execute(this.db);
    return { ok: true };
  }
}
