// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed). Sınama kendi hesaplarını ve 2099 sezonunu açar, siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb, type T } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { hashPassword } from '../../core/secrets';
import { AuditService } from '../ranking/audit.service';
import { ListService } from '../ranking/list.service';
import { RolesService } from '../roles/roles.service';
import { AdminBase } from './admin-base';
import { DashboardService } from './dashboard.service';
import { LegalService } from './legal.service';
import { RulesService } from './rules.service';
import { ScriptureService } from './scripture.service';
import { SeasonService } from './season.service';
import { ThemeService } from './theme.service';

const db = createDb(config.databaseUrl);
const base = new AdminBase(db);
const seasons = new SeasonService(base, db);
const themes = new ThemeService(base, db);
const rules = new RulesService(base, db);
const legal = new LegalService(base, db);
const scripture = new ScriptureService(base, db);
const roles = new RolesService(base, db);
const lists = new ListService(base, db);
const audit = new AuditService(base, lists, db);
const dash = new DashboardService(base, db);

const made: string[] = [];
let n = 0;
let seasonId = '';
/** Sınama süresince arşive alınan örnek sezonlar ve önceki durumları. */
let archivedSeeds: { id: string; status: T.SeasonStatus }[] = [];
const restoredCoordinators: string[] = [];

async function account(pen: string) {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: '1985-01-01',
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
      password_hash: await hashPassword('uzun-bir-sifre-123'),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await db
    .insertInto('profiles')
    .values({
      account_id: a.id,
      pen_name: `${pen}-${n}-${Date.now() % 100000}`,
      content_languages: ['tr'],
    })
    .execute();
  made.push(a.id);
  return a.id;
}
const pen = async (id: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', id)
      .executeTakeFirstOrThrow()
  ).pen_name;
const give = (a: string, r: string, specialties: string[] = []) =>
  sql`INSERT INTO staff_roles (account_id, role, specialties) VALUES (${a}, ${r}::staff_role, ${specialties})`.execute(
    db,
  );

const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException) {
      const r = e.getResponse() as { code?: string };
      return e.getStatus() === 404 ? 'not_found' : (r.code ?? 'forbidden');
    }
    throw e;
  }
  return 'ok';
};

let coord: string;
let coord2: string;
let ustad: string;
let officer: string;
let legalOfficer: string;
let theo: string;
let theo2: string;

const dates = {
  announceAt: null,
  writingStartsAt: '2099-02-01T00:00:00+03:00',
  writingEndsAt: '2099-04-30T23:59:59+03:00',
  completionEndsAt: '2099-05-15T23:59:59+03:00',
  readingEndsAt: '2099-06-30T23:59:59+03:00',
  judgingEndsAt: '2099-07-31T23:59:59+03:00',
  resultsAt: '2099-08-15T12:00:00+03:00',
};
const RULES = {
  weeklyBreak: 1,
  maxMissedDays: 3,
  minPartWords: 5,
  childWeeklyParts: 2,
  childUntilAge: 14,
  typoFixHours: 24,
  reviewTargetHours: 6,
  reviewDueHours: 24,
  participationSerial: 1,
  participationSingle: 1,
  consistencyBonusPct: 5,
  judgeDivergence: 15,
};
const FORMULA = {
  wVerifiedReads: 0.35,
  wVotes: 0.35,
  wContinuation: 0.2,
  wConsistency: 0.1,
  lookbackDays: 7,
  likeWeight: 0.5,
};

before(async () => {
  coord = await account('y-koord');
  coord2 = await account('y-koord2');
  ustad = await account('y-ustad');
  officer = await account('y-veri');
  legalOfficer = await account('y-hukuk');
  theo = await account('y-ilmi');
  theo2 = await account('y-ilmi2');
  await give(coord, 'coordinator');
  await give(coord2, 'coordinator');
  await give(ustad, 'ustad');
  await give(officer, 'data_officer');
  await give(legalOfficer, 'legal_officer');
  await give(theo, 'board_member', ['theology']);
  await give(theo2, 'board_member', ['theology']);
  // Sürmekte olan örnek sezonlar (2027 yazımda, 2026 değerlendirmede) "önceki sezon etkin" eksiği doğurur;
  // sınama süresince arşive alınır.
  archivedSeeds = await db
    .selectFrom('seasons')
    .select(['id', 'status'])
    .where('season_year', 'in', [2026, 2027])
    .where('status', '<>', 'archived')
    .execute();
  for (const x of archivedSeeds)
    await db.updateTable('seasons').set({ status: 'archived' }).where('id', '=', x.id).execute();
});

