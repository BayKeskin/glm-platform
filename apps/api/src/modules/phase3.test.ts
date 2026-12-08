// Dilim 12 (Faz 3) kural sınamaları: çeviri (G1), görsel ve video (G2), eleştirmen yazısı (G4).
// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed). Sınama kendi kayıtlarını açar ve siler.
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../core/config';
import { mediaBackends, setMediaBackends } from '../core/media';
import { parseFfprobe } from '../core/media/probe';
import { ClamdScanner, DevScanner, UnconfiguredScanner } from '../core/media/scanner';
import { LocalStorage, S3Storage } from '../core/media/storage';
import { NotifyService } from './notify/notify.service';
import { CritiqueReviewService } from './review/critique-review.service';
import { ReviewBase } from './review/review-base';
import { CritiqueService } from './works/critique.service';
import { codecMatches, MediaService, parseRules, sniff } from './works/media.service';
import { TranslationService } from './works/translation.service';
import { assertTranslationOpen } from './works/translation-guard';
import { WorksBase } from './works/works-base';

const db = createDb(config.databaseUrl);
const notify = new NotifyService(db);
const base = new WorksBase(db);
const translations = new TranslationService(base, notify);
const media = new MediaService(base);
const critiques = new CritiqueService(base, notify);
const critiqueReview = new CritiqueReviewService(new ReviewBase(db), notify);

