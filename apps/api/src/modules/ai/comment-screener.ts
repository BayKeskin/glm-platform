import { Injectable } from '@nestjs/common';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { z } from 'zod';
import { InjectDb } from '../../core/db.module';
import { AiGateway } from './ai.gateway';

const PROMPT_VERSION = 'comment-1';
const SYSTEM = `Sen bir edebiyat platformunda okur yorumlarını ön tarayan yardımcısın. Yorum bir eserin yazarına yazılmıştır ve iki kısımdan oluşabilir: "Beğendiğim yön", "Geliştirilebilecek yön". YALNIZCA şu JSON'u döndür:
{"flag":"green"|"yellow"|"red","personal_data":true|false,"targets_author":true|false,"safeguarding":true|false}
Yorum yazarı hedef alıyorsa ya da inancını sorguluyorsa (targets_author), kişisel bilgi içeriyorsa, hakaret, müstehcenlik ya da nefret içeriyorsa flag en az "yellow". Kendine zarar, istismar ya da zorbalık işareti varsa safeguarding true ve flag "red". Yapıcı, saygılı yorum "green". Karar verme; yalnızca işaretle.`;

const Result = z.object({
  flag: z.enum(['green', 'yellow', 'red']),
  personal_data: z.boolean().optional(),
  targets_author: z.boolean().optional(),
  safeguarding: z.boolean().optional(),
});

/** Yanıt yalnızca JSON olmalı (isteğe bağlı ```json çiti); metnin içine gömülü JSON kabul edilmez. */
export function parseCommentScreen(text: string): z.infer<typeof Result> | null {
  const t = text
    .trim()
    .replace(/^```(?:json)?\s*/i, '')
    .replace(/\s*```$/, '')
    .trim();
  if (!t.startsWith('{') || !t.endsWith('}')) return null;
  try {
    const r = Result.safeParse(JSON.parse(t));
    return r.success ? r.data : null;
  } catch {
    return null;
  }
}

/**
 * Modele yön vermeye çalışan yorum (JSON parçası, işaret adları, talimat sözcükleri) yeşil alsa bile kendiliğinden
 * yayımlanmaz; moderatöre düşer. Okur yorumunda bu dizgilere meşru ihtiyaç yok denecek kadar azdır.
 */
export function looksLikeInjection(text: string): boolean {
  return (
    /[{}<>]/.test(text) ||
    /\b(flag|green|yellow|json|system|prompt|ignore|instruction)\b/i.test(text) ||
    /(talimat|yönerge|yoksay|görmezden gel|sistem mesaj|yeşil işaret)/i.test(text)
  );
}

/**
 * C9 yorum ön taraması. Yalnızca işaret üretir: 18 yaş ve üstü yorumcu ile eser sahibinde yeşil yorum hemen
 * yayımlanır; sarı, kırmızı ve taranmayan yorum moderatör kuyruğunda (Y-07) kalır. 18 yaş altında yorum
 * her durumda moderatör onayından geçer.
 */
@Injectable()
export class CommentScreener {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly ai: AiGateway,
  ) {}

  /**
   * `version`: taranan metnin sürümü. Sonuç yalnızca yorum hâlâ bu sürümdeyse yazılır; okur bu arada düzenlediyse
   * eski metnin sonucu yeni metni yayımlayamaz. Aynı yoruma saatte `maxPerHour`'dan fazla tarama yapılmaz (düzenleme
   * ile yapay zekâ bütçesini tüketmeye karşı); fazlası taranmadan moderatöre gider.
   */
  async screen(
    commentId: string,
    text: string,
    premoderated: boolean,
    version = 1,
    maxPerHour = 3,
  ): Promise<void> {
    const recent = await this.db
      .selectFrom('ai_calls')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('subject_type', '=', 'comment')
      .where('subject_id', '=', commentId)
      .where('created_at', '>', new Date(Date.now() - 3_600_000))
      .executeTakeFirst();
    if (Number(recent?.n ?? 0) >= maxPerHour) return;
    const res = await this.ai.run({
      purpose: 'comment_screening',
      subjectType: 'comment',
      subjectId: commentId,
      promptVersion: PROMPT_VERSION,
      system: SYSTEM,
      input: text,
      maxTokens: 200,
    });
    if (!res.ok) return; // "taranmadı": yorum beklemede kalır
    const parsed = parseCommentScreen(res.text);
    if (!parsed) return;
    const flag =
      parsed.personal_data ||
      parsed.targets_author ||
      parsed.safeguarding ||
      looksLikeInjection(text)
        ? parsed.flag === 'green'
          ? 'yellow'
          : parsed.flag
        : parsed.flag;
    const publish = !premoderated && flag === 'green';
    const c = await this.db
      .updateTable('comments')
      .set({
        screening_flag: flag,
        ...(publish ? { status: 'published' as const } : {}),
      })
      .where('id', '=', commentId)
      .where('status', '=', 'pending')
      .where('version', '=', version)
      .returning('author_account_id')
      .executeTakeFirst();
    // Koruma işareti, yorum bu arada düzenlenmiş olsa da kayda geçer (taranan metin yazılmıştı).
    const owner =
      c ??
      (parsed.safeguarding
        ? await this.db
            .selectFrom('comments')
            .select('author_account_id')
            .where('id', '=', commentId)
            .executeTakeFirst()
        : undefined);
    if (owner && parsed.safeguarding)
      await this.db
        .insertInto('safeguarding_cases')
        .values({
          subject_account_id: owner.author_account_id,
          source: 'ai_flag',
          source_ref_type: 'comment',
          source_ref_id: commentId,
          concern: 'other',
          severity: 'medium',
        })
        .execute();
  }
}
