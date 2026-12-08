import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';
import { GenreCode, LevelCode, Section } from '../taxonomy.js';
import { StaffRole } from '../viewer.js';

/**
 * Dilim 8: yönetim paneli. K-01 (ana sayfa), K-02 (sezon), K-03 (tema), K-04 (kategoriler),
 * K-05 (kurallar), K-06 (roller), K-08 (liste denetimi), K-17 (hukuki metinler), K-19 (kaynaklar).
 * Kurallar (süreler, eşikler, ağırlıklar) veritabanından gelir; bu şemalar yalnızca biçimi doğrular.
 */

export const SeasonStatus = z.enum([
  'draft',
  'announced',
  'writing',
  'completion',
  'reading',
  'judging',
  'results',
  'archived',
]);
export type SeasonStatus = z.infer<typeof SeasonStatus>;

const Name = z.string().trim().min(1).max(120);
const Reason = z.string().trim().min(5).max(500);

// ------------------------------------------------------------------ K-01
export const AlertKind = z.enum([
  'overdue',
  'empty_category',
  'fraud',
  'safeguarding',
  'safeguarding_overdue',
  'data_deadline',
  'ai_budget',
  'list_failed',
]);
export type AlertKind = z.infer<typeof AlertKind>;

export const Dashboard = z.object({
  /** Yalnızca koruma ya da hukuk görevlisi: günün sayıları ve kuyruk gizlenir. */
  limited: z.boolean(),
  season: z
    .object({
      id: Uuid,
      name: z.string(),
      status: SeasonStatus,
      nextStatus: SeasonStatus.nullable(),
      nextAt: IsoDateTime.nullable(),
    })
    .nullable(),
  today: z
    .object({
      newAccounts: z.number().int(),
      incomingParts: z.number().int(),
      publishedParts: z.number().int(),
      activeReaders: z.number().int(),
    })
    .nullable(),
  queue: z.object({ waiting: z.number().int(), overdue: z.number().int() }).nullable(),
  /** Koruma vakalarının yalnızca sayısı; ayrıntı koruma sorumlusundadır. */
  safeguardingOpen: z.number().int(),
  alerts: z.array(z.object({ kind: AlertKind, count: z.number().int().positive() })),
  recent: z.array(
    z.object({
      at: IsoDateTime,
      actor: z.string(),
      action: z.string(),
      reason: z.string().nullable(),
    }),
  ),
});
export type Dashboard = z.infer<typeof Dashboard>;

// ------------------------------------------------------------------ K-02
export const SeasonDates = z.object({
  announceAt: IsoDateTime.nullable(),
  writingStartsAt: IsoDateTime.nullable(),
  writingEndsAt: IsoDateTime.nullable(),
  completionEndsAt: IsoDateTime.nullable(),
  readingEndsAt: IsoDateTime.nullable(),
  judgingEndsAt: IsoDateTime.nullable(),
  resultsAt: IsoDateTime.nullable(),
});
export type SeasonDates = z.infer<typeof SeasonDates>;

export const ProgramInfo = z.object({
  id: Uuid,
  slug: z.string(),
  name: z.record(z.string(), z.string()),
  organizer: z.string(),
  regionCode: z.string().nullable(),
  defaultLanguage: z.string(),
  timezone: z.string(),
});
export type ProgramInfo = z.infer<typeof ProgramInfo>;

export const ProgramBody = z.object({
  name: z.record(z.string(), Name).refine((n) => Object.keys(n).length > 0),
  organizer: Name,
  regionCode: z.string().length(2).nullable(),
  defaultLanguage: z.string().min(2).max(8),
  timezone: z.string().min(3).max(64),
});
export type ProgramBody = z.infer<typeof ProgramBody>;

export const BlockerCode = z.enum([
  'theme_unapproved',
  'category_without_editor',
  'no_open_category',
  'judging_round_open',
  'no_backup_safeguarding',
  'dates_missing',
  'previous_season_active',
  'no_formula',
]);
export type BlockerCode = z.infer<typeof BlockerCode>;

