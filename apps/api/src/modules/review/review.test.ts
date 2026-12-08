// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed). Sınama kendi hesaplarını açar ve siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import {
  AuthorReviewStatus,
  DecisionContext,
  GuidePage,
  Metrics,
  QueuePage,
  ReviewSubmission,
  TypoFixState,
} from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { AiGateway } from '../ai/ai.gateway';
import { AiError, type AiProvider, AiRefused, type AiRequest } from '../ai/provider';
import { NotifyService } from '../notify/notify.service';
import { ReviewStatusService } from '../works/review-status.service';
import { StudioService } from '../works/studio.service';
import { WorksBase } from '../works/works-base';
import { GuideService } from './guide.service';
import { MetricsService } from './metrics.service';
import { ReviewService } from './review.service';
import { ReviewBase } from './review-base';
import { ScreeningService } from './screening.service';

const db = createDb(config.databaseUrl);
const base = new ReviewBase(db);
const notify = new NotifyService(db);
const review = new ReviewService(base, db, notify);
const guide = new GuideService(base, db);
const metrics = new MetricsService(base, db);
const works = new WorksBase(db);
const author = new ReviewStatusService(works, db);

/** Sınama sağlayıcısı: yanıtı ya da hatayı dışarıdan verilir. */
class Fake implements AiProvider {
  readonly name = 'fake';
  readonly model = 'fake-1';
  calls = 0;
  next: () => string = () => '{"flag":"green","note":"Sorun yok.","findings":[]}';
  async complete(_req?: AiRequest) {
    this.calls++;
    return { text: this.next(), tokensIn: 10, tokensOut: 5 };
  }
}
const fake = new Fake();
const screening = new ScreeningService(db, new AiGateway(db, fake));

const made: string[] = [];
let editor: string;
let editor2: string;
let coordinator: string;
let writer: string;
let seasonId: string;
let categoryId: string;