after(async () => {
  await db
    .deleteFrom('staff_roles')
    .where((eb) => eb.or([eb('granted_by', 'in', made), eb('season_id', '=', seasonId || null)]))
    .execute();
  await db.deleteFrom('scripture_suggestions').where('suggested_by', 'in', made).execute();
  await db.deleteFrom('works').where('season_id', '=', seasonId).execute();
  await sql`ALTER TABLE ranking_formulas DISABLE TRIGGER ranking_formulas_locked`.execute(db);
  await db.deleteFrom('seasons').where('season_year', '=', 2099).execute();
  await sql`ALTER TABLE ranking_formulas ENABLE TRIGGER ranking_formulas_locked`.execute(db);
  for (const x of archivedSeeds)
    await db.updateTable('seasons').set({ status: x.status }).where('id', '=', x.id).execute();
  if (restoredCoordinators.length)
    await db
      .updateTable('staff_roles')
      .set({ revoked_at: null })
      .where('id', 'in', restoredCoordinators)
      .execute();
  await db.deleteFrom('legal_documents').where('version', 'like', 'sinama-%').execute();
  await db.deleteFrom('legal_drafts').where('version', 'like', 'sinama-%').execute();
  await db.deleteFrom('scripture_sources').where('ref_label', 'like', 'Sınama%').execute();
  await db.deleteFrom('scripture_sources').where('ref_label', 'like', 'Sınama%').execute();
  await db.deleteFrom('accounts').where('id', 'in', made).execute();
  await db.destroy();
});