export const ExtensionField = z.enum([
  'writing_ends_at',
  'completion_ends_at',
  'reading_ends_at',
  'judging_ends_at',
  'results_at',
]);
export type ExtensionField = z.infer<typeof ExtensionField>;

export const SeasonExtension = z.object({
  id: Uuid,
  field: ExtensionField,
  oldValue: IsoDateTime,
  newValue: IsoDateTime,
  reason: z.string(),
  proposedBy: z.string(),
  approvedBy: z.string().nullable(),
  status: z.enum(['pending', 'approved', 'cancelled']),
  /** Bu hesap onaylayabilir mi (öneren değil, Üstad ya da koordinatör). */
  canApprove: z.boolean(),
});
export type SeasonExtension = z.infer<typeof SeasonExtension>;

export const SeasonDetail = z.object({
  id: Uuid,
  year: z.number().int(),
  name: z.record(z.string(), z.string()),
  status: SeasonStatus,
  appealDays: z.number().int(),
  rulesLocked: z.boolean(),
  dates: SeasonDates,
  nextStatus: SeasonStatus.nullable(),
  blockers: z.array(BlockerCode),
  extensions: z.array(SeasonExtension),
  canCancel: z.boolean(),
});
export type SeasonDetail = z.infer<typeof SeasonDetail>;

export const SeasonsPage = z.object({
  program: ProgramInfo,
  seasons: z.array(
    z.object({ id: Uuid, year: z.number().int(), name: z.string(), status: SeasonStatus }),
  ),
  selected: SeasonDetail.nullable(),
  /** Programı ve sezonu yalnızca koordinatör değiştirir; Üstad okur ve uzatmayı onaylar. */
  canEdit: z.boolean(),
});
export type SeasonsPage = z.infer<typeof SeasonsPage>;

export const SeasonBody = z.object({
  year: z.number().int().min(2025).max(2100),
  name: z.record(z.string(), Name).refine((n) => Object.keys(n).length > 0),
  appealDays: z.number().int().min(1).max(60),
  dates: SeasonDates,
});
export type SeasonBody = z.infer<typeof SeasonBody>;

export const SeasonSelectQuery = z.object({ season: Uuid.optional() });
export type SeasonSelectQuery = z.infer<typeof SeasonSelectQuery>;

/**
 * `from`: istemcinin ekranda gördüğü dönem. Sunucu, sezon hâlâ bu dönemdeyse geçirir; çift tıklama ya da
 * eşzamanlı iki istek sezonu iki dönem ilerletemez.
 */
export const AdvanceBody = z.object({ confirm: z.literal(true), from: SeasonStatus });
export type AdvanceBody = z.infer<typeof AdvanceBody>;

export const ExtendBody = z.object({
  field: ExtensionField,
  newValue: IsoDateTime,
  reason: Reason,
});
export type ExtendBody = z.infer<typeof ExtendBody>;

export const CancelSeasonBody = z.object({ reason: Reason, confirm: z.literal(true) });
export type CancelSeasonBody = z.infer<typeof CancelSeasonBody>;

export const SeasonCreated = z.object({ id: Uuid });
export type SeasonCreated = z.infer<typeof SeasonCreated>;

// ------------------------------------------------------------------ K-03
export const AdminThemeResourceKind = z.enum([
  'verse',
  'hadith',
  'writing_guide',
  'sample_text',
  'sample_question',
  'common_mistakes',
]);
export type AdminThemeResourceKind = z.infer<typeof AdminThemeResourceKind>;

export const AdminThemeResource = z.object({
  id: Uuid,
  kind: AdminThemeResourceKind,
  title: z.string(),
  body: z.string(),
  genreCode: GenreCode.nullable(),
  levelCode: LevelCode.nullable(),
  sortOrder: z.number().int(),
});
export type AdminThemeResource = z.infer<typeof AdminThemeResource>;

