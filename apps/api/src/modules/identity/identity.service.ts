import { Injectable } from '@nestjs/common';
import {
  formatDisplayName,
  readerTitle,
  rolePriority,
  roleTitles,
  type StaffRole,
  type Viewer,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { decryptField } from '../../core/field-crypto';
import { ageOn } from './identity.util';

const ADULT_AGE = 18;

@Injectable()
export class IdentityService {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}

  /** Üst çubuk ve menü için oturumdaki kullanıcı. 18 yaş altında gerçek ad hiçbir yanıtta dönmez. */
  async viewer(accountId: string): Promise<Viewer | null> {
    const a = await this.db
      .selectFrom('accounts')
      .innerJoin('profiles', 'profiles.account_id', 'accounts.id')
      .select([
        'accounts.id',
        'accounts.birth_date',
        'accounts.ui_language',
        'profiles.pen_name',
        'profiles.real_name',
        'profiles.show_real_name',
      ])
      .where('accounts.id', '=', accountId)
      .executeTakeFirst();
    if (!a) return null;
    const lang = a.ui_language;
    const isMinor = ageOn(new Date(a.birth_date)) < ADULT_AGE;

    const roleRows = await this.db
      .selectFrom('staff_roles')
      .select('role')
      .where('account_id', '=', accountId)
      .where('revoked_at', 'is', null)
      .execute();
    const roles = [...new Set(roleRows.map((r) => r.role as StaffRole))].sort(
      (x, y) => rolePriority.indexOf(x) - rolePriority.indexOf(y),
    );

    const crafts = await this.db
      .selectFrom('account_crafts')
      .innerJoin('crafts', 'crafts.code', 'account_crafts.craft_code')
      .select(['account_crafts.rank', 'crafts.rank_titles_i18n'])
      .where('account_crafts.account_id', '=', accountId)
      .execute();
    const craftTitles = crafts.map((c) => {
      const t = (c.rank_titles_i18n as Record<string, Record<string, string>>)[lang] ?? {};
      return t[c.rank] ?? '';
    });
    const hasWorks = await this.db
      .selectFrom('works')
      .select('id')
      .where('author_account_id', '=', accountId)
      .limit(1)
      .executeTakeFirst();

    const titles = [
      ...roles.map((r) => roleTitles[lang]?.[r] ?? r),
      ...craftTitles.filter(Boolean),
    ];
    // Veli: bağı hesaba işlenmiş ya da davetin gittiği adres bu hesabın (doğrulanmış) adresi.
    const own = await this.db
      .selectFrom('accounts')
      .select(['email', 'phone'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const contacts = [own.email, own.phone].filter((c): c is string => !!c);
    const guardian = await this.db
      .selectFrom('guardian_links')
      .select('id')
      .where('status', '=', 'approved')
      .where('child_account_id', '!=', accountId)
      .where((eb) =>
        eb.or([
          eb('guardian_account_id', '=', accountId),
          ...(contacts.length ? [eb('guardian_contact', 'in', contacts)] : []),
        ]),
      )
      .limit(1)
      .executeTakeFirst();
    const unread = await this.db
      .selectFrom('notifications')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('account_id', '=', accountId)
      .where('channel', '=', 'in_app')
      .where('read_at', 'is', null)
      // İleri tarihli bildirim (ör. planlı sonuç ilanı) zamanı gelmeden sayılmaz
      .where('scheduled_for', '<=', new Date())
      .executeTakeFirstOrThrow();

    return {
      accountId: a.id,
      penName: a.pen_name,
      displayName:
        !isMinor && a.show_real_name && a.real_name
          ? formatDisplayName(decryptField(a.real_name, a.id), lang)
          : a.pen_name,
      title: titles[0] ?? readerTitle[lang] ?? 'Okuyucu',
      otherTitles: titles.slice(1),
      isMinor,
      uiLanguage: lang,
      roles,
      isProducer: crafts.length > 0 || !!hasWorks,
      isGuardian: !!guardian,
      unreadNotifications: Number(unread.n),
    };
  }
}