// ------------------------------------------------------------------ K-02, K-03, K-05: yaşam döngüsü
test('sezon: tarih sırası, tema onayı, eksikler ve kilit', async () => {
  const wrong = { ...dates, writingEndsAt: '2099-01-01T00:00:00+03:00' };
  assert.equal(
    await code(
      seasons.create(coord, {
        year: 2099,
        name: { tr: 'Sınama 2099' },
        appealDays: 7,
        dates: wrong,
      }),
    ),
    'validation',
  );
  assert.equal(
    await code(seasons.create(ustad, { year: 2099, name: { tr: 'x' }, appealDays: 7, dates })),
    'forbidden',
  );
  const s = await seasons.create(coord, {
    year: 2099,
    name: { tr: 'Sınama 2099' },
    appealDays: 7,
    dates,
  });
  seasonId = s.id;

  // Onaysız tema ilan edilemez
  assert.equal(
    await code(seasons.announce(coord, seasonId, { confirm: true, from: 'draft' })),
    'blocked',
  );
  await themes.save(coord, seasonId, 'tr', {
    title: 'Sınama',
    body: 'Bu bir sınama temasının uzun metnidir.',
  });
  assert.equal(
    await code(themes.approve(theo, seasonId, 'tr')),
    'wrong_state',
    'önce onaya gönderilmeli',
  );
  await themes.requestReview(coord, seasonId, 'tr');
  assert.equal(
    await code(themes.approve(coord, seasonId, 'tr')),
    'forbidden',
    'ilmî ekip dışı onaylayamaz',
  );
  await themes.approve(theo, seasonId, 'tr');
  // Onaylı metin değişirse onay düşer
  await themes.save(coord, seasonId, 'tr', {
    title: 'Sınama',
    body: 'Bu bir sınama temasının değişmiş metnidir.',
  });
  assert.equal(
    await code(seasons.announce(coord, seasonId, { confirm: true, from: 'draft' })),
    'blocked',
  );
  await themes.requestReview(coord, seasonId, 'tr');
  await themes.approve(theo2, seasonId, 'tr');
  await seasons.announce(coord, seasonId, { confirm: true, from: 'draft' });
  assert.equal((await seasons.page(coord, seasonId)).selected?.status, 'announced');

  // Yazıma geçiş: kategori, formül eksik
  let page = await seasons.page(coord, seasonId);
  assert.ok(page.selected?.blockers.includes('no_open_category'));
  assert.ok(page.selected?.blockers.includes('no_formula'));
  assert.equal(
    await code(seasons.advance(coord, seasonId, { confirm: true, from: 'announced' })),
    'blocked',
  );

  // Kategori ağırlıkları, uzman denetimi (editörler sezon başınadır)
  await db
    .insertInto('staff_roles')
    .values({
      account_id: theo,
      role: 'editor',
      season_id: seasonId,
      language_code: 'tr',
      specialties: ['theology'],
    })
    .execute();
  await themes.createCategory(coord, seasonId, {
    genreCode: 'story',
    levelCode: 'high',
    section: 'everyone',
    languageCode: 'tr',
  });
  await themes.createCategory(coord, seasonId, {
    genreCode: 'essay',
    levelCode: 'primary',
    section: 'little_pens',
    languageCode: 'tr',
  });
  const cats = await themes.categories(coord, seasonId);
  const high = cats.items.find((c) => c.levelCode === 'high');
  const primary = cats.items.find((c) => c.levelCode === 'primary');
  assert.ok(high && primary);
  const body = {
    isOpen: true,
    judgeWeight: 0.5,
    readerWeight: 0.5,
    minVotes: 1,
    maxVotesPerReader: null,
    publicRanking: true,
  };
  assert.equal(
    await code(themes.saveCategory(coord, high.id, { ...body, judgeWeight: 0.6 })),
    'validation',
  );
  assert.equal(
    await code(themes.saveCategory(coord, primary.id, body)),
    'missing_expert',
    'ilkokulda pedagoji editörü gerekir',
  );
  assert.deepEqual(primary.missing, ['pedagogy']);
  await themes.saveCategory(coord, high.id, body);

  // Kurallar
  assert.equal(
    await code(rules.save(ustad, seasonId, { rules: RULES, formula: FORMULA })),
    'forbidden',
  );
  assert.equal(
    await code(rules.save(coord, seasonId, { rules: RULES, formula: { ...FORMULA, wVotes: 0.4 } })),
    'validation',
  );
  await rules.save(coord, seasonId, { rules: RULES, formula: FORMULA });
  const preview = await rules.preview(coord, seasonId);
  assert.ok(preview.lines.some((l) => l.includes('%35')));

  page = await seasons.page(coord, seasonId);
  assert.deepEqual(page.selected?.blockers, []);
  await seasons.advance(coord, seasonId, { confirm: true, from: 'announced' });
  const after1 = await seasons.page(coord, seasonId);
  assert.equal(after1.selected?.status, 'writing');
  assert.equal(after1.selected?.rulesLocked, true);

  // Kilitli: kural, formül, kategori ağırlığı ve kapatma
  assert.equal(
    await code(
      rules.save(coord, seasonId, { rules: { ...RULES, weeklyBreak: 2 }, formula: FORMULA }),
    ),
    'rules_locked',
  );
  await assert.rejects(
    sql`UPDATE seasons SET rules = '{}' WHERE id = ${seasonId}`.execute(db),
    /Kilitli sezonun kuralları/,
  );
  await assert.rejects(
    sql`UPDATE ranking_formulas SET w_votes = 0.3 WHERE season_id = ${seasonId}`.execute(db),
    /Kilitli formül/,
  );
  assert.equal(
    await code(themes.saveCategory(coord, high.id, { ...body, isOpen: false })),
    'locked',
  );
  assert.equal(
    await code(
      seasons.save(coord, seasonId, {
        year: 2099,
        name: { tr: 'Sınama 2099' },
        appealDays: 9,
        dates: { ...dates, writingEndsAt: '2099-05-10T23:59:59+03:00' },
      }),
    ),
    'use_extension',
  );
  assert.equal(
    await code(seasons.cancel(coord, seasonId, { reason: 'Vazgeçildi.', confirm: true })),
    'wrong_state',
  );
  const log = await db
    .selectFrom('audit_log')
    .select('action')
    .where('subject_id', '=', seasonId)
    .execute();
  assert.ok(log.some((l) => l.action === 'season.advance'));
});

