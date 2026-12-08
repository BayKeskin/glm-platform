// Dilim 10 güvenlik gözden geçirmesi: çıkar çatışması, kurul değişikliği, kilitten sonra değişiklik, onayın
// hesaba bağlanması, ileri tarihli ilan, ödül geri alma yarışı, yarışmadan çıkarma ve okura görünen ödüller.
// Sınama kendi kategorisini (şiir / yetişkin / Yazarlar Bölümü), hesaplarını ve eserlerini açar ve siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { NotifyService } from '../notify/notify.service';
import { AdminBase } from '../program/admin-base';
import { SanctionsService } from '../protection/sanctions.service';
import { ReaderBase } from '../reader/reader-base';
import { ResultsService as ReaderResults } from '../reader/results.service';
import { ContentActions } from '../review/content-actions';
import { AwardsService } from './awards.service';
import { DeclarationService } from './declaration.service';
import { JudgeService } from './judge.service';
import { JudgingBase } from './judging-base';
import { ResultsService } from './results.service';
import { RoundsService } from './rounds.service';

const db = createDb(config.databaseUrl);
const admin = new AdminBase(db);
const notify = new NotifyService(db);
const base = new JudgingBase(admin, db, notify);
const rounds = new RoundsService(base);
const judge = new JudgeService(base, rounds);
const decl = new DeclarationService(base);
const results = new ResultsService(base);
const awards = new AwardsService(base, results);
const reader = new ReaderResults(new ReaderBase(db));
const sanctions = new SanctionsService(admin, db, new ContentActions(notify));

const made: string[] = [];
let n = 0;
async function account(pen: string) {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: '1980-01-01',
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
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
const penOf = async (id: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', id)
      .executeTakeFirstOrThrow()
  ).pen_name;
const give = (a: string, r: string, season: string | null = null, specs: string[] = []) =>
  sql`INSERT INTO staff_roles (account_id, role, season_id, specialties) VALUES (${a}, ${r}::staff_role, ${season}, ${specs})`.execute(
    db,
  );
const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException) {
      const r = e.getResponse() as { code?: string };
      return r.code ?? (e.getStatus() === 403 ? 'forbidden' : String(e.getStatus()));
    }
    throw e;
  }
  return 'ok';
};
const sign = (j: string, conflicts: { penName: string; reason: 'friendship' }[] = []) =>
  decl.sign(j, { conflicts, noOtherConflict: true, confidentiality: true });

let season: string;
let category: string;
let coord: string;
let dataOff: string;
let theologian: string;
let editor: string;
const judges: string[] = [];
const authors: string[] = [];
const works: string[] = [];

