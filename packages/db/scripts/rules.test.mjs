// Veritabanı kurallarının sınaması. Tohumlanmış bir geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
// Her sınama bir işlem içinde çalışır ve geri alınır.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import pg from 'pg';

const db = new pg.Client({
  connectionString: process.env.DATABASE_URL ?? 'postgres://qlm:qlm@localhost:5432/qlm',
});
before(() => db.connect());
after(() => db.end());

async function inTx(fn) {
  await db.query('BEGIN');
  try {
    await fn();
  } finally {
    await db.query('ROLLBACK');
  }
}

test('yayın kararı olmayan sürüm yayımlanamaz', () =>
  inTx(async () => {
    const w = await db.query('SELECT work_id FROM work_parts LIMIT 1');
    const np = await db.query(
      `INSERT INTO work_parts (work_id, part_no, status) VALUES ($1, 999, 'draft') RETURNING id`,
      [w.rows[0].work_id],
    );
    await assert.rejects(
      db.query(
        `UPDATE work_parts SET status = 'published', published_revision_id = $2 WHERE id = $1`,
        [np.rows[0].id, null],
      ),
      /Yayın kararı olmayan/,
    );
  }));

test('sürümler değiştirilemez', () =>
  inTx(async () => {
    await assert.rejects(db.query(`UPDATE part_revisions SET word_count = 1`), /değiştirilemez/);
  }));

test('kararlar silinemez', () =>
  inTx(async () => {
    await assert.rejects(db.query(`DELETE FROM review_decisions`), /değiştirilemez/);
  }));

test('okur görünümünde yalnızca yayımlanmış bölümler var', async () => {
  const { rows } = await db.query(
    `SELECT count(*)::int AS n FROM reader_parts rp JOIN work_parts p ON p.id = rp.part_id WHERE p.status <> 'published'`,
  );
  assert.equal(rows[0].n, 0);
});

test('18 yaş altında gerçek ad saklanmaz', () =>
  inTx(async () => {
    const a = await db.query(
      `INSERT INTO accounts (email, birth_date, region_code, ui_language, timezone)
       VALUES ('kural-cocuk@sinama.qlm', current_date - interval '15 years', 'TR', 'tr', 'Europe/Istanbul')
       RETURNING id`,
    );
    await db.query(
      `INSERT INTO profiles (account_id, pen_name, real_name, show_real_name)
       VALUES ($1, 'kural_cocuk', 'Gerçek Ad', true)`,
      [a.rows[0].id],
    );
    const p = await db.query(
      'SELECT real_name, show_real_name FROM profiles WHERE account_id = $1',
      [a.rows[0].id],
    );
    assert.deepEqual(p.rows[0], { real_name: null, show_real_name: false });
  }));

/** Reddedilmesi beklenen deyim: işlemi bozmadan sınamak için kayıt noktası kullanır. */
async function rejected(sql, params, pattern) {
  await db.query('SAVEPOINT s');
  await assert.rejects(db.query(sql, params), pattern);
  await db.query('ROLLBACK TO SAVEPOINT s');
}

test('kilitli sezonun kuralları değiştirilemez', () =>
  inTx(async () => {
    const s = await db.query('SELECT id, rules_locked_at FROM seasons ORDER BY id LIMIT 1');
    if (!s.rows[0].rules_locked_at)
      await db.query('UPDATE seasons SET rules_locked_at = now() WHERE id = $1', [s.rows[0].id]);
    await rejected(
      `UPDATE seasons SET rules = '{"weeklyBreak": 9}' WHERE id = $1`,
      [s.rows[0].id],
      /Kilitli sezonun kuralları/,
    );
    await rejected(
      'UPDATE seasons SET rules_locked_at = NULL WHERE id = $1',
      [s.rows[0].id],
      /Kilitli sezonun kuralları/,
    );
  }));

test('kilitli liste formülü değiştirilemez ve silinemez', () =>
  inTx(async () => {
    const f = await db.query('SELECT id, locked_at FROM ranking_formulas ORDER BY id LIMIT 1');
    if (!f.rows[0].locked_at)
      await db.query('UPDATE ranking_formulas SET locked_at = now() WHERE id = $1', [f.rows[0].id]);
    await rejected(
      'UPDATE ranking_formulas SET lookback_days = lookback_days + 1 WHERE id = $1',
      [f.rows[0].id],
      /Kilitli formül/,
    );
    await rejected('DELETE FROM ranking_formulas WHERE id = $1', [f.rows[0].id], /Kilitli formül/);
  }));

