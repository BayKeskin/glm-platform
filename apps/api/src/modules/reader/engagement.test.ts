// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import {
  AuthorPage,
  CommentsPage,
  LibraryPage,
  NotificationsPage,
  SearchResult,
  VoteView,
} from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { NotifyService } from '../notify/notify.service';
import { ReportService } from '../review/report.service';
import { SearchService } from '../search/search.service';
import { AuthorService } from './author.service';
import { BadgeService } from './badge.service';
import { CommentService } from './comment.service';
import { ProgressService } from './progress.service';
import { ReaderBase } from './reader-base';
import { ResultsService } from './results.service';
import { ShelfService } from './shelf.service';
import { VoteService } from './vote.service';
import { WorkService } from './work.service';

const db = createDb(config.databaseUrl);
const base = new ReaderBase(db);
const progress = new ProgressService(base, new BadgeService(base));
const votes = new VoteService(base);
const comments = new CommentService(base);
const shelf = new ShelfService(base);
const authors = new AuthorService(base, new ResultsService(base));
const search = new SearchService(base);
const reports = new ReportService(base, db);
const notify = new NotifyService(db);
const works = new WorkService(base);

const account = async (pen: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('account_id')
      .where('pen_name', '=', pen)
      .executeTakeFirstOrThrow()
  ).account_id;
const part = async (title: string, no: number) =>
  db
    .selectFrom('work_parts')
    .innerJoin('works', 'works.id', 'work_parts.work_id')
    .select(['work_parts.id', 'works.id as workId'])
    .where('works.title', '=', title)
    .where('work_parts.part_no', '=', no)
    .executeTakeFirstOrThrow();

let me: string; // serpil: yetişkin okur
let author: string; // kırlangıç: Saatçinin Çırağı yazarı
let p: { id: string; workId: string }; // Saatçinin Çırağı 7. bölüm

const clean = async () => {
  await db.deleteFrom('votes').where('account_id', '=', me).execute();
  await db.deleteFrom('comments').where('author_account_id', '=', me).execute();
  await db.deleteFrom('reports').where('reporter_account_id', '=', me).execute();
  await db.deleteFrom('account_blocks').where('blocker_account_id', '=', me).execute();
  await db
    .deleteFrom('reading_progress')
    .where('account_id', '=', me)
    .where('part_id', '=', p.id)
    .execute();
  await db
    .deleteFrom('notifications')
    .where('account_id', '=', me)
    .where('dedupe_key', 'is not', null)
    .execute();
};
before(async () => {
  me = await account('serpil');
  author = await account('kırlangıç');
  p = await part('Saatçinin Çırağı', 7);
  await clean();
});
after(async () => {
  await clean();
  await db.destroy();
});

test('okuma doğrulaması: hızlı kaydırma sayılmaz, yeterli süre ve ilerleme doğrular', async () => {
  const fast = await progress.record(p.id, me, { scrollPct: 100, activeSeconds: 60 });
  assert.deepEqual(fast, { verified: false, counted: true }); // süre sunucuda sınırlanır
  await db
    .updateTable('reading_progress')
    .set({ updated_at: new Date(Date.now() - 120_000) })
    .where('account_id', '=', me)
    .where('part_id', '=', p.id)
    .execute();
  const slow = await progress.record(p.id, me, { scrollPct: 100, activeSeconds: 60 });
  assert.equal(slow.verified, true);
  const again = await progress.record(p.id, me, { scrollPct: 10, activeSeconds: 0 });
  assert.equal(again.verified, true); // doğrulanmış okuma geri alınmaz
});

test('yazar kendi eserini okursa sayılmaz', async () => {
  const r = await progress.record(p.id, author, { scrollPct: 100, activeSeconds: 60 });
  assert.deepEqual(r, { verified: false, counted: false });
  const row = await db
    .selectFrom('reading_progress')
    .select('part_id')
    .where('account_id', '=', author)
    .executeTakeFirst();
  assert.equal(row, undefined);
});

test('oy formu: misafir, yazar ve okunmamış bölüm kapalı; okuduktan sonra açılır', async () => {
  assert.equal((await votes.view(p.id, null)).gate, 'guest');
  assert.equal((await votes.view(p.id, author)).gate, 'own_work');
  const other = await part('Tuz Kokusu', 5);
  const unread = VoteView.parse(await votes.view(other.id, me));
  assert.equal(unread.gate, 'needs_read');
  await assert.rejects(votes.submit(other.id, me, { theme: 4, thought: 4, recommend: 4 }));
  assert.equal((await votes.view(p.id, me)).gate, 'open');
});