async function publishedWork(author: string, title: string) {
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: author,
      season_id: season,
      category_id: category,
      genre_code: 'poem',
      level_code: 'adult',
      section: 'authors',
      language_code: 'tr',
      is_serial: false,
      title,
      status: 'completed',
      completed_at: new Date('2026-04-01'),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const part = await db
    .insertInto('work_parts')
    .values({ work_id: w.id, part_no: 1, status: 'draft', is_final: true })
    .returning('id')
    .executeTakeFirstOrThrow();
  const text = `${title}: yol uzar, dize kısalır.`;
  const rev = await db
    .insertInto('part_revisions')
    .values({
      part_id: part.id,
      revision_no: 1,
      kind: 'original',
      body: JSON.stringify({
        type: 'doc',
        content: [{ type: 'paragraph', content: [{ type: 'text', text }] }],
      }),
      body_text: text,
      word_count: 120,
      content_hash: `h-${part.id}`,
      created_by: author,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const sub = await db
    .insertInto('submissions')
    .values({
      part_id: part.id,
      revision_id: rev.id,
      kind: 'new',
      status: 'decided',
      language_code: 'tr',
      target_at: new Date(),
      due_at: new Date(),
      decided_at: new Date(),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await db
    .insertInto('review_decisions')
    .values({
      submission_id: sub.id,
      decided_by: editor,
      decider_kind: 'editor',
      outcome: 'publish',
      read_seconds: 100,
    })
    .execute();
  await db
    .updateTable('work_parts')
    .set({
      status: 'published',
      published_revision_id: rev.id,
      published_at: new Date('2026-03-01'),
    })
    .where('id', '=', part.id)
    .execute();
  for (const r of judges.slice(0, 3))
    await db
      .insertInto('votes')
      .values({
        account_id: r,
        part_id: part.id,
        work_id: w.id,
        kind: 'three_question',
        q_theme: 4,
        q_thought: 4,
        q_recommend: 4,
        created_at: new Date('2026-05-01'),
      })
      .execute();
  return w.id;
}

before(async () => {
  season = (
    await db
      .selectFrom('seasons')
      .select('id')
      .where('season_year', '=', 2026)
      .executeTakeFirstOrThrow()
  ).id;
  category = (
    await db
      .insertInto('categories')
      .values({
        season_id: season,
        genre_code: 'poem',
        level_code: 'adult',
        section: 'authors',
        language_code: 'tr',
        is_open: true,
        judge_weight: 0.6,
        reader_weight: 0.4,
        min_votes: 3,
      })
      .returning('id')
      .executeTakeFirstOrThrow()
  ).id;
  coord = await account('hg-koord');
  dataOff = await account('hg-veri');
  theologian = await account('hg-ilmi');
  editor = await account('hg-editor');
  await give(coord, 'coordinator');
  await give(dataOff, 'data_officer');
  await give(theologian, 'board_member', null, ['theology']);
  for (let i = 0; i < 6; i++) {
    const j = await account(`hg-hakem${i}`);
    await give(j, 'judge', season);
    judges.push(j);
  }
  for (let i = 0; i < 4; i++) {
    const a = await account(`hg-yazar${i}`);
    authors.push(a);
    works.push(await publishedWork(a, `Güvenlik Şiiri ${i}`));
  }
});

after(async () => {
  const mine = sql`(${sql.join(made)})`;
  await sql`ALTER TABLE review_decisions DISABLE TRIGGER review_decisions_immutable`.execute(db);
  await sql`ALTER TABLE judge_scores DISABLE TRIGGER judge_scores_locked`.execute(db);
  try {
    await sql`DELETE FROM awards WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM sanctions WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM board_cases WHERE opened_by IN ${mine}`.execute(db);
    await sql`DELETE FROM category_results WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM work_results WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM final_panel_members WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM judging_rounds WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM blind_codes WHERE work_id IN (SELECT id FROM works WHERE category_id = ${category})`.execute(
      db,
    );
    await sql`DELETE FROM review_decisions WHERE decided_by IN ${mine}`.execute(db);
    await sql`DELETE FROM works WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM categories WHERE id = ${category}`.execute(db);
    await sql`DELETE FROM conflict_declarations WHERE declarer_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM notifications WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM staff_roles WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  } finally {
    await sql`ALTER TABLE judge_scores ENABLE TRIGGER judge_scores_locked`.execute(db);
    await sql`ALTER TABLE review_decisions ENABLE TRIGGER review_decisions_immutable`.execute(db);
    await db.destroy();
  }
});

const scoreBody = (total: number, o: Record<string, unknown> = {}) => ({
  themeFit: total,
  accuracy: total,
  literaryValue: total,
  originality: total,
  readerImpact: total,
  seriousAccuracyError: false,
  accuracyErrorNote: null,
  rationale:
    'Dizeler yolun yorgunluğunu taşıyor; imgeler tutarlı ve kendine özgü bir sesle kurulmuş.',
  shareWithAuthor: true,
  committeeNote: null,
  ...o,
});

const activeAwards = () =>
  db
    .selectFrom('awards')
    .select(['id', 'kind', 'work_id', 'announced_at'])
    .where('category_id', '=', category)
    .where('revoked_at', 'is', null)
    .execute();
const publicAwards = async () =>
  (await reader.page({ sezon: 2026, kategori: category })).categories
    .find((c) => c.categoryId === category)
    ?.awards.map((a) => [a.kind, a.workId]) ?? [];
const boardCase = async (workId: string) =>
  (
    await db
      .insertInto('board_cases')
      .values({
        subject_type: 'work',
        subject_id: workId,
        reason: 'other',
        opened_by: coord,
        status: 'decided',
        outcome: 'remove',
        decided_at: new Date(),
      })
      .returning('id')
      .executeTakeFirstOrThrow()
  ).id;

test('hakemlik ve sonuç: çatışma, kilit, onay, ilan ve ödül bütünlüğü', async () => {
  // ---- ön eleme. j3 birinci yazarı tanıyor.
  const j3 = judges[3] as string;
  for (const j of judges) if (j !== j3) await sign(j);
  await sign(j3, [{ penName: await penOf(authors[0] as string), reason: 'friendship' }]);
  await rounds.save(coord, {
    categoryId: category,
    stage: 'preliminary',
    judgesPerWork: 2,
    threshold: 100,
    shortlistSize: 3,
    opensAt: '2026-06-01T00:00:00+03:00',
    closesAt: '2099-06-20T00:00:00+03:00',
  });
  const prelimId = (await rounds.page(coord, season)).categories.find(
    (c) => c.categoryId === category,
  )?.rounds[0]?.roundId as string;
  await rounds.codes(coord, category);
  await rounds.distribute(coord, prelimId);
  await rounds.open(coord, prelimId);
  const assigned = await db
    .selectFrom('judge_assignments as a')
    .innerJoin('blind_codes as b', 'b.blind_code', 'a.blind_code')
    .select(['a.id', 'a.judge_account_id', 'a.blind_code', 'b.work_id'])
    .where('a.round_id', '=', prelimId)
    .execute();
  const codeOf = (w: string) => assigned.find((a) => a.work_id === w)?.blind_code as string;
  const codes = works.map((w) => codeOf(w));
  const on = (w: number) => assigned.filter((a) => a.work_id === works[w]);

  // ---- puan gönderdikten sonra beyan edilen çatışma: puan sessizce sayılmaz, çekilme onayı bekler
  const late = on(1).find((a) => a.judge_account_id !== j3) as (typeof assigned)[number];
  const J = late.judge_account_id;
  await judge.submit(J, codes[1] as string, scoreBody(80));
  await sign(J, [{ penName: await penOf(authors[1] as string), reason: 'friendship' }]);
  const pending = await db
    .selectFrom('judge_assignments')
    .select(['status', 'recusal_requested_at', 'recusal_reason'])
    .where('id', '=', late.id)
    .executeTakeFirstOrThrow();
  assert.equal(pending.status, 'submitted');
  assert.ok(pending.recusal_requested_at, 'sonradan beyan edilen çatışma çekilme isteği açar');
  assert.equal(pending.recusal_reason, 'known_author');
  assert.equal(
    await code(rounds.lock(coord, prelimId, { reason: 'Deneme.' })),
    'scores_missing',
    'çekilme kararı verilmeden tur kilitlenmez',
  );
  await rounds.recusal(coord, late.id, { approve: true, reason: 'Hakem yazarı tanıyor.' });

  // Bütün etkin atamalar puanlanır (eser 0: 90, 1: 80, 2: 70, 3: 50 ve doğruluk işareti)
  const target = [90, 80, 70, 50];
  const open = await db
    .selectFrom('judge_assignments')
    .select(['judge_account_id', 'blind_code'])
    .where('round_id', '=', prelimId)
    .where('status', 'in', ['assigned', 'in_progress'])
    .execute();
  for (const a of open) {
    const w = codes.indexOf(a.blind_code);
    await judge.submit(
      a.judge_account_id,
      a.blind_code,
      scoreBody(
        target[w] as number,
        w === 3
          ? { seriousAccuracyError: true, accuracyErrorNote: 'Ayet meali yanlış aktarılmış.' }
          : {},
      ),
    );
  }
  assert.ok(
    !(await db
      .selectFrom('judge_assignments')
      .select('id')
      .where('round_id', '=', prelimId)
      .where('judge_account_id', '=', J)
      .where('blind_code', '=', codes[1] as string)
      .where('status', 'in', ['assigned', 'in_progress', 'submitted'])
      .executeTakeFirst()),
    'çatışan hakemin puanı etkin değil',
  );
  const flags = (await rounds.page(theologian, season)).accuracyFlags.filter(
    (f) => f.blindCode === codes[3],
  );
  for (const f of flags)
    await rounds.accuracy(theologian, f.assignmentId, {
      verdict: 'dismissed',
      note: 'Meal kabul edilebilir.',
    });
  const flag = flags[0];
  await rounds.lock(coord, prelimId, { reason: 'Bütün puanlar geldi.' });
  assert.equal(
    await code(
      rounds.accuracy(theologian, flag?.assignmentId as string, {
        verdict: 'confirmed',
        note: 'Fikir değişti.',
      }),
    ),
    'round_locked',
    'kilitli turda doğruluk kararı değişmez',
  );

  // ---- final: kurulda kısa listedeki yazarla çatışan üye olamaz
  const free = judges.filter((j) => j !== J && j !== j3);
  const [p0, p1, p2, p3] = free as [string, string, string, string];
  await rounds.save(coord, {
    categoryId: category,
    stage: 'final',
    judgesPerWork: 3,
    threshold: 100,
    shortlistSize: 3,
    opensAt: '2026-07-01T00:00:00+03:00',
    closesAt: '2099-07-20T00:00:00+03:00',
  });
  const finalId = (
    await db
      .selectFrom('judging_rounds')
      .select('id')
      .where('category_id', '=', category)
      .where('stage', '=', 'final')
      .executeTakeFirstOrThrow()
  ).id;
  await rounds.panel(coord, category, { members: await Promise.all([p0, p1, j3].map(penOf)) });
  assert.equal(await code(rounds.distribute(coord, finalId)), 'panel_conflict');

  // Planlı finalde kurul değişince çıkan üyenin ataması kalmaz
  await rounds.panel(coord, category, { members: await Promise.all([p0, p1, p2].map(penOf)) });
  await rounds.distribute(coord, finalId);
  await rounds.panel(coord, category, { members: await Promise.all([p0, p1, p3].map(penOf)) });
  const leftover = await db
    .selectFrom('judge_assignments')
    .select('id')
    .where('round_id', '=', finalId)
    .where('judge_account_id', '=', p2)
    .execute();
  assert.equal(leftover.length, 0, 'kuruldan çıkan üyenin final ataması silindi');
  await rounds.distribute(coord, finalId);
  await rounds.open(coord, finalId);
  const panel = [p0, p1, p3];
  const shortlist = codes.slice(0, 3) as string[];
  // Finalde yeniden atama kurul dışına çıkmaz (p2 hakem ama kurulda değil)
  const fx = await db
    .selectFrom('judge_assignments')
    .select('id')
    .where('round_id', '=', finalId)
    .where('judge_account_id', '=', p1)
    .executeTakeFirstOrThrow();
  for (const to of [null, await penOf(p2)])
    assert.equal(
      await code(rounds.reassign(coord, fx.id, { toPenName: to, reason: 'Üye hastalandı.' })),
      'no_candidate',
    );
  assert.equal(
    (
      await db
        .selectFrom('judge_assignments')
        .select('status')
        .where('id', '=', fx.id)
        .executeTakeFirstOrThrow()
    ).status,
    'assigned',
    'başarısız yeniden atama eski atamayı bozmaz',
  );
  for (const m of panel)
    for (const [i, c] of shortlist.entries())
      await judge.submit(m, c, scoreBody(90 - i * 5), 'final');
  for (const m of panel) await judge.minutes(m, finalId, { noAward: false });

  // Final puanının kilidi açılınca tutanak onayları düşer
  const fa = await db
    .selectFrom('judge_assignments')
    .select('id')
    .where('round_id', '=', finalId)
    .where('judge_account_id', '=', p0)
    .where('blind_code', '=', shortlist[0] as string)
    .executeTakeFirstOrThrow();
  await rounds.unlock(coord, fa.id, { reason: 'Üye puanı yanlış girdiğini bildirdi.' });
  const mins = await db
    .selectFrom('final_minutes')
    .select('account_id')
    .where('round_id', '=', finalId)
    .execute();
  assert.equal(mins.length, 0, 'puan değişince tutanak yeniden onaylanır');
  await judge.submit(p0, shortlist[0] as string, scoreBody(91), 'final');
  for (const m of panel) await judge.minutes(m, finalId, { noAward: false });
  await rounds.lock(coord, finalId, { reason: 'Kurul tutanağı onaylandı.' });

  // ---- onay, onaylayanın gördüğü hesaba bağlı
  await results.compute(coord, category, { note: null });
  await results.approve(coord, category, { as: 'coordinator', revision: 1 });
  await results.compute(coord, category, { note: null });
  assert.equal(
    await code(results.approve(dataOff, category, { as: 'data_officer', revision: 1 })),
    'stale_revision',
  );
  await results.approve(coord, category, { as: 'coordinator', revision: 2 });
  await results.approve(dataOff, category, { as: 'data_officer', revision: 2 });

  // ---- geriye tarihli ilan itiraz süresini kısaltır: reddedilir
  assert.equal(
    await code(
      results.announce(coord, category, {
        announceAt: new Date(Date.now() - 3_600_000).toISOString(),
      }),
    ),
    'past_date',
  );
  const future = new Date(Date.now() + 3_600_000);
  await results.announce(coord, category, { announceAt: future.toISOString() });
  assert.deepEqual(await publicAwards(), [], 'ileri tarihli ilan zamanı gelmeden görünmez');
  // Başka kategori ilan edilmişken (tohumdaki hikâye/lise) bekleyen kategori listelenmez
  const listed = (await reader.page({ sezon: 2026 })).categories;
  assert.ok(listed.some((c) => c.state === 'announced'));
  assert.ok(!listed.some((c) => c.categoryId === category), 'bekleyen kategori ipucu vermez');
  assert.ok(!listed.some((c) => (c.state as string) === 'held'));
  // Yazar bildirimi de ilan anında görünür
  const queued = await db
    .selectFrom('notifications')
    .select('scheduled_for')
    .where('account_id', '=', authors[0] as string)
    .where('kind', '=', 'result')
    .where('channel', '=', 'in_app')
    .execute();
  assert.ok(queued.length > 0);
  for (const q of queued) assert.ok(new Date(q.scheduled_for).getTime() >= future.getTime() - 1000);
  assert.ok(!(await notify.list(authors[0] as string)).items.some((i) => i.kind === 'result'));
  assert.equal(
    (await results.breakdown(authors[0] as string, works[0] as string)).published,
    false,
  );

  // İlan beklerken geri alınan ödülün yerine yükselen ödül de ilan anını bekler
  const first = (await activeAwards()).find((a) => a.kind === 'first');
  assert.equal(first?.work_id, works[0]);
  await awards.revoke(coord, first?.id as string, {
    boardCaseId: await boardCase(works[0] as string),
    reason: 'Kurul intihali doğruladı.',
  });
  for (const a of await activeAwards())
    assert.ok(
      new Date(a.announced_at as Date).getTime() >= future.getTime(),
      'yükselen ödül ilandan önce okura görünmez',
    );
  assert.deepEqual(await publicAwards(), []);

  // İlan anı geldi (zamanı öne çek)
  const past = new Date(Date.now() - 60_000);
  await db
    .updateTable('awards')
    .set({ announced_at: past })
    .where('category_id', '=', category)
    .where('announced_at', 'is not', null)
    .execute();
  await db
    .updateTable('category_results')
    .set({ announce_at: past, announced_at: past })
    .where('category_id', '=', category)
    .execute();
  await db
    .updateTable('work_results')
    .set({ published_at: past })
    .where('category_id', '=', category)
    .execute();
  const shown = await publicAwards();
  assert.ok(shown.some(([k, w]) => k === 'first' && w === works[1]));
  assert.ok(shown.some(([k, w]) => k === 'second' && w === works[2]));
  assert.equal((await results.breakdown(authors[1] as string, works[1] as string)).published, true);

  // ---- yarışmadan çıkarma ödülü düşürür; kaldırılınca geri gelir
  const dq = await boardCase(works[2] as string);
  await sanctions.apply(coord, {
    penName: await penOf(authors[2] as string),
    kind: 'disqualification',
    reasonCode: 'plagiarism',
    reason: 'Kurul eserin yarışmadan çıkarılmasına karar verdi.',
    workId: works[2] as string,
    boardCaseId: dq,
    days: null,
  });
  assert.ok(
    !(await publicAwards()).some(([, w]) => w === works[2]),
    'çıkarılan eserin ödülü okura görünmez',
  );
  const s = await db
    .selectFrom('sanctions')
    .select('id')
    .where('board_case_id', '=', dq)
    .executeTakeFirstOrThrow();
  await sanctions.lift(coord, s.id, { reason: 'İtiraz üzerine kurul kararını kaldırdı.' });
  assert.ok(
    (await publicAwards()).some(([k, w]) => k === 'second' && w === works[2]),
    'çıkarma kalkınca ödül geri gelir',
  );

  // ---- yayından kaldırılan eserin ödülü herkese açık listede görünmez
  await db
    .updateTable('works')
    .set({ status: 'removed' })
    .where('id', '=', works[1] as string)
    .execute();
  assert.ok(!(await publicAwards()).some(([, w]) => w === works[1]));
  await db
    .updateTable('works')
    .set({ status: 'completed' })
    .where('id', '=', works[1] as string)
    .execute();

  // ---- ilandan sonra yeniden hesap: onaylanıp ilan edilene dek yazar yeni sayıları görmez
  await results.compute(coord, category, { note: 'Hesap hatası düzeltildi.' });
  assert.equal(
    (await results.breakdown(authors[1] as string, works[1] as string)).published,
    false,
  );
  assert.equal(
    (await results.mine(authors[1] as string)).items.some((i) => i.workId === works[1]),
    false,
  );

  // ---- iki eşzamanlı geri alma aynı sıraya iki ödül çıkarmaz
  const act = await activeAwards();
  const a1 = act.find((a) => a.work_id === works[1] && a.kind === 'first');
  const a2 = act.find((a) => a.work_id === works[2] && a.kind === 'second');
  const [c1, c2] = [await boardCase(works[1] as string), await boardCase(works[2] as string)];
  await Promise.all([
    awards.revoke(coord, a1?.id as string, { boardCaseId: c1, reason: 'Kurul kararı birinci.' }),
    awards.revoke(coord, a2?.id as string, { boardCaseId: c2, reason: 'Kurul kararı ikinci.' }),
  ]);
  const after2 = await activeAwards();
  for (const w of [works[0], works[1], works[2]])
    assert.ok(!after2.some((a) => a.work_id === w), 'geri alınan eserler ödülsüz');
  const kinds = after2.map((a) => a.kind);
  assert.equal(new Set(kinds).size, kinds.length, 'aynı türde iki ödül yok');
  // Aynı ödülü iki kez geri alma ikinci yaptırımı yazmaz
  assert.equal(
    await code(
      awards.revoke(coord, a1?.id as string, { boardCaseId: c1, reason: 'Kurul kararı yine.' }),
    ),
    'revoked',
  );
});
