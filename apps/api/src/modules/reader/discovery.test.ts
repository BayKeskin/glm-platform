// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { CornerPage, ListPage, PartPage, ThemePage, WorkPage } from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { DiscoveryService } from './discovery.service';
import { ReaderBase } from './reader-base';
import { WorkService } from './work.service';

const db = createDb(config.databaseUrl);
const base = new ReaderBase(db);
const discovery = new DiscoveryService(base);
const works = new WorkService(base);
after(() => db.destroy());

const find = async (title: string) => {
  const page = await discovery.corner(
    'tefrika',
    { level: 'high', section: 'everyone', sort: 'newest' },
    null,
  );
  const w = page.works.find((x) => x.title === title);
  assert.ok(w, `${title} bulunamadı`);
  return w;
};

test('tema sayfası tema, kaynaklar ve takvimi verir', async () => {
  const t = ThemePage.parse(await discovery.theme());
  assert.equal(t.title, 'Emanet');
  assert.ok(t.resources.some((r) => r.kind === 'verse'));
  assert.equal(t.isFallbackLanguage, false);
  assert.ok(t.openCategories.length >= 5);
});

test('tema seçilen dilde yoksa varsayılan dil notuyla gelir', async () => {
  const t = await discovery.theme('en');
  assert.equal(t.title, 'Emanet');
  assert.equal(t.isFallbackLanguage, true);
});

test('kategori sayfası: en yeni, tamamlananlar ve boş durum', async () => {
  const q = { level: 'high', section: 'everyone' } as const;
  const all = CornerPage.parse(await discovery.corner('tefrika', { ...q, sort: 'newest' }, null));
  assert.ok(all.works.length >= 10);
  const done = await discovery.corner('tefrika', { ...q, sort: 'completed' }, null);
  assert.deepEqual(
    done.works.map((w) => w.title),
    ['Dedemin Terazisi'],
  );
  const today = await discovery.corner('tefrika', { ...q, sort: 'today' }, null);
  assert.equal(today.works[0]?.title, 'Saatçinin Çırağı');
  assert.equal(today.works[0]?.inTop10, true);
  const empty = await discovery.corner('siir', { ...q, sort: 'newest' }, null);
  assert.equal(empty.empty?.genre, 'poem');
});

test('misafir yetişkin düzeyini göremez', async () => {
  await assert.rejects(
    discovery.corner('tefrika', { level: 'adult', section: 'everyone', sort: 'newest' }, null),
    { name: 'NotFoundException' },
  );
});

test('liste sayfası: hazır olmayan gün için önceki liste, komşu günler ve formül', async () => {
  const q = { corner: 'tefrika', level: 'high', section: 'everyone', kind: 'top10' } as const;
  const l = ListPage.parse(await discovery.list('tefrika', '2027-03-14', q, null));
  assert.equal(l.requestedDate, '2027-03-14');
  assert.equal(l.date, '2027-03-12');
  assert.equal(l.previousDate, '2027-03-11');
  assert.equal(l.nextDate, null);
  assert.equal(l.entries.length, 10);
  assert.equal(l.entries[0]?.rank, 1);
  assert.deepEqual(
    [l.formula?.verifiedReads, l.formula?.votes, l.formula?.continuation, l.formula?.consistency],
    [35, 35, 20, 10],
  );
  const none = await discovery.list('tefrika', '2027-03-01', q, null);
  assert.equal(none.date, null);
  assert.equal(none.nextDate, '2027-03-10');
});

test('eser sayfası: bölümler, okur sayısı, beğeni, liste geçmişi, beyan', async () => {
  const card = await find('Saatçinin Çırağı');
  const w = WorkPage.parse(await works.work(card.workId, null));
  assert.equal(w.parts.length, 7);
  assert.equal(w.stats.readers, 3);
  assert.equal(w.stats.likedPercent, 67);
  assert.deepEqual(w.listDates, ['2027-03-12', '2027-03-11', '2027-03-10']);
  assert.equal(w.aiDeclaration?.spellcheck, true);
  assert.equal(w.continuePartNo, null);
  assert.equal(w.isAuthor, false);
  assert.equal(w.status, 'ongoing');
  const done = await works.work((await find('Dedemin Terazisi')).workId, null);
  assert.equal(done.status, 'completed');
});

test('eser sayfası: okurun kaldığı yer ve okundu işareti', async () => {
  const row = await db
    .selectFrom('profiles')
    .select('account_id')
    .where('pen_name', '=', 'okur1')
    .executeTakeFirstOrThrow();
  const card = await find('Saatçinin Çırağı');
  const w = await works.work(card.workId, row.account_id);
  assert.equal(w.continuePartNo, 4);
  assert.deepEqual(
    w.parts.filter((p) => p.read).map((p) => p.partNo),
    [1, 2, 3],
  );
});

test('olmayan ya da yayımlanmamış eser bulunamaz', async () => {
  await assert.rejects(works.work('00000000-0000-4000-8000-000000000000', null), {
    name: 'NotFoundException',
  });
  const card = await find('Fenerci');
  await assert.rejects(works.part(card.workId, 99, null), { name: 'NotFoundException' });
});

test('bölüm okuma: metin, komşu bölümler ve ayet bloğu', async () => {
  const card = await find('Tuz Kokusu');
  const p = PartPage.parse(await works.part(card.workId, 1, null));
  assert.equal(p.previousPartNo, null);
  assert.equal(p.nextPartNo, 2);
  const types = (p.body as { content: { type: string }[] }).content.map((b) => b.type);
  assert.ok(types.includes('scripture') && types.includes('verse'));
  const last = await works.part(card.workId, 12, null);
  assert.equal(last.nextPartNo, null);
  assert.equal(last.previousPartNo, 11);
});
