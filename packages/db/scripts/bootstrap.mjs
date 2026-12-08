// Canlı ortam başlangıç verisi (Dilim 14). Geliştirme tohumundan (seed.mjs) ayrıdır: örnek hesap, ortak parola,
// örnek eser yoktur. Tekrar çalıştırılabilir: var olan kayda dokunmaz, eksik olanı ekler.
//
//   FIRST_USTAD_EMAIL=… FIRST_USTAD_PEN_NAME=… FIRST_USTAD_BIRTH_DATE=YYYY-MM-DD pnpm db:bootstrap
//
// Yazdıkları:
//   - dil (tr), bölge (TR) ve yaş kuralları; bölge KAPALI başlar (hukuk incelemesi tarihi girilip koordinatör açar)
//   - dallar, türler (uzunluk sınırları), düzeyler, rumuz yasak listesi, Tefrika programı
//   - ilk Üstad hesabı: Üstad + koordinatör rolü, şifresiz. Şifre "Şifremi unuttum" (H-11) bağlantısıyla,
//     e-posta adresine gelen tek kullanımlık bağlantıyla belirlenir. Ortak ya da varsayılan parola yoktur.
//   - taslak yasal metinler (bootstrap/yasal/*.md) legal_drafts tablosuna: kullanıcı görmez, hukuk onayıyla yayımlanır
import { readdir, readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import pg from 'pg';

const here = dirname(fileURLToPath(import.meta.url));
const legalDir = join(here, '..', 'bootstrap', 'yasal');
const args = new Set(process.argv.slice(2));
const env = process.env;

const fail = (msg) => {
  console.error(`HATA: ${msg}`);
  process.exit(1);
};

// ------------------------------------------------------------------ girdiler
const email = (env.FIRST_USTAD_EMAIL ?? '').trim().toLowerCase();
const penName = (env.FIRST_USTAD_PEN_NAME ?? '').trim();
const birth = (env.FIRST_USTAD_BIRTH_DATE ?? '').trim();
const extraRoles = (env.FIRST_USTAD_EXTRA_ROLES ?? '')
  .split(',')
  .map((r) => r.trim())
  .filter(Boolean);
const organizer = (env.PROGRAM_ORGANIZER ?? 'qLm').trim();

if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))
  fail(
    'FIRST_USTAD_EMAIL geçerli bir e-posta adresi olmalı. Ortam dosyasına ekleyip yeniden çalıştırın.',
  );
if (!/^[\p{L}\p{N}._-]{3,30}$/u.test(penName))
  fail(
    'FIRST_USTAD_PEN_NAME 3-30 karakter, harf, rakam, nokta, tire ya da alt çizgi olmalı. Rumuz herkese görünür.',
  );
if (!/^\d{4}-\d{2}-\d{2}$/.test(birth) || Number.isNaN(Date.parse(birth)))
  fail('FIRST_USTAD_BIRTH_DATE YYYY-AA-GG biçiminde olmalı.');
const age = (() => {
  const b = new Date(`${birth}T00:00:00Z`);
  const n = new Date();
  let a = n.getUTCFullYear() - b.getUTCFullYear();
  if (
    n.getUTCMonth() < b.getUTCMonth() ||
    (n.getUTCMonth() === b.getUTCMonth() && n.getUTCDate() < b.getUTCDate())
  )
    a--;
  return a;
})();
if (age < 18) fail('Görevli hesabı 18 yaşından büyük olmalı.');
const ALLOWED_EXTRA = ['legal_officer', 'data_officer', 'safeguarding_officer'];
for (const r of extraRoles)
  if (!ALLOWED_EXTRA.includes(r))
    fail(
      `FIRST_USTAD_EXTRA_ROLES yalnızca şunları alır: ${ALLOWED_EXTRA.join(', ')}. Diğer roller panelden verilir.`,
    );

// ------------------------------------------------------------------ yasal taslaklar
async function legalDrafts() {
  const out = [];
  for (const f of (await readdir(legalDir))
    .filter((f) => f.endsWith('.md') && f !== 'README.md')
    .sort()) {
    const raw = await readFile(join(legalDir, f), 'utf8');
    const m = raw.match(/^---\n([\s\S]*?)\n---\n([\s\S]*)$/);
    if (!m) fail(`${f}: başlık bölümü (---) bulunamadı.`);
    const meta = Object.fromEntries(
      m[1].split('\n').map((l) => {
        const i = l.indexOf(':');
        return [l.slice(0, i).trim(), l.slice(i + 1).trim()];
      }),
    );
    if (!meta.kind || !meta.version || !meta.title) fail(`${f}: kind, version ve title gerekli.`);
    out.push({ ...meta, body: m[2].trim() });
  }
  return out;
}

// ------------------------------------------------------------------ çalıştır
const url = env.DATABASE_URL ?? 'postgres://qlm:qlm@localhost:5432/qlm';
const db = new pg.Client({ connectionString: url });
await db.connect();
const q = async (sql, params = []) => (await db.query(sql, params)).rows;
const one = async (sql, params = []) => (await q(sql, params))[0];
const log = (s) => console.log(`  ${s}`);