test('oy verme, 24 saat içinde değiştirme, sonra sabitlenme ve geri alma', async () => {
  await votes.submit(p.id, me, { theme: 4, thought: 5, recommend: 3 });
  let v = await votes.view(p.id, me);
  assert.equal(v.mine?.thought, 5);
  assert.ok(v.mine?.changeableUntil);
  await votes.submit(p.id, me, { theme: 5, thought: 5, recommend: 5 });
  v = await votes.view(p.id, me);
  assert.equal(v.mine?.theme, 5);

  await assert.rejects(votes.submit(p.id, me, { like: true })); // yetişkin "beğendim" ile oy veremez
  await db
    .updateTable('votes')
    .set({ created_at: new Date(Date.now() - 25 * 3_600_000) })
    .where('account_id', '=', me)
    .execute();
  await assert.rejects(votes.submit(p.id, me, { theme: 1, thought: 1, recommend: 1 }), /sabittir/);
  assert.equal((await votes.view(p.id, me)).mine?.changeableUntil, null);

  const row = await db.selectFrom('votes').selectAll().where('account_id', '=', me).execute();
  assert.equal(row.length, 1);
  assert.equal(Number(row[0]?.weight), 1);
  await votes.withdraw(p.id, me);
  assert.equal((await votes.view(p.id, me)).mine, null);
});

test('oylama dönemi bittiyse form kapanır', async () => {
  const season = await base.season();
  assert.ok(season);
  await db
    .updateTable('seasons')
    .set({ reading_ends_at: new Date(Date.now() - 60_000) })
    .where('id', '=', season.id)
    .execute();
  try {
    assert.equal((await votes.view(p.id, me)).gate, 'closed');
  } finally {
    await db
      .updateTable('seasons')
      .set({ reading_ends_at: null })
      .where('id', '=', season.id)
      .execute();
  }
});

test('oy geri alma: okur dönemi bittiyse ve oy geçersiz sayıldıysa geri alınamaz', async () => {
  const season = await base.season();
  assert.ok(season);
  await votes.submit(p.id, me, { theme: 3, thought: 3, recommend: 3 });
  await db
    .updateTable('seasons')
    .set({ reading_ends_at: new Date(Date.now() - 60_000) })
    .where('id', '=', season.id)
    .execute();
  try {
    await assert.rejects(votes.withdraw(p.id, me), /Oylama sona erdi/);
  } finally {
    await db
      .updateTable('seasons')
      .set({ reading_ends_at: null })
      .where('id', '=', season.id)
      .execute();
  }
  await db.updateTable('votes').set({ status: 'invalid' }).where('account_id', '=', me).execute();
  await assert.rejects(votes.withdraw(p.id, me), /geri alınamaz/);
  const left = await db.selectFrom('votes').select('status').where('account_id', '=', me).execute();
  assert.deepEqual(
    left.map((v) => v.status),
    ['invalid'],
  );
  await db.deleteFrom('votes').where('account_id', '=', me).execute();
});

test('yorum: okunmadan kapalı; yazılan yorum onay bekler, yalnızca sahibine görünür; silinir', async () => {
  const other = await part('Tuz Kokusu', 6);
  assert.equal((await comments.list(other.id, me)).gate, 'needs_read');
  await assert.rejects(comments.write(other.id, me, { liked: 'güzel' }));

  const before = CommentsPage.parse(await comments.list(p.id, me));
  assert.equal(before.gate, 'open');
  assert.equal(before.childWork, true); // yazar 18 altı
  assert.ok(before.items.some((c) => c.penName === 'okur1' && c.reply));
  assert.ok(!before.items.some((c) => c.status === 'pending')); // okur3'ün bekleyen yorumu başkasına görünmez

  await comments.write(p.id, me, { liked: 'Çok güzeldi.', improvable: '' });
  const mine = (await comments.list(p.id, me)).items.find((c) => c.mine);
  assert.equal(mine?.status, 'pending');
  assert.ok(!(await comments.list(p.id, null)).items.some((c) => c.mine));
  assert.ok(
    !(await comments.list(p.id, await account('okur1'))).items.some((c) => c.penName === 'serpil'),
  );

  await comments.write(p.id, me, { liked: 'Düzenledim.' }); // ikinci yorum değil, düzenleme
  const n = await db
    .selectFrom('comments')
    .select((eb) => eb.fn.countAll<string>().as('c'))
    .where('author_account_id', '=', me)
    .where('status', '!=', 'removed')
    .executeTakeFirstOrThrow();
  assert.equal(Number(n.c), 1);

  await comments.remove(p.id, me);
  assert.ok(!(await comments.list(p.id, me)).items.some((c) => c.mine));
  await comments.write(p.id, me, { liked: 'Yeniden yazdım.' }); // silince yeniden yazabilir
});

