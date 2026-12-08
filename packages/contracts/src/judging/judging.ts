import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';
import { DocSchema } from '../doc.js';
import { GenreCode, LevelCode, Section } from '../taxonomy.js';

// ------------------------------------------------------------------ ortak: ölçütler ve ağırlıklar
/** Hakem ölçütleri (E4). Ağırlıklar sezon kuralından gelir (`seasons.rules.judge_weights`). */
export const Criterion = z.enum([
  'themeFit',
  'accuracy',
  'literaryValue',
  'originality',
  'readerImpact',
]);
export type Criterion = z.infer<typeof Criterion>;
export const criteria: readonly Criterion[] = Criterion.options;

export const CriteriaWeights = z.object({
  themeFit: z.number().min(0).max(1),
  accuracy: z.number().min(0).max(1),
  literaryValue: z.number().min(0).max(1),
  originality: z.number().min(0).max(1),
  readerImpact: z.number().min(0).max(1),
});
export type CriteriaWeights = z.infer<typeof CriteriaWeights>;

export type CriteriaScores = Record<Criterion, number>;

/** Ağırlıklı toplam (0-100, iki ondalık). Girilmemiş ölçüt sayılmaz; ekran canlı gösterir, API kaydeder. */
export function weightedTotal(s: Partial<CriteriaScores>, w: CriteriaWeights): number {
  let t = 0;
  for (const c of criteria) {
    const v = s[c];
    if (typeof v === 'number' && Number.isFinite(v)) t += v * w[c];
  }
  return Math.round(t * 100) / 100;
}

/** Çocuk düzeyleri: final kurulunda pedagog şartı ve ilanda yalnızca ilk 3 (E3, E5). */
export const childLevels: readonly LevelCode[] = ['primary', 'middle'];
export const isChildLevelCode = (l: string) => (childLevels as readonly string[]).includes(l);

export const RATIONALE_MIN = 50;

const Score = z.number().min(0).max(100);
const Category = z.object({
  categoryId: Uuid,
  genre: GenreCode,
  level: LevelCode,
  section: Section,
});

// ------------------------------------------------------------------ J-01 beyan
export const ConflictReason = z.enum(['kinship', 'student', 'business', 'friendship', 'other']);
export type ConflictReason = z.infer<typeof ConflictReason>;

export const DeclarationPage = z.object({
  seasonId: Uuid.nullable(),
  seasonYear: z.number().int().nullable(),
  signedAt: IsoDateTime.nullable(),
  weights: CriteriaWeights,
  conflicts: z.array(z.object({ penName: z.string(), reason: ConflictReason })),
});
export type DeclarationPage = z.infer<typeof DeclarationPage>;

export const DeclarationSearchQuery = z.object({ q: z.string().trim().min(2).max(60) });
export type DeclarationSearchQuery = z.infer<typeof DeclarationSearchQuery>;
export const DeclarationSearch = z.object({ items: z.array(z.object({ penName: z.string() })) });
export type DeclarationSearch = z.infer<typeof DeclarationSearch>;

export const DeclarationBody = z.object({
  conflicts: z
    .array(z.object({ penName: z.string().trim().min(2).max(60), reason: ConflictReason }))
    .max(50)
    .default([]),
  noOtherConflict: z.literal(true),
  confidentiality: z.literal(true),
});
export type DeclarationBody = z.infer<typeof DeclarationBody>;

// ------------------------------------------------------------------ J-02 atanan eserler
export const AssignmentState = z.enum([
  'not_started',
  'in_progress',
  'submitted',
  'recusal_pending',
]);
export type AssignmentState = z.infer<typeof AssignmentState>;

export const JudgeRound = z.object({
  roundId: Uuid,
  stage: z.enum(['preliminary', 'final']),
  genre: GenreCode,
  level: LevelCode,
  closesAt: IsoDateTime.nullable(),
  readOnly: z.boolean(),
  total: z.number().int(),
  submitted: z.number().int(),
  inProgress: z.number().int(),
  items: z.array(
    z.object({
      blindCode: z.string(),
      parts: z.number().int(),
      words: z.number().int(),
      state: AssignmentState,
    }),
  ),
});
export type JudgeRound = z.infer<typeof JudgeRound>;

export const JudgeHome = z.object({
  signed: z.boolean(),
  rounds: z.array(JudgeRound),
});
export type JudgeHome = z.infer<typeof JudgeHome>;