async function account(pen: string, birth = '1990-04-01') {
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}@ornek.qlm`,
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
    .values({ account_id: a.id, pen_name: pen, content_languages: ['tr'] })
    .execute();
  made.push(a.id);
  return a.id;
}

const doc = (...paras: string[]) => ({
  type: 'doc',
  content: paras.map((t) => ({ type: 'paragraph', content: [{ type: 'text', text: t }] })),
});

/** Editör kuyruğuna hazır (queued_screening) bir gönderim açar. */
async function submission(
  authorId: string,
  text: string,
  o: { serial?: boolean; partNo?: number; workId?: string; final?: boolean; title?: string } = {},
) {
  const workId =
    o.workId ??
    (
      await db
        .insertInto('works')
        .values({
          author_account_id: authorId,
          season_id: seasonId,
          category_id: categoryId,
          genre_code: 'story',
          level_code: 'high',
          section: 'everyone',
          language_code: 'tr',
          is_serial: o.serial ?? false,
          is_noncompeting: true,
          title: o.title ?? 'Sınama Eseri',
          synopsis: 'Sınama.',
          estimated_parts: 3,
          status: 'draft',
        })
        .returning('id')
        .executeTakeFirstOrThrow()
    ).id;
  const part = await db
    .insertInto('work_parts')
    .values({
      work_id: workId,
      part_no: o.partNo ?? 1,
      status: 'submitted',
      is_final: o.final ?? !o.serial,
      first_submitted_at: new Date(),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const d = doc(...text.split('\n\n'));
  const rev = await db
    .insertInto('part_revisions')
    .values({
      part_id: part.id,
      revision_no: 1,
      kind: 'original',
      body: JSON.stringify(d),
      body_text: text,
      word_count: text.split(/\s+/).length,
      content_hash: `h-${part.id}`,
      created_by: authorId,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const sub = await db
    .insertInto('submissions')
    .values({
      part_id: part.id,
      revision_id: rev.id,
      kind: 'new',
      language_code: 'tr',
      submitted_at: new Date(),
      target_at: new Date(Date.now() + 6 * 3_600_000),
      due_at: new Date(Date.now() + 24 * 3_600_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  return { workId, partId: part.id, revisionId: rev.id, id: sub.id };
}

const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException)
      return e.getStatus() === 404
        ? 'not_found'
        : e.getStatus() === 403
          ? 'forbidden'
          : (e.getResponse() as { code: string }).code;
    throw e;
  }
  return 'ok';
};

const TEXT =
  'Posta kutusuna her gece bir mektup bırakılıyordu ve kimse göndereni görmemişti. Yalnızca kâğıdın kokusu hep aynıydı, sabaha kadar odanın içinde kalıyordu.\n\nHasan bir gece nöbet tuttu. Sabaha doğru kapı çalındı ama kapıda kimse yoktu, yalnızca yerde sıcak bir zarf duruyordu.';

let counter = 0;
/** Her çağrıda başka bir metin: benzerlik taraması rastgele eşleşmesin. */
const uniq = () => {
  counter++;
  const w = (n: number) => Array.from({ length: n }, (_, i) => `k${counter}x${i}`).join(' ');
  return `${w(30)} bitti.\n\n${w(25)} sonra.`;
};

const clean = async () => {
  if (!made.length) return;
  // Değiştirilemez kayıtlar yalnızca sınama temizliği için, kendi kayıtlarımızda açılır
  await sql`ALTER TABLE review_decisions DISABLE TRIGGER review_decisions_immutable`.execute(db);
  try {
    await db.deleteFrom('board_cases').where('opened_by', 'in', made).execute();
    await db.deleteFrom('safeguarding_cases').where('subject_account_id', 'in', made).execute();
    await db.deleteFrom('review_decisions').where('decided_by', 'in', made).execute();
    await db.deleteFrom('works').where('author_account_id', 'in', made).execute();
    await db.deleteFrom('notifications').where('account_id', 'in', made).execute();
    await db.deleteFrom('staff_roles').where('account_id', 'in', made).execute();
    await db.deleteFrom('conflict_declarations').where('declarer_account_id', 'in', made).execute();
    await db.deleteFrom('consents').where('account_id', 'in', made).execute();
    await db.deleteFrom('accounts').where('id', 'in', made).execute();
  } finally {
    await sql`ALTER TABLE review_decisions ENABLE TRIGGER review_decisions_immutable`.execute(db);
  }
};

before(async () => {
  await clean().catch(() => undefined);
  const s = await db.selectFrom('seasons').select('id').executeTakeFirstOrThrow();
  seasonId = s.id;
  categoryId = (
    await db
      .selectFrom('categories')
      .select('id')
      .where('genre_code', '=', 'story')
      .where('level_code', '=', 'high')
      .executeTakeFirstOrThrow()
  ).id;
  editor = await account('s5-editor');
  editor2 = await account('s5-editor2');
  coordinator = await account('s5-koordinator');
  writer = await account('s5-yazar');
  for (const [a, role] of [
    [editor, 'editor'],
    [editor2, 'editor'],
    [coordinator, 'coordinator'],
  ] as const)
    await db.insertInto('staff_roles').values({ account_id: a, role }).execute();
  // Rehber onayı: seçili sürüm için
  for (const e of [editor, editor2])
    await db
      .insertInto('guide_acknowledgements')
      .values({ account_id: e, language_code: 'tr', version: 1 })
      .execute();
});
after(async () => {
  await clean();
  await db.destroy();
});

test('ön tarama: yeşil rapor yazılır ve gönderim editör kuyruğuna düşer', async () => {
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  const r = await db
    .selectFrom('screening_reports')
    .select(['flag', 'editor_note'])
    .where('submission_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(r.flag, 'green');
  const sub = await db
    .selectFrom('submissions')
    .select('status')
    .where('id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(sub.status, 'queued_review');
  const part = await db
    .selectFrom('work_parts')
    .select('status')
    .where('id', '=', s.partId)
    .executeTakeFirstOrThrow();
  assert.equal(part.status, 'in_review');
  const call = await db
    .selectFrom('ai_calls')
    .select(['status', 'purpose'])
    .where('subject_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.deepEqual(call, { status: 'ok', purpose: 'screening' });
});

test('ön tarama: kişisel veri sağlayıcıya gitmez', async () => {
  let seen = '';
  const orig = fake.complete.bind(fake);
  fake.complete = async (req?: AiRequest) => {
    seen = req?.user ?? '';
    return orig(req);
  };
  await submission(writer, `Bana ali@ornek.com adresinden yaz.\n\n${TEXT}`);
  await screening.runDue(50);
  assert.ok(seen.includes('[e-posta]') && !seen.includes('ali@ornek.com'));
  fake.complete = orig;
});

test('ön tarama: sağlayıcı hata verirse üç denemeden sonra "taranmadı" ile editöre gider', async () => {
  const before = fake.calls;
  fake.next = () => {
    throw new AiError('ağ');
  };
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  fake.next = () => '{"flag":"green","note":null,"findings":[]}';
  assert.ok(fake.calls - before >= 3);
  const r = await db
    .selectFrom('screening_reports')
    .select(['flag', 'editor_note'])
    .where('submission_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(r.flag, 'unscanned');
  const sub = await db
    .selectFrom('submissions')
    .select('status')
    .where('id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(sub.status, 'queued_review');
});

test('ön tarama: sağlayıcı reddederse notta yazar', async () => {
  fake.next = () => {
    throw new AiRefused('red');
  };
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  fake.next = () => '{"flag":"green","note":null,"findings":[]}';
  const r = await db
    .selectFrom('screening_reports')
    .select(['flag', 'editor_note'])
    .where('submission_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(r.flag, 'unscanned');
  assert.match(r.editor_note ?? '', /reddetti/);
});

test('ön tarama: başka eserle benzerlik kırmızı, koruma işareti vaka açar', async () => {
  const other = await account('s5-yazar2');
  const orig = await submission(other, TEXT, { title: 'Özgün' });
  // Yayımlama tetikleyicisi karar ister: önce karar, sonra yayın
  await db
    .updateTable('submissions')
    .set({ status: 'decided' })
    .where('id', '=', orig.id)
    .execute();
  await db
    .insertInto('review_decisions')
    .values({
      submission_id: orig.id,
      decided_by: editor,
      decider_kind: 'editor',
      outcome: 'publish',
    })
    .execute();
  await db
    .updateTable('work_parts')
    .set({ status: 'published', published_revision_id: orig.revisionId, published_at: new Date() })
    .where('id', '=', orig.partId)
    .execute();

  fake.next = () =>
    '{"flag":"yellow","note":"Endişe verici bir cümle var.","findings":[{"category":"safeguarding","severity":"medium","excerpt":"kimse göndereni","explanation":"İşaret.","concern":"bullying"}]}';
  const s = await submission(writer, TEXT);
  await screening.runDue(50);
  fake.next = () => '{"flag":"green","note":null,"findings":[]}';
  const r = await db
    .selectFrom('screening_reports')
    .select(['flag', 'findings', 'similarity_max'])
    .where('submission_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.equal(r.flag, 'red');
  const f = r.findings as unknown as { category: string; match: { excerpt: string } | null }[];
  assert.ok(f.some((x) => x.category === 'plagiarism' && x.match));
  assert.ok(f.some((x) => x.category === 'safeguarding'));
  assert.ok(Number(r.similarity_max) > 0.9);
  const cases = await db
    .selectFrom('safeguarding_cases')
    .select('concern')
    .where('source_ref_id', '=', s.id)
    .execute();
  assert.equal(cases.length, 1);
});

test('kuyruk: görev şart, çıkar çatışması gizler, devredilen geri gelmez', async () => {
  assert.equal(await code(review.queue(writer, {})), 'forbidden');
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  const q = QueuePage.parse(await review.queue(editor, {}));
  const item = q.items.find((i) => i.submissionId === s.id);
  assert.ok(item);
  assert.equal(item.penName, 's5-yazar');
  assert.ok(!('authorId' in item));

  await db
    .insertInto('conflict_declarations')
    .values({ declarer_account_id: editor2, subject_account_id: writer, reason: 'kinship' })
    .execute();
  assert.ok(
    !QueuePage.parse(await review.queue(editor2, {})).items.some((i) => i.submissionId === s.id),
  );
  assert.equal(await code(review.take(editor2, s.id)), 'forbidden');

  await review.take(editor, s.id);
  assert.equal(await code(review.take(editor2, s.id)), 'forbidden'); // çatışma
  await review.handoff(editor, s.id, { reason: 'Yazarı tanıyorum' });
  const after = QueuePage.parse(await review.queue(editor, {}));
  assert.ok(!after.items.some((i) => i.submissionId === s.id));
  await db.deleteFrom('conflict_declarations').where('declarer_account_id', '=', editor2).execute();
  assert.ok(
    QueuePage.parse(await review.queue(editor2, {})).items.some((i) => i.submissionId === s.id),
  );
});

test('aynı gönderimi iki editör alamaz; 60 dakikalık işlemsizlikte kilit düşer', async () => {
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  await review.take(editor, s.id);
  assert.equal(await code(review.take(editor2, s.id)), 'not_available');
  assert.equal(await code(review.detail(editor2, s.id)), 'not_yours');
  await db
    .updateTable('submissions')
    .set({ last_activity_at: new Date(Date.now() - 61 * 60_000) })
    .where('id', '=', s.id)
    .execute();
  await base.releaseStale();
  const sub = await db
    .selectFrom('submissions')
    .select(['status', 'assigned_editor_id'])
    .where('id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.deepEqual(sub, { status: 'queued_review', assigned_editor_id: null });
  assert.equal(
    await code(review.decide(editor, s.id, { outcome: 'publish', urgent: false })),
    'not_yours',
  );
});

test('karar: metnin sonu okunmadan kaydedilmez; yayın bölümü yayımlar, eseri tamamlar, bildirir', async () => {
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  await review.take(editor, s.id);
  const d = ReviewSubmission.parse(await review.detail(editor, s.id));
  assert.equal(d.readEnded, false);
  assert.equal(d.report?.flag, 'green');
  assert.equal(
    await code(review.decide(editor, s.id, { outcome: 'publish', urgent: false })),
    'read_required',
  );
  await review.readEnd(editor, s.id);
  const ctx = DecisionContext.parse(await review.decisionContext(editor, s.id));
  assert.equal(ctx.readEnded, true);
  assert.equal(ctx.outcomes.length, 5);

  const res = await review.decide(editor, s.id, { outcome: 'publish', urgent: false });
  assert.equal(res.outcome, 'publish');
  const part = await db
    .selectFrom('work_parts')
    .select(['status', 'published_revision_id', 'typo_fix_until'])
    .where('id', '=', s.partId)
    .executeTakeFirstOrThrow();
  assert.equal(part.status, 'published');
  assert.equal(part.published_revision_id, s.revisionId);
  assert.ok(part.typo_fix_until);
  const w = await db
    .selectFrom('works')
    .select(['status', 'first_published_at'])
    .where('id', '=', s.workId)
    .executeTakeFirstOrThrow();
  assert.equal(w.status, 'completed');
  assert.ok(w.first_published_at);
  const n = await db
    .selectFrom('notifications')
    .select('kind')
    .where('account_id', '=', writer)
    .where('kind', '=', 'decision')
    .execute();
  assert.ok(n.length >= 1);
  // karar değiştirilemez
  await assert.rejects(
    db
      .updateTable('review_decisions')
      .set({ outcome: 'reject' })
      .where('submission_id', '=', s.id)
      .execute(),
  );

  const st = AuthorReviewStatus.parse(await author.status(writer, s.workId, 1));
  assert.equal(st.stage, 'decided');
  assert.equal(st.decision?.outcome, 'publish');
  assert.equal(st.appealUntil, null);
  assert.ok(st.typoFixUntil);
  assert.equal(JSON.stringify(st).includes(editor), false);
});

test('düzeltme isteği: yazar notu, rehber maddesi ve işaretli pasajı görür; ret için zorunlu alanlar', async () => {
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  await review.take(editor, s.id);
  await review.passages(editor, s.id, {
    passages: [{ start: 0, end: 20, note: 'Bu cümle ağır.' }],
  });
  assert.equal(
    await code(review.passages(editor, s.id, { passages: [{ start: 0, end: 99999, note: null }] })),
    'bad_range',
  );
  await review.readEnd(editor, s.id);
  await review.decide(editor, s.id, {
    outcome: 'request_changes',
    reasonCode: 'YR-4.1',
    noteToAuthor: 'İkinci paragrafı açın.',
    urgent: false,
  });
  const part = await db
    .selectFrom('work_parts')
    .select('status')
    .where('id', '=', s.partId)
    .executeTakeFirstOrThrow();
  assert.equal(part.status, 'changes_requested');
  const st = AuthorReviewStatus.parse(await author.status(writer, s.workId, 1));
  assert.equal(st.decision?.note, 'İkinci paragrafı açın.');
  assert.equal(st.decision?.guide?.code, 'YR-4.1');
  assert.equal(st.passages[0]?.note, 'Bu cümle ağır.');
  assert.equal(st.canResubmit, true);
  assert.ok(st.appealUntil);
  const n = await db
    .selectFrom('notifications')
    .select('kind')
    .where('account_id', '=', writer)
    .where('kind', '=', 'changes_requested')
    .execute();
  assert.ok(n.length >= 1);
});

test('düzey değiştirme kapalı düzeyde reddedilir; kurula aktarma kurul dosyası açar', async () => {
  const s = await submission(writer, uniq());
  await screening.runDue(50);
  await review.take(editor, s.id);
  await review.readEnd(editor, s.id);
  assert.equal(
    await code(
      review.decide(editor, s.id, {
        outcome: 'change_level',
        newLevel: 'primary',
        levelReason: 'Daha küçüklere uygun',
        urgent: false,
      }),
    ),
    'level_closed',
  );
  await review.decide(editor, s.id, {
    outcome: 'escalate',
    escalateReason: 'borderline',
    boardNote: 'Sınırda.',
    urgent: true,
  });
  const bc = await db
    .selectFrom('board_cases')
    .select(['reason', 'is_urgent'])
    .where('submission_id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.deepEqual(bc, { reason: 'borderline', is_urgent: true });
  const st = AuthorReviewStatus.parse(await author.status(writer, s.workId, 1));
  assert.equal(st.atBoard, true);
  assert.equal(st.stage, 'review');
});

test('üçüncü ret kendiliğinden kurula gider', async () => {
  const w3 = await account('s5-yazar3');
  const out: string[] = [];
  for (let i = 0; i < 3; i++) {
    const s = await submission(w3, TEXT, { title: `Ret ${i}` });
    await screening.runDue(50);
    await review.take(editor, s.id);
    await review.readEnd(editor, s.id);
    const ctx = DecisionContext.parse(await review.decisionContext(editor, s.id));
    assert.equal(ctx.rejectsInSeason, Math.min(i, 2));
    const r = await review.decide(editor, s.id, {
      outcome: 'reject',
      reasonCode: 'YR-1.1',
      noteToAuthor: 'Özgün değil.',
      urgent: false,
    });
    out.push(`${r.outcome}:${r.escalatedAutomatically}`);
  }
  assert.deepEqual(out, ['reject:false', 'reject:false', 'escalate:true']);
});

test('yazım düzeltmesi: eşik, tek hak, editör farkı onaylayınca yeni sürüm yayına girer', async () => {
  const text = `${Array.from({ length: 60 }, (_, i) => `sözcük${i}`).join(' ')} kıyıya vurdu.`;
  const s = await submission(writer, text);
  await screening.runDue(50);
  await review.take(editor, s.id);
  await review.readEnd(editor, s.id);
  await review.decide(editor, s.id, { outcome: 'publish', urgent: false });

  const st0 = TypoFixState.parse(await author.typoFix(writer, s.workId, 1));
  assert.equal(st0.blocker, null);
  assert.ok(st0.publishedText.includes('kıyıya vurdu'));
  // büyük değişiklik
  assert.equal(
    await code(author.submitTypoFix(writer, s.workId, 1, { text: 'bambaşka bir metin tamamen' })),
    'typo_fix_too_big',
  );
  assert.equal(
    await code(author.submitTypoFix(writer, s.workId, 1, { text: st0.publishedText })),
    'no_change',
  );
  await author.submitTypoFix(writer, s.workId, 1, {
    text: st0.publishedText.replace('vurdu', 'vurdu,'),
  });
  assert.equal(TypoFixState.parse(await author.typoFix(writer, s.workId, 1)).blocker, 'pending');

  await screening.runDue(50);
  const sub = await db
    .selectFrom('submissions')
    .select(['id', 'revision_id'])
    .where('part_id', '=', s.partId)
    .where('kind', '=', 'typo_fix')
    .executeTakeFirstOrThrow();
  await review.take(editor, sub.id);
  const d = ReviewSubmission.parse(await review.detail(editor, sub.id));
  assert.equal(d.text, null);
  assert.ok(d.diff?.some((o) => o.t === 'add'));
  assert.equal(
    await code(
      review.decide(editor, sub.id, {
        outcome: 'escalate',
        escalateReason: 'other',
        boardNote: 'x',
        urgent: false,
      }),
    ),
    'read_required',
  );
  await review.readEnd(editor, sub.id);
  assert.equal(
    await code(
      review.decide(editor, sub.id, {
        outcome: 'request_changes',
        reasonCode: 'YR-4.1',
        noteToAuthor: 'x',
        urgent: false,
      }),
    ),
    'typo_fix_outcome',
  );
  await review.decide(editor, sub.id, { outcome: 'publish', urgent: false });
  const part = await db
    .selectFrom('work_parts')
    .select(['status', 'published_revision_id'])
    .where('id', '=', s.partId)
    .executeTakeFirstOrThrow();
  assert.equal(part.status, 'published');
  assert.equal(part.published_revision_id, sub.revision_id);
  assert.equal(
    TypoFixState.parse(await author.typoFix(writer, s.workId, 1)).blocker,
    'already_used',
  );
});

test('yeniden gönderim: önceki bölüm yayımlanmadan sonraki yayımlanmaz', async () => {
  const first = await submission(writer, uniq(), { serial: true, final: false, title: 'Bölümlü' });
  const second = await submission(writer, `${uniq()}\n\nİkinci bölümün sonu.`, {
    serial: true,
    final: false,
    workId: first.workId,
    partNo: 2,
  });
  await screening.runDue(50);
  await review.take(editor, second.id);
  await review.readEnd(editor, second.id);
  assert.equal(
    await code(review.decide(editor, second.id, { outcome: 'publish', urgent: false })),
    'previous_not_published',
  );
});

test('Yayın Rehberi: yeni sürüm onaylanana dek kuyruk kilitli; sezon içinde yeni ilke sonraya kalır', async () => {
  const g0 = GuidePage.parse(await guide.page(editor, {}));
  assert.equal(g0.acknowledged, true);
  assert.equal(
    await code(
      guide.upsert(editor, {
        code: 'YR-9.1',
        section: 'general',
        title: 'T',
        body: 'B',
        examples: [],
        explanatory: false,
      }),
    ),
    'forbidden',
  );

  await db
    .insertInto('staff_roles')
    .values({ account_id: coordinator, role: 'board_member' })
    .execute();
  await guide.upsert(coordinator, {
    code: 'YR-9.1',
    section: 'general',
    title: 'Sınama maddesi',
    body: 'Sınama.',
    examples: [],
    explanatory: false,
  });
  // Sezon içi: yürürlük sezon sonunda; kilit yok
  const e = await db
    .selectFrom('publishing_guide_entries')
    .select(['version', 'effective_from'])
    .where('code', '=', 'YR-9.1')
    .executeTakeFirstOrThrow();
  assert.ok(new Date(e.effective_from) > new Date());
  assert.equal(QueuePage.parse(await review.queue(editor, {})).guideLocked, false);
  // Yürürlüğe girmiş gibi: kilit açılır ve onayla kalkar
  await db
    .updateTable('publishing_guide_entries')
    .set({ effective_from: new Date(Date.now() - 1000) })
    .where('code', '=', 'YR-9.1')
    .execute();
  assert.equal(QueuePage.parse(await review.queue(editor, {})).guideLocked, true);
  assert.equal(
    await code(review.take(editor, (await submission(writer, uniq())).id)),
    'guide_unread',
  );
  await guide.acknowledge(editor);
  assert.equal(QueuePage.parse(await review.queue(editor, {})).guideLocked, false);
  const found = GuidePage.parse(await guide.page(editor, { q: 'Sınama maddesi' }));
  assert.equal(found.entries.length, 1);
  await db.deleteFrom('publishing_guide_entries').where('code', '=', 'YR-9.1').execute();
  await db
    .deleteFrom('guide_acknowledgements')
    .where('version', '>', 1)
    .where('account_id', 'in', made)
    .execute();
  const audit = await db
    .selectFrom('audit_log')
    .select('action')
    .where('actor_account_id', '=', coordinator)
    .execute();
  assert.ok(audit.some((a) => a.action === 'guide.upsert'));
});

test('göstergeler: koordinatör görür, editör görmez; CSV üretilir', async () => {
  assert.equal(await code(metrics.metrics(editor, {})), 'forbidden');
  const m = Metrics.parse(await metrics.metrics(coordinator, {}));
  assert.ok(m.decisions.publish >= 1);
  assert.ok(m.perEditor.some((e) => e.editor === 's5-editor'));
  assert.equal(m.secondReviewMismatch, null);
  const csv = await metrics.csv(coordinator, {});
  assert.match(csv, /^gosterge,deger/);
});

test('tanıtım: yayından sonra değişiklik editör onayına kadar okura geçmez', async () => {
  const studio = new StudioService(works, db);
  const publish = async (id: string) => {
    await screening.runDue(50);
    await review.take(editor, id);
    await review.readEnd(editor, id);
    return review.detail(editor, id);
  };
  const s1 = await submission(writer, uniq(), { serial: true, final: false });
  const d1 = ReviewSubmission.parse(await publish(s1.id));
  assert.equal(d1.synopsisNew, true, 'ilk yayında ad ve tanıtım editöre gösterilir');
  assert.equal(d1.synopsis, 'Sınama.');
  await review.decide(editor, s1.id, { outcome: 'publish', urgent: false });

  await studio.patch(writer, s1.workId, { synopsis: 'Denetlenmemiş yeni tanıtım.' });
  const w1 = await db
    .selectFrom('works')
    .select(['synopsis', 'pending_synopsis'])
    .where('id', '=', s1.workId)
    .executeTakeFirstOrThrow();
  assert.equal(w1.synopsis, 'Sınama.', 'okur eski tanıtımı görür');
  assert.equal(w1.pending_synopsis, 'Denetlenmemiş yeni tanıtım.');

  const s2 = await submission(writer, uniq(), { serial: true, workId: s1.workId, partNo: 2 });
  const d2 = ReviewSubmission.parse(await publish(s2.id));
  assert.equal(d2.synopsisNew, true);
  assert.equal(d2.synopsis, 'Denetlenmemiş yeni tanıtım.');
  // Editör incelemeye aldıktan sonra yapılan değişiklik bu kararla geçmez
  await studio.patch(writer, s1.workId, { synopsis: 'İncelemeden sonra yazılan.' });
  await review.decide(editor, s2.id, { outcome: 'publish', urgent: false });
  const w2 = await db
    .selectFrom('works')
    .select(['synopsis', 'pending_synopsis'])
    .where('id', '=', s1.workId)
    .executeTakeFirstOrThrow();
  assert.equal(w2.synopsis, 'Sınama.');
  assert.equal(w2.pending_synopsis, 'İncelemeden sonra yazılan.');
});