test('yayımlanmış hukuki metin değiştirilemez', () =>
  inTx(async () => {
    const d = await db.query('SELECT count(*)::int AS n FROM legal_documents');
    if (d.rows[0].n === 0) return;
    await assert.rejects(db.query(`UPDATE legal_documents SET title = 'Başka'`), /değiştirilemez/);
  }));

test('yarışmadan çıkarma, sonraki yıl yasağı ve ödül geri alma kurul kararı olmadan yazılamaz', () =>
  inTx(async () => {
    const a = await db.query('SELECT id FROM accounts LIMIT 1');
    for (const kind of ['disqualification', 'next_season_ban', 'award_revoked'])
      await rejected(
        `INSERT INTO sanctions (account_id, kind, reason_code, note_to_account, imposed_by) VALUES ($1, '${kind}', 'x', 'x', $1)`,
        [a.rows[0].id],
        /kurul kararıyla/,
      );
    // Sonuçlanmamış dosya yetmez
    const c = await db.query(
      `INSERT INTO board_cases (subject_type, subject_id, reason, opened_by) VALUES ('account', $1, 'other', $1) RETURNING id`,
      [a.rows[0].id],
    );
    await rejected(
      `INSERT INTO sanctions (account_id, kind, reason_code, note_to_account, imposed_by, board_case_id) VALUES ($1, 'disqualification', 'x', 'x', $1, $2)`,
      [a.rows[0].id, c.rows[0].id],
      /kurul kararıyla/,
    );
    await db.query(`UPDATE board_cases SET status = 'decided' WHERE id = $1`, [c.rows[0].id]);
    await db.query(
      `INSERT INTO sanctions (account_id, kind, reason_code, note_to_account, imposed_by, board_case_id) VALUES ($1, 'disqualification', 'x', 'x', $1, $2)`,
      [a.rows[0].id, c.rows[0].id],
    );
  }));

test('koruma vakası gerekçe ve tür olmadan kapanamaz', () =>
  inTx(async () => {
    const a = await db.query('SELECT id FROM accounts LIMIT 1');
    const c = await db.query(
      `INSERT INTO safeguarding_cases (subject_account_id, source, concern, severity) VALUES ($1, 'editor', 'other', 'low') RETURNING id`,
      [a.rows[0].id],
    );
    await rejected(
      `UPDATE safeguarding_cases SET status = 'closed' WHERE id = $1`,
      [c.rows[0].id],
      /safeguarding_closed_has_reason/,
    );
  }));

test('kilitli hakem puanı değiştirilemez; kilit açılınca değişir', () =>
  inTx(async () => {
    // Ön eleme turu olmayan bir kategorideki eser (tohum sırası değişse de çakışmaz)
    const w = await db.query(
      `SELECT id, season_id, category_id FROM works w WHERE category_id IS NOT NULL AND NOT EXISTS
         (SELECT 1 FROM judging_rounds r WHERE r.category_id = w.category_id AND r.stage = 'preliminary') LIMIT 1`,
    );
    const j = await db.query('SELECT id FROM accounts LIMIT 1');
    const r = await db.query(
      `INSERT INTO judging_rounds (season_id, category_id, stage, divergence_threshold) VALUES ($1, $2, 'preliminary', 15) RETURNING id`,
      [w.rows[0].season_id, w.rows[0].category_id],
    );
    await db.query(`INSERT INTO blind_codes (work_id, blind_code) VALUES ($1, 'ZZ-9999')`, [
      w.rows[0].id,
    ]);
    const as = await db.query(
      `INSERT INTO judge_assignments (round_id, judge_account_id, blind_code) VALUES ($1, $2, 'ZZ-9999') RETURNING id`,
      [r.rows[0].id, j.rows[0].id],
    );
    const id = as.rows[0].id;
    await db.query(
      `INSERT INTO judge_scores (assignment_id, theme_fit, accuracy, literary_value, originality, reader_impact, weighted_total, rationale, locked_at)
       VALUES ($1, 80, 80, 80, 80, 80, 80, 'gerekçe', now())`,
      [id],
    );
    await rejected(
      `UPDATE judge_scores SET theme_fit = 90 WHERE assignment_id = $1`,
      [id],
      /değiştirilemez/,
    );
    await rejected(`DELETE FROM judge_scores WHERE assignment_id = $1`, [id], /silinemez/);
    // Doğrulama sütunu kilitliyken yazılabilir
    await db.query(
      `UPDATE judge_scores SET accuracy_verdict = 'dismissed' WHERE assignment_id = $1`,
      [id],
    );
    await db.query(`UPDATE judge_scores SET locked_at = NULL WHERE assignment_id = $1`, [id]);
    await db.query(
      `UPDATE judge_scores SET theme_fit = 90, locked_at = now() WHERE assignment_id = $1`,
      [id],
    );
  }));

