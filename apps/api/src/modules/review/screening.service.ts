import { Injectable, Logger } from '@nestjs/common';
import { diffWords, type Finding, type ScreeningFlag } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { AiGateway } from '../ai/ai.gateway';
import { type ReviewRules, reviewRules } from './rules';
import { locate, parseScreen, SCREEN_PROMPT_VERSION, SCREEN_SYSTEM, worst } from './screening-ai';
import { similarity, wordSpan } from './similarity';

const MAX_ATTEMPTS = 3;
const clip = (s: string, n = 400) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

type Claimed = {
  id: string;
  part_id: string;
  revision_id: string;
  kind: 'new' | 'resubmission' | 'typo_fix';
  language_code: string;
  attempts: number;
};

/**
 * C1 yapay zekâ ön taraması (arka plan). `queued_screening` kayıtlarını alır, raporu yazar ve
 * gönderimi editör kuyruğuna (`queued_review`) düşürür. Tarama başarısız olursa gönderim "taranmadı"
 * işaretiyle editöre gider: denetim hiçbir durumda durmaz.
 */
@Injectable()
export class ScreeningService {
  private readonly log = new Logger('Ön tarama');
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly ai: AiGateway,
  ) {}

  /** Vadesi gelen gönderimleri sırayla işler; işlenen sayısını döndürür. */
  async runDue(limit = 5): Promise<number> {
    let n = 0;
    for (; n < limit; n++) {
      const c = await this.claim();
      if (!c) break;
      try {
        await this.process(c);
      } catch (e) {
        this.log.error(`Tarama başarısız (${c.id}): ${e}`);
        await this.fail(c);
      }
    }
    return n;
  }

  private async claim(): Promise<Claimed | null> {
    return this.db.transaction().execute(async (trx) => {
      const row = await trx
        .selectFrom('submissions')
        .select(['id', 'part_id', 'revision_id', 'kind', 'language_code', 'screening_attempts'])
        .where('status', '=', 'queued_screening')
        .orderBy('due_at')
        .limit(1)
        .forUpdate()
        .skipLocked()
        .executeTakeFirst();
      if (!row) return null;
      await trx
        .updateTable('submissions')
        .set({ status: 'screening', screening_attempts: row.screening_attempts + 1 })
        .where('id', '=', row.id)
        .execute();
      await trx
        .updateTable('work_parts')
        .set({ status: 'screening' })
        .where('id', '=', row.part_id)
        .where('status', '=', 'submitted')
        .execute();
      return {
        id: row.id,
        part_id: row.part_id,
        revision_id: row.revision_id,
        kind: row.kind as Claimed['kind'],
        language_code: row.language_code,
        attempts: row.screening_attempts + 1,
      };
    });
  }

  /** İşlenemeyen gönderim yeniden kuyruğa girer; üçüncü denemede "taranmadı" ile editöre gider. */
  private async fail(c: Claimed): Promise<void> {
    if (c.attempts < MAX_ATTEMPTS) {
      await this.db
        .updateTable('submissions')
        .set({ status: 'queued_screening' })
        .where('id', '=', c.id)
        .execute();
      return;
    }
    await this.finish(c, {
      flag: 'unscanned',
      note: 'Ön tarama tamamlanamadı; metni dikkatle okuyun.',
      findings: [],
      similarityMax: null,
      aiLikelihood: null,
      suggestedLevel: null,
      aiCallId: null,
    });
  }

  private async rulesFor(workId: string): Promise<ReviewRules> {
    const r = await this.db
      .selectFrom('works as w')
      .leftJoin('seasons as s', 's.id', 'w.season_id')
      .select('s.rules')
      .where('w.id', '=', workId)
      .executeTakeFirst();
    return reviewRules(r?.rules);
  }

  private async process(c: Claimed): Promise<void> {
    const info = await this.db
      .selectFrom('submissions as s')
      .innerJoin('part_revisions as r', 'r.id', 's.revision_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'r.body_text',
        'p.work_id',
        'p.id as part_id',
        'p.published_revision_id',
        'w.author_account_id',
        'w.level_code',
        'w.language_code as work_language',
      ])
      .where('s.id', '=', c.id)
      .executeTakeFirstOrThrow();
    const rules = await this.rulesFor(info.work_id);

    // Yazım düzeltmesinde yalnızca değişen kısım taranır
    let text = info.body_text;
    if (c.kind === 'typo_fix' && info.published_revision_id) {
      const prev = await this.db
        .selectFrom('part_revisions')
        .select('body_text')
        .where('id', '=', info.published_revision_id)
        .executeTakeFirst();
      if (prev)
        text = diffWords(prev.body_text, info.body_text)
          .filter((o) => o.t === 'add')
          .map((o) => o.text.trim())
          .join('\n');
    }

    const findings: Finding[] = [];
    let flag: ScreeningFlag = 'green';
    const raise = (f: Finding) => {
      findings.push(f);
      if (f.severity === 'high') flag = worst(flag, 'red');
      else if (f.severity === 'medium') flag = worst(flag, 'yellow');
    };

    // 1) Benzerlik (belirli hesap)
    const sim = await this.similarityFindings(c, info, text, rules);
    for (const f of sim.findings) raise(f);

    // 2) Ayet ve hadis eşleşmesi (kaynak veritabanı)
    const cites = await this.db
      .selectFrom('scripture_citations')
      .select(['cited_ref', 'quoted_text', 'match_status'])
      .where('revision_id', '=', c.revision_id)
      .execute();
    for (const q of cites)
      if (q.match_status !== 'matched')
        raise({
          category: 'scripture',
          severity: 'medium',
          start: null,
          end: null,
          excerpt: clip(q.quoted_text, 200),
          explanation:
            q.match_status === 'altered'
              ? 'Alıntının metni kaynakla farklı.'
              : 'Alıntı kaynak veritabanıyla doğrulanamadı; ilahiyat editörüne yönlenir.',
          match: null,
        });

    // 3) Yapay zekâ (yalnızca işaret ve not)
    let note: string | null = null;
    let aiLikelihood: number | null = null;
    let suggestedLevel: string | null = null;
    let aiCallId: string | null = null;
    if (text.trim() === '') {
      note = 'Metinde taranacak yeni kısım yok.';
    } else {
      const res = await this.ai.run({
        purpose: 'screening',
        subjectType: 'submission',
        subjectId: c.id,
        promptVersion: SCREEN_PROMPT_VERSION,
        system: SCREEN_SYSTEM,
        input: `Beyan edilen dil: ${c.language_code}. Düzey: ${info.level_code}.\n\n${text}`,
        maxTokens: 2000,
      });
      aiCallId = res.callId;
      const parsed = res.ok ? parseScreen(res.text) : null;
      if (!parsed) {
        flag = worst(flag, 'unscanned');
        note =
          res.ok === false && res.reason === 'refused'
            ? 'Taranmadı: sağlayıcı içeriği işlemeyi reddetti.'
            : res.ok === false && res.reason === 'unavailable'
              ? 'Taranmadı: yapay zekâ ön taraması kapalı.'
              : 'Taranmadı: yapay zekâ yanıt vermedi ya da yanıtı okunamadı.';
      } else {
        flag = worst(flag, parsed.flag);
        note = parsed.note ?? null;
        aiLikelihood = parsed.ai_likelihood ?? null;
        suggestedLevel = parsed.suggested_level ?? null;
        for (const f of parsed.findings) {
          const at = locate(info.body_text, f.excerpt);
          raise({
            category: f.category,
            severity: f.severity,
            start: at?.start ?? null,
            end: at?.end ?? null,
            excerpt: f.excerpt,
            explanation: f.explanation,
            match: null,
          });
          if (f.category === 'safeguarding')
            await this.safeguarding(info.author_account_id, c.id, f.concern ?? 'other', f.severity);
        }
        if (parsed.language_ok === false) {
          flag = worst(flag, 'yellow');
          findings.push({
            category: 'language',
            severity: 'medium',
            start: null,
            end: null,
            excerpt: '',
            explanation: 'Metnin dili, eserin beyan edilen dilinden farklı görünüyor.',
            match: null,
          });
        }
        if (aiLikelihood !== null && aiLikelihood >= rules.aiLikelihoodYellow)
          flag = worst(flag, 'yellow');
      }
    }

    await this.finish(c, {
      flag,
      note,
      findings,
      similarityMax: sim.max,
      aiLikelihood,
      suggestedLevel,
      aiCallId,
    });
  }

  private async similarityFindings(
    c: Claimed,
    info: { work_id: string; author_account_id: string; work_language: string },
    text: string,
    rules: ReviewRules,
  ): Promise<{ findings: Finding[]; max: number | null }> {
    if (text.trim() === '') return { findings: [], max: null };
    // Aday metinler: yayımlanmış başka eserler (aynı dil), yazarın kendi önceki bölümleri ve reddedilen içerikleri
    const published = await this.db
      .selectFrom('work_parts as p')
      .innerJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'r.body_text',
        'w.title',
        'w.author_account_id',
        'w.id as work_id',
        'p.id as part_id',
      ])
      .where('p.status', '=', 'published')
      .where('w.language_code', '=', info.work_language)
      .where('p.id', '!=', c.part_id)
      .orderBy('p.published_at', 'desc')
      .limit(400)
      .execute();
    const rejected = await this.db
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .innerJoin('part_revisions as r', 'r.id', 's.revision_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select(['r.body_text', 'w.title'])
      .where('d.outcome', '=', 'reject')
      .where('w.author_account_id', '=', info.author_account_id)
      .where('s.id', '!=', c.id)
      .limit(50)
      .execute();

    const out: Finding[] = [];
    let max = 0;
    const report = (other: string, title: string | null, kind: 'other' | 'own' | 'rejected') => {
      const sim = similarity(text, other);
      if (sim.ratio < rules.similarityYellow) return;
      max = Math.max(max, kind === 'own' ? 0 : sim.ratio);
      const span = sim.run ? wordSpan(text, sim.run.start, sim.run.length) : null;
      const otherSpan =
        sim.run && sim.otherStart !== null ? wordSpan(other, sim.otherStart, sim.run.length) : null;
      const pct = Math.round(sim.ratio * 100);
      out.push({
        category: kind === 'rejected' ? 'rejected_resubmitted' : 'plagiarism',
        severity:
          kind === 'own'
            ? 'info'
            : kind === 'rejected'
              ? 'medium'
              : sim.ratio >= rules.similarityRed
                ? 'high'
                : 'medium',
        start: span?.start ?? null,
        end: span?.end ?? null,
        excerpt: span ? clip(text.slice(span.start, span.end)) : '',
        explanation:
          kind === 'own'
            ? `Yazarın kendi önceki bölümüyle benzerlik (%${pct}); ihlal sayılmaz.`
            : kind === 'rejected'
              ? `Reddedilen içerik yeniden gönderilmiş olabilir (%${pct} benzerlik).`
              : `Başka bir eserle benzerlik (%${pct}).`,
        match: otherSpan
          ? {
              title: kind === 'own' ? null : title,
              excerpt: clip(other.slice(otherSpan.start, otherSpan.end)),
            }
          : null,
      });
    };
    for (const o of published)
      report(
        o.body_text,
        o.title,
        o.author_account_id === info.author_account_id ? 'own' : 'other',
      );
    for (const o of rejected) report(o.body_text, o.title, 'rejected');
    // En ağır üç bulgu yeter
    const order = { high: 3, medium: 2, low: 1, info: 0 } as const;
    out.sort((a, b) => order[b.severity] - order[a.severity]);
    return { findings: out.slice(0, 3), max: max || null };
  }

  /** C1: koruma işareti editör kuyruğundan bağımsız, koruma sorumlusuna öncelikli vaka açar (F6). */
  private async safeguarding(
    accountId: string,
    submissionId: string,
    concern: 'abuse' | 'self_harm' | 'bullying' | 'grooming' | 'other',
    severity: 'info' | 'low' | 'medium' | 'high',
  ): Promise<void> {
    await this.db
      .insertInto('safeguarding_cases')
      .values({
        subject_account_id: accountId,
        source: 'ai_flag',
        source_ref_type: 'submission',
        source_ref_id: submissionId,
        concern,
        severity: severity === 'high' ? 'urgent' : severity === 'medium' ? 'medium' : 'low',
      })
      .execute();
  }

  private async finish(
    c: Claimed,
    r: {
      flag: ScreeningFlag;
      note: string | null;
      findings: Finding[];
      similarityMax: number | null;
      aiLikelihood: number | null;
      suggestedLevel: string | null;
      aiCallId: string | null;
    },
  ): Promise<void> {
    await this.db.transaction().execute(async (trx) => {
      // Yazar bu arada geri aldıysa (queued_screening iken) rapor yazılmaz
      const cur = await trx
        .selectFrom('submissions')
        .select('status')
        .where('id', '=', c.id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (cur.status !== 'screening') return;
      await trx
        .insertInto('screening_reports')
        .values({
          submission_id: c.id,
          ai_call_id: r.aiCallId,
          flag: r.flag,
          editor_note: r.note,
          findings: JSON.stringify(r.findings),
          similarity_max: r.similarityMax === null ? null : r.similarityMax.toFixed(3),
          ai_likelihood: r.aiLikelihood === null ? null : r.aiLikelihood.toFixed(3),
          suggested_level:
            (r.suggestedLevel as 'primary' | 'middle' | 'high' | 'adult' | null) ?? null,
        })
        .execute();
      await trx
        .updateTable('submissions')
        .set({ status: 'queued_review' })
        .where('id', '=', c.id)
        .execute();
      await trx
        .updateTable('work_parts')
        .set({
          status: sql`CASE WHEN status = 'published' THEN status ELSE 'in_review'::part_status END`,
        })
        .where('id', '=', c.part_id)
        .execute();
    });
  }
}