test('yorum hakkı kaldırılmışsa form kapanır ve süre bilgisi verilir', async () => {
  const s = await db
    .insertInto('sanctions')
    .values({
      account_id: me,
      kind: 'comment_ban',
      reason_code: 'harassment',
      note_to_account: 'Deneme',
      imposed_by: author,
      ends_at: new Date(Date.now() + 5 * 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  try {
    const page = await comments.list(p.id, me);
    assert.equal(page.gate, 'banned');
    assert.ok(page.bannedUntil);
  } finally {
    await db.deleteFrom('sanctions').where('id', '=', s.id).execute();
  }
});

test('engelleme: yalnızca engelleyenin gördüğü yorumlar süzülür', async () => {
  await shelf.block('okur1', me, true);
  assert.ok(!(await comments.list(p.id, me)).items.some((c) => c.penName === 'okur1'));
  assert.ok((await comments.list(p.id, null)).items.some((c) => c.penName === 'okur1'));
  assert.equal((await authors.author('okur1', me)).hidden, true);
  await assert.rejects(shelf.block('serpil', me, true)); // kendini engelleyemez
  await shelf.block('okur1', me, false);
  assert.ok((await comments.list(p.id, me)).items.some((c) => c.penName === 'okur1'));
});

test('şikâyet: alıntı gelir, ikinci şikâyet reddedilir ve önceki durum görünür', async () => {
  const ctx = await reports.context({ subjectType: 'part', subjectId: p.id }, me);
  assert.match(ctx.title, /Saatçinin Çırağı/);
  assert.ok(ctx.excerpt.length > 0);
  assert.equal(ctx.previous, null);
  await reports.create({ subjectType: 'part', subjectId: p.id, reason: 'wrong_level' }, me);
  await assert.rejects(
    reports.create({ subjectType: 'part', subjectId: p.id, reason: 'other' }, me),
    /daha önce/,
  );
  assert.equal(
    (await reports.context({ subjectType: 'part', subjectId: p.id }, me)).previous?.status,
    'open',
  );
  // yayımlanmamış ya da olmayan içerik şikâyet edilemez
  await assert.rejects(
    reports.context({ subjectType: 'part', subjectId: '00000000-0000-4000-8000-000000000000' }, me),
  );
});

test('takip ve okuma listesi eser sayfasına ve kitaplığa yansır', async () => {
  const wp = p.workId;
  await shelf.follow(wp, me, true);
  const before = await works.work(wp, me);
  assert.equal(before.following, true);
  try {
    await shelf.follow(wp, me, false);
    await shelf.readingList(wp, me, true);
    const after = await works.work(wp, me);
    assert.equal(after.following, false);
    assert.equal(after.inReadingList, true);
    const lib = LibraryPage.parse(await shelf.library(me));
    assert.ok(lib.list.some((i) => i.workId === wp && i.available));
    assert.ok(!lib.following.some((i) => i.workId === wp));
    assert.ok(lib.continue.some((i) => i.title === 'Tuz Kokusu' && i.partNo === 3));
  } finally {
    await shelf.follow(wp, me, true);
    await shelf.readingList(wp, me, false);
  }
});

test('kitaplıkta kaldırılan eser başlıksız ve "yayında değil" gelir', async () => {
  await db
    .insertInto('reading_list_items')
    .values({ account_id: me, work_id: '00000000-0000-4000-8000-000000000000' })
    .execute()
    .catch(() => undefined); // eser kimliği yok: dış anahtar reddeder; asıl sınama aşağıda
  const w = await part('Fenerci', 1);
  await db.updateTable('works').set({ status: 'removed' }).where('id', '=', w.workId).execute();
  await db
    .insertInto('reading_list_items')
    .values({ account_id: me, work_id: w.workId })
    .onConflict((oc) => oc.doNothing())
    .execute();
  try {
    const item = (await shelf.library(me)).list.find((i) => i.workId === w.workId);
    assert.equal(item?.available, false);
    assert.equal(item?.title, null);
  } finally {
    await db.updateTable('works').set({ status: 'active' }).where('id', '=', w.workId).execute();
    await db
      .deleteFrom('reading_list_items')
      .where('account_id', '=', me)
      .where('work_id', '=', w.workId)
      .execute();
  }
});

test('yazar profili: unvan, eserler, Günün İlk 10 günleri; 18 altında özgeçmiş yok', async () => {
  const a = AuthorPage.parse(await authors.author('kırlangıç', null));
  assert.deepEqual(
    a.titles.map((t) => t.title),
    ['Yazar Adayı'],
  );
  // 2027 tefrikası ve 2026 sezonunda ödül alan eseri (dilim 10 tohumu)
  assert.equal(a.works.length, 2);
  assert.equal(a.works.find((w) => w.title !== 'Eski Pusula')?.top10Days, 3);
  assert.ok(a.awards.length > 0, 'ilan edilmiş ödül yazar sayfasında görünür');
  assert.equal(a.bio, null);
  const poyraz = await authors.author('poyraz', null);
  assert.equal(poyraz.titles[0]?.rank, 'producer');
  await assert.rejects(authors.author('olmayanrumuz', null));
  await db.updateTable('profiles').set({ bio: 'Gizli' }).where('account_id', '=', author).execute();
  try {
    assert.equal((await authors.author('kırlangıç', null)).bio, null);
  } finally {
    await db.updateTable('profiles').set({ bio: null }).where('account_id', '=', author).execute();
  }
});

test('arama: eser, yazar ve kaynak bulunur; yayımlanmamış ve süzülen sonuç bulunmaz', async () => {
  const r = SearchResult.parse(await search.search({ q: 'saatçi' }, null));
  assert.ok(r.works.some((w) => w.title === 'Saatçinin Çırağı'));
  const byAuthor = await search.search({ q: 'kırlang' }, null);
  assert.ok(byAuthor.authors.some((x) => x.penName === 'kırlangıç'));
  const res = await search.search({ q: 'emanet' }, null);
  assert.ok(res.resources.length > 0);
  const none = await search.search({ q: 'zzzzqx' }, null);
  assert.equal(none.works.length, 0);
  assert.ok(none.suggestions.length > 0);
  const filtered = await search.search({ q: 'a', corner: 'siir' } as never, null);
  assert.equal(filtered.works.length, 0);
  // bölümü hiç yayımlanmamış eser aranamaz
  const draft = await db
    .insertInto('works')
    .values({
      author_account_id: author,
      genre_code: 'story',
      level_code: 'high',
      section: 'everyone',
      language_code: 'tr',
      is_serial: true,
      title: 'Yayımlanmamış Gizli Eser',
      status: 'active',
      is_noncompeting: true,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  try {
    assert.equal((await search.search({ q: 'Gizli Eser' }, null)).works.length, 0);
  } finally {
    await db.deleteFrom('works').where('id', '=', draft.id).execute();
  }
});

test('bildirim: yeni bölümde takipçiye yazılır, tekrar çağrı çift üretmez, okundu sayılır', async () => {
  const tp = await part('Tuz Kokusu', 12);
  const first = await notify.notifyNewPart(tp.id);
  assert.ok(first >= 2); // uygulama içi + anlık
  assert.equal(await notify.notifyNewPart(tp.id), 0);
  const page = NotificationsPage.parse(await notify.list(me));
  const item = page.items.find((i) => i.kind === 'new_part' && i.params.partNo === '12');
  assert.ok(item);
  assert.match(item.href ?? '', /^\/eser\/.+\/12$/);
  assert.equal(item.read, false);
  const opened = await notify.open(me, item.id);
  assert.equal(opened.href, item.href);
  assert.equal((await notify.list(me)).items.find((i) => i.id === item.id)?.read, true);
  await notify.readAll(me);
  assert.equal((await notify.list(me)).unread, 0);
  // anlık bildirim kuyrukta bekler ve kademeli gönderilir
  const queued = await db
    .selectFrom('notifications')
    .select('id')
    .where('account_id', '=', me)
    .where('channel', '=', 'push')
    .where('sent_at', 'is', null)
    .execute();
  assert.ok(queued.length >= 1);
  assert.ok((await notify.dispatchDue(1)) <= 1);
});

test('sessiz saatte bildirim sabaha ertelenir', () => {
  const at = (iso: string) => new Date(iso);
  // 23:30 yerel (UTC+3 = 20:30Z), sessiz saat 22:00-08:00 → 08:00 yerel (05:00Z)
  const later = notify.afterQuiet(at('2027-03-12T20:30:00Z'), '22:00', '08:00', 'Europe/Istanbul');
  assert.equal(later.toISOString(), '2027-03-13T05:00:00.000Z');
  const now = at('2027-03-12T12:00:00Z');
  assert.equal(notify.afterQuiet(now, '22:00', '08:00', 'Europe/Istanbul'), now);
  assert.equal(notify.afterQuiet(now, null, null, 'Europe/Istanbul'), now);
});
