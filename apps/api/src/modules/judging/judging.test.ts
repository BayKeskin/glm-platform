// Saf hesap sınamaları ve tohumlanmış veritabanında baştan sona bir hakem turu (E3…E6).
// Sınama kendi kategorisini, hesaplarını ve eserlerini açar ve siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { NotifyService } from '../notify/notify.service';
import { AdminBase } from '../program/admin-base';
import { ReaderBase } from '../reader/reader-base';
import { ResultsService as ReaderResults } from '../reader/results.service';
import { AwardsService } from './awards.service';
import { DeclarationService } from './declaration.service';
import { JudgeService } from './judge.service';
import { JudgingBase } from './judging-base';
import { combineJudges, computeResults, placements, type ResultInput } from './results';
import { ResultsService } from './results.service';
import { RoundsService } from './rounds.service';

// ------------------------------------------------------------------ saf hesap
const input = (o: Partial<ResultInput> & { workId: string }): ResultInput => ({
  status: 'completed',
  noncompeting: false,
  accuracyError: false,
  judgeScore: 80,
  accuracyAvg: 80,
  dailyAvg: 0.8,
  voteAvg: 0.8,
  voteCount: 5,
  serial: true,
  regular: false,
  shortlisted: false,
  ...o,
});
const params = { judgeWeight: 0.6, readerWeight: 0.4, bonusPct: 5, minVotes: 3, finalHeld: false };

test('hakem puanı: üç puanda ortanca, ikide ortalama', () => {
  assert.equal(combineJudges([80, 90]), 85);
  assert.equal(combineJudges([60, 90, 85]), 85);
  assert.equal(combineJudges([]), null);
});

test('birleşik puan: ağırlıklar, düzenlilik ek puanı ve uygunluk nedenleri', () => {
  const r = computeResults(
    [
      input({ workId: 'a', judgeScore: 90, regular: true }),
      input({ workId: 'b', judgeScore: 90 }),
      input({ workId: 'c', voteCount: 2 }),
      input({ workId: 'd', accuracyError: true }),
      input({ workId: 'e', status: 'incomplete' }),
      input({ workId: 'f', noncompeting: true }),
      input({ workId: 'g', judgeScore: null }),
    ],
    params,
  );
  const by = Object.fromEntries(r.map((x) => [x.workId, x]));
  assert.equal(by.a?.combined, 90.3, '0,6×90 + 0,4×80 = 86, %5 ek puan 4,3');
  assert.equal(by.b?.combined, 86);
  assert.equal(by.a?.rank, 1);
  assert.equal(by.b?.rank, 2);
  assert.equal(by.c?.reason, 'min_votes');
  assert.equal(by.c?.readerScore, null, 'en az oy yoksa okur puanı hesaplanmaz');
  assert.equal(by.d?.reason, 'accuracy_error');
  assert.equal(by.e?.reason, 'incomplete');
  assert.equal(by.f?.reason, 'noncompeting');
  assert.equal(by.g?.reason, 'not_judged');
  assert.equal(by.d?.rank, null);
});

test('eşitlik: hakem puanı, sonra içerik doğruluğu; hepsi aynıysa sıra ve ödül paylaşılır', () => {
  const r = computeResults(
    [
      // aynı birleşik puan (86): hakem puanı yüksek olan önde
      input({ workId: 'x', judgeScore: 90, dailyAvg: 0.7, voteAvg: 0.7 }),
      input({ workId: 'y', judgeScore: 80, dailyAvg: 0.85, voteAvg: 0.85 }),
      input({ workId: 'p', judgeScore: 70, accuracyAvg: 70 }),
      input({ workId: 'q', judgeScore: 70, accuracyAvg: 70 }),
    ],
    params,
  );
  const by = Object.fromEntries(r.map((x) => [x.workId, x]));
  assert.equal(by.x?.rank, 1);
  assert.equal(by.y?.rank, 2);
  assert.equal(by.p?.rank, 3);
  assert.equal(by.q?.rank, 3);
  assert.ok(by.p?.tie && by.q?.tie);
  const pl = placements(r, { finalHeld: false, noAward: false });
  assert.deepEqual(pl.get('p'), ['third']);
  assert.deepEqual(pl.get('q'), ['third']);
  assert.deepEqual(
    pl.get('y'),
    ['second', 'readers_choice'],
    'Okurların Seçimi yalnızca okur puanıyla',
  );
  const none = placements(r, { finalHeld: false, noAward: true });
  assert.deepEqual([...none.values()].flat(), ['readers_choice'], 'ödüle değer eser yok');
});

