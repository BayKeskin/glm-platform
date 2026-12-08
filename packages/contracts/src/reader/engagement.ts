import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';
import { Corner } from '../taxonomy.js';

/** Dilim 3: okur katılımı (O-06 sinyalleri, O-07 oy, O-08 yorum, O-09 şikâyet, O-11 kitaplık, O-12 yazar, O-13 bildirim). */

// --- D2 okuma doğrulaması
export const ProgressBody = z.object({
  /** Bölümde ulaşılan en uzak nokta (yüzde). */
  scrollPct: z.number().int().min(0).max(100),
  /** Son bildirimden bu yana etkin (sekme açık ve görünür) saniye; tek seferde en çok 120. */
  activeSeconds: z.number().int().min(0).max(120),
});
export type ProgressBody = z.infer<typeof ProgressBody>;
export const ProgressResponse = z.object({
  /** Sunucu bu bölümü "gerçekten okundu" saydı mı. */
  verified: z.boolean(),
  /** Okuma bu hesap için kayda geçiyor mu (yazar kendi eserini okursa geçmez). */
  counted: z.boolean(),
});
export type ProgressResponse = z.infer<typeof ProgressResponse>;

// --- D3 oy
/** Oy formunun durumu: formun açık olup olmadığını ve kapalıysa nedenini söyler. */
export const VoteGate = z.enum([
  'open',
  'guest', // giriş ya da doğrulama gerekir
  'suspended',
  'own_work',
  'needs_read', // bölüm sonuna kadar okunmadı
  'closed', // oylama dönemi bitti
  'category_full', // kategori başına eser sınırı doldu
  'adults_only', // ilkokul düzeyi: yalnızca veli ve öğretmen
  'not_available', // Küçük Kalemler eseri: oy kapalı
  'judge', // hakem, o sezon yarışan esere oy veremez
]);
export type VoteGate = z.infer<typeof VoteGate>;

const Score = z.number().int().min(1).max(5);
export const VoteBody = z
  .object({
    theme: Score.optional(),
    thought: Score.optional(),
    recommend: Score.optional(),
    like: z.boolean().optional(),
  })
  .refine((v) => v.like === true || (v.theme && v.thought && v.recommend), {
    message: 'Üç soruyu da yanıtlayın.',
    path: ['theme'],
  });
export type VoteBody = z.infer<typeof VoteBody>;

export const VoteView = z.object({
  /** 10-13 yaşta yalnızca "beğendim". */
  mode: z.enum(['three', 'like']),
  gate: VoteGate,
  mine: z
    .object({
      theme: Score.nullable(),
      thought: Score.nullable(),
      recommend: Score.nullable(),
      like: z.boolean(),
      /** Oyu değiştirmenin son anı; geçtiyse null. */
      changeableUntil: IsoDateTime.nullable(),
    })
    .nullable(),
  /** gate = category_full: geri alınabilecek önceki oylar. */
  previous: z.array(
    z.object({ partId: Uuid, workId: Uuid, workTitle: z.string(), partNo: z.number().int() }),
  ),
  limit: z.number().int().nullable(),
});
export type VoteView = z.infer<typeof VoteView>;

// --- D4 yorum
export const CommentGate = z.enum([
  'open',
  'guest',
  'suspended',
  'own_work',
  'needs_read',
  'banned', // yorum hakkı kaldırıldı
  'not_available', // Küçük Kalemler eseri: yorum kapalı
  'judge',
  'guardian_off', // veli yorum yazmayı kapattı (V-02)
]);
export type CommentGate = z.infer<typeof CommentGate>;
export const COMMENT_MAX = 500;
const Aspect = z.string().trim().max(COMMENT_MAX, 'En fazla 500 karakter yazabilirsiniz.');
export const CommentBody = z
  .object({ liked: Aspect.optional(), improvable: Aspect.optional() })
  .refine((v) => Boolean(v.liked) || Boolean(v.improvable), {
    message: 'İki alandan en az birini doldurun.',
    path: ['liked'],
  });
export type CommentBody = z.infer<typeof CommentBody>;

export const CommentItem = z.object({
  id: Uuid,
  penName: z.string(),
  createdAt: IsoDate,
  liked: z.string().nullable(),
  improvable: z.string().nullable(),
  mine: z.boolean(),
  /** Yalnızca sahibine pending ve rejected görünür. */
  status: z.enum(['published', 'pending', 'rejected']),
  reason: z.string().nullable(),
  reply: z.object({ penName: z.string(), body: z.string(), createdAt: IsoDate }).nullable(),
});
export type CommentItem = z.infer<typeof CommentItem>;
export const CommentsPage = z.object({
  items: z.array(CommentItem),
  gate: CommentGate,
  bannedUntil: IsoDate.nullable(),
  /** Çocuğun eserinde yaşa uygun dil hatırlatması. */
  childWork: z.boolean(),
  maxChars: z.number().int(),
});
export type CommentsPage = z.infer<typeof CommentsPage>;