export const AdminTheme = z.object({
  language: z.string(),
  title: z.string(),
  body: z.string(),
  status: z.enum(['draft', 'review', 'approved']),
  approvedBy: z.string().nullable(),
  approvedAt: IsoDateTime.nullable(),
  resources: z.array(AdminThemeResource),
});
export type AdminTheme = z.infer<typeof AdminTheme>;

export const ThemeAdminPage = z.object({
  seasonId: Uuid,
  seasonStatus: SeasonStatus,
  defaultLanguage: z.string(),
  /** Her açık içerik dili için bir giriş; henüz yazılmamışsa title ve body boştur. */
  themes: z.array(AdminTheme),
  canEdit: z.boolean(),
  /** İlmî ekip: tema ve kaynak onayı. */
  canApprove: z.boolean(),
});
export type ThemeAdminPage = z.infer<typeof ThemeAdminPage>;

export const ThemeBody = z.object({
  title: Name,
  body: z.string().trim().min(10).max(8000),
});
export type ThemeBody = z.infer<typeof ThemeBody>;

export const ThemeResourceBody = z.object({
  language: z.string().min(2).max(8),
  kind: AdminThemeResourceKind,
  title: Name,
  body: z.string().trim().min(1).max(8000),
  genreCode: GenreCode.nullable(),
  levelCode: LevelCode.nullable(),
  sortOrder: z.number().int().min(0).max(999),
});
export type ThemeResourceBody = z.infer<typeof ThemeResourceBody>;

// ------------------------------------------------------------------ K-04
export const MissingExpert = z.enum(['editor', 'pedagogy', 'theology']);
export type MissingExpert = z.infer<typeof MissingExpert>;

export const AdminCategory = z.object({
  id: Uuid,
  genreCode: GenreCode,
  levelCode: LevelCode,
  section: Section,
  languageCode: z.string(),
  isOpen: z.boolean(),
  judgeWeight: z.number(),
  readerWeight: z.number(),
  minVotes: z.number().int(),
  maxVotesPerReader: z.number().int().nullable(),
  publicRanking: z.boolean(),
  workCount: z.number().int(),
  editorCount: z.number().int(),
  missing: z.array(MissingExpert),
  canClose: z.boolean(),
});
export type AdminCategory = z.infer<typeof AdminCategory>;

export const CategoriesPage = z.object({
  seasonId: Uuid,
  seasonStatus: SeasonStatus,
  items: z.array(AdminCategory),
  canEdit: z.boolean(),
});
export type CategoriesPage = z.infer<typeof CategoriesPage>;

export const CategoryBody = z.object({
  isOpen: z.boolean(),
  judgeWeight: z.number().min(0).max(1),
  readerWeight: z.number().min(0).max(1),
  minVotes: z.number().int().min(0).max(1000),
  maxVotesPerReader: z.number().int().min(1).max(100).nullable(),
  publicRanking: z.boolean(),
});
export type CategoryBody = z.infer<typeof CategoryBody>;

export const NewCategoryBody = z.object({
  genreCode: GenreCode,
  levelCode: LevelCode,
  section: Section,
  languageCode: z.string().min(2).max(8),
});
export type NewCategoryBody = z.infer<typeof NewCategoryBody>;

// ------------------------------------------------------------------ K-05
const Hours = z.number().int().min(1).max(720);
const Count = z.number().int().min(0).max(100);

export const RulesBody = z.object({
  weeklyBreak: Count,
  maxMissedDays: z.number().int().min(1).max(30),
  minPartWords: z.number().int().min(0).max(5000),
  childWeeklyParts: Count,
  childUntilAge: z.number().int().min(6).max(18),
  typoFixHours: Hours,
  reviewTargetHours: Hours,
  reviewDueHours: Hours,
  participationSerial: Count,
  participationSingle: Count,
  consistencyBonusPct: z.number().min(0).max(50),
  judgeDivergence: z.number().min(0).max(100),
});
export type RulesBody = z.infer<typeof RulesBody>;

export const FormulaBody = z.object({
  wVerifiedReads: z.number().min(0).max(1),
  wVotes: z.number().min(0).max(1),
  wContinuation: z.number().min(0).max(1),
  wConsistency: z.number().min(0).max(1),
  lookbackDays: z.number().int().min(1).max(60),
  likeWeight: z.number().min(0).max(1),
});
export type FormulaBody = z.infer<typeof FormulaBody>;

