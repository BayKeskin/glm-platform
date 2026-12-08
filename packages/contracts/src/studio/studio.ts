import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';
import { GenreCode, LevelCode, Section } from '../taxonomy.js';

/** Dilim 4: yazar stüdyosu (S-01 … S-05, S-08). Kurallar ve süreler seasons.rules'tan gelir; burada yalnızca biçim vardır. */

export const StudioWorkStatus = z.enum([
  'draft',
  'active',
  'completed',
  'incomplete',
  'withdrawn',
  'removed',
  'disqualified',
]);
export type StudioWorkStatus = z.infer<typeof StudioWorkStatus>;

export const PartStatus = z.enum([
  'draft',
  'scheduled',
  'submitted',
  'screening',
  'in_review',
  'changes_requested',
  'at_board',
  'published',
  'rejected',
  'unpublished',
]);
export type PartStatus = z.infer<typeof PartStatus>;

/** Yazım dönemi: not_open (açılmadı ya da program dışı), writing, completion (yalnızca son bölümler), closed. */
export const StudioPhase = z.enum(['not_open', 'writing', 'completion', 'closed']);
export type StudioPhase = z.infer<typeof StudioPhase>;

export const SeasonInfo = z.object({
  name: z.string(),
  phase: StudioPhase,
  opensAt: IsoDateTime.nullable(),
  writingEndsAt: IsoDateTime.nullable(),
  completionEndsAt: IsoDateTime.nullable(),
  /** Bulunulan dönemin bitimine kalan gün; not_open ve closed'da null. */
  daysLeft: z.number().int().nullable(),
});
export type SeasonInfo = z.infer<typeof SeasonInfo>;

/** Üç gün kuralı ve ara hakkı özeti (bir eser için). */
export const Cadence = z.object({
  pace: z.enum(['daily', 'alternate']),
  /** Son gönderimden bu yana geçen gün; hiç gönderim yoksa null. */
  daysSinceLast: z.number().int().nullable(),
  /** Listeden çıkmadan önce kalan boş gün. 0 ise eser listeden çıkmıştır. */
  daysLeft: z.number().int().nullable(),
  delisted: z.boolean(),
  breakLimit: z.number().int(),
  /** Bu hafta kullanılan ara (boş gün) sayısı. */
  breakUsed: z.number().int(),
  /** Ara hakkını aşan boş gün: süreklilik puanı düşer. */
  overBreak: z.boolean(),
});
export type Cadence = z.infer<typeof Cadence>;

export const StartBlock = z.enum(['suspended', 'banned']);

export const StudioHome = z.object({
  season: SeasonInfo.nullable(),
  /** İlk girişte kullanıcı dalında Aday olur; ekran karşılama gösterir. */
  firstVisit: z.boolean(),
  ranks: z.array(z.object({ craft: z.string(), title: z.string() })),
  start: z.object({
    allowed: z.boolean(),
    blocked: StartBlock.nullable(),
    /** Bölümlü ve tek parça katılım hakları dolu: yeni eser yalnızca yarışma dışı açılır. */
    limitFull: z.boolean(),
  }),
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      genre: GenreCode,
      status: StudioWorkStatus,
      partCount: z.number().int(),
      lastPartNo: z.number().int().nullable(),
      /** Bekleyen iş: düzeltme isteği, denetimde, zamanlanmış, taslak. */
      pending: z.enum(['changes_requested', 'in_review', 'scheduled', 'draft']).nullable(),
      pendingPartNo: z.number().int().nullable(),
      cadence: Cadence.nullable(),
    }),
  ),
  todos: z.array(
    z.object({
      kind: z.enum(['changes_requested', 'write_today']),
      workId: Uuid,
      workTitle: z.string(),
      partNo: z.number().int(),
    }),
  ),
  yesterday: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      /** Dünkü günlük listedeki sırası; listede değilse null. */
      rank: z.number().int().nullable(),
      listed: z.boolean(),
    }),
  ),
  theme: z.object({ title: z.string() }).nullable(),
});
export type StudioHome = z.infer<typeof StudioHome>;

// ------------------------------------------------------------------ S-02 sihirbaz
export const WizardGenre = z.object({
  code: GenreCode,
  craftCode: z.string(),
  serial: z.boolean(),
  minWords: z.number().int().nullable(),
  maxWords: z.number().int().nullable(),
  maxLines: z.number().int().nullable(),
  maxPieces: z.number().int().nullable(),
  minPartWords: z.number().int().nullable(),
  editorMode: z.string(),
});