// ------------------------------------------------------------------ J-03 okuma ve puanlama
export const ScoreFields = z.object({
  themeFit: Score,
  accuracy: Score,
  literaryValue: Score,
  originality: Score,
  readerImpact: Score,
  seriousAccuracyError: z.boolean().default(false),
  accuracyErrorNote: z.string().trim().max(2000).nullable().default(null),
  rationale: z.string().trim().min(RATIONALE_MIN).max(2000),
  shareWithAuthor: z.boolean().default(false),
  /** Final kurulunda kurul notu. */
  committeeNote: z.string().trim().max(2000).nullable().default(null),
});
export const ScoreBody = ScoreFields.refine(
  (b) => !b.seriousAccuracyError || (b.accuracyErrorNote?.length ?? 0) >= 10,
  { path: ['accuracyErrorNote'], message: 'accuracy_note_required' },
);
export type ScoreBody = z.infer<typeof ScoreBody>;

/** Taslak: alanların hepsi isteğe bağlı. */
export const ScoreDraftBody = z.object({
  themeFit: Score.nullable().default(null),
  accuracy: Score.nullable().default(null),
  literaryValue: Score.nullable().default(null),
  originality: Score.nullable().default(null),
  readerImpact: Score.nullable().default(null),
  seriousAccuracyError: z.boolean().default(false),
  accuracyErrorNote: z.string().trim().max(2000).nullable().default(null),
  rationale: z.string().trim().max(2000).nullable().default(null),
  shareWithAuthor: z.boolean().default(false),
  committeeNote: z.string().trim().max(2000).nullable().default(null),
});
export type ScoreDraftBody = z.infer<typeof ScoreDraftBody>;

export const JudgeWorkQuery = z.object({ asama: z.enum(['preliminary', 'final']).optional() });
export type JudgeWorkQuery = z.infer<typeof JudgeWorkQuery>;

export const JudgeWork = z.object({
  blindCode: z.string(),
  roundId: Uuid,
  stage: z.enum(['preliminary', 'final']),
  genre: GenreCode,
  level: LevelCode,
  title: z.string(),
  closesAt: IsoDateTime.nullable(),
  parts: z.array(
    z.object({ partNo: z.number().int(), title: z.string().nullable(), body: DocSchema }),
  ),
  citations: z.object({ total: z.number().int(), matched: z.number().int() }),
  weights: CriteriaWeights,
  state: AssignmentState,
  readOnly: z.boolean(),
  /** Kaydedilmiş taslak ya da gönderilmiş puan (formu doldurmak için). */
  values: ScoreDraftBody.nullable(),
  submittedAt: IsoDateTime.nullable(),
});
export type JudgeWork = z.infer<typeof JudgeWork>;

// ------------------------------------------------------------------ J-04 çekilme
export const RecusalReason = z.enum(['known_author', 'not_expertise', 'time', 'other']);
export type RecusalReason = z.infer<typeof RecusalReason>;
export const RecuseBody = z.object({
  reason: RecusalReason,
  note: z.string().trim().max(1000).nullable().default(null),
});
export type RecuseBody = z.infer<typeof RecuseBody>;
export const RecuseResponse = z.object({ pending: z.boolean() });
export type RecuseResponse = z.infer<typeof RecuseResponse>;

// ------------------------------------------------------------------ J-05 final kurulu
export const FinalRound = z.object({
  roundId: Uuid,
  genre: GenreCode,
  level: LevelCode,
  status: z.enum(['planned', 'open', 'closed', 'locked']),
  readOnly: z.boolean(),
  /** Çocuk düzeyi ve pedagog üye henüz bütün puanlarını vermedi. */
  waitingPedagogue: z.boolean(),
  divergence: z.number(),
  items: z.array(
    z.object({
      blindCode: z.string(),
      prelimAvg: z.number().nullable(),
      mine: z.number().nullable(),
      /** Diğer üyelerin puanları: yalnızca kendi puanınızı verdikten sonra. */
      others: z.array(z.number()).nullable(),
      bigGap: z.boolean(),
    }),
  ),
  members: z.number().int(),
  approvals: z.number().int(),
  approvedByMe: z.boolean(),
  noAwardVotes: z.number().int(),
});
export type FinalRound = z.infer<typeof FinalRound>;
export const FinalPage = z.object({ rounds: z.array(FinalRound) });
export type FinalPage = z.infer<typeof FinalPage>;

export const MinutesBody = z.object({ noAward: z.boolean().default(false) });
export type MinutesBody = z.infer<typeof MinutesBody>;