export const RulesPage = z.object({
  seasonId: Uuid,
  seasonYear: z.number().int(),
  seasonStatus: SeasonStatus,
  locked: z.boolean(),
  lockedAt: IsoDateTime.nullable(),
  rules: RulesBody,
  formula: FormulaBody,
  previous: z.object({ year: z.number().int(), rules: RulesBody, formula: FormulaBody }).nullable(),
  canEdit: z.boolean(),
});
export type RulesPage = z.infer<typeof RulesPage>;

export const SaveRulesBody = z.object({ rules: RulesBody, formula: FormulaBody });
export type SaveRulesBody = z.infer<typeof SaveRulesBody>;

export const LockRulesBody = z.object({ confirm: z.literal(true) });
export type LockRulesBody = z.infer<typeof LockRulesBody>;

/** Kamuya açık açıklama: okurun göreceği düz cümleler. */
export const RulesPreview = z.object({ lines: z.array(z.string()) });
export type RulesPreview = z.infer<typeof RulesPreview>;

// ------------------------------------------------------------------ K-06
export const StaffItem = z.object({
  id: Uuid,
  accountId: Uuid,
  penName: z.string(),
  role: StaffRole,
  languageCode: z.string().nullable(),
  craftCode: z.string().nullable(),
  seasonYear: z.number().int().nullable(),
  specialties: z.array(z.string()),
  validFrom: IsoDateTime,
  validUntil: IsoDateTime.nullable(),
  twoFactor: z.boolean(),
  noncompeting: z.boolean(),
});
export type StaffItem = z.infer<typeof StaffItem>;

export const PendingVerification = z.object({
  kind: z.enum(['teacher', 'institution']),
  id: z.string(),
  name: z.string(),
  who: z.string().nullable(),
});
export type PendingVerification = z.infer<typeof PendingVerification>;

export const RolesPage = z.object({
  items: z.array(StaffItem),
  pending: z.array(PendingVerification),
  canGrantUstad: z.boolean(),
  /** Görev verilebilecek açık sezon (varsa). */
  seasonId: Uuid.nullable(),
});
export type RolesPage = z.infer<typeof RolesPage>;

export const GrantRoleBody = z.object({
  penName: z.string().trim().min(2).max(60),
  role: StaffRole,
  languageCode: z.string().min(2).max(8).nullable(),
  craftCode: z.string().max(40).nullable(),
  specialties: z.array(z.string().trim().min(2).max(40)).max(8),
  seasonScoped: z.boolean(),
  validUntil: IsoDateTime.nullable(),
  /** Kişinin yarışan eseri varsa: eseri yarışma dışına almayı onaylar. */
  moveWorksOutOfContest: z.boolean(),
});
export type GrantRoleBody = z.infer<typeof GrantRoleBody>;

export const RevokeRoleBody = z.object({ reason: Reason });
export type RevokeRoleBody = z.infer<typeof RevokeRoleBody>;

export const RoleVerifyBody = z.object({
  kind: z.enum(['teacher', 'institution']),
  id: z.string(),
});
export type RoleVerifyBody = z.infer<typeof RoleVerifyBody>;

export const NoncompetingBody = z.object({
  penName: z.string().trim().min(2).max(60),
  reason: Reason,
});
export type NoncompetingBody = z.infer<typeof NoncompetingBody>;

// ------------------------------------------------------------------ K-08
export const ListKindAdmin = z.enum(['top10', 'new_works', 'readers_discovery']);
export type ListKindAdmin = z.infer<typeof ListKindAdmin>;