export const WizardOptions = z.object({
  season: SeasonInfo.nullable(),
  age: z.number().int(),
  /** Hesap "yarışma dışı" işaretliyse eser kendiliğinden yarışma dışı açılır. */
  accountNoncompeting: z.boolean(),
  sections: z.array(
    z.object({
      code: z.enum(['authors', 'everyone']),
      open: z.boolean(),
      /** no_acceptance: Yazarlar Bölümü'ne kabul yok (başvuru), closed: bu yıl açık değil. */
      reason: z.enum(['no_acceptance', 'closed']).nullable(),
    }),
  ),
  genres: z.array(WizardGenre),
  levels: z.array(
    z.object({
      code: LevelCode,
      allowed: z.boolean(),
      contentRules: z.string().nullable(),
    }),
  ),
  languages: z.array(z.object({ code: z.string(), name: z.string() })),
  /** Sezonun açık kategorileri: tür × düzey × bölüm × dil. Dışındaki seçim "bu yıl açık değil". */
  openCategories: z.array(
    z.object({ genre: GenreCode, level: LevelCode, section: Section, language: z.string() }),
  ),
  limits: z.object({ serialFull: z.boolean(), singleFull: z.boolean() }),
  /** 14-17 yaş yayın sıklığını seçer. */
  paceChoice: z.boolean(),
  /** 10-13 yaşta hikâyede haftalık bölüm sınırı. */
  weeklyLimit: z.number().int().nullable(),
  /** Metinleri hazır mı: yayın izni ve şartname. Değilse eser açılamaz. */
  documents: z.object({ license: z.string().nullable(), rules: z.string().nullable() }),
  descriptionMaxWords: z.number().int(),
  titleMaxLength: z.number().int(),
});
export type WizardOptions = z.infer<typeof WizardOptions>;

const words = (s: string) => s.trim().split(/\s+/).filter(Boolean).length;

export const CreateWorkBody = z.object({
  section: z.enum(['authors', 'everyone']),
  genre: GenreCode,
  level: LevelCode,
  language: z.string().min(2).max(8),
  title: z
    .string()
    .trim()
    .min(1, 'Eser adı gerekli.')
    .max(80, 'Eser adı en fazla 80 karakter olabilir.'),
  synopsis: z
    .string()
    .trim()
    .min(1, 'Tanıtım gerekli.')
    .refine((s) => words(s) <= 100, 'Tanıtım en fazla 100 kelime olabilir.'),
  estimatedParts: z.number().int().min(1).max(60).nullable().default(null),
  pace: z.enum(['daily', 'alternate']).default('daily'),
  aiSpellcheck: z.boolean().default(false),
  aiIdeation: z.boolean().default(false),
  aiOther: z.boolean().default(false),
  /** Metnin büyük ölçüde yapay zekâyla üretildiği beyanı; eser kabul edilmez. */
  aiGenerated: z.boolean().default(false),
  aiDetail: z.string().trim().max(1000).optional(),
  priorAward: z.boolean().default(false),
  originalConfirmed: z.literal(true, { error: 'Özgünlük beyanı gerekli.' }),
  licenseConsent: z.literal(true, { error: 'Yayın izni gerekli.' }),
  rulesConsent: z.literal(true, { error: 'Yarışma şartnamesi onayı gerekli.' }),
  questionReuse: z.boolean().default(false),
  /** Katılım sınırı dolu ya da yarışma dışı yazmak isteyen. */
  noncompeting: z.boolean().default(false),
});
export type CreateWorkBody = z.infer<typeof CreateWorkBody>;
export const CreateWorkResponse = z.object({ workId: Uuid });
export type CreateWorkResponse = z.infer<typeof CreateWorkResponse>;

// ------------------------------------------------------------------ S-03 eser yönetimi
export const NoncompetingReason = z.enum([
  'account',
  'prior_award',
  'limit',
  'out_of_program',
  'incomplete',
  'chosen',
]);
export type NoncompetingReason = z.infer<typeof NoncompetingReason>;

export const PartRow = z.object({
  partNo: z.number().int(),
  title: z.string().nullable(),
  status: PartStatus,
  submittedAt: IsoDateTime.nullable(),
  publishedAt: IsoDateTime.nullable(),
  scheduledFor: IsoDateTime.nullable(),
  words: z.number().int(),
  reads: z.number().int(),
  likes: z.number().int(),
});
export type PartRow = z.infer<typeof PartRow>;

export const AiDeclaration = z.object({
  none: z.boolean(),
  spellcheck: z.boolean(),
  ideation: z.boolean(),
  other: z.boolean(),
  detail: z.string().nullable(),
  declaredAt: IsoDateTime,
  updatedAt: IsoDateTime,
});
export type AiDeclaration = z.infer<typeof AiDeclaration>;

