import { Injectable } from '@nestjs/common';
import type {
  AccountPatch,
  AccountSettings,
  ChallengeInfo,
  Channel,
  ConsentBody,
  ConsentResponse,
  ContactChangeBody,
  PasswordChangeBody,
  PendingConsents,
  PenNameCheck,
  ProfileBody,
} from '@qlm/contracts';
import { PEN_NAME_MAX, PEN_NAME_MIN } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { decryptNullable, encryptNullable } from '../../core/field-crypto';
import { hashPassword, sha256, verifyPassword } from '../../core/secrets';
import { rules } from './auth.rules';
import { AuthService } from './auth.service';
import { ageOn, deviceLabel, maskTarget, normalizeEmail, normalizePhone } from './identity.util';
import { pendingDocuments } from './legal';

const PEN_RE = /^[\p{L}\p{N}_]+$/u;

@Injectable()
export class ProfileService {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly auth: AuthService,
  ) {}

  // ---------------------------------------------------------------- rumuz
  async checkPenName(name: string, accountId: string | null): Promise<PenNameCheck> {
    const n = name.trim();
    const fail = (reason: NonNullable<PenNameCheck['reason']>) => ({
      available: false,
      reason,
      suggestions: [] as string[],
    });
    if (n.length < PEN_NAME_MIN || n.length > PEN_NAME_MAX) return fail('length');
    if (!PEN_RE.test(n)) return fail('chars');
    if (await this.isBlocked(n)) return fail('blocked');
    if (await this.isTaken(n, accountId)) {
      const out: string[] = [];
      for (const c of [
        `${n}_kalem`,
        `${n}27`,
        `yaz${n}`,
        `${n}_${Math.floor(10 + Math.random() * 89)}`,
      ]) {
        if (out.length === 3) break;
        if (
          c.length <= PEN_NAME_MAX &&
          !(await this.isTaken(c, accountId)) &&
          !(await this.isBlocked(c))
        )
          out.push(c);
      }
      return { available: false, reason: 'taken', suggestions: out };
    }
    return { available: true, reason: null, suggestions: [] };
  }

  private async isTaken(name: string, accountId: string | null) {
    let q = this.db.selectFrom('profiles').select('account_id').where('pen_name', '=', name);
    if (accountId) q = q.where('account_id', '!=', accountId);
    return !!(await q.executeTakeFirst());
  }

  private async isBlocked(name: string) {
    const r = await this.db
      .selectFrom('pen_name_blocklist')
      .select('word')
      .where(sql<boolean>`${name.toLowerCase()} like '%' || lower(word::text) || '%'`)
      .executeTakeFirst();
    return !!r;
  }

  /** Sezon içinde yarışan eseri olan ya da bu yıl rumuz değiştirmiş hesap rumuzunu değiştiremez. */
  private async penNameLock(
    accountId: string,
    changedAt: Date | null,
  ): Promise<AccountSettings['penNameLock']> {
    const w = await this.db
      .selectFrom('works')
      .innerJoin('seasons', 'seasons.id', 'works.season_id')
      .select('seasons.id')
      .where('works.author_account_id', '=', accountId)
      .where('works.is_noncompeting', '=', false)
      .where('works.status', 'in', ['draft', 'active', 'completed', 'incomplete'])
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .limit(1)
      .executeTakeFirst();
    if (w) return { reason: 'season', until: null };
    if (changedAt) {
      const until = new Date(changedAt.getTime() + rules.penNameChangeIntervalDays * 86_400_000);
      if (until.getTime() > Date.now())
        return { reason: 'yearly', until: until.toISOString().slice(0, 10) };
    }
    return null;
  }

  // ---------------------------------------------------------------- H-08 / H-12 profil
  async saveProfile(accountId: string, body: ProfileBody): Promise<void> {
    const acc = await this.db
      .selectFrom('accounts')
      .select(['status', 'birth_date'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const isMinor = ageOn(new Date(acc.birth_date)) < 18;
    const prof = await this.db
      .selectFrom('profiles')
      .select(['pen_name', 'pen_name_changed_at'])
      .where('account_id', '=', accountId)
      .executeTakeFirst();

    const name = body.penName.trim();
    const renamed = !!prof && prof.pen_name.toLowerCase() !== name.toLowerCase();
    if (!prof || renamed || prof.pen_name !== name) {
      const chk = await this.checkPenName(name, accountId);
      if (!chk.available && chk.reason)
        throw apiError(
          chk.reason === 'taken' ? 409 : 400,
          'pen_name_invalid',
          PEN_MESSAGES[chk.reason],
          {
            penName: PEN_MESSAGES[chk.reason],
          },
        );
    }
    if (renamed && acc.status === 'active') {
      const lock = await this.penNameLock(
        accountId,
        prof?.pen_name_changed_at ? new Date(prof.pen_name_changed_at) : null,
      );
      if (lock)
        throw apiError(
          403,
          'pen_name_locked',
          lock.reason === 'season'
            ? 'Sezon içinde yarışan eseriniz olduğu için rumuz değiştirilemez. Sezon bittikten sonra değiştirebilirsiniz.'
            : `Rumuz yılda bir kez değiştirilebilir. ${lock.until} tarihinden sonra yeniden değiştirebilirsiniz.`,
          { penName: 'Rumuz şu an değiştirilemez.' },
        );
    }
    const langs = [...new Set(body.contentLanguages)];
    if (langs.length) {
      const ok = await this.db
        .selectFrom('languages')
        .select('code')
        .where('code', 'in', langs)
        .execute();
      if (ok.length !== langs.length)
        throw apiError(
          400,
          'validation',
          'Seçtiğiniz dillerden biri tanınmıyor. Listeden yeniden seçin.',
          {
            contentLanguages: 'Tanınmayan dil.',
          },
        );
    }
    const genres = [...new Set(body.interestGenres)];
    if (genres.length) {
      const ok = await this.db
        .selectFrom('genres')
        .select('code')
        .where('code', 'in', genres)
        .execute();
      if (ok.length !== genres.length)
        throw apiError(
          400,
          'validation',
          'Seçtiğiniz türlerden biri tanınmıyor. Listeden yeniden seçin.',
          {
            interestGenres: 'Tanınmayan tür.',
          },
        );
    }
    // 18 yaş altında gerçek ad hiçbir yerde saklanmaz ve gösterilmez.
    const show = !isMinor && body.showRealName && !!body.realName;
    const real = encryptNullable(isMinor ? null : body.realName || null, accountId);
    await this.db
      .insertInto('profiles')
      .values({
        account_id: accountId,
        pen_name: name,
        real_name: real,
        show_real_name: show,
        content_languages: langs,
        interest_genres: genres,
      })
      .onConflict((oc) =>
        oc.column('account_id').doUpdateSet({
          pen_name: name,
          real_name: real,
          show_real_name: show,
          content_languages: langs,
          interest_genres: genres,
          updated_at: new Date(),
          ...(renamed && acc.status === 'active' ? { pen_name_changed_at: new Date() } : {}),
        }),
      )
      .execute();
  }

  // ---------------------------------------------------------------- H-09 sözleşme
  async pendingConsents(accountId: string): Promise<PendingConsents> {
    const a = await this.db
      .selectFrom('accounts')
      .select(['status', 'birth_date'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const isUpdate = a.status === 'active' || a.status === 'suspended';
    return {
      documents: await pendingDocuments(this.db, accountId),
      isUpdate,
      needsGuardian: isUpdate && ageOn(new Date(a.birth_date)) < 18,
    };
  }

  async consent(accountId: string, body: ConsentBody): Promise<ConsentResponse> {
    const pending = await this.pendingConsents(accountId);
    if (pending.needsGuardian)
      throw apiError(
        403,
        'guardian_needed',
        'Yeni sürümü velinizin onaylaması gerekiyor. Velinizden onay vermesini isteyin.',
      );
    const a = await this.db
      .selectFrom('accounts')
      .select('status')
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    if (a.status === 'pending_verification') {
      const p = await this.db
        .selectFrom('profiles')
        .select('account_id')
        .where('account_id', '=', accountId)
        .executeTakeFirst();
      if (!p)
        throw apiError(
          409,
          'profile_missing',
          'Önce profil bilgilerinizi tamamlamanız gerekiyor. Profil adımına dönün.',
        );
    } else if (a.status === 'pending_guardian' || a.status === 'closed')
      throw apiError(
        409,
        'conflict',
        'Hesabınız şu anda sözleşme onayına hazır değil. Sayfayı yenileyip yeniden deneyin.',
      );

    const ids = new Set(pending.documents.map((d) => d.id));
    const wanted = body.documentIds.filter((i) => ids.has(i));
    if (wanted.length !== ids.size)
      throw apiError(
        400,
        'validation',
        'Kullanım şartları ve aydınlatma metninin ikisini de onaylamanız gerekiyor. İki kutuyu da işaretleyin.',
        {
          documentIds: 'Her iki metin de onaylanmalı.',
        },
      );
    await this.db.transaction().execute(async (trx) => {
      for (const id of wanted)
        await trx
          .insertInto('consents')
          .values({ account_id: accountId, document_id: id })
          .execute();
      if (body.announcements)
        await trx
          .insertInto('notification_preferences')
          .values({ account_id: accountId, kind: 'announcement', email: true })
          .onConflict((oc) => oc.columns(['account_id', 'kind']).doUpdateSet({ email: true }))
          .execute();
      if (a.status === 'pending_verification') {
        await trx
          .updateTable('accounts')
          .set({ status: 'active' })
          .where('id', '=', accountId)
          .execute();
      }
    });
    return { next: await this.auth.nextStep(accountId) };
  }

  // ---------------------------------------------------------------- H-12 ayarlar
  async settings(accountId: string, sessionId: string | null): Promise<AccountSettings> {
    const a = await this.db
      .selectFrom('accounts')
      .selectAll()
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const p = await this.db
      .selectFrom('profiles')
      .selectAll()
      .where('account_id', '=', accountId)
      .executeTakeFirst();
    const isMinor = ageOn(new Date(a.birth_date)) < 18;
    const crafts = await this.db
      .selectFrom('account_crafts')
      .innerJoin('crafts', 'crafts.code', 'account_crafts.craft_code')
      .select(['crafts.name_i18n', 'crafts.rank_titles_i18n', 'account_crafts.rank'])
      .where('account_id', '=', accountId)
      .execute();
    const lang = a.ui_language;
    const guardians = await this.db
      .selectFrom('guardian_links')
      .select('guardian_contact')
      .where('child_account_id', '=', accountId)
      .where('status', '=', 'approved')
      .execute();
    const children = await this.db
      .selectFrom('guardian_links')
      .innerJoin('profiles', 'profiles.account_id', 'guardian_links.child_account_id')
      .select('profiles.pen_name')
      .where('guardian_account_id', '=', accountId)
      .where('guardian_links.status', '=', 'approved')
      .execute();
    const sessions = await this.db
      .selectFrom('sessions')
      .select(['id', 'user_agent', 'last_seen_at'])
      .where('account_id', '=', accountId)
      .where('revoked_at', 'is', null)
      .where('expires_at', '>', new Date())
      .orderBy('last_seen_at', 'desc')
      .execute();
    return {
      status: a.status,
      hasProfile: !!p,
      isMinor,
      penName: p?.pen_name ?? null,
      realName: isMinor ? null : decryptNullable(p?.real_name ?? null, accountId),
      showRealName: !isMinor && !!p?.show_real_name,
      email: a.email ? maskTarget('email', a.email) : null,
      phone: a.phone ? maskTarget('phone', a.phone) : null,
      birthDate: new Date(a.birth_date).toISOString().slice(0, 10),
      regionCode: a.region_code.trim(),
      uiLanguage: a.ui_language,
      timezone: a.timezone,
      contentLanguages: p?.content_languages ?? [],
      interestGenres: p?.interest_genres ?? [],
      penNameLock:
        p && a.status === 'active'
          ? await this.penNameLock(
              accountId,
              p.pen_name_changed_at ? new Date(p.pen_name_changed_at) : null,
            )
          : null,
      crafts: crafts.map((c) => ({
        name: (c.name_i18n as Record<string, string>)[lang] ?? '',
        rank:
          ((c.rank_titles_i18n as Record<string, Record<string, string>>)[lang] ?? {})[c.rank] ??
          c.rank,
      })),
      linked: [
        ...guardians.map((g) => ({
          relation: 'guardian' as const,
          label: g.guardian_contact.includes('@')
            ? maskTarget('email', g.guardian_contact)
            : maskTarget('phone', g.guardian_contact),
        })),
        ...children.map((c) => ({ relation: 'child' as const, label: c.pen_name })),
      ],
      sessions: sessions.map((s) => ({
        id: s.id,
        label: deviceLabel(s.user_agent),
        lastSeenAt: new Date(s.last_seen_at).toISOString(),
        current: s.id === sessionId,
      })),
      passwordChangedAt: a.password_changed_at
        ? new Date(a.password_changed_at).toISOString()
        : null,
    };
  }

  async patchAccount(accountId: string, patch: AccountPatch): Promise<void> {
    const set: { ui_language?: string; region_code?: string; timezone?: string } = {};
    if (patch.uiLanguage) {
      const l = await this.db
        .selectFrom('languages')
        .select('code')
        .where('code', '=', patch.uiLanguage)
        .where('ui_enabled', '=', true)
        .executeTakeFirst();
      if (!l)
        throw apiError(
          400,
          'validation',
          'Bu arayüz dili henüz açık değil. Listedeki dillerden birini seçin.',
          { uiLanguage: 'Dil açık değil.' },
        );
      set.ui_language = l.code;
    }
    if (patch.timezone) {
      try {
        new Intl.DateTimeFormat('tr', { timeZone: patch.timezone });
      } catch {
        throw apiError(400, 'validation', 'Saat dilimi tanınmıyor. Listeden yeniden seçin.', {
          timezone: 'Tanınmayan saat dilimi.',
        });
      }
      set.timezone = patch.timezone;
    }
    if (patch.regionCode) {
      const r = await this.db
        .selectFrom('regions')
        .selectAll()
        .where('code', '=', patch.regionCode.toUpperCase())
        .executeTakeFirst();
      const a = await this.db
        .selectFrom('accounts')
        .select('birth_date')
        .where('id', '=', accountId)
        .executeTakeFirstOrThrow();
      if (!r?.is_open || ageOn(new Date(a.birth_date)) < (r.open_min_age ?? r.min_account_age))
        throw apiError(
          400,
          'validation',
          'Bu ülke için hesabınız açılamıyor. Başka bir ülke seçin ya da destekle iletişime geçin.',
          { regionCode: 'Bu ülke seçilemez.' },
        );
      set.region_code = r.code;
    }
    if (Object.keys(set).length)
      await this.db.updateTable('accounts').set(set).where('id', '=', accountId).execute();
  }

  async changePassword(
    accountId: string,
    sessionId: string | null,
    body: PasswordChangeBody,
  ): Promise<void> {
    const a = await this.db
      .selectFrom('accounts')
      .select('password_hash')
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    // Ele geçirilmiş bir oturumdan geçerli şifre tahmin edilemesin: girişteki bekleme kuralı burada da geçerli.
    const attempt = await this.auth.beginAttempt(sha256(`password:${accountId}`));
    if (!(await verifyPassword(body.current, a.password_hash)))
      throw apiError(
        400,
        'bad_credentials',
        'Geçerli şifre yanlış. Şifrenizi kontrol edip yeniden deneyin.',
        { current: 'Şifre yanlış.' },
      );
    await this.auth.settleAttempt(attempt);
    const hash = await hashPassword(body.next);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('accounts')
        .set({ password_hash: hash, password_changed_at: new Date() })
        .where('id', '=', accountId)
        .execute();
      let q = trx
        .updateTable('sessions')
        .set({ revoked_at: new Date() })
        .where('account_id', '=', accountId)
        .where('revoked_at', 'is', null);
      if (sessionId) q = q.where('id', '!=', sessionId);
      await q.execute();
    });
  }

  async changeContact(accountId: string, body: ContactChangeBody): Promise<ChallengeInfo> {
    const a = await this.db
      .selectFrom('accounts')
      .select(['region_code', 'password_hash'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    // Geçerli şifre istenir; tahmin denemesi şifre değiştirmeyle aynı bekleme sayacına düşer.
    const attempt = await this.auth.beginAttempt(sha256(`password:${accountId}`));
    if (!(await verifyPassword(body.password, a.password_hash)))
      throw apiError(
        400,
        'bad_credentials',
        'Geçerli şifre yanlış. Şifrenizi kontrol edip yeniden deneyin.',
        { password: 'Şifre yanlış.' },
      );
    await this.auth.settleAttempt(attempt);
    const target =
      body.channel === 'email'
        ? normalizeEmail(body.address)
        : normalizePhone(body.address, a.region_code.trim());
    if (!target || (body.channel === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(target)))
      throw apiError(
        400,
        'validation',
        'Adres geçerli görünmüyor. Yazımı denetleyip yeniden deneyin.',
        { address: 'Geçerli bir adres yazın.' },
      );
    return this.auth.startContactChange(accountId, body.channel as Channel, target);
  }

  async revokeSession(accountId: string, id: string): Promise<void> {
    await this.db
      .updateTable('sessions')
      .set({ revoked_at: new Date() })
      .where('id', '=', id)
      .where('account_id', '=', accountId)
      .execute();
  }
}

const PEN_MESSAGES = {
  length: `Rumuz ${PEN_NAME_MIN} ile ${PEN_NAME_MAX} karakter arasında olmalı. Uzunluğu ayarlayıp yeniden deneyin.`,
  chars: 'Rumuzda yalnızca harf, rakam ve alt çizgi olabilir. Diğer karakterleri çıkarın.',
  taken:
    'Bu rumuz alınmış. Aşağıdaki önerilerden birini seçebilir ya da başka bir rumuz yazabilirsiniz.',
  blocked: 'Bu rumuz uygun değil. Başka bir rumuz seçin.',
} as const;