test('süre uzatma: öneren onaylayamaz, sonraki dönemler kayar', async () => {
  const before1 = await seasons.page(coord, seasonId);
  const old = before1.selected?.dates;
  assert.ok(old?.writingEndsAt && old.completionEndsAt);
  assert.equal(
    await code(
      seasons.extend(coord, seasonId, {
        field: 'writing_ends_at',
        newValue: '2099-04-01T00:00:00+03:00',
        reason: 'Kısaltma denemesi',
      }),
    ),
    'validation',
  );
  await seasons.extend(coord, seasonId, {
    field: 'writing_ends_at',
    newValue: '2099-05-07T23:59:59+03:00',
    reason: 'Kesinti nedeniyle bir hafta.',
  });
  const ext = (await seasons.page(coord, seasonId)).selected?.extensions[0];
  assert.ok(ext);
  assert.equal(ext.canApprove, false);
  assert.equal(await code(seasons.approveExtension(coord, ext.id)), 'forbidden');
  await seasons.approveExtension(ustad, ext.id);
  const now = (await seasons.page(coord, seasonId)).selected?.dates;
  assert.equal(
    new Date(now?.writingEndsAt ?? '').toISOString(),
    new Date('2099-05-07T23:59:59+03:00').toISOString(),
  );
  const shift = Date.parse(now?.completionEndsAt ?? '') - Date.parse(old.completionEndsAt);
  assert.equal(shift, 7 * 86_400_000, 'sonraki dönemler uzatma kadar kayar');
});

// ------------------------------------------------------------------ K-06
test('roller: Üstad ataması, editör-hakem çatışması, yarışan eser, son koordinatör', async () => {
  const x = await account('y-aday');
  const xn = await pen(x);
  const grant = (o: Partial<Parameters<RolesService['grant']>[1]>) =>
    roles.grant(coord, {
      penName: xn,
      role: 'editor',
      languageCode: 'tr',
      craftCode: null,
      specialties: [],
      seasonScoped: false,
      validUntil: null,
      moveWorksOutOfContest: false,
      ...o,
    });
  assert.equal(
    await code(
      roles.grant(ustad, {
        penName: xn,
        role: 'ustad',
        languageCode: null,
        craftCode: 'writer',
        specialties: [],
        seasonScoped: false,
        validUntil: null,
        moveWorksOutOfContest: false,
      }),
    ),
    'forbidden',
  );
  assert.equal(await code(roles.page(x)), 'forbidden');

  await grant({ role: 'judge' });
  assert.equal(await code(grant({ role: 'editor' })), 'role_conflict');
  const acc = await db
    .selectFrom('accounts')
    .select('is_noncompeting')
    .where('id', '=', x)
    .executeTakeFirstOrThrow();
  assert.equal(acc.is_noncompeting, true, 'görevli yarışma dışı işaretlenir');

  // Yarışan eseri olan kişi
  const y = await account('y-yazar');
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: y,
      season_id: seasonId,
      genre_code: 'story',
      level_code: 'high',
      section: 'everyone',
      language_code: 'tr',
      is_serial: true,
      title: 'Yarışan Eser',
      status: 'active',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const body = {
    penName: await pen(y),
    role: 'editor' as const,
    languageCode: 'tr',
    craftCode: null,
    specialties: [],
    seasonScoped: true,
    validUntil: null,
    moveWorksOutOfContest: false,
  };
  assert.equal(await code(roles.grant(coord, body)), 'has_competing_work');
  await roles.grant(coord, { ...body, moveWorksOutOfContest: true });
  const moved = await db
    .selectFrom('works')
    .select('is_noncompeting')
    .where('id', '=', w.id)
    .executeTakeFirstOrThrow();
  assert.equal(moved.is_noncompeting, true);

  // Görevden alma: gerekçe şart, açık kuyruk boşalır
  const role = await db
    .selectFrom('staff_roles')
    .select('id')
    .where('account_id', '=', y)
    .where('role', '=', 'editor')
    .executeTakeFirstOrThrow();
  await roles.revoke(coord, role.id, { reason: 'Süre doldu, görev sona erdi.' });
  assert.equal(
    await code(roles.revoke(coord, role.id, { reason: 'Süre doldu, görev sona erdi.' })),
    'not_found',
  );

  // Son koordinatör kaldırılamaz
  const others = await db
    .selectFrom('staff_roles')
    .select('id')
    .where('role', '=', 'coordinator')
    .where('revoked_at', 'is', null)
    .where('account_id', 'not in', [coord, coord2])
    .execute();
  for (const o of others) {
    restoredCoordinators.push(o.id);
    await db
      .updateTable('staff_roles')
      .set({ revoked_at: new Date() })
      .where('id', '=', o.id)
      .execute();
  }
  const mine = await db
    .selectFrom('staff_roles')
    .select(['id', 'account_id'])
    .where('role', '=', 'coordinator')
    .where('account_id', 'in', [coord, coord2])
    .execute();
  await roles.revoke(coord, mine.find((m) => m.account_id === coord2)?.id ?? '', {
    reason: 'Görev devri tamamlandı.',
  });
  assert.equal(
    await code(
      roles.revoke(coord, mine.find((m) => m.account_id === coord)?.id ?? '', {
        reason: 'Kendimi çıkarıyorum.',
      }),
    ),
    'last_coordinator',
  );
});