// ------------------------------------------------------------------ K-09 hakem turu yönetimi
export const RoundBlocker = z.enum([
  'no_codes',
  'not_distributed',
  'no_pedagogue',
  'panel_size',
  'not_enough_judges',
  'prelim_not_locked',
  'no_shortlist',
  'unsigned_judges',
]);
export type RoundBlocker = z.infer<typeof RoundBlocker>;

export const AdminRound = z.object({
  roundId: Uuid,
  stage: z.enum(['preliminary', 'final']),
  status: z.enum(['planned', 'open', 'closed', 'locked']),
  judgesPerWork: z.number().int(),
  threshold: z.number(),
  shortlistSize: z.number().int().nullable(),
  opensAt: IsoDateTime.nullable(),
  closesAt: IsoDateTime.nullable(),
  works: z.number().int(),
  judges: z.number().int(),
  signed: z.number().int(),
  assignments: z.number().int(),
  submitted: z.number().int(),
  completionPct: z.number().int(),
  tiebreaks: z.number().int(),
  recusals: z.number().int(),
  blockers: z.array(RoundBlocker),
  /** Etkin atamalar (yeniden atama, kilit açma, çekilme onayı için). Kod-eser eşleşmesi yok. */
  assignmentList: z.array(
    z.object({
      assignmentId: Uuid,
      blindCode: z.string(),
      judge: z.string(),
      state: AssignmentState,
      tiebreak: z.boolean(),
      locked: z.boolean(),
      recusalReason: z.string().nullable(),
      recusalNote: z.string().nullable(),
    }),
  ),
});
export type AdminRound = z.infer<typeof AdminRound>;

export const RoundsPage = z.object({
  seasonId: Uuid,
  seasonYear: z.number().int(),
  /** Kod-eser eşleşmesi ve kimlik taraması yalnızca koordinatöre. */
  isCoordinator: z.boolean(),
  /** İlmî ekip: doğruluk hatası işaretlerini doğrular. */
  isTheology: z.boolean(),
  categories: z.array(
    Category.extend({
      childLevel: z.boolean(),
      eligibleWorks: z.number().int(),
      codes: z.number().int(),
      panel: z.array(z.object({ penName: z.string(), pedagogue: z.boolean() })),
      rounds: z.array(AdminRound),
      codeMap: z
        .array(z.object({ blindCode: z.string(), title: z.string(), identityHits: z.number() }))
        .nullable(),
    }),
  ),
  judges: z.array(z.object({ penName: z.string(), signed: z.boolean(), load: z.number().int() })),
  accuracyFlags: z.array(
    z.object({
      assignmentId: Uuid,
      blindCode: z.string(),
      note: z.string(),
      verdict: z.enum(['confirmed', 'dismissed']).nullable(),
    }),
  ),
});
export type RoundsPage = z.infer<typeof RoundsPage>;

export const RoundBody = z
  .object({
    categoryId: Uuid,
    stage: z.enum(['preliminary', 'final']),
    judgesPerWork: z.number().int().min(1).max(5),
    threshold: z.number().min(1).max(100),
    shortlistSize: z.number().int().min(1).max(50),
    opensAt: IsoDateTime,
    closesAt: IsoDateTime,
  })
  .refine((b) => new Date(b.closesAt) > new Date(b.opensAt), {
    path: ['closesAt'],
    message: 'closes_before_opens',
  });
export type RoundBody = z.infer<typeof RoundBody>;

export const PanelBody = z.object({
  members: z.array(z.string().trim().min(2).max(60)).min(3).max(5),
});
export type PanelBody = z.infer<typeof PanelBody>;

export const ReasonBody = z.object({ reason: z.string().trim().min(5).max(1000) });
export type ReasonBody = z.infer<typeof ReasonBody>;

export const ReassignBody = z.object({
  /** Boşsa iş yükü en az olan uygun hakem seçilir. */
  toPenName: z.string().trim().max(60).nullable().default(null),
  reason: z.string().trim().min(5).max(1000),
});
export type ReassignBody = z.infer<typeof ReassignBody>;

export const RecusalDecisionBody = z.object({
  approve: z.boolean(),
  reason: z.string().trim().min(5).max(1000),
});
export type RecusalDecisionBody = z.infer<typeof RecusalDecisionBody>;

export const AccuracyVerdictBody = z.object({
  verdict: z.enum(['confirmed', 'dismissed']),
  note: z.string().trim().min(5).max(1000),
});
export type AccuracyVerdictBody = z.infer<typeof AccuracyVerdictBody>;