const made: string[] = [];
const workIds: string[] = [];
let n = 0;
let dir = '';
async function account(pen: string, birth = '1985-01-01') {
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
const byPen = async (pen: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('account_id')
      .where('pen_name', '=', pen)
      .executeTakeFirstOrThrow()
  ).account_id;
async function work(
  author: string,
  o: { genre?: string; status?: 'draft' | 'active' | 'completed'; level?: string } = {},
) {
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: author,
      genre_code: o.genre ?? 'story',
      level_code: o.level ?? 'adult',
      section: 'everyone',
      language_code: 'tr',
      is_serial: false,
      title: `Sınama eseri ${Date.now() % 100000}`,
      status: o.status ?? 'active',
      is_noncompeting: true,
      completed_at: o.status === 'completed' ? new Date() : null,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  workIds.push(w.id);
  return w.id;
}
const translator = async () => {
  const a = await account('ceviri-sinama');
  await db
    .insertInto('account_crafts')
    .values({ account_id: a, craft_code: 'translator', rank: 'producer' })
    .execute();
  return a;
};
const code = async (p: Promise<unknown>) => {
  try {
    await p;
    return null;
  } catch (e) {
    if (e instanceof HttpException)
      return (e.getResponse() as { code?: string }).code ?? e.getStatus();
    throw e;
  }
};
const status = async (p: Promise<unknown>) => {
  try {
    await p;
    return 200;
  } catch (e) {
    if (e instanceof HttpException) return e.getStatus();
    throw e;
  }
};

before(async () => {
  dir = await mkdtemp(join(tmpdir(), 'qlm-media-'));
  config.mediaDir = dir;
});
after(async () => {
  const mine = made.length ? sql`(${sql.join(made)})` : null;
  if (mine) {
    await sql`DELETE FROM translation_claims WHERE translator_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM critiques WHERE critic_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM conflict_declarations WHERE subject_account_id IN ${mine} OR declarer_account_id IN ${mine}`.execute(
      db,
    );
    await sql`DELETE FROM work_part_media WHERE media_id IN (SELECT id FROM media_assets WHERE owner_account_id IN ${mine})`.execute(
      db,
    );
  }
  const all = [...workIds];
  if (mine) {
    const tw = await sql<{
      id: string;
    }>`SELECT id FROM works WHERE author_account_id IN ${mine}`.execute(db);
    all.push(...tw.rows.map((r) => r.id));
  }
  if (all.length) {
    const ids = sql`(${sql.join(all)})`;
    await sql`DELETE FROM works WHERE original_work_id IN ${ids}`.execute(db);
    await sql`DELETE FROM works WHERE id IN ${ids}`.execute(db);
  }
  if (mine) {
    await sql`DELETE FROM media_assets WHERE owner_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM notifications WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM account_crafts WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM consents WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  }
  await rm(dir, { recursive: true, force: true });
  await db.destroy();
});

// ------------------------------------------------------------------ G1
test('çeviri: izin yoksa üstlenilemez, kapalı dil seçilemez, ilk üstlenen çalışır, makine izni ayrıdır', async () => {
  const author = await account('ceviri-yazar');
  const original = await work(author);
  const t1 = await translator();
  const t2 = await translator();
  const body = {
    workId: original,
    language: 'en',
    title: 'The Apprentice',
    machine: false,
    accept: true as const,
  };
  // Yazar izin vermemiş
  assert.equal(await code(translations.claim(t1, body)), 'translation_not_allowed');
  // Kapalı dil (ar) seçilemez; kendi dili de seçilemez
  const g = { languages: ['ar'], allowMachine: false, consent: true as const };
  assert.equal(await code(translations.grant(author, original, g)), 'language_closed');
  assert.equal(
    await code(translations.grant(author, original, { ...g, languages: ['tr'] })),
    'language_closed',
  );
  // Yazar olmayan izin veremez
  assert.equal(await status(translations.grant(t1, original, { ...g, languages: ['en'] })), 404);
  await translations.grant(author, original, { ...g, languages: ['en'] });
  // Dalda basamağı olmayan üstlenemez
  const plain = await account('ceviri-basamaksiz');
  assert.equal(await code(translations.claim(plain, body)), 'no_translator_rank');
  // Yazar kendi eserini üstlenemez
  assert.equal(await status(translations.claim(author, body)), 403);
  // Makine çevirisi izni yok
  assert.equal(
    await code(translations.claim(t1, { ...body, machine: true })),
    'machine_not_allowed',
  );
  // İzinli olmayan dil
  assert.equal(
    await code(translations.claim(t1, { ...body, language: 'ar' })),
    'translation_not_allowed',
  );
  const { translationWorkId } = await translations.claim(t1, body);
  const tw = await db
    .selectFrom('works')
    .selectAll()
    .where('id', '=', translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(tw.original_work_id, original);
  assert.equal(tw.translator_account_id, t1);
  assert.equal(tw.is_noncompeting, true, 'çeviri yarışmaya girmez');
  assert.equal(tw.listed, false, 'çeviri listelere girmez');
  assert.equal(tw.language_code, 'en');
  // Aynı dile ikinci çevirmen: ilk üstlenen çalışır
  assert.equal(await code(translations.claim(t2, body)), 'already_claimed');
  // Çevirmenin açık listesinde artık görünmez; yazar sayfasında çevirmen rumuzu görünür
  const page = await translations.page(author, original);
  assert.equal(page.owner?.rows.find((r) => r.language === 'en')?.status, 'active');
  assert.equal(await code(assertTranslationOpen(db, tw)), null);
  // Makine çevirisi: izin verilince, etiketli
  await translations.grant(author, original, {
    languages: ['en'],
    allowMachine: true,
    consent: true,
  });
  await translations.release(t1, page.owner?.rows.find((r) => r.language === 'en')?.claimId ?? '');
  const m = await translations.claim(t2, { ...body, machine: true });
  const mw = await db
    .selectFrom('works')
    .select('is_machine_translation')
    .where('id', '=', m.translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(mw.is_machine_translation, true);
  // Makine izni kalkınca makine üstlenmesi kapanır
  await translations.grant(author, original, {
    languages: ['en'],
    allowMachine: false,
    consent: true,
  });
  assert.equal(
    await code(assertTranslationOpen(db, { id: m.translationWorkId, original_work_id: original })),
    'translation_closed',
  );
});

test('çeviri: 30 gün bölüm gelmezse üstlenme düşer; yazar izni geri alınca yeni bölüm çevrilemez', async () => {
  const author = await account('ceviri-yazar2');
  const original = await work(author);
  const t1 = await translator();
  const t2 = await translator();
  await translations.grant(author, original, {
    languages: ['en'],
    allowMachine: false,
    consent: true,
  });
  const body = {
    workId: original,
    language: 'en',
    title: 'Düşen',
    machine: false,
    accept: true as const,
  };
  const a = await translations.claim(t1, body);
  await sql`UPDATE translation_claims SET claimed_at = now() - interval '40 days' WHERE translation_work_id = ${a.translationWorkId}`.execute(
    db,
  );
  assert.ok((await translations.lapseDue()) >= 1);
  const c = await db
    .selectFrom('translation_claims')
    .select('status')
    .where('translation_work_id', '=', a.translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(c.status, 'lapsed');
  assert.equal(
    await code(assertTranslationOpen(db, { id: a.translationWorkId, original_work_id: original })),
    'translation_closed',
  );
  // Yayımlanmış bölümü olmayan çeviri eseri geri çekildi; çevirmen düştüğünü bildirimde görür
  const w = await db
    .selectFrom('works')
    .select('status')
    .where('id', '=', a.translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(w.status, 'withdrawn');
  const note = await db
    .selectFrom('notifications')
    .select('kind')
    .where('account_id', '=', t1)
    .where('kind', '=', 'translation')
    .executeTakeFirst();
  assert.ok(note);
  // Yeni çevirmen üstlenebilir
  const b = await translations.claim(t2, { ...body, title: 'Yeni çeviri' });
  // Yazar izni geri alır: etkin üstlenme kapanır, yeni bölüm çevrilemez
  assert.equal(await status(translations.revoke(author, original, { onRevoke: 'keep' })), 200);
  assert.equal(
    await code(assertTranslationOpen(db, { id: b.translationWorkId, original_work_id: original })),
    'translation_closed',
  );
  assert.equal(
    await code(translations.claim(t1, { ...body, title: 'Geri alındı' })),
    'translation_not_allowed',
  );
  assert.equal(
    await code(translations.revoke(author, original, { onRevoke: 'keep' })),
    'not_granted',
  );
});

test('çeviri: asıl eser kaldırılınca çeviriler de yayından kalkar', async () => {
  const author = await account('ceviri-yazar3');
  const original = await work(author);
  const t1 = await translator();
  await translations.grant(author, original, {
    languages: ['en'],
    allowMachine: false,
    consent: true,
  });
  const a = await translations.claim(t1, {
    workId: original,
    language: 'en',
    title: 'Kalkan',
    machine: false,
    accept: true,
  });
  await sql`UPDATE works SET status = 'active' WHERE id = ${a.translationWorkId}`.execute(db);
  await sql`UPDATE works SET status = 'removed' WHERE id = ${original}`.execute(db);
  const w = await db
    .selectFrom('works')
    .select('status')
    .where('id', '=', a.translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(w.status, 'removed');
  const c = await db
    .selectFrom('translation_claims')
    .select('status')
    .where('translation_work_id', '=', a.translationWorkId)
    .executeTakeFirstOrThrow();
  assert.equal(c.status, 'revoked');
});

// ------------------------------------------------------------------ G2
// Gerçek, geçerli 1x1 PNG (ffprobe çözümlemesinden geçer)
const PNG = Buffer.from(
  '89504e470d0a1a0a0000000d49484452000000010000000108020000009077 53de0000000c49444154789c63f8cfc00000030101 00c9fe92ef0000000049454e44ae426082'.replace(
    / /g,
    '',
  ),
  'hex',
);

test('medya: tür kuralları (biçim, boyut) ve temel biçim sezgisi', () => {
  assert.equal(parseRules(null), null);
  const r = parseRules({ image: { mime: ['image/png'], maxBytes: 10 }, link: true });
  assert.equal(r?.image?.maxBytes, 10);
  assert.equal(r?.video, null);
  assert.equal(sniff('image/png', PNG), true);
  assert.equal(sniff('image/jpeg', PNG), false);
  assert.equal(
    sniff('video/mp4', Buffer.from([0, 0, 0, 24, 0x66, 0x74, 0x79, 0x70, 0, 0, 0, 0])),
    true,
  );
});

test('medya: yükleme parçalı sürer, uyuşmazlık reddedilir, bölüme eklenir, dosya yalnızca sahibine', async () => {
  const owner = await account('cizer-sinama');
  const wid = await work(owner, { genre: 'illustration', status: 'draft' });
  await db
    .insertInto('work_parts')
    .values({ work_id: wid, part_no: 1, title: 'Fener', is_final: true })
    .execute();
  const decl = {
    altText: 'Kıyıda tek başına duran bir fener',
    thirdPartyDeclared: true as const,
    personsDeclared: true as const,
  };
  const up = {
    workId: wid,
    fileName: 'fener.png',
    mimeType: 'image/png',
    byteSize: PNG.length,
    ...decl,
  };
  // Biçim ve boyut sınırları
  assert.equal(await code(media.start(owner, { ...up, mimeType: 'image/gif' })), 'bad_type');
  assert.equal(await code(media.start(owner, { ...up, mimeType: 'application/pdf' })), 'bad_type');
  assert.equal(await code(media.start(owner, { ...up, byteSize: 6_000_000 })), 'too_large');
  // Metin türü medya kabul etmez
  const story = await work(owner, { genre: 'story', status: 'draft' });
  assert.equal(await code(media.start(owner, { ...up, workId: story })), 'media_not_allowed');
  // Yabancı eser
  assert.equal(await status(media.start(await account('baskasi'), up)), 404);
  const s = await media.start(owner, up);
  assert.equal(s.status, 'receiving');
  const part1 = await media.chunk(owner, s.id, 0, PNG.subarray(0, 6));
  assert.equal(part1.receivedBytes, 6);
  // Kesilen yükleme: yanlış sıra reddedilir, durum sorulup kaldığı yerden sürülür
  assert.equal(await code(media.chunk(owner, s.id, 0, PNG.subarray(0, 6))), 'offset_mismatch');
  assert.equal((await media.uploadState(owner, s.id)).receivedBytes, 6);
  assert.equal(
    await code(media.attach(owner, s.id, { workId: wid, partNo: 1, caption: null })),
    'not_ready',
  );
  const done = await media.chunk(owner, s.id, 6, PNG.subarray(6));
  assert.equal(done.status, 'ready');
  // Bölüme ekle ve sahibi dışında okunamaz
  await media.attach(owner, s.id, { workId: wid, partNo: 1, caption: 'Fener' });
  assert.equal((await media.file(owner, s.id)).mime, 'image/png');
  assert.equal(await status(media.file(await account('baskasi2'), s.id)), 404);
  assert.equal(await status(media.file(null, s.id)), 404);
  const page = await media.page(owner);
  assert.equal(page.items.find((i) => i.id === s.id)?.attachedTo.length, 1);
  assert.ok(page.rules.some((r) => r.genre === 'illustration'));
  // Bildirilen biçimle bayt uyuşmazsa reddedilir; yeniden başlatılabilir
  const bad = await media.start(owner, { ...up, mimeType: 'image/jpeg', fileName: 'sahte.jpg' });
  const rej = await media.chunk(owner, bad.id, 0, PNG);
  assert.equal(rej.status, 'rejected');
  assert.equal((await media.reset(owner, bad.id)).status, 'receiving');
  assert.equal(await code(media.reset(owner, s.id)), 'not_failed');
  // Kaldırma: taslaktaki bağ da düşer
  await media.remove(owner, s.id);
  assert.equal(await status(media.file(owner, s.id)), 404);
});

test('medya: film türünde video senaryodan sonra, süre sınırı ve yalnızca https bağlantı', async () => {
  const owner = await account('yonetmen-sinama');
  const wid = await work(owner, { genre: 'short_film', status: 'draft' });
  const decl = {
    altText: 'Kısa filmin fragmanı',
    thirdPartyDeclared: true as const,
    personsDeclared: true as const,
  };
  const vid = { workId: wid, fileName: 'film.mp4', mimeType: 'video/mp4', byteSize: 1000, ...decl };
  assert.equal(await code(media.start(owner, { ...vid, durationSeconds: 601 })), 'video_too_long');
  assert.equal(await code(media.start(owner, vid)), 'script_first');
  assert.equal(
    await code(media.link(owner, { workId: wid, url: 'https://video.ornek.qlm/a', ...decl })),
    'script_first',
  );
  // Senaryo yayımlanınca video ve bağlantı kabul edilir
  await db
    .insertInto('work_parts')
    .values({ work_id: wid, part_no: 1, title: 'Senaryo', is_final: true, status: 'draft' })
    .execute();
  await sql`ALTER TABLE work_parts DISABLE TRIGGER USER`.execute(db);
  try {
    await sql`UPDATE work_parts SET status = 'published' WHERE work_id = ${wid}`.execute(db);
  } finally {
    await sql`ALTER TABLE work_parts ENABLE TRIGGER USER`.execute(db);
  }
  const l = await media.link(owner, { workId: wid, url: 'https://video.ornek.qlm/a', ...decl });
  assert.equal(l.status, 'ready');
  assert.equal(
    await status(media.link(owner, { workId: wid, url: 'http://video.ornek.qlm/a', ...decl })),
    422,
  );
  const v = await media.start(owner, vid);
  assert.equal(v.status, 'receiving');
});

// ------------------------------------------------------------------ G4
async function critic() {
  const a = await account('elestirmen-sinama');
  await db.insertInto('staff_roles').values({ account_id: a, role: 'critic' }).execute();
  return a;
}
const text =
  'Bu eser, sade diliyle okuru yavaş yavaş içine çekiyor; kuruluşu sağlam, sonu ise beklenenden daha cesur. '.repeat(
    3,
  );

test('eleştiri: görevli eleştirmen yazar, editör yayımlar, yazar tek kez yanıtlar; çatışma ve kendi eseri yasak', async () => {
  const author = await account('elestiri-yazar');
  const w = await work(author, { status: 'completed' });
  const c1 = await critic();
  const plain = await account('elestiri-sade');
  assert.equal(await status(critiques.desk(plain)), 403);
  // Kendi eseri ve çıkar çatışması
  await db.insertInto('staff_roles').values({ account_id: author, role: 'critic' }).execute();
  assert.equal(
    await code(critiques.create(author, { workId: w, title: 'Kendime', body: text })),
    'not_eligible',
  );
  const desk = await critiques.desk(c1);
  assert.ok(desk.eligible.some((e) => e.workId === w));
  const c2 = await critic();
  await db
    .insertInto('conflict_declarations')
    .values({ declarer_account_id: c2, subject_account_id: author, reason: 'friendship' })
    .execute();
  assert.ok(!(await critiques.desk(c2)).eligible.some((e) => e.workId === w));
  assert.equal(
    await code(critiques.create(c2, { workId: w, title: 'Çatışma', body: text })),
    'not_eligible',
  );
  // Yazı: taslak → denetim → ret → düzelt → yayın
  await critiques.create(c1, { workId: w, title: 'Sade ve cesur', body: text });
  const mine = (await critiques.desk(c1)).mine[0];
  assert.equal(mine?.status, 'draft');
  assert.equal(
    await code(critiques.create(c1, { workId: w, title: 'İkinci', body: text })),
    'not_eligible',
  );
  await critiques.submit(c1, mine?.id ?? '');
  const editor = await db
    .selectFrom('profiles')
    .select('account_id')
    .where('pen_name', '=', 'elif')
    .executeTakeFirstOrThrow();
  assert.equal(await status(critiqueReview.queue(plain)), 403);
  assert.ok((await critiqueReview.queue(editor.account_id)).items.some((i) => i.id === mine?.id));
  assert.equal(
    await code(
      critiqueReview.decide(editor.account_id, mine?.id ?? '', { decision: 'reject', note: null }),
    ),
    'validation',
  );
  await critiqueReview.decide(editor.account_id, mine?.id ?? '', {
    decision: 'reject',
    note: 'Gerekçeyi somutlaştırın.',
  });
  // Reddedilen yazı okura görünmez
  assert.equal(
    (
      await db
        .selectFrom('reader_critiques')
        .select('critique_id')
        .where('work_id', '=', w)
        .execute()
    ).length,
    0,
  );
  await critiques.edit(c1, mine?.id ?? '', {
    title: 'Sade ve cesur',
    body: `${text} Son bölümdeki karar özellikle anılmalı.`,
  });
  await critiques.submit(c1, mine?.id ?? '');
  await critiqueReview.decide(editor.account_id, mine?.id ?? '', {
    decision: 'publish',
    note: null,
  });
  const row = await db
    .selectFrom('critiques')
    .select(['status', 'published_at'])
    .where('id', '=', mine?.id ?? '')
    .executeTakeFirstOrThrow();
  assert.equal(row.status, 'published');
  assert.ok(row.published_at);
  const view = await db
    .selectFrom('reader_critiques')
    .select('critique_id')
    .where('work_id', '=', w)
    .execute();
  assert.equal(
    view.length,
    1,
    'sonucu açık (kategorisiz) eserde yayımlanmış eleştiri okur görünümünde',
  );
  // Eser yazarının tek yanıtı
  assert.equal(
    await status(
      critiques.reply(plain, mine?.id ?? '', { body: 'Teşekkürler, değerli bir yazı.' }),
    ),
    404,
  );
  await critiques.reply(author, mine?.id ?? '', { body: 'Teşekkürler, değerli bir yazı.' });
  assert.equal(
    await code(critiques.reply(author, mine?.id ?? '', { body: 'İkinci yanıt denemesi.' })),
    'already_replied',
  );
});

test('eleştiri: sonucu henüz ilan edilmemiş yarışma kategorisindeki eser eleştirilemez ve okur görünümünde yoktur', async () => {
  const author = await account('elestiri-yazar2');
  const w = await work(author, { status: 'completed' });
  // Sonucu ilan edilmemiş bir kategoriye bağla
  const cat = await db
    .selectFrom('categories as c')
    .select('c.id')
    .where((eb) =>
      eb.not(
        eb.exists(
          eb
            .selectFrom('category_results as r')
            .select('r.category_id')
            .whereRef('r.category_id', '=', 'c.id')
            .where('r.announced_at', 'is not', null),
        ),
      ),
    )
    .limit(1)
    .executeTakeFirstOrThrow();
  await db.updateTable('works').set({ category_id: cat.id }).where('id', '=', w).execute();
  const c1 = await critic();
  assert.equal(
    await code(critiques.create(c1, { workId: w, title: 'Erken', body: text })),
    'not_eligible',
  );
  assert.ok(!(await critiques.desk(c1)).eligible.some((e) => e.workId === w));
});

test('çocuk verisi: 18 yaş altı yazarın eseri eleştirilemez ve çeviri izni verilemez', async () => {
  const child = await account('cocuk-yazar', '2012-06-01');
  const w = await work(child, { status: 'completed', level: 'middle' });
  const c1 = await critic();
  assert.ok(!(await critiques.desk(c1)).eligible.some((e) => e.workId === w));
  assert.equal(
    await code(critiques.create(c1, { workId: w, title: 'Çocuk', body: text })),
    'not_eligible',
  );
  assert.equal(
    await code(
      translations.grant(child, w, { languages: ['en'], allowMachine: false, consent: true }),
    ),
    'adult_only',
  );
});

// ------------------------------------------------------------------ G2: depolama, tarama, çözümleme
const decl = {
  altText: 'Sınama görseli',
  thirdPartyDeclared: true as const,
  personsDeclared: true as const,
};
async function illustrationUpload(owner: string, bytes: Buffer, mimeType = 'image/png') {
  const wid = await work(owner, { genre: 'illustration', status: 'draft' });
  const s = await media.start(owner, {
    workId: wid,
    fileName: 'a.png',
    mimeType,
    byteSize: bytes.length,
    ...decl,
  });
  return { wid, s, result: await media.chunk(owner, s.id, 0, bytes) };
}
const row = (id: string) =>
  db.selectFrom('media_assets').selectAll().where('id', '=', id).executeTakeFirstOrThrow();

test('medya: tarama temiz denmeden hazır olmaz; EICAR reddedilir ve dosya silinir', async () => {
  const owner = await account('tarama-sahibi');
  const { s, result } = await illustrationUpload(owner, PNG);
  assert.equal(result.status, 'ready');
  const r = await row(s.id);
  assert.equal(r.scan_engine, 'dev');
  assert.ok(r.scanned_at);
  assert.equal(Number(r.width), 1);
  // Veritabanı tetikleyicisi: taranmamış dosya doğrudan hazır yapılamaz
  const fresh = await media.start(owner, {
    workId: await work(owner, { genre: 'illustration', status: 'draft' }),
    fileName: 'b.png',
    mimeType: 'image/png',
    byteSize: PNG.length,
    ...decl,
  });
  await assert.rejects(
    sql`UPDATE media_assets SET status = 'ready' WHERE id = ${fresh.id}`.execute(db),
    /media_not_scanned/,
  );
  // EICAR: sahte PNG imzası + test imzası
  const eicar = Buffer.concat([
    PNG,
    Buffer.from('X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*'),
  ]);
  const bad = await illustrationUpload(owner, eicar);
  assert.equal(bad.result.status, 'rejected');
  assert.match(bad.result.failureReason ?? '', /zararlı/);
  assert.equal(await mediaBackends().storage.open(`${owner}/${bad.s.id}`), null);
});

test('medya: tarama sağlayıcısı yoksa dosya işlemede bekler, sonra çalışan tamamlar; okura sunulmaz', async () => {
  const owner = await account('tarama-yok');
  setMediaBackends({ scanner: new UnconfiguredScanner() });
  try {
    const { s, result } = await illustrationUpload(owner, PNG);
    assert.equal(result.status, 'processing');
    assert.equal(await status(media.file(owner, s.id)), 404);
    assert.equal((await row(s.id)).scanned_at, null);
    // Sağlayıcı gelince çalışan, bekleme süresi dolmuş dosyayı tamamlar
    setMediaBackends({ scanner: new DevScanner() });
    await sql`UPDATE media_assets SET updated_at = now() - interval '1 hour' WHERE id = ${s.id}`.execute(
      db,
    );
    await media.processDue();
    assert.equal((await row(s.id)).status, 'ready');
    assert.equal((await media.file(owner, s.id)).mime, 'image/png');
  } finally {
    setMediaBackends(null);
  }
});

test('medya: gerçek süre ve biçim çözümlemesi bildirimle uyuşmalı; süre sınırı bölüme eklerken denetlenir', async () => {
  const owner = await account('cozumleme');
  const fake = (info: Partial<import('../core/media/probe').ProbeInfo> | 'bad') => ({
    probe: {
      probe: async (): Promise<import('../core/media/probe').ProbeResult> =>
        info === 'bad'
          ? { kind: 'unreadable' }
          : {
              kind: 'ok',
              info: {
                codec: 'h264',
                container: 'mov,mp4,m4a,3gp,3g2,mj2',
                durationMs: 700_000,
                width: 640,
                height: 360,
                hasVideoStream: true,
                ...info,
              },
            },
    },
  });
  const wid = await work(owner, { genre: 'short_film', status: 'draft' });
  await db
    .insertInto('work_parts')
    .values({ work_id: wid, part_no: 1, title: 'Senaryo', is_final: true, status: 'draft' })
    .execute();
  await sql`ALTER TABLE work_parts DISABLE TRIGGER USER`.execute(db);
  try {
    await sql`UPDATE work_parts SET status = 'published' WHERE work_id = ${wid}`.execute(db);
  } finally {
    await sql`ALTER TABLE work_parts ENABLE TRIGGER USER`.execute(db);
  }
  await db
    .insertInto('work_parts')
    .values({ work_id: wid, part_no: 2, title: 'Video', is_final: false, status: 'draft' })
    .execute();
  const mp4 = Buffer.concat([
    Buffer.from([0, 0, 0, 0x18]),
    Buffer.from('ftypmp42'),
    Buffer.alloc(40),
  ]);
  const up = (name: string) => ({
    workId: wid,
    fileName: name,
    mimeType: 'video/mp4',
    byteSize: mp4.length,
    durationSeconds: 30,
    ...decl,
  });
  try {
    setMediaBackends(fake('bad'));
    const a = await media.start(owner, up('a.mp4'));
    assert.equal((await media.chunk(owner, a.id, 0, mp4)).status, 'rejected');
    setMediaBackends(fake({ container: 'matroska,webm' }));
    const b = await media.start(owner, up('b.mp4'));
    assert.equal((await media.chunk(owner, b.id, 0, mp4)).status, 'rejected');
    setMediaBackends(fake({ durationMs: null }));
    const c = await media.start(owner, up('c.mp4'));
    assert.equal((await media.chunk(owner, c.id, 0, mp4)).status, 'rejected');
    // İstemci 30 sn bildirdi ama gerçek süre 700 sn: hazır olur, gerçek süre yazılır, bölüme eklenemez
    setMediaBackends(fake({}));
    const d = await media.start(owner, up('d.mp4'));
    assert.equal((await media.chunk(owner, d.id, 0, mp4)).status, 'ready');
    assert.equal(Number((await row(d.id)).duration_ms), 700_000);
    assert.equal(
      await code(media.attach(owner, d.id, { workId: wid, partNo: 2, caption: null })),
      'video_too_long',
    );
  } finally {
    setMediaBackends(null);
  }
});

test('medya: ffprobe çıktısı ve kodek eşleşmesi', () => {
  const ok = parseFfprobe(
    JSON.stringify({
      streams: [{ codec_type: 'video', codec_name: 'png', width: 1, height: 1 }],
      format: { format_name: 'png_pipe' },
    }),
  );
  assert.equal(ok.kind, 'ok');
  if (ok.kind === 'ok') {
    assert.equal(codecMatches('image/png', ok.info), true);
    assert.equal(codecMatches('image/jpeg', ok.info), false);
    assert.equal(codecMatches('video/mp4', ok.info), false);
  }
  assert.equal(parseFfprobe('{}').kind, 'unreadable');
  assert.equal(parseFfprobe('değil').kind, 'unreadable');
});

test('medya: clamd istemcisi temiz, bulaşık ve ulaşılamaz durumlarını ayırır', async () => {
  const dosya = join(dir, 'tarama.bin');
  await import('node:fs/promises').then((f) => f.writeFile(dosya, 'merhaba'));
  const serve = (reply: string) =>
    new Promise<{ port: number; close: () => void; got: Buffer[] }>((resolve) => {
      const got: Buffer[] = [];
      const srv = createServer((c) => {
        c.on('data', (d) => {
          got.push(d);
          if (d.subarray(d.length - 4).equals(Buffer.alloc(4))) c.end(`${reply}\0`);
        });
      }).listen(0, '127.0.0.1', () =>
        resolve({ port: (srv.address() as { port: number }).port, close: () => srv.close(), got }),
      );
    });
  const clean = await serve('stream: OK');
  assert.equal(
    (await new ClamdScanner({ host: '127.0.0.1', port: clean.port }).scan(dosya)).kind,
    'clean',
  );
  assert.ok(Buffer.concat(clean.got).toString('latin1').startsWith('zINSTREAM'));
  clean.close();
  const inf = await serve('stream: Win.Test.EICAR_HDB-1 FOUND');
  const r = await new ClamdScanner({ host: '127.0.0.1', port: inf.port }).scan(dosya);
  assert.equal(r.kind, 'infected');
  inf.close();
  const lim = await serve('INSTREAM size limit exceeded. ERROR');
  assert.equal(
    (await new ClamdScanner({ host: '127.0.0.1', port: lim.port }).scan(dosya)).kind,
    'unavailable',
  );
  lim.close();
  // Kapalı port: temiz sayılmaz
  const dead = await serve('x');
  const port = dead.port;
  dead.close();
  assert.equal(
    (await new ClamdScanner({ host: '127.0.0.1', port }).scan(dosya)).kind,
    'unavailable',
  );
});

test('medya: nesne deposu soyutlaması (yerel ve S3 uyumlu) koyar, açar, siler', async () => {
  const dosya = join(dir, 'depo.bin');
  const fs = await import('node:fs/promises');
  await fs.writeFile(dosya, 'icerik');
  const local = new LocalStorage(() => dir);
  await local.put('k/1', dosya, 'text/plain');
  assert.equal((await local.open('k/1'))?.size, 6);
  await local.delete('k/1');
  assert.equal(await local.open('k/1'), null);
  // S3: istemci taklidiyle komutlar ve yokluk eşlemesi
  const sent: string[] = [];
  const stub = {
    config: {},
    middlewareStack: { add() {}, remove() {} },
    send: async (cmd: { constructor: { name: string } }) => {
      sent.push(cmd.constructor.name);
      if (cmd.constructor.name === 'HeadObjectCommand') {
        throw Object.assign(new Error('yok'), { name: 'NotFound' });
      }
      return {};
    },
  };
  const s3 = new S3Storage('kova', stub as never);
  assert.equal(await s3.open('yok'), null);
  await s3.delete('yok');
  assert.deepEqual(sent, ['HeadObjectCommand', 'DeleteObjectCommand']);
});