// ------------------------------------------------------------------ K-17
test('hukuki metin: yayımlanan sürüm değişmez, sezon içinde şartname onay ister', async () => {
  const d = {
    id: null,
    kind: 'terms' as const,
    version: 'sinama-1',
    languageCode: 'tr',
    regionCode: null,
    title: 'Sınama şartları',
    body: 'Bu sınama metni yeterince uzundur ve bir şey ifade etmez.',
    effectiveFrom: '2099-01-01T00:00:00+03:00',
    changeSummary: 'Sınama için eklendi.',
  };
  assert.equal(
    await code(legal.saveDraft(coord, d)),
    'forbidden',
    'yalnızca hukuk sorumlusu yazar',
  );
  // Kurulum betiğinin taslağı: [TASLAK] ya da [[...]] yer tutucusu kaldıkça yayımlanmaz (Dilim 14)
  const unfinished = await legal.saveDraft(legalOfficer, {
    ...d,
    version: 'sinama-0',
    title: 'Sınama şartları [TASLAK]',
  });
  assert.equal(
    await code(legal.publish(legalOfficer, unfinished.id, { confirmNotAgainstParticipants: true })),
    'legal_draft_unfinished',
  );
  const placeholder = await legal.saveDraft(legalOfficer, {
    ...d,
    id: unfinished.id,
    version: 'sinama-0',
    body: `${d.body} Başvuru: [[BAŞVURU E-POSTASI]].`,
  });
  assert.equal(
    await code(
      legal.publish(legalOfficer, placeholder.id, { confirmNotAgainstParticipants: true }),
    ),
    'legal_draft_unfinished',
  );
  await legal.deleteDraft(legalOfficer, unfinished.id);
  const saved = await legal.saveDraft(legalOfficer, d);
  await legal.publish(legalOfficer, saved.id, { confirmNotAgainstParticipants: false });
  await assert.rejects(
    sql`UPDATE legal_documents SET body = 'x' WHERE version = 'sinama-1'`.execute(db),
    /değiştirilemez/,
  );
  assert.equal(
    await code(legal.saveDraft(legalOfficer, d)),
    'conflict',
    'aynı sürüm numarası yeniden kullanılamaz',
  );

  // Şartname: 2099 sezonu yazım döneminde → onay şart
  const cr = await legal.saveDraft(legalOfficer, {
    ...d,
    kind: 'contest_rules',
    version: 'sinama-2',
  });
  assert.equal(
    await code(legal.publish(legalOfficer, cr.id, { confirmNotAgainstParticipants: false })),
    'season_rules_change',
  );
  await legal.publish(legalOfficer, cr.id, { confirmNotAgainstParticipants: true });
  const page = await legal.page(legalOfficer);
  assert.ok(page.documents.some((x) => x.version === 'sinama-2'));
  assert.ok(!page.drafts.some((x) => x.version === 'sinama-2'));
});

