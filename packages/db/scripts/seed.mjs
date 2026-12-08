// Geliştirme verisi: tasarım tuvalindeki ana sayfa örneği (12 Mart 2027, tema "Emanet").
// Yalnızca boş bir geliştirme veritabanında çalıştırın. Canlı ortamda kullanılmaz.
import { randomBytes, scryptSync } from 'node:crypto';
import pg from 'pg';

const url = process.env.DATABASE_URL ?? 'postgres://qlm:qlm@localhost:5432/qlm';
const db = new pg.Client({ connectionString: url });
await db.connect();
const q = async (sql, params = []) => (await db.query(sql, params)).rows;
const one = async (sql, params = []) => (await q(sql, params))[0];

// Geliştirme parolası (yalnızca tohum verisi): bütün örnek hesaplar bununla girer.
const DEV_PASSWORD = 'qlm-deneme-2027';
const DAY = '2027-03-12';
const doc = (...paras) => ({
  type: 'doc',
  content: paras.map((t) => ({ type: 'paragraph', content: [{ type: 'text', text: t }] })),
});
const words = (paras) => paras.join(' ').split(/\s+/).filter(Boolean).length;

await db.query('BEGIN');
try {
  if ((await q('SELECT 1 FROM programs LIMIT 1')).length) {
    console.log('Veritabanında zaten veri var; tohumlama atlandı.');
    await db.query('ROLLBACK');
    process.exit(0);
  }

  await q(`INSERT INTO languages (code, name_native, direction, ui_enabled, content_enabled, search_config)
           VALUES ('tr', 'Türkçe', 'ltr', true, true, 'turkish'), ('ar', 'العربية', 'rtl', false, false, 'arabic')`);
  await q(`INSERT INTO regions (code, name_i18n, default_timezone, default_language, min_account_age, guardian_until_age,
             pen_name_required_until_age, full_vote_min_age, verification_channels, legal_reviewed_at, is_open, open_min_age,
             child_daily_read_minutes)
           VALUES ('TR', '{"tr":"Türkiye"}', 'Europe/Istanbul', 'tr', 10, 18, 14, 14, '{email,phone}', now(), true, 14, 90)`);
  const salt = randomBytes(16);
  const devHash = `scrypt$${salt.toString('base64')}$${scryptSync(DEV_PASSWORD.normalize('NFKC'), salt, 64).toString('base64')}`;
  await q(
    `INSERT INTO pen_name_blocklist (word) VALUES ('admin'), ('qlm'), ('moderator'), ('destek')`,
  );
  await q(`INSERT INTO legal_documents (kind, version, language_code, region_code, title, body, effective_from) VALUES
    ('terms', '1', 'tr', NULL, 'Kullanım şartları', 'Eserleriniz size aittir; qLm onları yalnızca platformda yayımlar. Başkasının metnini kendi eseriniz gibi gönderemezsiniz. Metin üreten yapay zekâ ile yazılmış eserler yarışmaya katılamaz.', '2026-01-01T00:00:00+03'),
    ('content_license', '1', 'tr', NULL, 'Platformda yayın izni', 'Eserinizi yalnızca qLm platformunda okurlara göstermemiz için bize verdiğiniz izindir. Telif hakkı size aittir; izni istediğiniz zaman geri alabilirsiniz, geri alınca eser yayından kalkar.', '2026-01-01T00:00:00+03'),
    ('contest_rules', '1', 'tr', NULL, 'Yarışma şartnamesi', 'Eser özgün olmalı, başka bir yarışmada ödül almamış olmalı ve metin yapay zekâyla üretilmemelidir. Her sezon bir bölümlü ve bir tek parça eserle katılabilirsiniz. Bölümler gönderim sırasına göre denetlenir; hiçbir içerik denetimsiz yayımlanmaz.', '2026-01-01T00:00:00+03'),
    ('guardian_consent', '1', 'tr', NULL, 'Veli onay metni', 'Çocuğumun qLm''de okuma, yazma, oy verme ve denetimli yorum yapma haklarını kullanmasına izin veriyorum. Çocuğumun yalnızca rumuzla göründüğünü, gerçek adının, okulunun ve şehrinin hiçbir yerde gösterilmediğini, kullanıcılar arasında özel mesaj bulunmadığını biliyorum. Onayımı istediğim zaman geri alabilirim.', '2026-01-01T00:00:00+03'),
    ('privacy_notice', '1', 'tr', NULL, 'Aydınlatma metni', 'Doğum tarihi, e-posta ya da telefon, rumuz ve eserleriniz gibi verileri hesabınızı yürütmek, yaşa uygun kuralları uygulamak ve yarışmayı yönetmek için işleriz. 18 yaş altında gerçek ad hiçbir ekranda gösterilmez.', '2026-01-01T00:00:00+03')`);

  await q(`INSERT INTO crafts (code, name_i18n, rank_titles_i18n, is_open) VALUES
    ('writer', '{"tr":"Yazar"}', '{"tr":{"candidate":"Yazar Adayı","producer":"Yazar","master":"Usta Yazar"}}', true),
    ('poet', '{"tr":"Şair"}', '{"tr":{"candidate":"Şair Adayı","producer":"Şair","master":"Usta Şair"}}', true)`);
  await q(`INSERT INTO genres (code, name_i18n, craft_code, publish_mode, editor_mode, min_part_words) VALUES
    ('story', '{"tr":"Hikâye"}', 'writer', 'serial', 'prose', 300),
    ('essay', '{"tr":"Deneme"}', 'writer', 'single', 'prose', NULL),
    ('poem', '{"tr":"Şiir"}', 'poet', 'single', 'poetry', NULL),
    ('letter', '{"tr":"Mektup"}', 'writer', 'single', 'prose', NULL),
    ('question', '{"tr":"Soru yazısı"}', 'writer', 'single', 'prose', NULL)`);
  // Türlerin uzunluk sınırları (B3): deneme 500-4.000, mektup 300-1.000, soru yazısı 150-500 kelime; şiir en fazla 100 dize, 3 şiir
  await q(`UPDATE genres SET min_words = 500, max_words = 4000 WHERE code = 'essay'`);
  await q(`UPDATE genres SET min_words = 300, max_words = 1000 WHERE code = 'letter'`);
  await q(`UPDATE genres SET min_words = 150, max_words = 500 WHERE code = 'question'`);
  await q(`UPDATE genres SET max_lines = 100, max_pieces = 3 WHERE code = 'poem'`);
  await q(`INSERT INTO levels (code, name_i18n, reader_min_age, reader_max_age, sort_order) VALUES
    ('primary', '{"tr":"İlkokul düzeyi"}', 6, 10, 1), ('middle', '{"tr":"Ortaokul düzeyi"}', 10, 14, 2),
    ('high', '{"tr":"Lise düzeyi"}', 14, 18, 3), ('adult', '{"tr":"Yetişkin düzeyi"}', 18, NULL, 4)`);

  const program =
    await one(`INSERT INTO programs (slug, name_i18n, organizer, region_code, default_language, timezone)
    VALUES ('tefrika', '{"tr":"Tefrika"}', 'Ufka Yolculuk', 'TR', 'tr', 'Europe/Istanbul') RETURNING id`);
  const season = await one(
    `INSERT INTO seasons (program_id, season_year, name_i18n, status, writing_starts_at, writing_ends_at, rules, rules_locked_at)
    VALUES ($1, 2027, '{"tr":"Tefrika 2027"}', 'writing', '2027-02-01T00:00:00+03', '2027-04-30T23:59:59+03',
            '{"typo_fix_hours":24,"review_target_hours":6,"review_due_hours":24,"read_min_scroll_pct":90,"read_min_time_ratio":0.35,"read_min_seconds":10,"vote_change_hours":24,"vote_child_weight":0.5,"vote_burst_count":8,"vote_burst_minutes":10,"weekly_break":1,"max_missed_days":3,"child_weekly_parts":2,"child_until_age":14,"participation_serial":1,"participation_single":1}', '2027-02-01T00:00:00+03') RETURNING id`,
    [program.id],
  );
  await q(
    `INSERT INTO ranking_formulas (season_id, version, w_verified_reads, w_votes, w_continuation, w_consistency, locked_at)
           VALUES ($1, 1, 0.35, 0.35, 0.20, 0.10, now())`,
    [season.id],
  );

  // Hesaplar
  const acct = async (pen, real, birth, email) => {
    const a = await one(
      `INSERT INTO accounts (email, status, birth_date, region_code, ui_language, timezone, password_hash)
      VALUES ($1, 'active', $2, 'TR', 'tr', 'Europe/Istanbul', $3) RETURNING id`,
      [email, birth, devHash],
    );
    await q(
      'INSERT INTO profiles (account_id, pen_name, real_name, show_real_name, content_languages) VALUES ($1, $2, $3, $4, $5)',
      [a.id, pen, real, !!real, '{tr}'],
    );
    await q('INSERT INTO consents (account_id, document_id) SELECT $1, id FROM legal_documents', [
      a.id,
    ]);
    return a.id;
  };
  const serpil = await acct('serpil', 'Serpil Özcan', '1968-05-02', 'serpil@ornek.qlm');
  const ahmet = await acct('ahmet', 'Ahmet Yıldız', '1980-09-11', 'ahmet@ornek.qlm');
  await q(
    `INSERT INTO staff_roles (account_id, role, program_id, craft_code) VALUES ($1, 'ustad', $2, 'writer')`,
    [serpil, program.id],
  );
  await q(
    `INSERT INTO staff_roles (account_id, role, program_id, season_id, language_code) VALUES ($1, 'editor', $2, $3, 'tr')`,
    [ahmet, program.id, season.id],
  );
  await q(
    `INSERT INTO themes (season_id, language_code, title, body, approved_by, approved_at)
    VALUES ($1, 'tr', 'Emanet', 'Bu yılın teması emanettir: bize bırakılan her şeyi, bir gün sahibine geri vereceğimizi bilerek taşımak.', $2, now())`,
    [season.id, serpil],
  );

  const cats = {};
  for (const g of ['story', 'essay', 'poem', 'letter', 'question']) {
    const c = await one(
      `INSERT INTO categories (season_id, genre_code, level_code, section, language_code, is_open, judge_weight, reader_weight)
      VALUES ($1, $2, 'high', 'everyone', 'tr', true, $3, $4) RETURNING id`,
      [season.id, g, g === 'story' ? 0.5 : 0.6, g === 'story' ? 0.5 : 0.4],
    );
    cats[g] = c.id;
  }

  // Eserler: [başlık, rumuz, yayımlanan bölüm sayısı, tanıtım]
  const works = [
    [
      'Saatçinin Çırağı',
      'kırlangıç',
      7,
      'Ustası üç gündür dükkâna gelmeyen bir çırak, otuz yıldır kurulmamış bir cep saati ve açılması yasak bir çekmece.',
    ],
    [
      'Tuz Kokusu',
      'poyraz',
      12,
      'Balıkçı kasabasında büyüyen bir kız, babasının denizde bıraktığı sözü tutmaya çalışıyor.',
    ],
    [
      'Kapıdaki Ayakkabılar',
      'mürekkep',
      9,
      'Bir apartmanın kapı önlerindeki ayakkabılardan, içeride yaşayanların hikâyesini okuyan bir kapıcı.',
    ],
    [
      'Dedemin Terazisi',
      'ardıç',
      15,
      'Bakkal dedesinden kalan terazinin tarttığı tek şey artık ağırlık değil.',
    ],
    [
      'Üç Anahtar',
      'sessizharf',
      6,
      'Üç kardeşe bırakılan üç anahtar ve hiçbirinin açmadığı bir kapı.',
    ],
    [
      'Köprünün Öbür Yakası',
      'tebeşir',
      20,
      'Her sabah aynı köprüden geçen iki yabancının yirmi yıl süren selamı.',
    ],
    [
      'Annemin Defteri',
      'nisan',
      8,
      'Annesinin tarif defterinin kenarlarına yazdığı notları ilk kez okuyan bir genç.',
    ],
    [
      'Borçlu',
      'karatahta',
      14,
      'Mahallenin herkese borçlu sanılan adamının aslında kimseye borcu yoktur.',
    ],
    [
      'Son Otobüs',
      'ıhlamur',
      10,
      'Gece yarısı kalkan son otobüsün şoförü, her yolcunun nereye gittiğini bilir.',
    ],
    [
      'Yarım Kalan Mektup',
      'serçe',
      4,
      'Dedesinin hiç göndermediği bir mektubu tamamlamaya karar veren bir torun.',
    ],
    [
      'Fenerci',
      'çınar',
      2,
      'Adadaki son fenerin bekçisi, kendisine bırakılan ışığı kime devredeceğini bilmiyor.',
    ],
    [
      'Bakkal Defteri',
      'pusula',
      11,
      'Babasından kalan veresiye defterinde, borcunu hiç ödememiş tek bir isim var.',
    ],
    [
      'Ödünç Şemsiye',
      'kuzeyrüzgârı',
      5,
      'Yağmurlu bir günde tanımadığı birinden aldığı şemsiyeyi geri vermek için şehri dolaşan bir öğrenci.',
    ],
  ];
  const opening = [
    'Dükkânın kepengini o sabah Yusuf açtı. Ustası üç gündür gelmiyordu; anahtarı bırakırken tek bir şey söylemişti: “Tezgâhın altındaki çekmeceye dokunma.” İnsan, dokunmaması söylenen şeyi düşünmeden edemiyor. Yusuf camları sildi, saatleri kurdu, kapının önünü süpürdü; aklı hep o çekmecedeydi.',
    'Öğleye doğru kapı çaldı. Gelen, yaşlı bir kadındı; elinde mendile sarılı bir şey tutuyordu. “Ustan burada mı?” diye sordu. Yusuf başını salladı. Kadın mendili tezgâha bıraktı ve açmadan, sanki içindekini bir daha görmeye dayanamayacakmış gibi, geri çekildi.',
    '“Bunu otuz yıl önce bana emanet etmişti,” dedi. “Şimdi sıra sende.”',
  ];
  const ids = {};
  for (const [title, pen, parts, synopsis] of works) {
    const author = await acct(
      pen,
      null,
      '2009-01-15',
      `${pen.normalize('NFD').replace(/[^a-z]/gi, '')}@ornek.qlm`,
    );
    const w = await one(
      `INSERT INTO works (author_account_id, season_id, category_id, genre_code, level_code, section, language_code,
        is_serial, title, synopsis, estimated_parts, status, first_published_at)
      VALUES ($1, $2, $3, 'story', 'high', 'everyone', 'tr', true, $4, $5, $6, 'active', '2027-02-05T09:00:00+03') RETURNING id`,
      [author, season.id, cats.story, title, synopsis, parts + 5],
    );
    ids[title] = w.id;
    for (let n = 1; n <= parts; n++) {
      const paras =
        title === 'Saatçinin Çırağı' && n === parts
          ? opening
          : [`${title}, ${n}. bölüm. ${synopsis}`];
      const part = await one(
        `INSERT INTO work_parts (work_id, part_no, title, status) VALUES ($1, $2, $3, 'draft') RETURNING id`,
        [w.id, n, title === 'Saatçinin Çırağı' && n === parts ? 'Emanet Saat' : null],
      );
      const body = doc(...paras);
      if (title === 'Tuz Kokusu' && n === 1) {
        // Ayet bloğu ve şiir kıtası: bölüm okumada ayrı biçimde dizilir (O-06).
        body.content.push(
          {
            type: 'scripture',
            sourceId: null,
            meaning: 'Allah size, emanetleri ehline vermenizi emreder.',
            ref: 'Nisâ sûresi, 58. âyet · meâlen',
          },
          { type: 'verse', lines: ['Deniz bir söz verdi kıyıya,', 'kıyı unutmadı.'] },
        );
      }
      const rev = await one(
        `INSERT INTO part_revisions (part_id, revision_no, kind, body, body_text, word_count, content_hash, created_by)
        VALUES ($1, 1, 'original', $2, $3, $4, md5($3), $5) RETURNING id`,
        [part.id, body, paras.join('\n\n'), Math.max(words(paras), 320), author],
      );
      const sub = await one(
        `INSERT INTO submissions (part_id, revision_id, kind, status, language_code, submitted_at, target_at, due_at, assigned_editor_id, decided_at)
        VALUES ($1, $2, 'new', 'decided', 'tr', now(), now() + interval '6 hours', now() + interval '24 hours', $3, now()) RETURNING id`,
        [part.id, rev.id, ahmet],
      );
      await q(
        `INSERT INTO review_decisions (submission_id, decided_by, decider_kind, outcome, read_seconds) VALUES ($1, $2, 'editor', 'publish', 240)`,
        [sub.id, ahmet],
      );
      const at = `2027-03-12T08:00:00+03`;
      await q(
        `UPDATE work_parts SET status = 'published', published_revision_id = $2, published_at = ($3::timestamptz - make_interval(days => $4)) WHERE id = $1`,
        [part.id, rev.id, at, parts - n],
      );
    }
  }

  // Günün listeleri (hikâye, lise, Herkesin Kalemi)
  const list = async (kind, titles) => {
    const l = await one(
      `INSERT INTO daily_lists (category_id, list_date, kind, published_at) VALUES ($1, $2, $3, '2027-03-12T07:00:00+03') RETURNING id`,
      [cats.story, DAY, kind],
    );
    let r = 1;
    for (const t of titles)
      await q('INSERT INTO daily_list_entries (list_id, rank, work_id) VALUES ($1, $2, $3)', [
        l.id,
        r++,
        ids[t],
      ]);
  };
  await list(
    'top10',
    works.slice(0, 10).map((w) => w[0]),
  );
  await list('new_works', ['Fenerci']);
  await list('readers_discovery', ['Bakkal Defteri']);

  // Dilim 1 (Okuma) örnek verisi: tema kaynakları, tamamlanmış eser, okur kayıtları, beyan, liste geçmişi
  const themeId = (await one('SELECT id FROM themes WHERE season_id = $1', [season.id])).id;
  const res = (kind, genre, title, body, order) =>
    q(
      `INSERT INTO theme_resources (theme_id, kind, genre_code, title, body, sort_order) VALUES ($1, $2, $3, $4, $5, $6)`,
      [themeId, kind, genre, title, body, order],
    );
  await res(
    'verse',
    null,
    'Nisâ sûresi, 58. âyet · meâlen',
    'Allah size, emanetleri ehline vermenizi emreder.',
    1,
  );
  await res('sample_question', null, 'Örnek soru', 'Bir emaneti ne zaman geri vermek gerekir?', 2);
  await res(
    'sample_question',
    null,
    'Örnek soru',
    'Emanet edilen bir sırrı taşımak insanı nasıl değiştirir?',
    3,
  );
  await res('sample_question', null, 'Örnek soru', 'Bir dil, bir gelenek emanet olabilir mi?', 4);
  await res(
    'writing_guide',
    'story',
    'Tefrika için yazım rehberi',
    'Her bölüm kendi içinde bir soru açmalı ve bir sonrakine bir kapı bırakmalıdır.',
    5,
  );
  await res(
    'writing_guide',
    'essay',
    'Deneme için yazım rehberi',
    'Deneme bir hüküm bildirmez; düşünceyi okurun yanında yürütür. 500-4.000 kelime.',
    6,
  );
  await res(
    'common_mistakes',
    'story',
    'Sık yapılan hata',
    'Temayı açıkça söylemek yerine olayın içinde hissettirin.',
    7,
  );

  // "Dedemin Terazisi" tamamlandı; son bölümü işaretli
  await q(`UPDATE work_parts SET is_final = true WHERE work_id = $1 AND part_no = 15`, [
    ids['Dedemin Terazisi'],
  ]);
  await q(
    `UPDATE works SET status = 'completed', completed_at = '2027-03-02T12:00:00+03' WHERE id = $1`,
    [ids['Dedemin Terazisi']],
  );
  await q(
    `INSERT INTO ai_declarations (work_id, used_none, used_spellcheck, detail) VALUES ($1, false, true, 'Yalnızca yazım denetiminde kullandım.')`,
    [ids['Saatçinin Çırağı']],
  );
  // Üç okur: ilk üç bölümü sonuna kadar okumuş, oy vermiş
  for (const pen of ['okur1', 'okur2', 'okur3']) {
    const a = await acct(pen, null, '2008-06-01', `${pen}@ornek.qlm`);
    const ps = await db.query(
      'SELECT id FROM work_parts WHERE work_id = $1 AND part_no <= 3 ORDER BY part_no',
      [ids['Saatçinin Çırağı']],
    );
    for (const [i, p] of ps.rows.entries()) {
      await q(
        `INSERT INTO reading_progress (account_id, part_id, max_scroll_pct, active_seconds, verified_read, verified_at)
        VALUES ($1, $2, 100, 180, true, now())`,
        [a, p.id],
      );
      if (i === 0)
        await q(
          `INSERT INTO votes (account_id, part_id, work_id, kind, q_theme, q_thought, q_recommend)
          VALUES ($1, $2, $3, 'three_question', 4, 4, $4)`,
          [a, p.id, ids['Saatçinin Çırağı'], pen === 'okur3' ? 3 : 5],
        );
    }
  }
  // Liste geçmişi: önceki iki gün de yayımlanmış (Saatçinin Çırağı üçünde de ilk sırada)
  for (const day of ['2027-03-10', '2027-03-11']) {
    const l = await one(
      `INSERT INTO daily_lists (category_id, list_date, kind, published_at) VALUES ($1, $2, 'top10', $3::timestamptz) RETURNING id`,
      [cats.story, day, `${day}T07:00:00+03`],
    );
    let r = 1;
    for (const t of works.slice(0, 10).map((w) => w[0]))
      await q('INSERT INTO daily_list_entries (list_id, rank, work_id) VALUES ($1, $2, $3)', [
        l.id,
        r++,
        ids[t],
      ]);
  }

  // Dilim 3 (Okur katılımı) örnek verisi: basamaklar, yorumlar, takip, okuma listesi, bildirimler
  const acctId = async (pen) =>
    (await one('SELECT account_id AS id FROM profiles WHERE pen_name = $1', [pen])).id;
  const partOf = async (title, no) =>
    (await one('SELECT id FROM work_parts WHERE work_id = $1 AND part_no = $2', [ids[title], no]))
      .id;
  await q(
    `INSERT INTO account_crafts (account_id, craft_code, rank) VALUES ($1, 'writer', 'candidate')`,
    [await acctId('kırlangıç')],
  );
  await q(
    `INSERT INTO account_crafts (account_id, craft_code, rank, valid_until) VALUES ($1, 'writer', 'producer', '2028-03-01')`,
    [await acctId('poyraz')],
  );
  const lastPart = await partOf('Saatçinin Çırağı', 7);
  const c1 = await one(
    `INSERT INTO comments (part_id, author_account_id, liked_aspect, improvable_aspect, status, premoderated, screening_flag, moderated_by, moderated_at, created_at)
    VALUES ($1, $2, 'Saatin dördü on bir geçeye yürüdüğü an çok güzeldi; otuz yılı bir dakikaya sığdırmışsın.', 'Kadının konuşmaları biraz uzun, bir iki cümle kısalabilir.', 'published', false, 'green', $3, now(), '2027-03-12T10:12:00+03') RETURNING id`,
    [lastPart, await acctId('okur1'), ahmet],
  );
  await q(
    `INSERT INTO comments (part_id, author_account_id, liked_aspect, status, premoderated, screening_flag, moderated_by, moderated_at, created_at)
    VALUES ($1, $2, 'Defterdeki son satır beni şaşırttı.', 'published', false, 'green', $3, now(), '2027-03-12T09:40:00+03')`,
    [lastPart, await acctId('okur2'), ahmet],
  );
  await q(
    `INSERT INTO comments (part_id, author_account_id, parent_comment_id, reply_body, status, premoderated, moderated_by, moderated_at, created_at)
    VALUES ($1, $2, $3, 'Teşekkür ederim, bir sonraki bölümde daha kısa tutmaya çalışacağım.', 'published', true, $4, now(), '2027-03-12T11:00:00+03')`,
    [lastPart, await acctId('kırlangıç'), c1.id, ahmet],
  );
  await q(
    `INSERT INTO comments (part_id, author_account_id, liked_aspect, status, premoderated, screening_flag)
    VALUES ($1, $2, 'Ayet bölümü biraz ani geldi ama etkileyiciydi.', 'pending', false, 'unscanned')`,
    [lastPart, await acctId('okur3')],
  );
  await q(`INSERT INTO follows (account_id, work_id) VALUES ($1, $2), ($1, $3)`, [
    serpil,
    ids['Saatçinin Çırağı'],
    ids['Tuz Kokusu'],
  ]);
  await q(`INSERT INTO reading_list_items (account_id, work_id) VALUES ($1, $2)`, [
    serpil,
    ids['Üç Anahtar'],
  ]);
  for (const no of [1, 2])
    await q(
      `INSERT INTO reading_progress (account_id, part_id, max_scroll_pct, active_seconds, verified_read, verified_at)
      VALUES ($1, $2, 100, 200, true, now())`,
      [serpil, await partOf('Tuz Kokusu', no)],
    );
  await q(
    `INSERT INTO notifications (account_id, kind, channel, payload, sent_at, scheduled_for) VALUES
    ($1, 'new_part', 'in_app', $2, now(), now() - interval '2 hours'),
    ($1, 'list_entry', 'in_app', $3, now(), now() - interval '1 day')`,
    [
      serpil,
      JSON.stringify({
        workId: ids['Saatçinin Çırağı'],
        partNo: 7,
        workTitle: 'Saatçinin Çırağı',
        penName: 'kırlangıç',
      }),
      JSON.stringify({ workId: ids['Saatçinin Çırağı'], workTitle: 'Saatçinin Çırağı', date: DAY }),
    ],
  );

  // Dilim 4 (Stüdyo: yazım) örnek verisi: ayet ve hadis kaynakları, kırlangıç'ın 8. bölüm taslağı
  await q(
    `INSERT INTO scripture_sources (kind, ref_label, language_code, content_text, translation_source, verified_at) VALUES
    ('quran', 'Nisâ sûresi, 58. âyet', 'tr', 'Allah size, emanetleri ehline vermenizi emreder.', 'meâlen', now()),
    ('quran', 'Bakara sûresi, 283. âyet', 'tr', 'Biriniz diğerine emanet bırakırsa, emanet bırakılan kişi emaneti geri versin.', 'meâlen', now()),
    ('hadith', 'Buhârî, Îmân 24', 'tr', 'Emanete riayet etmeyenin imanı yoktur.', 'meâlen', now())`,
  );
  const draft8 = doc(
    'Yusuf çekmeceyi o akşam açmadı. Ama kapıyı kilitlerken saatlerin sesini ilk kez duydu: otuz yıl boyunca birbirine karışmadan, her biri kendi hızında.',
    'Ertesi sabah kadın yeniden geldi.',
  );
  await q(
    `INSERT INTO work_parts (work_id, part_no, title, status, draft_body, draft_saved_at, draft_version)
    VALUES ($1, 8, 'Çekmece', 'draft', $2, now(), 1)`,
    [ids['Saatçinin Çırağı'], draft8],
  );

  // Dilim 5 (Yayın denetimi) örnek verisi: Yayın Rehberi maddeleri, editörün onayı, kuyrukta iki gönderim
  const guide = [
    [
      'YR-1.1',
      'general',
      'Eser özgün olmalı',
      'Gönderilen metin yazarın kendi emeğidir. Başka eserden alınan pasaj kaynak gösterilmeden yayımlanmaz.',
    ],
    [
      'YR-1.2',
      'general',
      'Yapay zekâ beyanı',
      'Metnin büyük ölçüde yapay zekâyla üretildiği beyan edilen eser yayımlanmaz. Yazım denetimi ve fikir desteği beyan edilir.',
    ],
    [
      'YR-2.1',
      'level',
      'Düzey ölçüsü: lise',
      'Lise düzeyi 14 yaş ve üstü okur içindir. Ağır şiddet ve müstehcenlik ayrıntısı bu düzeyde yer almaz.',
    ],
    [
      'YR-3.1',
      'scripture',
      'Ayet ve hadis alıntısı',
      'Alıntı kaynak veritabanındaki metinle aynı olmalı ve künyesi yazılmalıdır. Doğrulanamayan alıntı ilahiyat editörüne yönlenir.',
    ],
    [
      'YR-3.2',
      'sacred_figures',
      'Kutsal şahsiyetlerin anlatımı',
      'Peygamberler ve kutsal kabul edilen şahsiyetler kurgu karakter olarak canlandırılmaz; saygısız anlatım yayımlanmaz.',
    ],
    [
      'YR-4.1',
      'decision',
      'Düzeltme isteğinde gerekçe',
      'Düzeltme ve ret kararında ilgili madde ve yazara açık bir not yazılır.',
    ],
  ];
  for (const [code, section, title, body] of guide)
    await q(
      `INSERT INTO publishing_guide_entries (code, language_code, version, section, title, body, example_decisions, effective_from)
       VALUES ($1, 'tr', 1, $2, $3, $4, '[]', '2026-01-01T00:00:00+03')`,
      [code, section, title, body],
    );
  await q(
    `INSERT INTO guide_acknowledgements (account_id, language_code, version) VALUES ($1, 'tr', 1)`,
    [ahmet],
  );

  const zeynep = await acct('zeynep', null, '1995-04-03', 'zeynep@ornek.qlm');
  const queued = [
    [
      'Gece Postası',
      'Posta kutusuna her gece bir mektup bırakılıyordu. Kimse göndereni görmemişti; yalnızca kâğıdın kokusu aynıydı.',
      'green',
      'Metin düzeye uygun; belirgin bir sorun görünmüyor.',
    ],
    [
      'Sınır Taşı',
      'Komşular sınır taşını her bahar bir karış kendi tarafına çekiyordu. O yıl taşı gece yarısı kimin çektiğini görmek için Hasan nöbet tuttu.',
      'unscanned',
      'Taranmadı: yapay zekâ ön taraması kapalı.',
    ],
  ];
  for (const [title, first, flag, note] of queued) {
    const w = await one(
      `INSERT INTO works (author_account_id, season_id, category_id, genre_code, level_code, section, language_code,
        is_serial, title, synopsis, estimated_parts, status)
      VALUES ($1, $2, $3, 'story', 'high', 'everyone', 'tr', false, $4, $5, 1, 'draft') RETURNING id`,
      [zeynep, season.id, cats.story, title, `${title}: kısa bir hikâye.`],
    );
    const paras = [
      first,
      `${first} Sabaha doğru her şey yerli yerine oturdu ve kimse bir şey söylemedi.`,
    ];
    const part = await one(
      `INSERT INTO work_parts (work_id, part_no, status, is_final, first_submitted_at) VALUES ($1, 1, 'in_review', true, now()) RETURNING id`,
      [w.id],
    );
    const rev = await one(
      `INSERT INTO part_revisions (part_id, revision_no, kind, body, body_text, word_count, content_hash, created_by)
       VALUES ($1, 1, 'original', $2, $3, $4, md5($3), $5) RETURNING id`,
      [part.id, doc(...paras), paras.join('\n\n'), Math.max(words(paras), 320), zeynep],
    );
    const sub = await one(
      `INSERT INTO submissions (part_id, revision_id, kind, status, language_code, submitted_at, target_at, due_at)
       VALUES ($1, $2, 'new', 'queued_review', 'tr', now(), now() + interval '6 hours', now() + interval '24 hours') RETURNING id`,
      [part.id, rev.id],
    );
    await q(`INSERT INTO ai_declarations (work_id) VALUES ($1)`, [w.id]);
    await q(
      `INSERT INTO screening_reports (submission_id, flag, editor_note, findings) VALUES ($1, $2, $3, '[]')`,
      [sub.id, flag, note],
    );
  }

  // Dilim 6: veli ve çocuk örnekleri. Veli onay bağlantısı: /veli-onayi/dev-veli-onayi (yalnızca geliştirme;
  // onaylamak için önce "can" hesabıyla giriş yapın).
  const { createHash } = await import('node:crypto');
  const tokenHash = (t) => createHash('sha256').update(t).digest('hex');
  const ayse = await acct('ayse', 'Ayşe Demir', '1982-02-14', 'veli@ornek.qlm');
  const defne = await acct('defne', null, '2011-08-15', 'defne@ornek.qlm');
  const link = await one(
    `INSERT INTO guardian_links (child_account_id, guardian_account_id, guardian_contact, relationship, status,
       token_hash, requested_at, expires_at, decided_at, verification_method)
     VALUES ($1, $2, 'veli@ornek.qlm', 'mother', 'approved', $3, now() - interval '20 days', now() - interval '6 days',
       now() - interval '19 days', 'adult_account') RETURNING id`,
    [defne, ayse, tokenHash('dev-defne')],
  );
  await q(
    `INSERT INTO reader_daily_activity (account_id, activity_date, active_seconds, parts_read)
     SELECT $1, current_date - g, 1500 + g * 120, 1 FROM generate_series(0, 4) g`,
    [defne],
  );
  await q(
    `INSERT INTO guardian_requests (link_id, kind, detail, due_at) VALUES
     ($1, 'public_name', 'Ödül listesinde gerçek adın ilan edilmesi için izin isteniyor.', now() + interval '10 days')`,
    [link.id],
  );
  // kayra'nın velisi: onay için davet adresiyle açılmış yetişkin hesap gerekir (adult_account).
  await acct('can', 'Can Yıldız', '1979-06-01', 'veli2@ornek.qlm');
  const kayra = await one(
    `INSERT INTO accounts (email, status, birth_date, region_code, ui_language, timezone, password_hash)
     VALUES ('kayra@ornek.qlm', 'pending_guardian', '2011-03-20', 'TR', 'tr', 'Europe/Istanbul', $1) RETURNING id`,
    [devHash],
  );
  await q(
    `INSERT INTO profiles (account_id, pen_name, content_languages) VALUES ($1, 'kayra', '{tr}')`,
    [kayra.id],
  );
  await q(
    `INSERT INTO guardian_links (child_account_id, guardian_contact, relationship, token_hash, expires_at)
     VALUES ($1, 'veli2@ornek.qlm', 'father', $2, now() + interval '14 days')`,
    [kayra.id, tokenHash('dev-veli-onayi')],
  );
  const askida = await acct('askida', null, '1990-01-01', 'askida@ornek.qlm');
  await q(`UPDATE accounts SET status = 'suspended' WHERE id = $1`, [askida]);
  await q(
    `INSERT INTO sanctions (account_id, kind, reason_code, note_to_account, imposed_by, starts_at, ends_at)
     VALUES ($1, 'suspension', 'fraud', 'Oy kampanyasına katıldığınız belirlendi; hesabınız iki hafta askıya alındı.', $2,
       now() - interval '2 days', now() + interval '12 days')`,
    [askida, serpil],
  );

  // Dilim 7: kurul üyeleri, açık bir kurul dosyası ve bir şikâyet
  const kurulUyeleri = [
    ['kurul1', 'Nihal Kaya', '{theology}'],
    ['kurul2', 'Mert Arslan', '{pedagogy}'],
    ['kurul3', 'Elif Demirci', '{literature}'],
  ];
  for (const [pen, real, specs] of kurulUyeleri) {
    const id = await acct(pen, real, '1975-01-01', `${pen}@ornek.qlm`);
    await q(
      `INSERT INTO staff_roles (account_id, role, program_id, specialties) VALUES ($1, 'board_member', $2, $3)`,
      [id, program.id, specs],
    );
  }
  // Zeynep'in "Sınır Taşı" eseri editörce reddedilmiş: yazarın itiraz örneği (S-11)
  const reddedilen = await one(
    `SELECT s.id, s.part_id FROM submissions s JOIN work_parts wp ON wp.id = s.part_id JOIN works w ON w.id = wp.work_id
     WHERE w.title = 'Sınır Taşı' LIMIT 1`,
  );
  if (reddedilen) {
    await q(
      `INSERT INTO review_decisions (submission_id, decided_by, decider_kind, outcome, reason_code, note_to_author, read_seconds)
       VALUES ($1, $2, 'editor', 'reject', 'wrong_level', 'Metin bu düzeyin ölçütlerine uymuyor; daha genç okurlar için yazılmış görünüyor.', 300)`,
      [reddedilen.id, ahmet],
    );
    await q(`UPDATE submissions SET status = 'decided', decided_at = now() WHERE id = $1`, [
      reddedilen.id,
    ]);
    await q(`UPDATE work_parts SET status = 'rejected' WHERE id = $1`, [reddedilen.part_id]);
  }
  const kuyruktaki = await one(
    `SELECT id FROM submissions WHERE status = 'queued_review' ORDER BY submitted_at LIMIT 1`,
  );
  if (kuyruktaki) {
    await q(
      `INSERT INTO board_cases (submission_id, subject_type, subject_id, reason, is_urgent, opened_by)
       VALUES ($1, 'submission', $1, 'borderline', false, $2)`,
      [kuyruktaki.id, ahmet],
    );
  }
  const sikayetli = await one(
    `SELECT id FROM comments WHERE status = 'published' ORDER BY created_at LIMIT 1`,
  );
  if (sikayetli) {
    await q(
      `INSERT INTO reports (reporter_account_id, subject_type, subject_id, reason, detail)
       VALUES ($1, 'comment', $2, 'harassment', 'Yorumun tonu yazara karşı kırıcı geldi.')`,
      [await acctId('okur2'), sikayetli.id],
    );
  }

  // Dilim 8: yönetim görevleri, hile işareti, kaynak önerisi ve sonraki sezon
  for (const r of ['coordinator', 'data_officer', 'legal_officer']) {
    await q(`INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, $2, $3)`, [
      serpil,
      r,
      program.id,
    ]);
  }
  await q(
    `UPDATE staff_roles SET specialties = '{theology}' WHERE account_id = $1 AND role = 'editor'`,
    [ahmet],
  );
  for (const [pen, real] of [
    ['koruma1', 'Selin Aksoy'],
    ['koruma2', 'Burak Tan'],
  ]) {
    const id = await acct(pen, real, '1982-03-03', `${pen}@ornek.qlm`);
    await q(
      `INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, 'safeguarding_officer', $2)`,
      [id, program.id],
    );
  }
  const isaretli = await one(`SELECT id FROM works WHERE title = 'Saatçinin Çırağı'`);
  if (isaretli) {
    await q(
      `INSERT INTO fraud_flags (subject_type, subject_id, work_id, signal, score, evidence)
       VALUES ('work', $1, $1, 'burst', 0.72, $2)`,
      [isaretli.id, JSON.stringify({ oy_sayisi: 14, sure_dakika: 9, ayni_cihazdaki_hesap: 3 })],
    );
  }
  await q(
    `INSERT INTO scripture_suggestions (kind, cited_ref, quoted_text, language_code, suggested_by)
     VALUES ('quran', 'Mü''minûn sûresi, 8. âyet', 'Onlar emanetlerine ve verdikleri söze riayet ederler.', 'tr', $1)`,
    [ahmet],
  );
  await q(
    `INSERT INTO seasons (program_id, season_year, name_i18n, status, writing_starts_at, writing_ends_at, completion_ends_at,
                          reading_ends_at, judging_ends_at, results_at)
     VALUES ($1, 2028, '{"tr":"Tefrika 2028"}', 'draft', '2028-02-01T00:00:00+03', '2028-04-30T23:59:59+03',
             '2028-05-15T23:59:59+03', '2028-06-30T23:59:59+03', '2028-07-31T23:59:59+03', '2028-08-15T12:00:00+03')`,
    [program.id],
  );

  // Dilim 9: koruma vakaları, veri talepleri, telif şikâyeti ve kurul kararına bağlı yaptırım örneği
  const koruma1 = await acctId('koruma1');
  await q(
    `INSERT INTO safeguarding_cases (subject_account_id, source, concern, severity, opened_at)
     VALUES ($1, 'report', 'bullying', 'urgent', now() - interval '90 minutes')`,
    [kayra.id],
  );
  await q(
    `INSERT INTO safeguarding_cases (subject_account_id, source, concern, severity, status, assigned_to, assigned_at)
     VALUES ($1, 'editor', 'other', 'medium', 'in_progress', $2, now() - interval '1 day')`,
    [askida, koruma1],
  );
  const okur1 = await acctId('okur1');
  const okur2 = await acctId('okur2');
  const okur3 = await acctId('okur3');
  await q(
    `INSERT INTO data_requests (account_id, kind, due_at, requested_at)
     VALUES ($1, 'export', now() + interval '3 days', now() - interval '27 days')`,
    [okur1],
  );
  await q(
    `INSERT INTO data_requests (account_id, kind, works_choice, due_at, requested_at)
     VALUES ($1, 'erase', 'keep_pen_name', now() - interval '1 day', now() - interval '31 days')`,
    [okur3],
  );
  await q(
    `INSERT INTO data_requests (account_id, kind, detail, due_at, requested_at)
     VALUES ($1, 'rectify', 'Doğum tarihim yanlış girilmiş.', now() + interval '25 days', now() - interval '5 days')`,
    [okur2],
  );
  const telifli = await one(
    `SELECT id FROM works WHERE title <> 'Saatçinin Çırağı' ORDER BY title LIMIT 1`,
  );
  if (telifli) {
    await q(
      `INSERT INTO copyright_claims (claimant_name, claimant_email, work_id, original_ref, detail)
       VALUES ('Zeynep Acar', 'zeynep@ornek.qlm', $1, 'Yayımlanmış öykü kitabı, 2019, s. 41-44',
               'İlk iki sayfa birebir aynı; kaynak gösterilmemiş.')`,
      [telifli.id],
    );
    await q(
      `INSERT INTO board_cases (subject_type, subject_id, reason, opened_by, status, outcome, outcome_note, decided_at, decided_by)
       VALUES ('work', $1, 'repeat_violation', $2, 'decided', 'remove', 'Kurul intihali doğruladı.', now() - interval '1 day', $2)`,
      [telifli.id, serpil],
    );
  }

  // Dilim 10: geçen sezon (2026) değerlendirmede. Hikâye · Lise kategorisinde turlar kilitli, sonuç ilan edilmiş;
  // Deneme · Yetişkin kategorisinde ön eleme sürüyor; Hikâye · Ortaokul kategorisinde pedagog üye eksik.
  const s26 = await one(
    `INSERT INTO seasons (program_id, season_year, name_i18n, status, writing_starts_at, writing_ends_at, completion_ends_at,
                          reading_ends_at, judging_ends_at, results_at, rules, rules_locked_at)
     VALUES ($1, 2026, '{"tr":"Tefrika 2026"}', 'judging', '2026-02-01T00:00:00+03', '2026-04-30T23:59:59+03',
             '2026-05-15T23:59:59+03', '2026-06-01T23:59:59+03', '2027-06-30T23:59:59+03', '2027-07-10T12:00:00+03',
             '{"consistency_bonus_pct":5,"judge_divergence":15}', '2026-02-01T00:00:00+03') RETURNING id`,
    [program.id],
  );
  await q(
    `INSERT INTO themes (season_id, language_code, title, body, approved_by, approved_at)
     VALUES ($1, 'tr', 'Yol', 'Geçen yılın teması yoldu: gidilen, beklenen ve geri dönülen yollar.', $2, '2026-01-10')`,
    [s26.id, serpil],
  );
  const cat26 = async (genre, level, jw) =>
    (
      await one(
        `INSERT INTO categories (season_id, genre_code, level_code, section, language_code, is_open, judge_weight, reader_weight, public_ranking)
         VALUES ($1, $2, $3, 'everyone', 'tr', true, $4, $5, $6) RETURNING id`,
        [s26.id, genre, level, jw, (1 - jw).toFixed(3), !['primary', 'middle'].includes(level)],
      )
    ).id;
  const storyHigh = await cat26('story', 'high', 0.5);
  const essayAdult = await cat26('essay', 'adult', 0.6);
  const storyMiddle = await cat26('story', 'middle', 0.5);

  // Hakemler: hakem1-3 beyanı imzaladı, hakem4 imzalamadı (J-01 örneği). Veri sorumlusu veri1 (iki ayrı onay).
  const hakem = {};
  for (const [pen, real, specs] of [
    ['hakem1', 'Leyla Er', '{genre:story}'],
    ['hakem2', 'Okan Sezer', '{literature}'],
    ['hakem3', 'Hülya Tan', '{pedagogy}'],
    ['hakem4', 'Cem Öz', '{literature}'],
  ]) {
    hakem[pen] = await acct(pen, real, '1972-04-04', `${pen}@ornek.qlm`);
    await q(
      `INSERT INTO staff_roles (account_id, role, program_id, season_id, language_code, specialties) VALUES ($1, 'judge', $2, $3, 'tr', $4)`,
      [hakem[pen], program.id, s26.id, specs],
    );
    if (pen !== 'hakem4')
      await q(
        `INSERT INTO conflict_declarations (declarer_account_id, season_id, reason, declared_at) VALUES ($1, $2, 'none', '2026-06-02')`,
        [hakem[pen], s26.id],
      );
  }
  const veri1 = await acct('veri1', 'Derya Kılıç', '1985-08-08', 'veri1@ornek.qlm');
  await q(
    `INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, 'data_officer', $2)`,
    [veri1, program.id],
  );
  for (const m of ['hakem1', 'hakem2', 'hakem3'])
    await q(
      `INSERT INTO final_panel_members (category_id, account_id, added_by) VALUES ($1, $2, $3), ($4, $2, $3)`,
      [storyHigh, hakem[m], serpil, storyMiddle],
    );

  // 2026 eserleri: tamamlanmış, bölümleri yayın kararlı
  const work26 = async (author, cat, genre, level, title, paras, completed) => {
    const serial = genre === 'story';
    const w = await one(
      `INSERT INTO works (author_account_id, season_id, category_id, genre_code, level_code, section, language_code,
         is_serial, title, synopsis, status, first_published_at, completed_at, created_at)
       VALUES ($1, $2, $3, $4, $5, 'everyone', 'tr', $6, $7, $8, 'completed', '2026-02-10T09:00:00+03', $9, '2026-02-05')
       RETURNING id`,
      [author, s26.id, cat, genre, level, serial, title, paras[0], completed],
    );
    for (let i = 0; i < paras.length; i++) {
      const part = await one(
        `INSERT INTO work_parts (work_id, part_no, status, is_final) VALUES ($1, $2, 'draft', $3) RETURNING id`,
        [w.id, i + 1, i === paras.length - 1],
      );
      const body = doc(paras[i]);
      const rev = await one(
        `INSERT INTO part_revisions (part_id, revision_no, kind, body, body_text, word_count, content_hash, created_by)
         VALUES ($1, 1, 'original', $2, $3, $4, md5($3), $5) RETURNING id`,
        [part.id, body, paras[i], Math.max(words([paras[i]]), 620), author],
      );
      const sub = await one(
        `INSERT INTO submissions (part_id, revision_id, kind, status, language_code, submitted_at, target_at, due_at, assigned_editor_id, decided_at)
         VALUES ($1, $2, 'new', 'decided', 'tr', '2026-03-01', '2026-03-01', '2026-03-02', $3, '2026-03-01') RETURNING id`,
        [part.id, rev.id, ahmet],
      );
      await q(
        `INSERT INTO review_decisions (submission_id, decided_by, decider_kind, outcome, read_seconds) VALUES ($1, $2, 'editor', 'publish', 200)`,
        [sub.id, ahmet],
      );
      await q(
        `UPDATE work_parts SET status = 'published', published_revision_id = $2, published_at = '2026-03-01' WHERE id = $1`,
        [part.id, rev.id],
      );
    }
    return w.id;
  };
  const p = (t) => [
    `${t}: yolun başında bir karar verilir ve bir daha geri dönülmez.`,
    `${t}: yolun sonunda geride bırakılan her şey yeniden sayılır.`,
  ];
  const stories = [
    ['kırlangıç', 'Eski Pusula', 'TL-0417'],
    ['poyraz', 'Tuzla Yolu', 'TL-0102'],
    ['ardıç', 'Değirmen', 'TL-0233'],
    ['pusula', 'Rüzgârın Defteri', 'TL-0315'],
    ['mürekkep', 'Çarşı Saati', 'TL-0520'],
  ];
  const sw = {};
  for (const [pen, title, code] of stories) {
    sw[code] = await work26(
      await acctId(pen),
      storyHigh,
      'story',
      'high',
      title,
      p(title),
      '2026-05-10',
    );
    await q(`INSERT INTO blind_codes (work_id, blind_code) VALUES ($1, $2)`, [sw[code], code]);
  }
  // Okur oyları (tamamlandıktan sonra)
  const readers = [await acctId('okur1'), await acctId('okur2'), await acctId('okur3')];
  const voteSets = { 'TL-0417': 5, 'TL-0102': 5, 'TL-0233': 4, 'TL-0315': 5, 'TL-0520': 3 };
  for (const [code, v] of Object.entries(voteSets)) {
    const last = await one(
      `SELECT id FROM work_parts WHERE work_id = $1 ORDER BY part_no DESC LIMIT 1`,
      [sw[code]],
    );
    for (const r of readers)
      await q(
        `INSERT INTO votes (account_id, part_id, work_id, kind, q_theme, q_thought, q_recommend, created_at)
         VALUES ($1, $2, $3, 'three_question', $4, $4, $4, '2026-05-20')`,
        [r, last.id, sw[code], v],
      );
  }

  // Turlar ve puanlar. Ağırlıklı toplam: %20, %20, %25, %20, %15.
  const wt = (s) => +(s[0] * 0.2 + s[1] * 0.2 + s[2] * 0.25 + s[3] * 0.2 + s[4] * 0.15).toFixed(2);
  const round = async (cat, stage, status, size) =>
    (
      await one(
        `INSERT INTO judging_rounds (season_id, category_id, stage, status, judges_per_work, divergence_threshold, shortlist_size,
           opens_at, closes_at, locked_at, locked_by)
         VALUES ($1, $2, $3, $4, 2, 15, $5, '2026-06-05', $6, $7, $8) RETURNING id`,
        [
          s26.id,
          cat,
          stage,
          status,
          size,
          status === 'open' ? '2027-06-20T23:59:59+03' : '2026-06-25',
          status === 'locked' ? '2026-06-26' : null,
          status === 'locked' ? serpil : null,
        ],
      )
    ).id;
  const score = async (roundId, judge, code, s, opt = {}) => {
    const a = await one(
      `INSERT INTO judge_assignments (round_id, judge_account_id, blind_code, status, submitted_at, committee_note)
       VALUES ($1, $2, $3, $4, $5, $6) RETURNING id`,
      [
        roundId,
        judge,
        code,
        s ? 'submitted' : 'assigned',
        s ? '2026-06-20' : null,
        opt.note ?? null,
      ],
    );
    if (s)
      await q(
        `INSERT INTO judge_scores (assignment_id, theme_fit, accuracy, literary_value, originality, reader_impact, weighted_total,
           rationale, share_with_author, locked_at)
         VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, '2026-06-20')`,
        [
          a.id,
          ...s,
          wt(s),
          opt.rationale ??
            'Yapı sağlam, dil yer yer tekrara düşüyor; tema olayın içinde taşınıyor.',
          !!opt.share,
        ],
      );
    return a.id;
  };
  const pre = await round(storyHigh, 'preliminary', 'locked', 3);
  const prelim = {
    'TL-0417': [
      [90, 88, 86, 89, 85],
      [92, 90, 87, 88, 86],
    ],
    'TL-0102': [
      [85, 84, 83, 86, 80],
      [84, 82, 84, 85, 82],
    ],
    'TL-0233': [
      [86, 85, 84, 84, 83],
      [85, 86, 85, 83, 84],
    ],
    'TL-0315': [
      [80, 78, 79, 80, 77],
      [78, 80, 77, 79, 78],
    ],
    'TL-0520': [
      [72, 75, 70, 71, 70],
      [74, 73, 72, 70, 71],
    ],
  };
  for (const [code, [a, b]] of Object.entries(prelim)) {
    await score(pre, hakem.hakem1, code, a, {
      share: code === 'TL-0417',
      rationale:
        code === 'TL-0417'
          ? 'Yol temasını bir eşyadan bir insana taşıyan sade ve güçlü bir yapı.'
          : undefined,
    });
    await score(pre, hakem.hakem2, code, b);
  }
  const fin = await round(storyHigh, 'final', 'locked', 3);
  const finals = {
    'TL-0417': [
      [91, 90, 88, 90, 87],
      [89, 88, 86, 88, 85],
      [90, 89, 88, 89, 86],
    ],
    'TL-0233': [
      [86, 85, 86, 85, 84],
      [84, 86, 85, 84, 83],
      [85, 85, 84, 85, 84],
    ],
    'TL-0102': [
      [84, 83, 84, 85, 82],
      [92, 90, 88, 86, 85],
      [70, 72, 71, 70, 70],
    ],
  };
  for (const [code, ss] of Object.entries(finals))
    for (let i = 0; i < 3; i++)
      await score(fin, hakem[`hakem${i + 1}`], code, ss[i], {
        note: i === 0 ? 'Kurulda oybirliğiyle görüşüldü.' : null,
      });
  for (const m of ['hakem1', 'hakem2', 'hakem3'])
    await q(
      `INSERT INTO final_minutes (round_id, account_id, approved_at) VALUES ($1, $2, '2026-06-25')`,
      [fin, hakem[m]],
    );

  // Sonuç: hesaplanmış, iki ayrı kişi onaylamış ve ilan edilmiş (K-10'dan yeniden hesap aynı kayıtları üretir).
  const mean = (xs) => xs.reduce((x, y) => x + y, 0) / xs.length;
  const reader = { 'TL-0417': 100, 'TL-0102': 100, 'TL-0233': 75, 'TL-0315': 100, 'TL-0520': 50 };
  const rows26 = Object.keys(prelim).map((code) => {
    const f = finals[code];
    const set = f ?? prelim[code];
    const judge = +mean(set.map(wt)).toFixed(3);
    const crit = [0, 1, 2, 3, 4].map((k) => +mean(set.map((s) => s[k])).toFixed(3));
    const combined = +(0.5 * judge + 0.5 * reader[code]).toFixed(3);
    return { code, judge, crit, combined, short: !!f };
  });
  const ordered = [...rows26].sort(
    (a, b) => Number(b.short) - Number(a.short) || b.combined - a.combined,
  );
  ordered.forEach((r, i) => {
    r.rank = i + 1;
  });
  const kindOf = { 1: 'first', 2: 'second', 3: 'third' };
  for (const r of rows26) {
    const awards = [];
    if (kindOf[r.rank]) awards.push(kindOf[r.rank]);
    if (r.code === 'TL-0417') awards.push('readers_choice');
    await q(
      `INSERT INTO work_results (work_id, season_id, category_id, reader_score, reader_vote_count, judge_score, regularity_bonus,
         combined_score, rank, shortlisted, eligible, breakdown, computed_at, published_at)
       VALUES ($1, $2, $3, $4, 3, $5, 0, $6, $7, $8, true, $9, '2026-06-28', '2026-07-01T12:00:00+03')`,
      [
        sw[r.code],
        s26.id,
        storyHigh,
        reader[r.code],
        r.judge,
        r.combined,
        r.rank,
        r.short,
        JSON.stringify({
          criteria: {
            themeFit: r.crit[0],
            accuracy: r.crit[1],
            literaryValue: r.crit[2],
            originality: r.crit[3],
            readerImpact: r.crit[4],
          },
          accuracyAvg: r.crit[1],
          weights: { judge: 0.5, reader: 0.5 },
          criteriaWeights: {
            themeFit: 0.2,
            accuracy: 0.2,
            literaryValue: 0.25,
            originality: 0.2,
            readerImpact: 0.15,
          },
          bonusPct: 5,
          rationales:
            r.code === 'TL-0417'
              ? ['Yol temasını bir eşyadan bir insana taşıyan sade ve güçlü bir yapı.']
              : [],
          awards,
          tie: false,
        }),
      ],
    );
    for (const k of awards)
      await q(
        `INSERT INTO awards (season_id, category_id, kind, work_id, announced_at, delivery_status)
         VALUES ($1, $2, $3, $4, '2026-07-01T12:00:00+03', $5)`,
        [s26.id, storyHigh, k, sw[r.code], k === 'first' ? 'delivered' : 'pending'],
      );
  }
  await q(
    `INSERT INTO category_results (category_id, season_id, computed_at, computed_by, coordinator_approved_by, coordinator_approved_at,
       data_approved_by, data_approved_at, announce_at, announced_at)
     VALUES ($1, $2, '2026-06-28', $3, $3, '2026-06-29', $4, '2026-06-30', '2026-07-01T12:00:00+03', '2026-07-01T12:00:00+03')`,
    [storyHigh, s26.id, serpil, veri1],
  );

  // Deneme · Yetişkin: ön eleme açık; hakem1 bir eseri gönderdi, birinde taslak var
  const essays = [
    ['deniz', 'Kapının Eşiği', 'DY-0101'],
    ['yaprak', 'Dönüş Biletim', 'DY-0102'],
    ['kervan', 'Yolda Bir Mola', 'DY-0103'],
  ];
  const ew = {};
  for (const [pen, title, code] of essays) {
    const author = await acct(pen, null, '1990-02-02', `${pen}@ornek.qlm`);
    ew[code] = await work26(
      author,
      essayAdult,
      'essay',
      'adult',
      title,
      [
        `${title}. İnsan bir yola çıkınca önce neyi geride bıraktığını düşünür; sonra neyi yanında taşıdığını. Bu deneme, yolda taşınan şeylerin ağırlığı üzerine.`,
      ],
      '2026-04-20',
    );
    await q(`INSERT INTO blind_codes (work_id, blind_code) VALUES ($1, $2)`, [ew[code], code]);
  }
  const preE = await round(essayAdult, 'preliminary', 'open', 2);
  await score(preE, hakem.hakem1, 'DY-0101', [82, 80, 84, 81, 79]);
  const draftA = await score(preE, hakem.hakem1, 'DY-0102', null);
  await q(`UPDATE judge_assignments SET status = 'in_progress' WHERE id = $1`, [draftA]);
  await q(`INSERT INTO judge_score_drafts (assignment_id, data) VALUES ($1, $2)`, [
    draftA,
    JSON.stringify({ themeFit: 78, accuracy: 80 }),
  ]);
  await score(preE, hakem.hakem1, 'DY-0103', null);
  for (const code of ['DY-0101', 'DY-0102', 'DY-0103']) await score(preE, hakem.hakem2, code, null);
  await round(storyMiddle, 'preliminary', 'planned', 3);
  // Hikâye · Ortaokul kurulunda pedagog yok: hakem3'ün yerine hakem4 (K-09 "Açılamaz: pedagog üye yok")
  await q(
    `UPDATE final_panel_members SET account_id = $1 WHERE category_id = $2 AND account_id = $3`,
    [hakem.hakem4, storyMiddle, hakem.hakem3],
  );

  // Dilim 11 (Faz 2). İkinci tr editörü (pedagog; F4 "en az iki editör"), arşivlenmiş 2025 sezonu ve antolojisi,
  // atölyeler, öğretmen ve Küçük Kalemler, başvuru kurulu, vardiyalar ve ikinci inceleme örnekleri.
  // Küçük Kalemler veli onay bağlantısı (geliştirme): /kucuk-kalemler/onay/dev-kucuk-kalem-onayi
  await q(`INSERT INTO legal_documents (kind, version, language_code, region_code, title, body, effective_from) VALUES
    ('anthology_license', '1', 'tr', NULL, 'Antoloji izni', 'Eserinizin bu antolojide basılı ve dijital olarak yayımlanmasına izin verirsiniz. Telif hakkı size aittir; kitap basılana kadar izninizi geri alabilirsiniz.', '2026-01-01T00:00:00+03')`);
  const elif = await acct('elif', 'Elif Demir', '1985-01-20', 'elif@ornek.qlm');
  await q(
    `INSERT INTO staff_roles (account_id, role, program_id, season_id, language_code, specialties) VALUES ($1, 'editor', $2, $3, 'tr', '{pedagogy}')`,
    [elif, program.id, season.id],
  );
  const pubWork = async (author, seasonId, cat, genre, level, section, title, text, at) => {
    const w = await one(
      `INSERT INTO works (author_account_id, season_id, category_id, genre_code, level_code, section, language_code,
         is_serial, title, synopsis, status, first_published_at, completed_at, created_at, is_noncompeting, listed)
       VALUES ($1, $2, $3, $4, $5, $6, 'tr', false, $7, $8, 'completed', $9, $9, $9, $10, $11) RETURNING id`,
      [
        author,
        seasonId,
        cat,
        genre,
        level,
        section,
        title,
        text.slice(0, 120),
        at,
        section === 'little_pens',
        section !== 'little_pens',
      ],
    );
    const part = await one(
      `INSERT INTO work_parts (work_id, part_no, status, is_final) VALUES ($1, 1, 'draft', true) RETURNING id`,
      [w.id],
    );
    const rev = await one(
      `INSERT INTO part_revisions (part_id, revision_no, kind, body, body_text, word_count, content_hash, created_by)
       VALUES ($1, 1, 'original', $2, $3, $4, md5($3), $5) RETURNING id`,
      [part.id, doc(text), text, words([text]), author],
    );
    const sub = await one(
      `INSERT INTO submissions (part_id, revision_id, kind, status, language_code, submitted_at, target_at, due_at, assigned_editor_id, decided_at, required_specialty)
       VALUES ($1, $2, 'new', 'decided', 'tr', $3, $3, $3, $4, $3, $5) RETURNING id`,
      [
        part.id,
        rev.id,
        at,
        section === 'little_pens' ? elif : ahmet,
        section === 'little_pens' ? 'pedagogy' : null,
      ],
    );
    await q(
      `INSERT INTO review_decisions (submission_id, decided_by, decider_kind, outcome, read_seconds) VALUES ($1, $2, 'editor', 'publish', 180)`,
      [sub.id, section === 'little_pens' ? elif : ahmet],
    );
    await q(
      `UPDATE work_parts SET status = 'published', published_revision_id = $2, published_at = $3 WHERE id = $1`,
      [part.id, rev.id, at],
    );
    return w.id;
  };

  // Arşiv (O-16): 2025 sezonu "Yol", ödül ve basılmış antoloji
  const s25 = await one(
    `INSERT INTO seasons (program_id, season_year, name_i18n, status, writing_starts_at, writing_ends_at, completion_ends_at,
                          reading_ends_at, judging_ends_at, results_at)
     VALUES ($1, 2025, '{"tr":"Tefrika 2025"}', 'archived', '2025-02-01T00:00:00+03', '2025-04-30T23:59:59+03',
             '2025-05-15T23:59:59+03', '2025-06-01T23:59:59+03', '2025-06-30T23:59:59+03', '2025-07-10T12:00:00+03') RETURNING id`,
    [program.id],
  );
  await q(
    `INSERT INTO themes (season_id, language_code, title, body, approved_by, approved_at)
     VALUES ($1, 'tr', 'Kapı', 'Her kapı bir eşik, her eşik bir karar.', $2, '2025-01-10')`,
    [s25.id, serpil],
  );
  const essay25 = (
    await one(
      `INSERT INTO categories (season_id, genre_code, level_code, section, language_code, is_open, judge_weight, reader_weight)
       VALUES ($1, 'essay', 'adult', 'everyone', 'tr', true, 0.6, 0.4) RETURNING id`,
      [s25.id],
    )
  ).id;
  const deniz = await acctId('deniz');
  const kapi = await pubWork(
    deniz,
    s25.id,
    essay25,
    'essay',
    'adult',
    'everyone',
    'Eşikteki Ses',
    'Kapının önünde durup içeriden gelen sesi dinlemek, bazen içeri girmekten daha cesur bir iştir. Bu deneme o bekleyişi anlatıyor.',
    '2025-03-10T09:00:00+03',
  );
  await q(
    `INSERT INTO awards (season_id, category_id, kind, work_id, announced_at, delivery_status) VALUES ($1, $2, 'first', $3, '2025-07-10T12:00:00+03', 'delivered')`,
    [s25.id, essay25, kapi],
  );
  const consent25 = await one(
    `INSERT INTO consents (account_id, document_id) SELECT $1, id FROM legal_documents WHERE kind = 'anthology_license' RETURNING id`,
    [deniz],
  );
  const lic25 = await one(
    `INSERT INTO content_licenses (work_id, kind, consent_id) VALUES ($1, 'anthology', $2) RETURNING id`,
    [kapi, consent25.id],
  );
  const book25 = await one(
    `INSERT INTO anthologies (season_id, title, status, printed_at, scope, respond_by, created_by)
     VALUES ($1, 'Kapı: Tefrika 2025 Seçkisi', 'printed', '2025-11-01', 'Basılı kitap, 500 adet; yazarlara ikişer nüsha.', '2025-09-01', $2) RETURNING id`,
    [s25.id, serpil],
  );
  await q(
    `INSERT INTO anthology_items (anthology_id, work_id, license_id, status, invited_at, responded_at, responded_by, display_name)
     VALUES ($1, $2, $3, 'licensed', '2025-08-01', '2025-08-05', $4, 'deniz')`,
    [book25.id, kapi, lic25.id, deniz],
  );

  // Atölyeler (O-17, K-18): yürütücü mentor1
  const mentor1 = await acct('mentor1', 'Selin Aksoy', '1979-06-06', 'mentor1@ornek.qlm');
  await q(`INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, 'mentor', $2)`, [
    mentor1,
    program.id,
  ]);
  await q(
    `INSERT INTO workshops (season_id, title, description, language_code, genre_code, min_age, max_age, host_account_id, starts_at,
       duration_minutes, capacity, join_url, created_by)
     VALUES ($1, 'Bölüm sonu nasıl kurulur', 'Tefrika yazarları için okuru bir sonraki bölüme taşıyan kapanışlar.', 'tr', 'story', 14, NULL, $2,
             '2027-03-20T15:00:00+03', 90, 2, 'https://toplanti.ornek.qlm/bolum-sonu', $3),
            ($1, 'Denemede tek bir fikir', 'Yetişkin yazarlar için deneme atölyesi.', 'tr', 'essay', 18, NULL, $2,
             '2027-03-27T20:00:00+03', 60, NULL, 'https://toplanti.ornek.qlm/deneme', $3)`,
    [season.id, mentor1, serpil],
  );
  await q(
    `INSERT INTO workshops (season_id, title, language_code, min_age, host_account_id, starts_at, duration_minutes, join_url,
       recording_url, status, completed_at, created_by)
     VALUES ($1, 'Karakterin sesi', 'tr', 18, $2, '2027-02-20T20:00:00+03', 60, 'https://toplanti.ornek.qlm/ses',
             'https://kayit.ornek.qlm/karakterin-sesi', 'completed', '2027-02-20T21:00:00+03', $3)`,
    [season.id, mentor1, serpil],
  );

  // Öğretmen (V-04, K-06) ve Küçük Kalemler (V-05, O-18)
  const ogretmen1 = await acct('ogretmen1', 'Ayşe Kılıç', '1982-10-10', 'ogretmen1@ornek.qlm');
  const ogretmen2 = await acct('ogretmen2', 'Murat Şen', '1988-03-03', 'ogretmen2@ornek.qlm');
  const okul = await one(
    `INSERT INTO institutions (kind, name, region_code, city, verified_at, verified_by) VALUES ('school', 'Gökkuşağı İlkokulu', 'TR', 'Ankara', '2027-01-15', $1) RETURNING id`,
    [serpil],
  );
  await q(
    `INSERT INTO institution_members (institution_id, account_id, member_role, approved_at, position, evidence_kind, evidence, requested_at, decided_by)
     VALUES ($1, $2, 'teacher', '2027-01-15', 'Sınıf öğretmeni', 'email', 'ayse.kilic@gokkusagi.ornek.qlm', '2027-01-12', $3)`,
    [okul.id, ogretmen1, serpil],
  );
  const okul2 = await one(
    `INSERT INTO institutions (kind, name, region_code, city, created_by) VALUES ('school', 'Deniz Yıldızı Ortaokulu', 'TR', 'İzmir', $1) RETURNING id`,
    [ogretmen2],
  );
  await q(
    `INSERT INTO institution_members (institution_id, account_id, member_role, position, evidence_kind, evidence, requested_at)
     VALUES ($1, $2, 'teacher', 'Türkçe öğretmeni', 'document', 'Görev belgesi okul müdürlüğünden; bağlantı: https://belge.ornek.qlm/murat', '2027-03-10')`,
    [okul2.id, ogretmen2],
  );
  const kk1 = await pubWork(
    ogretmen1,
    null,
    null,
    'story',
    'primary',
    'little_pens',
    'Kedimin Rüyası',
    'Kedim her gece pencerenin önünde uyur. Bence rüyasında ayı yakalamaya çalışıyor, çünkü sabah hep yorgun uyanıyor.',
    '2027-03-05T10:00:00+03',
  );
  await q(`UPDATE works SET submitted_by_account_id = $2, institution_id = $3 WHERE id = $1`, [
    kk1,
    ogretmen1,
    okul.id,
  ]);
  await q(
    `INSERT INTO little_pen_entries (work_id, child_pen_name, child_age, submitted_by, submitter_kind, institution_id,
       guardian_contact_enc, guardian_status, guardian_decided_at, own_work_declared_at, created_at)
     VALUES ($1, 'Minik Bulut', 8, $2, 'teacher', $3, 'tohum', 'approved', '2027-03-02', '2027-03-01', '2027-03-01')`,
    [kk1, ogretmen1, okul.id],
  );
  const kk2 = await one(
    `INSERT INTO works (author_account_id, submitted_by_account_id, institution_id, genre_code, level_code, section, language_code,
       is_serial, title, is_noncompeting, listed)
     VALUES ($1, $1, $2, 'poem', 'primary', 'little_pens', 'tr', false, 'Yağmur Sayacı', true, false) RETURNING id`,
    [ogretmen1, okul.id],
  );
  const kk2Text =
    'Yağmur damlalarını saydım, yüze kadar gelince annem çağırdı. Kalanını yarın sayacağım.';
  const kk2Part = await one(
    `INSERT INTO work_parts (work_id, part_no, status) VALUES ($1, 1, 'draft') RETURNING id`,
    [kk2.id],
  );
  await q(
    `INSERT INTO part_revisions (part_id, revision_no, kind, body, body_text, word_count, content_hash, created_by)
     VALUES ($1, 1, 'original', $2, $3, $4, md5($3), $5)`,
    [kk2Part.id, doc(kk2Text), kk2Text, words([kk2Text]), ogretmen1],
  );
  // Veli onayı (dev): bağlantı veli@ornek.qlm'ye gitti; onay `ayse` hesabıyla giriş yapınca verilir.
  // Adres düz metin tohumlanır; alan şifreleme betiği (reencrypt) sonradan şifreler.
  await q(
    `INSERT INTO little_pen_entries (work_id, child_pen_name, child_age, submitted_by, submitter_kind, institution_id,
       guardian_contact_enc, guardian_token_hash, guardian_status, guardian_due_at, own_work_declared_at)
     VALUES ($1, 'Yıldız Göz', 7, $2, 'teacher', $3, 'veli@ornek.qlm', $4, 'pending', '2027-03-26', '2027-03-11')`,
    [kk2.id, ogretmen1, okul.id, tokenHash('dev-kucuk-kalem-onayi')],
  );

  // Başvuru kurulu (Y-13): kurul2 ve kurul3; deniz Yazarlar Bölümü'ne başvurdu (S-12)
  for (const m of ['kurul2', 'kurul3'])
    await q(
      `INSERT INTO staff_roles (account_id, role, program_id) VALUES ($1, 'applications_board', $2)`,
      [await acctId(m), program.id],
    );
  await q(
    `INSERT INTO rank_applications (account_id, craft_code, target_rank, season_id, resume_text, sample_text, publications, truth_declared_at, created_at)
     VALUES ($1, 'writer', 'producer', $2, $3, $4, $5, '2027-03-08', '2027-03-08')`,
    [
      deniz,
      season.id,
      'On yıldır deneme yazıyorum. Yerel dergilerde yazılarım çıktı, iki yıl boyunca bir yazı atölyesine katıldım ve bir okuma grubunu yürüttüm. Tefrika 2025 deneme dalında birincilik aldım.',
      Array.from(
        { length: 12 },
        () =>
          'Eşikte durmak, karar vermeden önceki son nefestir ve o nefesin içinde bütün bir hayat saklıdır.',
      ).join(' '),
      JSON.stringify([{ name: 'Eşikler', place: 'Kıyı Dergisi', year: 2024 }]),
    ],
  );

  // Vardiyalar (Y-11): 8-14 Mart 2027 haftası; hafta sonu akşamı boş
  for (const [day, slot, who, from, to] of [
    ['2027-03-11', 'morning', ahmet, '08:00', '13:00'],
    ['2027-03-12', 'morning', ahmet, '08:00', '13:00'],
    ['2027-03-12', 'noon', elif, '13:00', '18:00'],
    ['2027-03-13', 'noon', elif, '13:00', '18:00'],
  ])
    await q(
      `INSERT INTO editor_shifts (account_id, language_code, starts_at, ends_at, shift_date, slot, assigned_by)
       VALUES ($1, 'tr', ($2 || 'T' || $4 || ':00+03')::timestamptz, ($2 || 'T' || $5 || ':00+03')::timestamptz, $2::date, $3, $6)`,
      [who, day, slot, from, to, serpil],
    );

  // İkinci inceleme (Y-09): ahmet'in bir yayın kararı haftalık örneklemde, elif'e atandı
  const sampled = await one(
    `SELECT d.id FROM review_decisions d JOIN submissions s ON s.id = d.submission_id
     WHERE d.decided_by = $1 AND d.outcome = 'publish' ORDER BY d.created_at DESC LIMIT 1`,
    [ahmet],
  );
  if (sampled)
    await q(
      `INSERT INTO second_reviews (decision_id, reviewer_account_id, origin, sample_week) VALUES ($1, $2, 'weekly', '2027-03-08')`,
      [sampled.id, elif],
    );

  // Dilim 12 (Faz 3). Çeviri, görsel/video ve eleştiri: çeviri izni metni, İngilizce (içerik gönderimine açık),
  // çevirmen/çizer/eleştirmen hesapları, "Saatçinin Çırağı" için çeviri izni, çizerin taslak eseri.
  await q(`INSERT INTO languages (code, name_native, direction, ui_enabled, content_enabled, search_config)
           VALUES ('en', 'English', 'ltr', false, true, 'english') ON CONFLICT DO NOTHING`);
  await q(`INSERT INTO legal_documents (kind, version, language_code, region_code, title, body, effective_from) VALUES
    ('translation_license', '1', 'tr', NULL, 'Çeviri izni', 'Eserinizin seçtiğiniz dillere çevrilmesine izin verirsiniz. Çeviri asıl eserinize bağlı ayrı bir eser olarak yayımlanır; yarışmaya girmez. İzni istediğiniz zaman geri alabilirsiniz; yeni bölüm çevrilemez, yayımlanmış çeviriler için kalsın ya da kaldırılsın diye siz seçersiniz.', '2026-01-01T00:00:00+03')`);
  await q(`INSERT INTO crafts (code, name_i18n, rank_titles_i18n, is_open) VALUES
    ('translator', '{"tr":"Çevirmen"}', '{"tr":{"candidate":"Çevirmen Adayı","producer":"Çevirmen","master":"Usta Çevirmen"}}', false),
    ('illustrator', '{"tr":"Çizer"}', '{"tr":{"candidate":"Çizer Adayı","producer":"Çizer","master":"Usta Çizer"}}', false),
    ('director', '{"tr":"Yönetmen"}', '{"tr":{"candidate":"Yönetmen Adayı","producer":"Yönetmen","master":"Usta Yönetmen"}}', false),
    ('screenwriter', '{"tr":"Senarist"}', '{"tr":{"candidate":"Senarist Adayı","producer":"Senarist","master":"Usta Senarist"}}', false)`);
  await q(`INSERT INTO genres (code, name_i18n, craft_code, publish_mode, editor_mode, requires_media, media_rules, review_target_hours, review_limit_hours) VALUES
    ('illustration', '{"tr":"Resimli öykü"}', 'illustrator', 'single', 'visual', true,
     '{"image":{"mime":["image/png","image/jpeg","image/webp"],"maxBytes":5000000}}', 12, 48),
    ('short_film', '{"tr":"Kısa film"}', 'director', 'single', 'video', true,
     '{"image":{"mime":["image/png","image/jpeg"],"maxBytes":5000000},"video":{"mime":["video/mp4","video/webm"],"maxBytes":200000000,"maxSeconds":600,"afterScript":true},"link":true}', 24, 72)`);
  const ceviri1 = await acct('ceviri1', 'Nil Aras', '1990-02-02', 'ceviri1@ornek.qlm');
  await q(
    `INSERT INTO account_crafts (account_id, craft_code, rank) VALUES ($1, 'translator', 'producer')`,
    [ceviri1],
  );
  const cizer1 = await acct('cizer1', 'Orhan Ay', '1987-07-07', 'cizer1@ornek.qlm');
  await q(
    `INSERT INTO account_crafts (account_id, craft_code, rank) VALUES ($1, 'illustrator', 'candidate')`,
    [cizer1],
  );
  const elestirmen1 = await acct(
    'elestirmen1',
    'Leyla Demir',
    '1975-11-11',
    'elestirmen1@ornek.qlm',
  );
  await q(
    `INSERT INTO staff_roles (account_id, role, program_id, granted_by) VALUES ($1, 'critic', $2, $3)`,
    [elestirmen1, program.id, serpil],
  );
  const orig = ids['Saatçinin Çırağı'];
  const trDoc = await one(`SELECT id FROM legal_documents WHERE kind = 'translation_license'`);
  const trOwner = await one(`SELECT author_account_id AS id FROM works WHERE id = $1`, [orig]);
  const trConsent = await one(
    `INSERT INTO consents (account_id, document_id, subject_type, subject_id) VALUES ($1, $2, 'work', $3) RETURNING id`,
    [trOwner.id, trDoc.id, orig],
  );
  const trLic = await one(
    `INSERT INTO content_licenses (work_id, kind, consent_id) VALUES ($1, 'translation', $2) RETURNING id`,
    [orig, trConsent.id],
  );
  await q(
    `INSERT INTO translation_grants (work_id, target_languages, allow_machine, license_id) VALUES ($1, '{en}', false, $2)`,
    [orig, trLic.id],
  );
  const resim = await one(
    `INSERT INTO works (author_account_id, genre_code, level_code, section, language_code, is_serial, title, status, is_noncompeting)
     VALUES ($1, 'illustration', 'adult', 'everyone', 'tr', false, 'Kıyıdaki Fener', 'draft', true) RETURNING id`,
    [cizer1],
  );
  await q(
    `INSERT INTO work_parts (work_id, part_no, title, status, is_final) VALUES ($1, 1, 'Fener', 'draft', true)`,
    [resim.id],
  );

  await db.query('COMMIT');
  console.log(
    `Tohumlama tamam. Üstad hesabı: ${serpil} (serpil@ornek.qlm, geliştirme parolası: ${DEV_PASSWORD})`,
  );
} catch (err) {
  await db.query('ROLLBACK');
  console.error(err);
  process.exitCode = 1;
} finally {
  await db.end();
}