test('sonuç onayını aynı kişi iki kez veremez', () =>
  inTx(async () => {
    const c = await db.query('SELECT id, season_id FROM categories LIMIT 1');
    const a = await db.query('SELECT id FROM accounts LIMIT 1');
    await rejected(
      `INSERT INTO category_results (category_id, season_id, coordinator_approved_by, data_approved_by) VALUES ($1, $2, $3, $3)`,
      [c.rows[0].id, c.rows[0].season_id, a.rows[0].id],
      /category_results_check/,
    );
  }));

test('çocukların katılabildiği atölye kayıtsız tamamlanamaz; Küçük Kalemler okur görünümünde yok', () =>
  inTx(async () => {
    const w = await db.query(
      `SELECT id FROM workshops WHERE min_age < 18 AND status = 'scheduled' LIMIT 1`,
    );
    await rejected(
      `UPDATE workshops SET status = 'completed' WHERE id = $1`,
      [w.rows[0].id],
      /workshops_child_recording/,
    );
    const lp = await db.query(
      `SELECT count(*)::int AS n FROM reader_parts WHERE section = 'little_pens'`,
    );
    assert.equal(lp.rows[0].n, 0);
    const seen = await db.query(`SELECT count(*)::int AS n FROM reader_little_pens`);
    assert.ok(seen.rows[0].n >= 1);
  }));

test('asıl eser kaldırılınca çeviri eseri kaldırılır, etkin üstlenme kapanır (G1)', () =>
  inTx(async () => {
    const orig = await db.query(
      `SELECT w.id, w.author_account_id, w.genre_code, w.level_code, w.section FROM works w
       WHERE w.original_work_id IS NULL AND w.status = 'active' LIMIT 1`,
    );
    const o = orig.rows[0];
    const t = await db.query(`SELECT account_id FROM profiles WHERE pen_name = 'ceviri1'`);
    const tw = await db.query(
      `INSERT INTO works (author_account_id, translator_account_id, original_work_id, genre_code, level_code, section,
         language_code, is_serial, title, status, is_noncompeting, listed)
       VALUES ($1, $1, $2, $3, $4, $5, 'en', false, 'Sınama çevirisi', 'active', true, false) RETURNING id`,
      [t.rows[0].account_id, o.id, o.genre_code, o.level_code, o.section],
    );
    await db.query(
      `INSERT INTO translation_claims (original_work_id, language_code, translator_account_id, translation_work_id)
       VALUES ($1, 'en', $2, $3)`,
      [o.id, t.rows[0].account_id, tw.rows[0].id],
    );
    await db.query(`UPDATE works SET status = 'removed' WHERE id = $1`, [o.id]);
    const after = await db.query(`SELECT status FROM works WHERE id = $1`, [tw.rows[0].id]);
    assert.equal(after.rows[0].status, 'removed');
    const claim = await db.query(
      `SELECT status FROM translation_claims WHERE translation_work_id = $1`,
      [tw.rows[0].id],
    );
    assert.equal(claim.rows[0].status, 'revoked');
  }));

test('aynı eser ve dil için tek etkin üstlenme olur (G1)', () =>
  inTx(async () => {
    const orig = await db.query(`SELECT id FROM works WHERE original_work_id IS NULL LIMIT 1`);
    const t = await db.query(`SELECT account_id FROM profiles WHERE pen_name = 'ceviri1'`);
    const mk = async (title) =>
      (
        await db.query(
          `INSERT INTO works (author_account_id, translator_account_id, original_work_id, genre_code, level_code, section,
             language_code, is_serial, title, is_noncompeting, listed)
           SELECT $1, $1, w.id, w.genre_code, w.level_code, w.section, 'en', false, $3, true, false FROM works w WHERE w.id = $2
           RETURNING id`,
          [t.rows[0].account_id, orig.rows[0].id, title],
        )
      ).rows[0].id;
    const claim = (wid) =>
      db.query(
        `INSERT INTO translation_claims (original_work_id, language_code, translator_account_id, translation_work_id)
         VALUES ($1, 'en', $2, $3)`,
        [orig.rows[0].id, t.rows[0].account_id, wid],
      );
    await claim(await mk('Birinci'));
    await assert.rejects(claim(await mk('İkinci')), /translation_claims_active_idx/);
  }));