export const ListEntryAudit = z.object({
  rank: z.number().int(),
  workId: Uuid,
  title: z.string(),
  penName: z.string(),
  score: z.number().nullable(),
  read: z.number().nullable(),
  vote: z.number().nullable(),
  continuation: z.number().nullable(),
  consistency: z.number().nullable(),
  /** Girdiler: oy sayısı, okur toplamı, kaçırılan gün gibi; yeniden hesabın dayanağı. */
  inputs: z.record(z.string(), z.union([z.number(), z.string(), z.boolean(), z.null()])),
});
export type ListEntryAudit = z.infer<typeof ListEntryAudit>;

export const FlagItem = z.object({
  id: Uuid,
  signal: z.enum([
    'same_device',
    'same_network',
    'burst',
    'too_fast',
    'campaign',
    'automation',
    'report',
  ]),
  score: z.number().nullable(),
  workId: Uuid.nullable(),
  workTitle: z.string().nullable(),
  subjectType: z.enum(['vote', 'account', 'work', 'reading']),
  /** Kanıt: aynı cihazdaki hesap sayısı, oy zamanları, okuma süreleri. */
  evidence: z.record(z.string(), z.unknown()),
  status: z.enum(['open', 'confirmed', 'cleared']),
  authorInvolved: z.boolean().nullable(),
  note: z.string().nullable(),
  createdAt: IsoDateTime,
});
export type FlagItem = z.infer<typeof FlagItem>;

export const AuditedList = z.object({
  id: Uuid,
  categoryId: Uuid,
  category: z.string(),
  kind: ListKindAdmin,
  revision: z.number().int(),
  correctionReason: z.string().nullable(),
  publishedAt: IsoDateTime.nullable(),
  entries: z.array(ListEntryAudit),
  recompute: z
    .object({
      id: Uuid,
      differs: z.boolean(),
      entries: z.array(z.object({ rank: z.number().int(), workId: Uuid, title: z.string() })),
    })
    .nullable(),
});
export type AuditedList = z.infer<typeof AuditedList>;

export const ListAuditQuery = z.object({ date: IsoDate.optional() });
export type ListAuditQuery = z.infer<typeof ListAuditQuery>;

export const ListAudit = z.object({
  date: IsoDate,
  run: z
    .object({
      status: z.enum(['running', 'done', 'failed']),
      attempts: z.number().int(),
      error: z.string().nullable(),
    })
    .nullable(),
  lists: z.array(AuditedList),
  flags: z.array(FlagItem),
  excludedDays: z.array(z.object({ date: IsoDate, reason: z.string() })),
  /** Formül sürümü ve kilit durumu: listede elle sıralama ya da puan girişi yoktur. */
  formulaVersion: z.number().int().nullable(),
  seasonId: Uuid.nullable(),
});
export type ListAudit = z.infer<typeof ListAudit>;

export const FlagResultBody = z.object({
  result: z.enum(['cleared', 'confirmed']),
  authorInvolved: z.boolean(),
  note: z.string().trim().min(5).max(1000),
});
export type FlagResultBody = z.infer<typeof FlagResultBody>;

export const RecomputePublishBody = z.object({ reason: Reason });
export type RecomputePublishBody = z.infer<typeof RecomputePublishBody>;

export const ExcludeDayBody = z.object({ date: IsoDate, reason: Reason });
export type ExcludeDayBody = z.infer<typeof ExcludeDayBody>;

export const RerunBody = z.object({ date: IsoDate });
export type RerunBody = z.infer<typeof RerunBody>;

export const Recomputed = z.object({ recomputeId: Uuid, differs: z.boolean() });
export type Recomputed = z.infer<typeof Recomputed>;

// ------------------------------------------------------------------ K-17
export const LegalKind = z.enum([
  'terms',
  'privacy_notice',
  'contest_rules',
  'content_license',
  'anthology_license',
  'guardian_consent',
  'public_name_consent',
  'translation_license',
  'data_transfer_notice',
  'conflict_declaration',
]);
export type LegalKind = z.infer<typeof LegalKind>;

export const LegalDraft = z.object({
  id: Uuid,
  kind: LegalKind,
  version: z.string(),
  languageCode: z.string(),
  regionCode: z.string().nullable(),
  title: z.string(),
  body: z.string(),
  effectiveFrom: IsoDateTime,
  changeSummary: z.string(),
});
export type LegalDraft = z.infer<typeof LegalDraft>;