export const DistributeResponse = z.object({
  assigned: z.number().int(),
  short: z.number().int(),
});
export type DistributeResponse = z.infer<typeof DistributeResponse>;

// ------------------------------------------------------------------ K-10 sonuç hesaplama ve ilan
export const Ineligible = z.enum([
  'incomplete',
  'noncompeting',
  'disqualified',
  'accuracy_error',
  'min_votes',
  'not_judged',
]);
export type Ineligible = z.infer<typeof Ineligible>;

export const AwardKind = z.enum(['first', 'second', 'third', 'readers_choice']);
export type AwardKind = z.infer<typeof AwardKind>;

export const HoldKind = z.enum(['fraud', 'appeal', 'copyright', 'board']);
export type HoldKind = z.infer<typeof HoldKind>;

export const ResultRow = z.object({
  workId: Uuid,
  title: z.string(),
  penName: z.string(),
  readerScore: z.number().nullable(),
  voteCount: z.number().int(),
  judgeScore: z.number().nullable(),
  bonus: z.number(),
  combined: z.number().nullable(),
  rank: z.number().int().nullable(),
  shortlisted: z.boolean(),
  eligible: z.boolean(),
  reason: Ineligible.nullable(),
  tie: z.boolean(),
  awards: z.array(AwardKind),
});
export type ResultRow = z.infer<typeof ResultRow>;

export const ResultsPage = z.object({
  seasonId: Uuid,
  seasonYear: z.number().int(),
  isCoordinator: z.boolean(),
  isDataOfficer: z.boolean(),
  categories: z.array(
    Category.extend({
      childLevel: z.boolean(),
      /** Bütün turlar kilitli mi (hesaplamanın ön koşulu). */
      ready: z.boolean(),
      holds: z.array(z.object({ kind: HoldKind, count: z.number().int() })),
      computed: z
        .object({
          revision: z.number().int(),
          computedAt: IsoDateTime,
          coordinatorApproval: z.object({ by: z.string(), at: IsoDateTime }).nullable(),
          dataApproval: z.object({ by: z.string(), at: IsoDateTime }).nullable(),
          announceAt: IsoDateTime.nullable(),
          announcedAt: IsoDateTime.nullable(),
          noAward: z.boolean(),
          updateNote: z.string().nullable(),
        })
        .nullable(),
      rows: z.array(ResultRow),
      appeals: z.array(
        z.object({
          appealId: Uuid,
          workTitle: z.string(),
          grounds: z.string(),
          status: z.string(),
          submittedAt: IsoDateTime,
        }),
      ),
    }),
  ),
});
export type ResultsPage = z.infer<typeof ResultsPage>;

export const ComputeBody = z.object({
  /** İlandan sonra yeniden hesapta zorunlu: okura gösterilen güncelleme notu. */
  note: z.string().trim().max(500).nullable().default(null),
});
export type ComputeBody = z.infer<typeof ComputeBody>;

export const ApproveBody = z.object({
  as: z.enum(['coordinator', 'data_officer']),
  /** Onaylayanın gördüğü hesap; arada yeniden hesap yapıldıysa onay reddedilir. */
  revision: z.number().int().positive().optional(),
});
export type ApproveBody = z.infer<typeof ApproveBody>;

export const AnnounceBody = z.object({ announceAt: IsoDateTime });
export type AnnounceBody = z.infer<typeof AnnounceBody>;

export const ResultAppealBody = z.object({
  result: z.enum(['upheld', 'overturned']),
  note: z.string().trim().min(10).max(2000),
});
export type ResultAppealBody = z.infer<typeof ResultAppealBody>;

// ------------------------------------------------------------------ K-11 ödüller
export const NameStatus = z.enum([
  'pen_name',
  'real_name',
  'guardian_pending',
  'guardian_approved',
  'guardian_rejected',
  'guardian_none',
]);
export type NameStatus = z.infer<typeof NameStatus>;