export const StudioWork = z.object({
  workId: Uuid,
  title: z.string(),
  synopsis: z.string().nullable(),
  /** Yayından sonra değiştirilen tanıtım: bir sonraki bölüm yayımlanınca okura geçer. */
  pendingSynopsis: z.string().nullable(),
  genre: GenreCode,
  level: LevelCode,
  section: Section,
  language: z.string(),
  status: StudioWorkStatus,
  serial: z.boolean(),
  estimatedParts: z.number().int().nullable(),
  pace: z.enum(['daily', 'alternate']),
  noncompeting: z.boolean(),
  noncompetingReason: NoncompetingReason.nullable(),
  /** İlk gönderimden sonra ad, tür, düzey ve bölüm kilitlidir. */
  locked: z.boolean(),
  listed: z.boolean(),
  cadence: Cadence.nullable(),
  season: SeasonInfo.nullable(),
  ai: AiDeclaration,
  licenses: z.array(z.object({ kind: z.string(), grantedAt: IsoDateTime })),
  /** Düzey editör tarafından değiştirildiyse yeni düzey ve gerekçe. */
  levelChange: z.object({ to: LevelCode, reason: z.string().nullable() }).nullable(),
  /** Yeni bölüm eklenebilir mi ve bir sonraki numara. */
  canAddPart: z.boolean(),
  nextPartNo: z.number().int(),
  parts: z.array(PartRow),
});
export type StudioWork = z.infer<typeof StudioWork>;

export const PatchWorkBody = z
  .object({
    synopsis: z
      .string()
      .trim()
      .min(1)
      .refine((s) => words(s) <= 100, 'Tanıtım en fazla 100 kelime olabilir.'),
    estimatedParts: z.number().int().min(1).max(60).nullable(),
    aiSpellcheck: z.boolean(),
    aiIdeation: z.boolean(),
    aiOther: z.boolean(),
    aiGenerated: z.boolean(),
    aiDetail: z.string().trim().max(1000).nullable(),
  })
  .partial();
export type PatchWorkBody = z.infer<typeof PatchWorkBody>;

// ------------------------------------------------------------------ S-04 editör
export const EditorLimits = z.object({
  minWords: z.number().int().nullable(),
  maxWords: z.number().int().nullable(),
  maxLines: z.number().int().nullable(),
  /** Bölümlü türlerde günlük listeye sayılma alt sınırı (300 kelime). */
  listMinWords: z.number().int().nullable(),
});

export const EditorState = z.object({
  workId: Uuid,
  workTitle: z.string(),
  genre: GenreCode,
  mode: z.enum(['prose', 'poetry']),
  partNo: z.number().int(),
  title: z.string().nullable(),
  status: PartStatus.nullable(), // henüz kaydedilmemiş yeni bölümde null
  /** Gönderilmiş bölüm salt okunurdur. */
  readOnly: z.boolean(),
  text: z.string(),
  version: z.number().int(),
  savedAt: IsoDateTime.nullable(),
  limits: EditorLimits,
  titleMaxLength: z.number().int(),
  /** Düzeltme istendiyse editörün yazara notu (editörün kimliği gösterilmez). */
  editorNote: z.string().nullable(),
  side: z.object({
    theme: z.object({ title: z.string(), body: z.string() }).nullable(),
    guide: z.array(z.object({ title: z.string(), body: z.string() })),
    previousEnd: z.string().nullable(),
  }),
  revisions: z.array(
    z.object({
      revisionNo: z.number().int(),
      kind: z.string(),
      createdAt: IsoDateTime,
      wordCount: z.number().int(),
    }),
  ),
  canDelete: z.boolean(),
});
export type EditorState = z.infer<typeof EditorState>;

export const SaveDraftBody = z.object({
  title: z
    .string()
    .trim()
    .max(80, 'Bölüm başlığı en fazla 80 karakter olabilir.')
    .nullable()
    .default(null),
  text: z.string().max(400_000, 'Metin çok uzun.'),
  /** İstemcinin bildiği taslak sürümü; yeni bölümde 0. */
  baseVersion: z.number().int().min(0),
});
export type SaveDraftBody = z.infer<typeof SaveDraftBody>;

export const SaveDraftResponse = z.object({
  version: z.number().int(),
  savedAt: IsoDateTime,
  words: z.number().int(),
  lines: z.number().int(),
});
export type SaveDraftResponse = z.infer<typeof SaveDraftResponse>;

