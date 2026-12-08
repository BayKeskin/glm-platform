import { Global, Inject, Module, type OnModuleDestroy } from '@nestjs/common';
import { createDb, type DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { config } from './config';

export const DATABASE = Symbol('DATABASE');
/** Servislerde: constructor(@InjectDb() private readonly db: Kysely<DB>) */
export const InjectDb = () => Inject(DATABASE);

@Global()
@Module({
  providers: [{ provide: DATABASE, useFactory: () => createDb(config.databaseUrl) }],
  exports: [DATABASE],
})
export class DbModule implements OnModuleDestroy {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}
  async onModuleDestroy() {
    await this.db.destroy();
  }
}