// --- D5 şikâyet ve engelleme
export const ReportSubject = z.enum(['part', 'comment', 'work', 'profile']);
export type ReportSubject = z.infer<typeof ReportSubject>;
export const ReportReason = z.enum([
  'harmful_content',
  'plagiarism',
  'wrong_level',
  'scripture_error',
  'personal_data',
  'harassment',
  'vote_fraud',
  'child_safety',
  'other',
]);
export type ReportReason = z.infer<typeof ReportReason>;
export const ReportBody = z
  .object({
    subjectType: ReportSubject,
    subjectId: Uuid,
    reason: ReportReason,
    detail: z.string().trim().max(2000).optional(),
  })
  .refine((v) => v.reason !== 'plagiarism' || Boolean(v.detail), {
    message: 'İntihal şikâyetinde asıl kaynağı yazın.',
    path: ['detail'],
  });
export type ReportBody = z.infer<typeof ReportBody>;
export const ReportContextQuery = z.object({ subjectType: ReportSubject, subjectId: Uuid });
export type ReportContextQuery = z.infer<typeof ReportContextQuery>;
export const ReportContext = z.object({
  title: z.string(),
  excerpt: z.string(),
  /** Vazgeçilirse ya da şikâyet gidince dönülecek ekran. */
  returnHref: z.string(),
  /** Daha önce şikâyet edildiyse önceki şikâyetin durumu. */
  previous: z
    .object({
      status: z.enum(['open', 'reviewing', 'actioned', 'dismissed']),
      createdAt: IsoDate,
    })
    .nullable(),
});
export type ReportContext = z.infer<typeof ReportContext>;

// --- D6 takip, okuma listesi, kitaplık (O-11)
export const LibraryItem = z.object({
  workId: Uuid,
  /** false: eser yayında değil (kaldırıldı ya da geri çekildi); başlık verilmez. */
  available: z.boolean(),
  title: z.string().nullable(),
  penName: z.string().nullable(),
  corner: Corner.nullable(),
  levelName: z.string().nullable(),
  /** Okumaya devam: açılacak bölüm. */
  partNo: z.number().int().nullable(),
  /** Oy verdiklerim: verilen oyun özeti. */
  vote: z
    .object({
      like: z.boolean(),
      theme: z.number().int().nullable(),
      thought: z.number().int().nullable(),
      recommend: z.number().int().nullable(),
    })
    .nullable(),
});
export type LibraryItem = z.infer<typeof LibraryItem>;
export const LibraryPage = z.object({
  continue: z.array(LibraryItem),
  following: z.array(LibraryItem),
  list: z.array(LibraryItem),
  voted: z.array(LibraryItem),
  /** Faz 2. */
  downloads: z.array(LibraryItem),
});
export type LibraryPage = z.infer<typeof LibraryPage>;

// --- O-12 yazar profili
export const AuthorPage = z.object({
  accountId: Uuid,
  penName: z.string(),
  /** 18 altında her zaman null. */
  bio: z.string().nullable(),
  titles: z.array(
    z.object({
      craft: z.string(),
      rank: z.enum(['candidate', 'producer', 'master']),
      title: z.string(),
    }),
  ),
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      corner: Corner,
      levelName: z.string(),
      status: z.enum(['ongoing', 'completed', 'incomplete']),
      parts: z.number().int(),
      top10Days: z.number().int(),
    }),
  ),
  awards: z.array(z.object({ title: z.string() })),
  isSelf: z.boolean(),
  /** Bakan, bu yazarın yorumlarını gizlemiş mi. */
  hidden: z.boolean(),
});
export type AuthorPage = z.infer<typeof AuthorPage>;

// --- O-10 arama
export const SearchQuery = z.object({
  q: z.string().trim().min(2, 'En az iki harf yazın.').max(100),
  corner: Corner.optional(),
  level: z.string().max(20).optional(),
  language: z.string().max(10).optional(),
  section: z.enum(['authors', 'everyone', 'little_pens']).optional(),
  status: z.enum(['ongoing', 'completed', 'incomplete']).optional(),
  season: z.coerce.number().int().min(2000).max(2200).optional(),
});
export type SearchQuery = z.infer<typeof SearchQuery>;
export const SearchResult = z.object({
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      penName: z.string(),
      synopsis: z.string().nullable(),
      corner: Corner,
      levelName: z.string(),
      status: z.enum(['ongoing', 'completed', 'incomplete']),
    }),
  ),
  authors: z.array(z.object({ penName: z.string(), works: z.number().int() })),
  resources: z.array(
    z.object({ id: Uuid, kind: z.string(), title: z.string(), excerpt: z.string() }),
  ),
  /** Sonuç yoksa gösterilecek öneriler. */
  suggestions: z.array(z.object({ workId: Uuid, title: z.string(), penName: z.string() })),
  seasons: z.array(z.object({ year: z.number().int(), name: z.string() })),
});
export type SearchResult = z.infer<typeof SearchResult>;

// --- O-13 bildirimler
export const NotificationItem = z.object({
  id: Uuid,
  kind: z.string(),
  /** Metni arayüz kurar: params tr.json'daki iletiye girer. */
  params: z.record(z.string(), z.string()),
  createdAt: IsoDateTime,
  read: z.boolean(),
  href: z.string().nullable(),
});
export type NotificationItem = z.infer<typeof NotificationItem>;
export const NotificationsPage = z.object({
  items: z.array(NotificationItem),
  unread: z.number().int(),
});
export type NotificationsPage = z.infer<typeof NotificationsPage>;
export const NotificationOpened = z.object({ href: z.string().nullable() });
export type NotificationOpened = z.infer<typeof NotificationOpened>;
