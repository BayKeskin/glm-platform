// Dilim 4 güvenlik gözden geçirmesi sınamaları. Tohumlanmış geliştirme veritabanı ister.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { CreateWorkBody } from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { DraftService } from './draft.service';
import { StudioService } from './studio.service';
import { SubmitService } from './submit.service';
import { WorksBase } from './works-base';

const db = createDb(config.databaseUrl);
const base = new WorksBase(db);
const studio = new StudioService(base, db);
const drafts = new DraftService(base, db);
const submits = new SubmitService(base, db);
base.now = () => new Date('2027-03-10T10:00:00+03:00');

const made: string[] = [];
async function account(pen: string, birth: string) {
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
const body = (o: Partial<CreateWorkBody> = {}) =>
  CreateWorkBody.parse({
    section: 'everyone',
    genre: 'story',
    level: 'high',
    language: 'tr',
    title: 'Güvenlik Eseri',
    synopsis: 'Kısa bir tanıtım.',
    estimatedParts: 10,
    originalConfirmed: true,
    licenseConsent: true,
    rulesConsent: true,
    ...o,
  });
const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException)
      return e.getStatus() === 404 ? 'not_found' : (e.getResponse() as { code: string }).code;
    throw e;
  }
  return 'ok';
};

before(async () => {
  await db.deleteFrom('accounts').where('email', 'like', 'g4-%@ornek.qlm').execute();
});
after(async () => {
  if (made.length) {
    await db.deleteFrom('works').where('author_account_id', 'in', made).execute();
    await db.deleteFrom('consents').where('account_id', 'in', made).execute();
    await db.deleteFrom('accounts').where('id', 'in', made).execute();
  }
  await db.destroy();
});

test('katılım hakkı: eşzamanlı iki sihirbaz aynı hakkı iki kez kullanamaz', async () => {
  const a = await account('g4-yetiskin', '1990-04-01');
  const res = await Promise.all([
    code(studio.create(a, body({ title: 'Bir' }))),
    code(studio.create(a, body({ title: 'İki' }))),
  ]);
  assert.deepEqual(res.sort(), ['limit_full', 'ok']);
  const competing = await db
    .selectFrom('works')
    .select('id')
    .where('author_account_id', '=', a)
    .where('is_noncompeting', '=', false)
    .execute();
  assert.equal(competing.length, 1);
});

test('çocukta haftalık sınır ayrı eserlerden eşzamanlı gönderimle aşılamaz', async () => {
  const c = await account('g4-cocuk', '2015-06-01');
  const ids: string[] = [];
  for (const t of ['A', 'B', 'C']) {
    const { workId } = await studio.create(
      c,
      body({ title: `Çocuk ${t}`, level: 'middle', noncompeting: true }),
    );
    await drafts.save(c, workId, 1, { title: null, text: 'Bir iki üç dört beş.', baseVersion: 0 });
    ids.push(workId);
  }
  const [a, b, d] = ids as [string, string, string];
  await submits.submit(c, a, 1, { isFinal: false, confirmFinal: false, authorConfirmed: true });
  const res = await Promise.all([
    code(submits.submit(c, b, 1, { isFinal: false, confirmFinal: false, authorConfirmed: true })),
    code(submits.submit(c, d, 1, { isFinal: false, confirmFinal: false, authorConfirmed: true })),
  ]);
  assert.deepEqual(res.sort(), ['ok', 'weekly_limit'], 'haftalık iki bölüm sınırı korunur');
});