test('final yapıldıysa ödül yalnızca kısa listeye', () => {
  const r = computeResults(
    [
      input({ workId: 'k', judgeScore: 70, shortlisted: true }),
      input({ workId: 'l', judgeScore: 95, shortlisted: false }),
    ],
    { ...params, finalHeld: true },
  );
  const by = Object.fromEntries(r.map((x) => [x.workId, x]));
  assert.equal(by.k?.rank, 1);
  const pl = placements(r, { finalHeld: true, noAward: false });
  assert.deepEqual(pl.get('k'), ['first']);
  assert.deepEqual(pl.get('l'), ['readers_choice']);
});

// ------------------------------------------------------------------ veritabanı akışı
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

const made: string[] = [];
let n = 0;
async function account(pen: string, birth = '1980-01-01') {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: birth,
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

let season: string;
let category: string;
let coord: string;
let dataOff: string;
let theologian: string;
const judges: string[] = [];
const authors: string[] = [];
const works: string[] = [];
let editor: string;

async function publishedWork(author: string, title: string) {
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: author,
      season_id: season,
      category_id: category,
      genre_code: 'letter',
      level_code: 'adult',
      section: 'everyone',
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
  const text = `${title}: sevgili kardeşim, bu mektubu yolun yarısında yazıyorum.`;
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
      word_count: 400,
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
  // Tamamlandıktan sonra üç geçerli oy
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
        genre_code: 'letter',
        level_code: 'adult',
        section: 'everyone',
        language_code: 'tr',
        is_open: true,
        judge_weight: 0.6,
        reader_weight: 0.4,
        min_votes: 3,
      })
      .returning('id')
      .executeTakeFirstOrThrow()
  ).id;
  coord = await account('hk-koord');
  dataOff = await account('hk-veri');
  theologian = await account('hk-ilmi');
  editor = await account('hk-editor');
  await give(coord, 'coordinator');
  await give(dataOff, 'data_officer');
  await give(theologian, 'board_member', null, ['theology']);
  for (let i = 0; i < 4; i++) {
    const j = await account(`hk-hakem${i}`);
    await give(j, 'judge', season);
    judges.push(j);
  }
  for (let i = 0; i < 3; i++) {
    const a = await account(`hk-yazar${i}`);
    authors.push(a);
    works.push(await publishedWork(a, `Sınama Mektubu ${i}`));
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
    await sql`DELETE FROM appeals WHERE appellant_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM category_results WHERE category_id = ${category}`.execute(db);
    await sql`DELETE FROM work_results WHERE category_id = ${category}`.execute(db);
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
  rationale: 'Mektubun sesi tutarlı; yolun ortasından yazılmış olması anlatıya gerilim katıyor.',
  shareWithAuthor: true,
  committeeNote: null,
  ...o,
});