// ------------------------------------------------------------------ K-19
test('kaynak: ilmî ekip ekler, ikinci kişi doğrular, düzeltme yeni sürüm olur', async () => {
  const b = {
    kind: 'hadith' as const,
    refLabel: 'Sınama, Hadis 1',
    languageCode: 'tr',
    content: 'Sınama hadisinin meali.',
    translationSource: 'meâlen',
    authenticity: 'Sahih',
    unusableReason: null,
  };
  assert.equal(await code(scripture.add(coord, b)), 'forbidden', 'ilmî ekip dışı ekleyemez');
  await scripture.add(theo, b);
  assert.equal(await code(scripture.add(theo, b)), 'conflict');
  const item = (await scripture.page(theo, {})).items.find((i) => i.refLabel === b.refLabel);
  assert.ok(item);
  assert.equal(item.verified, false);
  assert.equal(
    await code(scripture.verify(theo, item.id)),
    'forbidden',
    'kendi kaynağını doğrulayamaz',
  );
  await scripture.verify(theo2, item.id);

  await scripture.edit(theo, item.id, { ...b, content: 'Düzeltilmiş meal.' });
  const all = await scripture.page(theo, {});
  const cur = all.items.filter((i) => i.refLabel === b.refLabel);
  assert.equal(cur.length, 1, 'yalnızca güncel sürüm listelenir');
  assert.equal(cur[0]?.version, 2);
  assert.equal(cur[0]?.verified, false, 'yeni sürüm yeniden doğrulama bekler');
  const old = await db
    .selectFrom('scripture_sources')
    .select('replaced_by')
    .where('id', '=', item.id)
    .executeTakeFirstOrThrow();
  assert.equal(old.replaced_by, cur[0]?.id);

  // Öneri kabulü kaynak etiketi ister
  const sg = await db
    .insertInto('scripture_suggestions')
    .values({
      kind: 'quran',
      cited_ref: 'Sınama sûresi, 1',
      quoted_text: 'Sınama âyeti.',
      language_code: 'tr',
      suggested_by: theo,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(
    await code(scripture.decide(theo, sg.id, { decision: 'accept', translationSource: null })),
    'validation',
  );
  await scripture.decide(theo, sg.id, { decision: 'accept', translationSource: 'meâlen' });
  assert.equal(
    await code(scripture.decide(theo, sg.id, { decision: 'reject', translationSource: null })),
    'not_found',
  );
});

// ------------------------------------------------------------------ B7
test('B7: tamamlama dönemi bitince son bölümü olmayan eser tamamlanmadı olur', async () => {
  const mk = async (title: string, finalStatus: string | null) => {
    const a = await account('y-b7');
    const w = await db
      .insertInto('works')
      .values({
        author_account_id: a,
        season_id: seasonId,
        genre_code: 'story',
        level_code: 'high',
        section: 'everyone',
        language_code: 'tr',
        is_serial: true,
        title,
        status: 'active',
        is_noncompeting: false,
      })
      .returning('id')
      .executeTakeFirstOrThrow();
    if (finalStatus)
      await db
        .insertInto('work_parts')
        .values({
          work_id: w.id,
          part_no: 1,
          is_final: true,
          status: finalStatus as 'in_review',
          first_submitted_at: new Date('2099-05-01T10:00:00+03:00'),
        })
        .execute();
    return w.id;
  };
  const none = await mk('Son bölümsüz', null);
  const pending = await mk('Denetimde son bölüm', 'in_review');
  const rejected = await mk('Reddedilen son bölüm', 'rejected');
  const changed = await seasons.sweepIncomplete(seasonId);
  assert.ok(changed >= 2);
  const st = async (id: string) =>
    (await db.selectFrom('works').select('status').where('id', '=', id).executeTakeFirstOrThrow())
      .status;
  assert.equal(await st(none), 'incomplete');
  assert.equal(await st(pending), 'active', 'denetimdeki son bölüm sonuçlanana dek korunur');
  assert.equal(await st(rejected), 'incomplete');
  const note = await db
    .selectFrom('notifications')
    .select('kind')
    .where('dedupe_key', '=', `incomplete:${none}`)
    .executeTakeFirst();
  assert.equal(note?.kind, 'work_ended');
  assert.equal(await seasons.sweepIncomplete(seasonId), 0, 'ikinci tarama değişiklik yapmaz');
});

// ------------------------------------------------------------------ K-01, K-08, E1
test('ana sayfa: koruma görevlisi yalnızca sayıyı görür', async () => {
  const guard = await account('y-koruma');
  await give(guard, 'safeguarding_officer');
  const d = await dash.get(guard);
  assert.equal(d.limited, true);
  assert.equal(d.today, null);
  assert.equal(d.queue, null);
  const wide = await dash.get(coord);
  assert.equal(wide.limited, false);
  assert.ok(wide.today);
  assert.equal(await code(dash.get(await account('y-okur'))), 'forbidden');
});

test('günlük liste: üç gün kuralı, girdilerle yeniden hesap, düzeltilmiş liste', async () => {
  const seed = await db
    .selectFrom('seasons')
    .select('id')
    .where('season_year', '=', 2027)
    .executeTakeFirstOrThrow();
  await db
    .updateTable('seasons')
    .set({ status: 'archived' })
    .where('season_year', '=', 2099)
    .execute();
  await db.updateTable('seasons').set({ status: 'writing' }).where('id', '=', seed.id).execute();
  const listedBefore = await db
    .selectFrom('works')
    .select(['id', 'listed', 'delist_reason'])
    .where('season_id', '=', seed.id)
    .execute();
  let votesBefore: { id: string; status: string }[] = [];
  let partSnapshot: { work_id: string; first_submitted_at: Date | null } | null = null;
  const DAY = '2027-03-20';
  const LIST = '2027-03-21';
  try {
    // Bir bölümlü eser 10 Mart'ta bölüm göndermiş, sonra hiç göndermemiş: 20 Mart'ta listeden çıkmalı.
    const target = await db
      .selectFrom('works as w')
      .innerJoin('work_parts as p', 'p.work_id', 'w.id')
      .select(['w.id as work_id', 'p.id as part_id', 'p.first_submitted_at'])
      .where('w.season_id', '=', seed.id)
      .where('w.is_serial', '=', true)
      .where('w.status', '=', 'active')
      .where('p.part_no', '=', 1)
      .executeTakeFirstOrThrow();
    partSnapshot = target;
    await db
      .updateTable('work_parts')
      .set({ first_submitted_at: new Date('2027-03-10T10:00:00+03:00') })
      .where('work_id', '=', target.work_id)
      .execute();
    const r = await lists.runDay(seed.id, DAY);
    assert.ok(r.lists > 0, 'listeler üretildi');
    // Bölümlü ve bölümü gelmeyen eserler üç gün kuralıyla listeden çıkar
    const delisted = await db
      .selectFrom('works')
      .select('id')
      .where('season_id', '=', seed.id)
      .where('delist_reason', '=', 'three_day')
      .execute();
    assert.ok(
      delisted.some((d) => d.id === target.work_id),
      'bölümü gelmeyen eser listeden çıktı',
    );

    const again = await lists.runDay(seed.id, DAY);
    assert.equal(again.lists, 0, 'var olan listeye dokunulmaz');

    const page = await audit.page(officer, { date: LIST });
    assert.ok(page.lists.length > 0);
    assert.equal(await code(audit.page(await account('y-okur2'), { date: LIST })), 'forbidden');
    const top = page.lists.find((l) => l.kind === 'top10' && l.entries.length);
    if (top) {
      assert.ok(top.entries.every((e) => e.score !== null && e.inputs !== null));
      assert.ok(
        !top.entries.some((e) => delisted.some((d) => d.id === e.workId)),
        'listeden çıkan eser listede yok',
      );
      const rec = await audit.recompute(officer, top.id);
      assert.equal(rec.differs, false, 'aynı girdiyle aynı sonuç');
      assert.equal(
        await code(
          audit.publishRecompute(officer, rec.recomputeId, { reason: 'Fark yok ama deniyorum.' }),
        ),
        'no_difference',
      );
      // Girdi bozulursa (ör. sonradan geçersiz sayılan oy) fark çıkar ve gerekçeyle yayımlanır
      const first = top.entries[0];
      if (first && top.entries.length > 1) {
        await db
          .updateTable('work_daily_scores')
          .set({ inputs: sql`jsonb_set(inputs, '{reads}', '0')` })
          .where('work_id', '=', first.workId)
          .where('stat_date', '=', new Date(`${DAY}T00:00:00Z`))
          .execute();
        const rec2 = await audit.recompute(officer, top.id);
        if (rec2.differs) {
          assert.equal(
            await code(
              audit.publishRecompute(coord, rec2.recomputeId, { reason: 'Gerekçeli düzeltme.' }),
            ),
            'forbidden',
          );
          await audit.publishRecompute(officer, rec2.recomputeId, {
            reason: 'Okur girdisi düzeltildi.',
          });
          const l = await db
            .selectFrom('daily_lists')
            .select(['revision', 'correction_reason'])
            .where('id', '=', top.id)
            .executeTakeFirstOrThrow();
          assert.equal(l.revision, 2);
          assert.equal(l.correction_reason, 'Okur girdisi düzeltildi.');
        }
      }
    }
    // Hile işareti: yazarın bilgisi dışında doğrulanırsa oylar geçersiz sayılır
    const flag = await db
      .selectFrom('fraud_flags')
      .select(['id', 'work_id'])
      .where('status', '=', 'open')
      .executeTakeFirst();
    if (flag) {
      votesBefore = await db
        .selectFrom('votes')
        .select(['id', 'status'])
        .where('work_id', '=', flag.work_id as string)
        .execute();
      assert.equal(
        await code(
          audit.result(officer, flag.id, {
            result: 'confirmed',
            authorInvolved: false,
            note: 'kısa',
          }),
        ),
        'ok',
      );
      assert.equal(
        await code(
          audit.result(officer, flag.id, {
            result: 'cleared',
            authorInvolved: false,
            note: 'İkinci karar denemesi.',
          }),
        ),
        'wrong_state',
      );
      await db
        .updateTable('fraud_flags')
        .set({ status: 'open', reviewed_at: null, reviewed_by: null })
        .where('id', '=', flag.id)
        .execute();
    }
  } finally {
    await db
      .deleteFrom('daily_lists')
      .where('list_date', '=', new Date(`${LIST}T00:00:00Z`))
      .execute();
    await db
      .deleteFrom('work_daily_scores')
      .where('stat_date', '>=', new Date('2027-03-14T00:00:00Z'))
      .where('stat_date', '<=', new Date(`${DAY}T00:00:00Z`))
      .execute();
    await db
      .deleteFrom('part_daily_stats')
      .where('stat_date', '>=', new Date('2027-03-14T00:00:00Z'))
      .where('stat_date', '<=', new Date(`${DAY}T00:00:00Z`))
      .execute();
    await db.deleteFrom('notifications').where('dedupe_key', 'like', 'list:%').execute();
    for (const v of votesBefore)
      await db
        .updateTable('votes')
        .set({ status: v.status as 'valid' })
        .where('id', '=', v.id)
        .execute();
    if (partSnapshot)
      await db
        .updateTable('work_parts')
        .set({ first_submitted_at: partSnapshot.first_submitted_at })
        .where('work_id', '=', partSnapshot.work_id)
        .execute();
    for (const w of listedBefore)
      await db
        .updateTable('works')
        .set({ listed: w.listed, delist_reason: w.delist_reason })
        .where('id', '=', w.id)
        .execute();
    await db.updateTable('seasons').set({ status: 'archived' }).where('id', '=', seed.id).execute();
  }
});