export const LegalPage = z.object({
  documents: z.array(
    z.object({
      id: Uuid,
      kind: LegalKind,
      version: z.string(),
      languageCode: z.string(),
      regionCode: z.string().nullable(),
      title: z.string(),
      effectiveFrom: IsoDateTime,
      changeSummary: z.string().nullable(),
      /** Etkin hesapların onaylayan oranı (0-100); yürürlüğe girmemişse null. */
      acceptedPct: z.number().nullable(),
    }),
  ),
  drafts: z.array(LegalDraft),
  /** Sezon sürerken yarışma şartnamesi yayımlamak uyarı ister. */
  seasonInProgress: z.boolean(),
  canEdit: z.boolean(),
});
export type LegalPage = z.infer<typeof LegalPage>;

export const LegalDraftBody = z.object({
  id: Uuid.nullable(),
  kind: LegalKind,
  version: z.string().trim().min(1).max(20),
  languageCode: z.string().min(2).max(8),
  regionCode: z.string().length(2).nullable(),
  title: Name,
  body: z.string().trim().min(20).max(60_000),
  effectiveFrom: IsoDateTime,
  changeSummary: z.string().trim().min(5).max(1000),
});
export type LegalDraftBody = z.infer<typeof LegalDraftBody>;

export const LegalPublishBody = z.object({
  /** Sezon içinde şartname değişikliği: katılımcı aleyhine olmadığını onaylar. */
  confirmNotAgainstParticipants: z.boolean(),
});
export type LegalPublishBody = z.infer<typeof LegalPublishBody>;

export const DraftSaved = z.object({ id: Uuid });
export type DraftSaved = z.infer<typeof DraftSaved>;

// ------------------------------------------------------------------ K-19
export const ScriptureKind = z.enum(['quran', 'hadith']);
export type ScriptureKind = z.infer<typeof ScriptureKind>;

export const ScriptureItem = z.object({
  id: Uuid,
  kind: ScriptureKind,
  refLabel: z.string(),
  languageCode: z.string(),
  content: z.string(),
  translationSource: z.string().nullable(),
  authenticity: z.string().nullable(),
  verified: z.boolean(),
  verifiedBy: z.string().nullable(),
  unusableReason: z.string().nullable(),
  version: z.number().int(),
});
export type ScriptureItem = z.infer<typeof ScriptureItem>;

export const ScriptureSuggestion = z.object({
  id: Uuid,
  kind: ScriptureKind,
  citedRef: z.string(),
  quotedText: z.string(),
  languageCode: z.string(),
  suggestedBy: z.string(),
  createdAt: IsoDateTime,
});
export type ScriptureSuggestion = z.infer<typeof ScriptureSuggestion>;

export const ScriptureAdminQuery = z.object({
  kind: ScriptureKind.optional(),
  status: z.enum(['verified', 'unverified', 'unusable']).optional(),
});
export type ScriptureAdminQuery = z.infer<typeof ScriptureAdminQuery>;

export const ScriptureAdminPage = z.object({
  items: z.array(ScriptureItem),
  suggestions: z.array(ScriptureSuggestion),
  canEdit: z.boolean(),
});
export type ScriptureAdminPage = z.infer<typeof ScriptureAdminPage>;

export const ScriptureBody = z.object({
  kind: ScriptureKind,
  refLabel: Name,
  languageCode: z.string().min(2).max(8),
  content: z.string().trim().min(2).max(4000),
  translationSource: Name,
  authenticity: z.string().trim().max(500).nullable(),
  unusableReason: z.string().trim().min(5).max(500).nullable(),
});
export type ScriptureBody = z.infer<typeof ScriptureBody>;

export const SuggestionDecisionBody = z.object({
  decision: z.enum(['accept', 'reject']),
  /** Kabulde meal ya da çeviri kaynağı zorunludur. */
  translationSource: Name.nullable(),
});
export type SuggestionDecisionBody = z.infer<typeof SuggestionDecisionBody>;