test('hakem turu: beyan, kod, dağıtım, kör puanlama, üçüncü hakem, kilit ve sonuç', async () => {
  // Beyan imzalanmadan atama görünmez ve dağıtım imzasız hakemi seçmez
  assert.deepEqual(await judge.home(judges[0] as string), { signed: false, rounds: [] });
  for (const j of judges.slice(0, 3))
    await decl.sign(j, { conflicts: [], noOtherConflict: true, confidentiality: true });
  // dördüncü hakem birinci yazarı tanıyor
  const pen0 = (
    await db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', authors[0] as string)
      .executeTakeFirstOrThrow()
  ).pen_name;
  await decl.sign(judges[3] as string, {
    conflicts: [{ penName: pen0, reason: 'friendship' }],
    noOtherConflict: true,
    confidentiality: true,
  });

  assert.equal(await code(rounds.save(judges[0] as string, {} as never)), 'forbidden');
  await rounds.save(coord, {
    categoryId: category,
    stage: 'preliminary',
    judgesPerWork: 2,
    threshold: 15,
    shortlistSize: 2,
    opensAt: '2026-06-01T00:00:00+03:00',
    closesAt: '2099-06-20T00:00:00+03:00',
  });
  const r0 = (await rounds.page(coord, season)).categories.find((c) => c.categoryId === category);
  const roundId = r0?.rounds[0]?.roundId as string;
  assert.ok(r0?.rounds[0]?.blockers.includes('no_codes'));
  assert.equal(await code(rounds.open(coord, roundId)), 'no_codes');

  await rounds.codes(coord, category);
  const dist = await rounds.distribute(coord, roundId);
  assert.equal(dist.short, 0);
  const assigned = await db
    .selectFrom('judge_assignments as a')
    .innerJoin('blind_codes as b', 'b.blind_code', 'a.blind_code')
    .select(['a.judge_account_id', 'a.blind_code', 'b.work_id'])
    .where('a.round_id', '=', roundId)
    .execute();
  assert.equal(assigned.length, 6);
  assert.ok(
    !assigned.some((x) => x.judge_account_id === judges[3] && x.work_id === works[0]),
    'çatışma beyan edilen yazarın eseri o hakeme gitmez',
  );
  const ustadPage = await rounds.page(coord, season);
  assert.ok(ustadPage.categories.find((c) => c.categoryId === category)?.codeMap?.length === 3);
  await rounds.open(coord, roundId);

  // Kimliksiz görünüm: yazar rumuzu yanıtta hiç yok
  const first = assigned[0] as (typeof assigned)[number];
  const view = await judge.work(first.judge_account_id, first.blind_code);
  assert.ok(view.parts[0]?.body);
  const pens = await db
    .selectFrom('profiles')
    .select('pen_name')
    .where('account_id', 'in', authors)
    .execute();
  const json = JSON.stringify(view);
  for (const p of pens) assert.ok(!json.includes(p.pen_name), 'rumuz hakem ekranına sızmaz');
  // Atanmamış kod: 404
  assert.equal(await code(judge.work(coord, first.blind_code)), 'forbidden');

  // Puanlar: ilk eser için 60 ve 95 (fark 35 > 15 → üçüncü hakem)
  const byCode = new Map<string, string[]>();
  for (const a of assigned)
    byCode.set(a.blind_code, [...(byCode.get(a.blind_code) ?? []), a.judge_account_id]);
  const codeOf = (w: string) => assigned.find((a) => a.work_id === w)?.blind_code as string;
  const c0 = codeOf(works[0] as string);
  const c1 = codeOf(works[1] as string);
  const c2 = codeOf(works[2] as string);
  const [a0, b0] = byCode.get(c0) as string[];
  await judge.submit(a0 as string, c0, scoreBody(60));
  await judge.submit(b0 as string, c0, scoreBody(95));
  const tb = await db
    .selectFrom('judge_assignments')
    .select(['id', 'judge_account_id'])
    .where('round_id', '=', roundId)
    .where('blind_code', '=', c0)
    .where('is_tiebreak', '=', true)
    .executeTakeFirst();
  assert.ok(tb, 'üçüncü hakem atandı');
  // Gönderilen puan kilitli; koordinatör kilidi açınca yeniden gönderilir
  assert.equal(await code(judge.submit(a0 as string, c0, scoreBody(61))), 'locked');
  const aId = (
    await db
      .selectFrom('judge_assignments')
      .select('id')
      .where('round_id', '=', roundId)
      .where('judge_account_id', '=', a0 as string)
      .where('blind_code', '=', c0)
      .executeTakeFirstOrThrow()
  ).id;
  await rounds.unlock(coord, aId, { reason: 'Hakem ölçütü yanlış girdiğini bildirdi.' });
  await judge.submit(a0 as string, c0, scoreBody(62));
  const audit = await db
    .selectFrom('audit_log')
    .select('id')
    .where('action', '=', 'judging.unlock')
    .where('subject_id', '=', aId)
    .executeTakeFirst();
  assert.ok(audit, 'kilit açma kayda düştü');
  await judge.submit(tb?.judge_account_id as string, c0, scoreBody(80));

  // İkinci eser: doğruluk hatası işaretlendi; ilmî ekip doğrulamadan tur kilitlenmez
  const [a1, b1] = byCode.get(c1) as string[];
  await judge.submit(
    a1 as string,
    c1,
    scoreBody(90, {
      seriousAccuracyError: true,
      accuracyErrorNote: 'Hadis kaynağı yanlış aktarılmış.',
    }),
  );
  await judge.submit(b1 as string, c1, scoreBody(88));
  const [a2, b2] = byCode.get(c2) as string[];
  await judge.submit(a2 as string, c2, scoreBody(70));
  await judge.submit(b2 as string, c2, scoreBody(72));
  assert.equal(
    await code(rounds.lock(coord, roundId, { reason: 'Süre doldu.' })),
    'accuracy_pending',
  );
  const flag = (await rounds.page(theologian, season)).accuracyFlags.find(
    (f) => f.blindCode === c1,
  );
  assert.ok(flag);
  assert.equal(
    await code(
      rounds.accuracy(coord, flag?.assignmentId as string, {
        verdict: 'confirmed',
        note: 'Doğrulandı.',
      }),
    ),
    'forbidden',
  );
  await rounds.accuracy(theologian, flag?.assignmentId as string, {
    verdict: 'confirmed',
    note: 'Kaynakta böyle değil.',
  });
  await rounds.lock(coord, roundId, { reason: 'Bütün puanlar geldi.' });
  // Kilitli turda puan değişmez (veritabanı da reddeder)
  await assert.rejects(
    sql`UPDATE judge_scores SET theme_fit = 1 WHERE assignment_id = ${aId}`.execute(db),
    /değiştirilemez/,
  );

  // Sonuç: hesap, iki ayrı onay, ilan
  await results.compute(coord, category, { note: null });
  const page = await results.page(coord, season);
  const cat = page.categories.find((c) => c.categoryId === category);
  const row = (w: string) => cat?.rows.find((r) => r.workId === w);
  assert.equal(row(works[1] as string)?.reason, 'accuracy_error');
  assert.equal(row(works[0] as string)?.judgeScore, 80, 'üç puanın ortancası (62, 80, 95)');
  assert.equal(row(works[0] as string)?.rank, 1);
  assert.equal(row(works[2] as string)?.rank, 2);
  assert.equal(
    await code(results.announce(coord, category, { announceAt: new Date().toISOString() })),
    'not_approved',
  );
  await results.approve(coord, category, { as: 'coordinator' });
  await give(coord, 'data_officer');
  assert.equal(await code(results.approve(coord, category, { as: 'data_officer' })), 'same_person');
  await results.approve(dataOff, category, { as: 'data_officer' });
  await results.announce(coord, category, {
    announceAt: new Date(Date.now() - 1000).toISOString(),
  });

  const pub = await reader.page({ sezon: 2026, kategori: category });
  const pc = pub.categories.find((c) => c.categoryId === category);
  assert.equal(pc?.state, 'announced');
  assert.deepEqual(
    pc?.awards.map((a) => [a.kind, a.workId]),
    [
      ['first', works[0]],
      ['second', works[2]],
      ['readers_choice', works[0]],
    ],
  );
  // Yazarın dökümü: gerekçe kimliksiz, itiraz süresi açık
  const bd = await results.breakdown(authors[0] as string, works[0] as string);
  assert.equal(bd.published, true);
  assert.equal(bd.rank, 1);
  assert.ok(bd.rationales.every((r) => /^[A-Z]$/.test(r.label)));
  assert.equal(bd.appeal.open, true);
  assert.equal(await code(results.breakdown(authors[1] as string, works[0] as string)), '404');

  // Ödül geri alma: kurul kararı şart; sıradaki eser yükselir ve ilan güncellenir
  const firstAward = (await awards.page(coord, season)).items.find(
    (a) => a.categoryId === category && a.kind === 'first',
  );
  assert.equal(
    await code(
      awards.revoke(coord, firstAward?.awardId as string, {
        boardCaseId: firstAward?.awardId as string,
        reason: 'Kurul kararı olmadan.',
      }),
    ),
    'no_board_case',
  );
  const bc = await db
    .insertInto('board_cases')
    .values({
      subject_type: 'work',
      subject_id: works[0] as string,
      reason: 'other',
      opened_by: coord,
      status: 'decided',
      outcome: 'remove',
      decided_at: new Date(),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await awards.revoke(coord, firstAward?.awardId as string, {
    boardCaseId: bc.id,
    reason: 'Kurul intihali doğruladı.',
  });
  const pub2 = await reader.page({ sezon: 2026, kategori: category });
  const pc2 = pub2.categories.find((c) => c.categoryId === category);
  assert.deepEqual(
    pc2?.awards.map((a) => [a.kind, a.workId, a.promoted]),
    [
      ['first', works[2], true],
      ['readers_choice', works[2], true],
    ],
  );
  assert.ok(pc2?.updateNote);
  const sanction = await db
    .selectFrom('sanctions')
    .select('kind')
    .where('board_case_id', '=', bc.id)
    .executeTakeFirst();
  assert.equal(sanction?.kind, 'award_revoked');
});