const pending = (
  await q('SELECT 1 FROM information_schema.tables WHERE table_name = $1', ['schema_migrations'])
).length
  ? null
  : 'Göçler uygulanmamış.';
if (pending) fail(`${pending} Önce göçleri uygulayın (pnpm db:migrate).`);

if (!args.has('--gelistirme-verisiyle')) {
  const dev = await one(`SELECT count(*)::int AS n FROM accounts WHERE email LIKE '%@ornek.qlm'`);
  if (dev.n > 0)
    fail(
      'Veritabanında geliştirme tohumundan örnek hesaplar var (…@ornek.qlm, ortak parola). Canlı veritabanı boş başlamalı. Geliştirmede denemek için --gelistirme-verisiyle verin.',
    );
}

const drafts = await legalDrafts();

await db.query('BEGIN');
try {
  console.log('Başlangıç verisi');
  await q(`INSERT INTO languages (code, name_native, direction, ui_enabled, content_enabled, search_config)
           VALUES ('tr', 'Türkçe', 'ltr', true, true, 'turkish') ON CONFLICT (code) DO NOTHING`);
  log('dil: tr');

  // Yaş kuralları (CLAUDE.md kural 6: koda gömülmez, burada yazılır, panelden değişir).
  // TR pilot: hesap 10 yaştan, kayıt 14 yaştan açık (lise ve yetişkin; 10-13 dalı Faz 2), 18 altı veli onayı,
  // 14 altı yalnızca rumuz ve "beğendim" oyu, veli yetişkin hesabıyla doğrular, çocukta günlük okuma 90 dk.
  const region = await q(
    `INSERT INTO regions (code, name_i18n, default_timezone, default_language, min_account_age, guardian_until_age,
       pen_name_required_until_age, full_vote_min_age, verification_channels, legal_reviewed_at, is_open, open_min_age,
       child_daily_read_minutes, guardian_verification)
     VALUES ('TR', '{"tr":"Türkiye"}', 'Europe/Istanbul', 'tr', 10, 18, 14, 14, '{email,phone}', NULL, false, 14, 90, 'adult_account')
     ON CONFLICT (code) DO NOTHING RETURNING code`,
  );
  log(
    region.length
      ? 'bölge: TR (kapalı; hukuk incelemesinden sonra panelden açılır)'
      : 'bölge: TR zaten var, dokunulmadı',
  );

  await q(`INSERT INTO pen_name_blocklist (word) VALUES
    ('admin'), ('qlm'), ('moderator'), ('destek'), ('yonetici'), ('yönetici'), ('ustad'), ('üstad'),
    ('editor'), ('editör'), ('hakem'), ('koordinator'), ('koordinatör'), ('resmi'), ('sistem'), ('tefrika')
    ON CONFLICT DO NOTHING`);

  await q(`INSERT INTO crafts (code, name_i18n, rank_titles_i18n, is_open) VALUES
    ('writer', '{"tr":"Yazar"}', '{"tr":{"candidate":"Yazar Adayı","producer":"Yazar","master":"Usta Yazar"}}', true),
    ('poet', '{"tr":"Şair"}', '{"tr":{"candidate":"Şair Adayı","producer":"Şair","master":"Usta Şair"}}', true)
    ON CONFLICT (code) DO NOTHING`);
  // Türler ve uzunluk sınırları (B3). Pilot yalnızca metin; görsel ve video türleri Faz 3'te panelden eklenir.
  await q(`INSERT INTO genres (code, name_i18n, craft_code, publish_mode, editor_mode, min_part_words, min_words, max_words, max_lines, max_pieces) VALUES
    ('story', '{"tr":"Hikâye"}', 'writer', 'serial', 'prose', 300, NULL, NULL, NULL, NULL),
    ('essay', '{"tr":"Deneme"}', 'writer', 'single', 'prose', NULL, 500, 4000, NULL, NULL),
    ('poem', '{"tr":"Şiir"}', 'poet', 'single', 'poetry', NULL, NULL, NULL, 100, 3),
    ('letter', '{"tr":"Mektup"}', 'writer', 'single', 'prose', NULL, 300, 1000, NULL, NULL),
    ('question', '{"tr":"Soru yazısı"}', 'writer', 'single', 'prose', NULL, 150, 500, NULL, NULL)
    ON CONFLICT (code) DO NOTHING`);
  await q(`INSERT INTO levels (code, name_i18n, reader_min_age, reader_max_age, sort_order) VALUES
    ('primary', '{"tr":"İlkokul düzeyi"}', 6, 10, 1), ('middle', '{"tr":"Ortaokul düzeyi"}', 10, 14, 2),
    ('high', '{"tr":"Lise düzeyi"}', 14, 18, 3), ('adult', '{"tr":"Yetişkin düzeyi"}', 18, NULL, 4)
    ON CONFLICT (code) DO NOTHING`);
  log('dallar, türler, düzeyler, rumuz yasak listesi');

  let program = await one(`SELECT id FROM programs WHERE slug = 'tefrika'`);
  if (!program) {
    program = await one(
      `INSERT INTO programs (slug, name_i18n, organizer, region_code, default_language, timezone)
       VALUES ('tefrika', '{"tr":"Tefrika"}', $1, 'TR', 'tr', 'Europe/Istanbul') RETURNING id`,
      [organizer],
    );
    log(`program: Tefrika (düzenleyen: ${organizer}); sezonu koordinatör panelden açar`);
  } else log('program: Tefrika zaten var');

  // İlk Üstad
  console.log('İlk Üstad hesabı');
  let acc = await one('SELECT id, status FROM accounts WHERE email = $1', [email]);
  if (!acc) {
    const taken = await one('SELECT 1 AS x FROM profiles WHERE pen_name = $1', [penName]);
    if (taken)
      throw new Error(
        `"${penName}" rumuzu kullanılıyor. FIRST_USTAD_PEN_NAME için başka bir rumuz seçin.`,
      );
    const blocked = await one(
      `SELECT word FROM pen_name_blocklist WHERE position(lower(word) IN lower($1)) > 0 LIMIT 1`,
      [penName],
    );
    if (blocked)
      throw new Error(
        `Rumuz yasak listedeki "${blocked.word}" sözcüğünü içeriyor. Başka bir rumuz seçin.`,
      );
    acc = await one(
      `INSERT INTO accounts (email, status, birth_date, region_code, ui_language, timezone, password_hash,
         is_noncompeting, noncompeting_reason, two_factor_enabled)
       VALUES ($1, 'active', $2, 'TR', 'tr', 'Europe/Istanbul', NULL, true, 'Üstad ve koordinatör', true) RETURNING id, status`,
      [email, birth],
    );
    await q(
      `INSERT INTO profiles (account_id, pen_name, content_languages) VALUES ($1, $2, '{tr}')`,
      [acc.id, penName],
    );
    log(`hesap açıldı (rumuz: ${penName}); şifre yok`);
  } else log('bu e-postayla hesap zaten var; şifresine ve profiline dokunulmadı');

  for (const role of ['ustad', 'coordinator', ...extraRoles]) {
    const has = await one(
      `SELECT id FROM staff_roles WHERE account_id = $1 AND role = $2 AND revoked_at IS NULL`,
      [acc.id, role],
    );
    if (has) continue;
    const r = await one(
      `INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, $2, $3) RETURNING id`,
      [acc.id, role, program.id],
    );
    // Kural 8: geniş yetki denetim kaydına yazılır. Kurulum betiği bir kişi değildir: actor boş, rol "system".
    await q(
      `INSERT INTO audit_log (actor_account_id, actor_role, action, subject_type, subject_id, new_data, reason)
       VALUES (NULL, 'system', 'role.grant', 'staff_role', $1, $2, 'İlk kurulum (db:bootstrap)')`,
      [r.id, JSON.stringify({ accountId: acc.id, role })],
    );
    log(`rol: ${role}`);
  }

  console.log('Taslak yasal metinler (hukuk onayı gerekir)');
  for (const d of drafts) {
    const exists = await one(
      `SELECT 1 AS x FROM legal_documents WHERE kind = $1 AND language_code = 'tr'
       UNION ALL SELECT 1 FROM legal_drafts WHERE kind = $1 AND language_code = 'tr' LIMIT 1`,
      [d.kind],
    );
    if (exists) {
      log(`${d.kind}: yayımlanmış metin ya da taslak var, atlandı`);
      continue;
    }
    await q(
      `INSERT INTO legal_drafts (kind, version, language_code, region_code, title, body, effective_from, change_summary, created_by)
       VALUES ($1, $2, 'tr', NULL, $3, $4, now(), $5, $6)`,
      [
        d.kind,
        d.version,
        d.title,
        d.body,
        'İlk taslak (kurulum betiği). Hukuk incelemesi ve onayı gerekir; [[...]] yer tutucuları doldurulmalı, başlıktaki [TASLAK] kaldırılmalı.',
        acc.id,
      ],
    );
    log(`${d.kind}: taslak yazıldı`);
  }

  await db.query('COMMIT');
} catch (err) {
  await db.query('ROLLBACK');
  await db.end();
  fail(err.message);
}
await db.end();

console.log(`
Bitti. Sıradaki adımlar (docs/canliya-cikis.md "Yayınlama adımları"):
  1. E-posta sağlayıcısı bağlanınca ${email.replace(/^(.).*(@.*)$/, '$1…$2')} adresiyle /sifre sayfasından şifre belirleyin.
     Görevli girişinde ikinci adım kodu da e-postayla gelir; sağlayıcı olmadan giriş yapılamaz.
  2. Hukuk sorumlusunu atayın, taslak metinleri K-17 ekranında hukuk onayıyla yayımlatın.
  3. Bölgeler ekranında hukuk incelemesi tarihini girip TR bölgesini açın; sezonu oluşturun.`);