export const AwardsPage = z.object({
  seasonId: Uuid,
  seasonYear: z.number().int(),
  items: z.array(
    Category.extend({
      awardId: Uuid,
      kind: AwardKind,
      workTitle: z.string(),
      penName: z.string(),
      child: z.boolean(),
      contactable: z.boolean(),
      nameStatus: NameStatus,
      delivery: z.enum(['pending', 'contacted', 'delivered', 'declined']),
      contactedAt: IsoDateTime.nullable(),
      deliveryNote: z.string().nullable(),
      announcedAt: IsoDateTime.nullable(),
      revokedAt: IsoDateTime.nullable(),
      revokeReason: z.string().nullable(),
      promoted: z.boolean(),
      /** Bu eser için sonuçlanmış kurul dosyaları (geri alma gerekçesi). */
      boardCases: z.array(z.object({ id: Uuid, label: z.string(), decidedAt: IsoDateTime })),
      /** Ödül alıcıları: tek yazarlı eserde tek satır (%100); ortak eserde pay ve teslimat kişi başına. */
      recipients: z
        .array(
          z.object({
            accountId: Uuid,
            penName: z.string(),
            shareBp: z.number().int(),
            delivery: z.enum(['pending', 'contacted', 'delivered', 'declined']),
            deliveryNote: z.string().nullable(),
            contactable: z.boolean(),
            publicName: z.string().nullable(),
          }),
        )
        .default([]),
    }),
  ),
});
export type AwardsPage = z.infer<typeof AwardsPage>;

export const DeliveryBody = z.object({
  /** Ortak eserde hangi alıcının teslimatı; tek alıcıda boş bırakılır. */
  accountId: Uuid.optional(),
  status: z.enum(['contacted', 'delivered', 'declined']),
  note: z.string().trim().max(1000).nullable().default(null),
});
export type DeliveryBody = z.infer<typeof DeliveryBody>;

export const RevokeAwardBody = z.object({
  boardCaseId: Uuid,
  reason: z.string().trim().min(10).max(1000),
});
export type RevokeAwardBody = z.infer<typeof RevokeAwardBody>;

// ------------------------------------------------------------------ S-13 sonuç ve puan dökümü
export const ResultBreakdown = z.object({
  workId: Uuid,
  title: z.string(),
  genre: GenreCode,
  level: LevelCode,
  section: Section,
  seasonYear: z.number().int().nullable(),
  /** İlan edilmediyse "değerlendirme sürüyor". */
  published: z.boolean(),
  awards: z.array(AwardKind),
  readerScore: z.number().nullable(),
  voteCount: z.number().int(),
  judgeScore: z.number().nullable(),
  criteria: z
    .object({
      themeFit: z.number(),
      accuracy: z.number(),
      literaryValue: z.number(),
      originality: z.number(),
      readerImpact: z.number(),
    })
    .nullable(),
  criteriaWeights: CriteriaWeights,
  bonus: z.number(),
  bonusPct: z.number(),
  weights: z.object({ judge: z.number(), reader: z.number() }),
  combined: z.number().nullable(),
  /** Çocuk kategorisinde yalnızca ilk 3 için dolu. */
  rank: z.number().int().nullable(),
  total: z.number().int().nullable(),
  eligible: z.boolean(),
  reason: Ineligible.nullable(),
  rationales: z.array(z.object({ label: z.string(), text: z.string() })),
  appeal: z.object({
    open: z.boolean(),
    deadlineAt: IsoDateTime.nullable(),
    filed: z.boolean(),
  }),
});
export type ResultBreakdown = z.infer<typeof ResultBreakdown>;

export const MyResults = z.object({
  items: z.array(z.object({ workId: Uuid, title: z.string(), seasonYear: z.number().int() })),
});
export type MyResults = z.infer<typeof MyResults>;

// ------------------------------------------------------------------ O-15 sonuçlar ve ödüller
export const ResultsQuery = z.object({
  sezon: z.coerce.number().int().min(2000).max(3000).optional(),
  kategori: Uuid.optional(),
});
export type ResultsQuery = z.infer<typeof ResultsQuery>;

export const PublicResults = z.object({
  seasons: z.array(z.object({ year: z.number().int(), theme: z.string().nullable() })),
  season: z
    .object({
      year: z.number().int(),
      theme: z.string().nullable(),
      appealDays: z.number().int(),
      bonusPct: z.number(),
    })
    .nullable(),
  categories: z.array(
    Category.extend({
      state: z.enum(['announced', 'held', 'pending']),
      announcedAt: IsoDateTime.nullable(),
      appealUntil: IsoDateTime.nullable(),
      noAward: z.boolean(),
      updateNote: z.string().nullable(),
      childLevel: z.boolean(),
      weights: z.object({ judge: z.number(), reader: z.number() }),
      awards: z.array(
        z.object({
          kind: AwardKind,
          workId: Uuid,
          title: z.string(),
          name: z.string(),
          promoted: z.boolean(),
        }),
      ),
    }),
  ),
  selected: Uuid.nullable(),
});
export type PublicResults = z.infer<typeof PublicResults>;