export const ScriptureQuery = z.object({
  q: z.string().trim().min(2).max(80),
  language: z.string().default('tr'),
});
export type ScriptureQuery = z.infer<typeof ScriptureQuery>;
export const ScriptureHit = z.object({
  id: Uuid,
  kind: z.enum(['quran', 'hadith']),
  ref: z.string(),
  text: z.string(),
  translation: z.string().nullable(),
});
export const ScriptureResults = z.object({ items: z.array(ScriptureHit) });
export type ScriptureResults = z.infer<typeof ScriptureResults>;

// ------------------------------------------------------------------ S-05 gönderim onayı
export const SubmitBlocker = z.enum([
  'not_editable',
  'empty',
  'too_short',
  'too_long',
  'too_many_lines',
  'phase_not_open',
  'phase_closed',
  'out_of_program',
  'suspended',
  'banned',
  'weekly_limit',
  'previous_rejected',
  'work_closed',
  'final_required',
]);
export type SubmitBlocker = z.infer<typeof SubmitBlocker>;

export const SubmitCheck = z.object({
  workId: Uuid,
  workTitle: z.string(),
  partNo: z.number().int(),
  words: z.number().int(),
  /** Günlük listeye sayılır mı (300 kelime ve üstü; tek parça türlerde her zaman). */
  countsToList: z.boolean(),
  listMinWords: z.number().int().nullable(),
  serial: z.boolean(),
  /** Tamamlama döneminde "son bölüm" zorunlu; tek parça eserde kendiliğinden. */
  finalRequired: z.boolean(),
  isFinal: z.boolean(),
  review: z.object({ targetHours: z.number(), dueHours: z.number() }),
  typoFixHours: z.number(),
  blocker: SubmitBlocker.nullable(),
  /** Sonraki gönderim hakkı (haftalık sınır dolduysa). */
  nextAvailableAt: IsoDateTime.nullable(),
  /** Bugün bu eserden bölüm gönderildi: yalnızca zamanlama. */
  scheduleOnly: z.boolean(),
  today: z.object({ sent: z.boolean() }),
  week: z.object({ used: z.number().int(), limit: z.number().int().nullable() }),
  /** Zamanlama için en erken ve en geç an. */
  earliest: IsoDateTime.nullable(),
  latest: IsoDateTime.nullable(),
  timezone: z.string(),
  scheduledFor: IsoDateTime.nullable(),
});
export type SubmitCheck = z.infer<typeof SubmitCheck>;

export const SubmitBody = z.object({
  scheduledFor: IsoDateTime.optional(),
  isFinal: z.boolean().default(false),
  confirmFinal: z.boolean().default(false),
  authorConfirmed: z.literal(true, { error: 'Bölümü sizin yazdığınızı onaylamalısınız.' }),
});
export type SubmitBody = z.infer<typeof SubmitBody>;
export const SubmitResponse = z.object({
  status: z.enum(['submitted', 'scheduled']),
  scheduledFor: IsoDateTime.nullable(),
});
export type SubmitResponse = z.infer<typeof SubmitResponse>;

export const ScheduleBody = z.object({ scheduledFor: IsoDateTime });
export type ScheduleBody = z.infer<typeof ScheduleBody>;

// ------------------------------------------------------------------ S-08 takvim
export const CalendarDay = z.object({
  date: IsoDate,
  /** before: eser henüz başlamadan önceki gün; boş gün sayılmaz. */
  kind: z.enum(['published', 'review', 'scheduled', 'empty', 'excluded', 'future', 'before']),
  partNo: z.number().int().nullable(),
  /** Dönem içinde boş kalan ve ara hakkına ya da kaçırmaya sayılan gün. */
  missed: z.boolean(),
  today: z.boolean(),
});

export const WorkCalendar = z.object({
  workId: Uuid,
  title: z.string(),
  status: StudioWorkStatus,
  today: IsoDate,
  timezone: z.string(),
  season: SeasonInfo.nullable(),
  startsOn: IsoDate.nullable(),
  endsOn: IsoDate.nullable(),
  days: z.array(CalendarDay),
  weekStart: IsoDate,
  weekEnd: IsoDate,
  cadence: Cadence.nullable(),
  /** Liste dışıysa nedeni: üç gün kuralı ya da başka. */
  delistReason: z.enum(['three_day', 'other']).nullable(),
  excluded: z.array(z.object({ date: IsoDate, reason: z.string() })),
  scheduled: z.array(z.object({ partNo: z.number().int(), scheduledFor: IsoDateTime })),
  /** Boş güne yazılacak bir sonraki bölüm numarası; yeni bölüm eklenemiyorsa null. */
  nextPartNo: z.number().int().nullable(),
});
export type WorkCalendar = z.infer<typeof WorkCalendar>;
