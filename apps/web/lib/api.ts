import 'server-only';
import {
  AccountSettings,
  Dashboard as AdminDashboard,
  AnalyticsPage,
  AnthologyAdmin,
  AnthologyInvitation,
  ApiError,
  ApiKeyCreated,
  AppealForm,
  AppealList,
  AppealReview,
  ApplicationPage,
  ApplicationsBoard,
  ApplyResponse,
  ArchivePage,
  AuditExportFile,
  AuditPage,
  AuthorComments,
  AuthorPage,
  AuthorReviewStatus,
  AwardsPage,
  BadgesPage,
  BoardCase,
  BoardFinalizeResponse,
  BoardList,
  CategoriesPage,
  ChallengeInfo,
  ChildPage,
  CommentQueue,
  CommentsPage,
  ConnectionsPage,
  ConsentResponse,
  ContributionsPage,
  ContributorsPage,
  type Corner,
  CornerPage,
  type CornerQuery,
  CreateWorkResponse,
  CritiqueDesk,
  CritiqueQueue,
  DataExportFile,
  DataOverview,
  DataRequestsPage,
  DecisionContext,
  DecisionResponse,
  DeclarationPage,
  DeclarationSearch,
  DistributeResponse,
  DraftSaved,
  EditorState,
  FinalPage,
  GuardianApprovals,
  GuardianConsentPage,
  GuardianDecisionResponse,
  GuardianInviteState,
  GuardianPanel,
  GuidePage,
  type HomeIssue,
  HomeIssue as HomeIssueSchema,
  type HomeQuery,
  InstitutionResults,
  InteractionResult,
  InteractionView,
  JudgeHome,
  JudgeWork,
  LanguagesPage,
  LegalPage,
  LibraryPage,
  ListAudit,
  ListPage,
  type ListQuery,
  LittlePenConsentPage,
  LittlePensPage,
  LittlePensSubmitPage,
  LoginResponse,
  MediaPage,
  MediaUploadState,
  MeResponse,
  Metrics,
  MyResults,
  NotificationOpened,
  NotificationSettings,
  NotificationsPage,
  OAuthClientCreated,
  OAuthClientsPage,
  Ok,
  PartMediaList,
  PartPage,
  PendingConsents,
  PenNameCheck,
  ProgressResponse,
  PublicResults,
  QueuePage,
  ReadingBreak,
  Recomputed,
  RecuseResponse,
  RegionsResponse,
  RegisterResponse,
  RegisterResult,
  ReportContext,
  type ReportContextQuery,
  ReportQueue,
  ResultBreakdown,
  ResultsPage,
  RetireContext,
  RetireResponse,
  ReviewSubmission,
  RolesPage,
  RoundsPage,
  RulesPage,
  RulesPreview,
  SafeguardingPage,
  SampleResult,
  SanctionsPage,
  SaveDraftResponse,
  ScriptureAdminPage,
  ScriptureResults,
  type SearchQuery,
  SearchResult,
  SeasonCreated,
  SeasonsPage,
  SecondReviewPage,
  ShiftsPage,
  StudioHome,
  StudioWork,
  SubmitCheck,
  SubmitResponse,
  SuspensionInfo,
  TakeResponse,
  TeacherPage,
  TeachersAdmin,
  ThemeAdminPage,
  ThemePage,
  TranslationClaimResponse,
  TranslationPage,
  TypoFixState,
  VerifyResponse,
  VoteView,
  WizardOptions,
  WorkCalendar,
  WorkCritiques,
  WorkPage,
  WorkStats,
  WorkshopsAdmin,
  WorkshopsPage,
  WorkTranslations,
} from '@qlm/contracts';
import { cookies } from 'next/headers';
import { notFound } from 'next/navigation';
import { z } from 'zod';
import { clientIp } from './client-ip';
import { sessionToken } from './session';

const API_URL = process.env.API_URL ?? 'http://localhost:4000';

export class ApiFailure extends Error {
  constructor(
    public status: number,
    public body: ApiError | null,
  ) {
    super(body?.error.message ?? `API ${status}`);
  }
}

/** Oturum jetonu ve ziyaretçi IP'si başlıkları: JSON çağrıları ve ham bayt çağrıları ortak kullanır. */
async function authHeaders(
  base: Record<string, string>,
  tokenOverride?: string | null,
): Promise<Record<string, string>> {
  const headers = { ...base };
  // Oturum jetonu httpOnly çerezde durur; tarayıcıya hiç inmez. Geliştirme oturumu yalnızca DEV_AUTH ile.
  const token = tokenOverride === undefined ? await sessionToken() : tokenOverride;
  const dev = (await cookies()).get('qlm_dev')?.value;
  if (token) headers.authorization = `Bearer ${token}`;
  else if (dev) headers.authorization = `Bearer dev:${dev}`;
  // Ziyaretçi IP'si API'ye iç anahtarla birlikte iletilir; anahtarsız başlığa API güvenmez.
  const ip = await clientIp();
  if (ip && process.env.INTERNAL_API_KEY) {
    headers['x-qlm-client-ip'] = ip;
    headers['x-qlm-internal'] = process.env.INTERNAL_API_KEY;
  }
  return headers;
}

/** Ham bayt çağrısı (dosya yükleme parçası, dosya indirme): gövde ve yanıt JSON değildir. */
async function raw(
  method: 'GET' | 'PUT',
  path: string,
  opt: { query?: Record<string, string>; body?: ArrayBuffer } = {},
): Promise<Response> {
  const url = new URL(path, API_URL);
  for (const [k, v] of Object.entries(opt.query ?? {})) url.searchParams.set(k, v);
  const headers = await authHeaders({});
  if (opt.body) headers['content-type'] = 'application/octet-stream';
  return fetch(url, { method, headers, body: opt.body, cache: 'no-store' });
}

/** Sunucu bileşenlerinden ve eylemlerinden API çağrısı. Yanıt sözleşmedeki şemayla doğrulanır. */
async function call<T extends z.ZodType>(
  method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  path: string,
  schema: T,
  opt: {
    query?: Record<string, string | undefined>;
    body?: unknown;
    token?: string | null;
    /** Yanıt JSON değil düz metindir (CSV); şema doğrulaması yapılmaz. */
    text?: boolean;
  } = {},
): Promise<z.infer<T>> {
  const url = new URL(path, API_URL);
  for (const [k, v] of Object.entries(opt.query ?? {}))
    if (v !== undefined) url.searchParams.set(k, v);
  const headers = await authHeaders({ accept: 'application/json' }, opt.token);
  if (opt.body !== undefined) headers['content-type'] = 'application/json';
  const res = await fetch(url, {
    method,
    headers,
    body: opt.body === undefined ? undefined : JSON.stringify(opt.body),
    cache: 'no-store',
  });
  if (opt.text && res.ok) return (await res.text()) as z.infer<T>;
  const json = await res.json().catch(() => null);
  if (!res.ok) throw new ApiFailure(res.status, ApiError.safeParse(json).data ?? null);
  return schema.parse(json);
}
const get = <T extends z.ZodType>(
  path: string,
  schema: T,
  query?: Record<string, string | undefined>,
) => call('GET', path, schema, { query });

/**
 * Ortak kimlik etkileşimi (H-16): sağlayıcının etkileşim çerezleri tarayıcıdan API'ye aktarılır, API'nin yanıtta
 * koyduğu çerezler (`Set-Cookie`) tarayıcıya geri verilmek üzere döner. Yalnızca sağlayıcının çerezleri (`_interaction…`,
 * `_session…`) aktarılır; qLm oturum jetonu her zamanki gibi başlıkta gider.
 */
async function oidcCall<T extends z.ZodType>(
  method: 'GET' | 'POST',
  path: string,
  schema: T,
  body?: unknown,
): Promise<{ data: z.infer<T>; setCookies: string[] }> {
  const jar = await cookies();
  const cookie = jar
    .getAll()
    .filter((c) => /^_(interaction|session)/.test(c.name))
    .map((c) => `${c.name}=${c.value}`)
    .join('; ');
  const headers = await authHeaders({ accept: 'application/json' });
  if (cookie) headers.cookie = cookie;
  if (body !== undefined) headers['content-type'] = 'application/json';
  const res = await fetch(new URL(path, API_URL), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    cache: 'no-store',
    redirect: 'manual',
  });
  const json = await res.json().catch(() => null);
  if (!res.ok) throw new ApiFailure(res.status, ApiError.safeParse(json).data ?? null);
  return { data: schema.parse(json), setCookies: res.headers.getSetCookie() };
}

const enc = encodeURIComponent;

export const api = {
  // --- hakemlik ve sonuç (dilim 10)
  judgeDeclaration: () => get('/v1/judging/declaration', DeclarationPage),
  judgeDeclarationSearch: (q: string) =>
    get('/v1/judging/declaration/search', DeclarationSearch, { q }),
  judgeDeclarationSign: (body: unknown) => call('POST', '/v1/judging/declaration', Ok, { body }),
  judgeHome: () => get('/v1/judging', JudgeHome),
  judgeWork: (code: string, asama?: string) =>
    get(`/v1/judging/works/${enc(code)}`, JudgeWork, { asama }),
  judgeDraft: (code: string, asama: string | undefined, body: unknown) =>
    call('PUT', `/v1/judging/works/${enc(code)}/draft`, Ok, { body, query: { asama } }),
  judgeSubmit: (code: string, asama: string | undefined, body: unknown) =>
    call('POST', `/v1/judging/works/${enc(code)}/score`, Ok, { body, query: { asama } }),
  judgeRecuse: (code: string, body: unknown) =>
    call('POST', `/v1/judging/works/${enc(code)}/recuse`, RecuseResponse, { body }),
  judgeFinal: () => get('/v1/judging/final', FinalPage),
  judgeMinutes: (roundId: string, body: unknown) =>
    call('POST', `/v1/judging/final/${enc(roundId)}/minutes`, Ok, { body }),
  adminRounds: (seasonId: string) => get(`/v1/admin/seasons/${enc(seasonId)}/judging`, RoundsPage),
  adminRoundSave: (body: unknown) => call('POST', '/v1/admin/judging/rounds', Ok, { body }),
  adminPanel: (categoryId: string, members: string[]) =>
    call('POST', `/v1/admin/judging/categories/${enc(categoryId)}/panel`, Ok, {
      body: { members },
    }),
  adminCodes: (categoryId: string) =>
    call('POST', `/v1/admin/judging/categories/${enc(categoryId)}/codes`, Ok, { body: {} }),
  adminDistribute: (roundId: string) =>
    call('POST', `/v1/admin/judging/rounds/${enc(roundId)}/distribute`, DistributeResponse, {
      body: {},
    }),
  adminRoundAct: (roundId: string, act: 'open' | 'remind' | 'lock', body: unknown = {}) =>
    call('POST', `/v1/admin/judging/rounds/${enc(roundId)}/${act}`, Ok, { body }),
  adminAssignmentAct: (
    id: string,
    act: 'reassign' | 'unlock' | 'recusal' | 'accuracy',
    body: unknown,
  ) => call('POST', `/v1/admin/judging/assignments/${enc(id)}/${act}`, Ok, { body }),
  adminResults: (seasonId: string) =>
    get(`/v1/admin/seasons/${enc(seasonId)}/results`, ResultsPage),
  adminResultsAct: (categoryId: string, act: 'compute' | 'approve' | 'announce', body: unknown) =>
    call('POST', `/v1/admin/results/${enc(categoryId)}/${act}`, Ok, { body }),
  adminResultAppeal: (appealId: string, body: unknown) =>
    call('POST', `/v1/admin/results/appeals/${enc(appealId)}`, Ok, { body }),
  adminAwards: (seasonId: string) => get(`/v1/admin/seasons/${enc(seasonId)}/awards`, AwardsPage),
  adminAwardAct: (id: string, act: 'delivery' | 'guardian-name' | 'revoke', body: unknown = {}) =>
    call('POST', `/v1/admin/awards/${enc(id)}/${act}`, Ok, { body }),
  resultBreakdown: (workId: string) =>
    get(`/v1/studio/works/${enc(workId)}/result`, ResultBreakdown),
  myResults: () => get('/v1/studio/results', MyResults),
  results: (q: Record<string, string | undefined>) => get('/v1/results', PublicResults, q),
  // --- koruma ve kayıt (dilim 9)
  safeguarding: (vaka?: string) => get('/v1/admin/safeguarding', SafeguardingPage, { vaka }),
  safeguardingAct: (id: string, act: string, body: unknown = {}) =>
    call('POST', `/v1/admin/safeguarding/${enc(id)}/${act}`, Ok, { body }),
  dataRequests: () => get('/v1/admin/data-requests', DataRequestsPage),
  dataRequestAct: (id: string, act: string, body: unknown = {}) =>
    call('POST', `/v1/admin/data-requests/${enc(id)}/${act}`, Ok, { body }),
  dataRequestExport: (id: string) =>
    get(`/v1/admin/data-requests/${enc(id)}/export`, DataExportFile),
  copyrightAct: (id: string, act: string, body: unknown = {}) =>
    call('POST', `/v1/admin/copyright/${enc(id)}/${act}`, Ok, { body }),
  sanctions: (hesap?: string) => get('/v1/admin/sanctions', SanctionsPage, { hesap }),
  sanctionApply: (body: unknown) => call('POST', '/v1/admin/sanctions', Ok, { body }),
  sanctionLift: (id: string, reason: string) =>
    call('POST', `/v1/admin/sanctions/${enc(id)}/lift`, Ok, { body: { reason } }),
  auditLog: (q: Record<string, string | undefined>) => get('/v1/admin/audit-log', AuditPage, q),
  auditLogExport: (q: Record<string, string | undefined>) =>
    get('/v1/admin/audit-log/export', AuditExportFile, q),
  // --- yönetim (dilim 8)
  adminDashboard: () => get('/v1/admin/dashboard', AdminDashboard),
  adminSeasons: (season?: string) => get('/v1/admin/seasons', SeasonsPage, { season }),
  adminProgramSave: (body: unknown) => call('PUT', '/v1/admin/program', Ok, { body }),
  adminSeasonCreate: (body: unknown) => call('POST', '/v1/admin/seasons', SeasonCreated, { body }),
  adminSeasonSave: (id: string, body: unknown) =>
    call('PUT', `/v1/admin/seasons/${enc(id)}`, Ok, { body }),
  adminSeasonAnnounce: (id: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/announce`, Ok, {
      body: { confirm: true, from: 'draft' },
    }),
  adminSeasonAdvance: (id: string, from: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/advance`, Ok, { body: { confirm: true, from } }),
  adminSeasonExtend: (id: string, body: unknown) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/extensions`, Ok, { body }),
  adminExtensionApprove: (id: string) =>
    call('POST', `/v1/admin/extensions/${enc(id)}/approve`, Ok),
  adminSeasonCancel: (id: string, reason: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/cancel`, Ok, { body: { reason, confirm: true } }),
  adminThemes: (id: string) => get(`/v1/admin/seasons/${enc(id)}/themes`, ThemeAdminPage),
  adminThemeSave: (id: string, lang: string, body: unknown) =>
    call('PUT', `/v1/admin/seasons/${enc(id)}/themes/${enc(lang)}`, Ok, { body }),
  adminThemeReview: (id: string, lang: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/themes/${enc(lang)}/review`, Ok),
  adminThemeApprove: (id: string, lang: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/themes/${enc(lang)}/approve`, Ok),
  adminResourceCreate: (id: string, body: unknown) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/resources`, Ok, { body }),
  adminResourceSave: (id: string, body: unknown) =>
    call('PUT', `/v1/admin/resources/${enc(id)}`, Ok, { body }),
  adminResourceDelete: (id: string) => call('DELETE', `/v1/admin/resources/${enc(id)}`, Ok),
  adminCategories: (id: string) => get(`/v1/admin/seasons/${enc(id)}/categories`, CategoriesPage),
  adminCategoryCreate: (id: string, body: unknown) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/categories`, Ok, { body }),
  adminCategorySave: (id: string, body: unknown) =>
    call('PUT', `/v1/admin/categories/${enc(id)}`, Ok, { body }),
  adminRules: (id: string) => get(`/v1/admin/seasons/${enc(id)}/rules`, RulesPage),
  adminRulesSave: (id: string, body: unknown) =>
    call('PUT', `/v1/admin/seasons/${enc(id)}/rules`, Ok, { body }),
  adminRulesLock: (id: string) =>
    call('POST', `/v1/admin/seasons/${enc(id)}/rules/lock`, Ok, { body: { confirm: true } }),
  adminRulesPreview: (id: string) =>
    get(`/v1/admin/seasons/${enc(id)}/rules/preview`, RulesPreview),
  adminRoles: () => get('/v1/admin/roles', RolesPage),
  adminRoleGrant: (body: unknown) => call('POST', '/v1/admin/roles', Ok, { body }),
  adminRoleRevoke: (id: string, reason: string) =>
    call('POST', `/v1/admin/roles/${enc(id)}/revoke`, Ok, { body: { reason } }),
  adminVerify: (body: unknown) => call('POST', '/v1/admin/verifications', Ok, { body }),
  adminNoncompeting: (body: unknown) => call('POST', '/v1/admin/noncompeting', Ok, { body }),
  adminLists: (date?: string) => get('/v1/admin/lists', ListAudit, { date }),
  adminFlagResult: (id: string, body: unknown) =>
    call('POST', `/v1/admin/flags/${enc(id)}/result`, Ok, { body }),
  adminFlagInvalidate: (id: string) =>
    call('POST', `/v1/admin/flags/${enc(id)}/invalidate-votes`, Ok),
  adminFlagBoard: (id: string) => call('POST', `/v1/admin/flags/${enc(id)}/board`, Ok),
  adminListRecompute: (id: string) =>
    call('POST', `/v1/admin/lists/${enc(id)}/recompute`, Recomputed),
  adminRecomputePublish: (id: string, reason: string) =>
    call('POST', `/v1/admin/recomputes/${enc(id)}/publish`, Ok, { body: { reason } }),
  adminExcludeDay: (body: unknown) => call('POST', '/v1/admin/excluded-days', Ok, { body }),
  adminListRerun: (date: string) => call('POST', '/v1/admin/lists/rerun', Ok, { body: { date } }),
  adminLegal: () => get('/v1/admin/legal', LegalPage),
  adminLegalDraftSave: (body: unknown) =>
    call('POST', '/v1/admin/legal/drafts', DraftSaved, { body }),
  adminLegalDraftDelete: (id: string) => call('DELETE', `/v1/admin/legal/drafts/${enc(id)}`, Ok),
  adminLegalPublish: (id: string, confirm: boolean) =>
    call('POST', `/v1/admin/legal/drafts/${enc(id)}/publish`, Ok, {
      body: { confirmNotAgainstParticipants: confirm },
    }),
  adminScripture: (q: Record<string, string | undefined>) =>
    get('/v1/admin/scripture', ScriptureAdminPage, q),
  adminScriptureAdd: (body: unknown) => call('POST', '/v1/admin/scripture', Ok, { body }),
  adminScriptureEdit: (id: string, body: unknown) =>
    call('PUT', `/v1/admin/scripture/${enc(id)}`, Ok, { body }),
  adminScriptureVerify: (id: string) => call('POST', `/v1/admin/scripture/${enc(id)}/verify`, Ok),
  adminSuggestionDecide: (id: string, body: unknown) =>
    call('POST', `/v1/admin/scripture/suggestions/${enc(id)}`, Ok, { body }),
  me: () => get('/v1/me', MeResponse).then((r) => r.viewer),

  // --- hesap (dilim 2)
  regions: () => get('/v1/regions', RegionsResponse),
  waitlist: (code: string, email: string) =>
    call('POST', `/v1/regions/${encodeURIComponent(code)}/waitlist`, Ok, { body: { email } }),
  register: (body: unknown) => call('POST', '/v1/auth/register', RegisterResponse, { body }),
  challenge: (id: string) => get(`/v1/auth/challenges/${encodeURIComponent(id)}`, ChallengeInfo),
  resend: (challengeId: string) =>
    call('POST', '/v1/auth/resend', ChallengeInfo, { body: { challengeId } }),
  verify: (body: unknown) => call('POST', '/v1/auth/verify', VerifyResponse, { body }),
  login: (body: unknown) => call('POST', '/v1/auth/login', LoginResponse, { body, token: null }),
  logout: () => call('POST', '/v1/auth/logout', Ok, { body: {} }),
  resetRequest: (identifier: string) =>
    call('POST', '/v1/auth/password-reset', Ok, { body: { identifier } }),
  resetConfirm: (token: string, password: string) =>
    call('POST', '/v1/auth/password-reset/confirm', Ok, { body: { token, password } }),
  penNameCheck: (name: string) => get('/v1/profile/pen-name', PenNameCheck, { name }),
  putProfile: (body: unknown) => call('PUT', '/v1/me/profile', Ok, { body }),
  pendingConsents: () => get('/v1/me/consents/pending', PendingConsents),
  consent: (body: unknown) => call('POST', '/v1/me/consents', ConsentResponse, { body }),
  account: () => get('/v1/me/account', AccountSettings),
  patchAccount: (body: unknown) => call('PATCH', '/v1/me/account', Ok, { body }),
  changePassword: (body: unknown) => call('POST', '/v1/me/password', Ok, { body }),
  changeContact: (body: unknown) => call('POST', '/v1/me/contact', ChallengeInfo, { body }),
  revokeSession: (id: string) => call('DELETE', `/v1/me/sessions/${encodeURIComponent(id)}`, Ok),
  notificationSettings: () => get('/v1/me/notification-settings', NotificationSettings),
  saveNotificationSettings: (body: unknown) =>
    call('PUT', '/v1/me/notification-settings', Ok, { body }),

  // --- yaş ve veli (dilim 6)
  guardianInvite: () => get('/v1/guardian/invite', GuardianInviteState),
  guardianInviteSend: (body: unknown) =>
    call('POST', '/v1/guardian/invite', GuardianInviteState, { body }),
  guardianInviteResend: () => call('POST', '/v1/guardian/invite/resend', GuardianInviteState),
  guardianCloseAccount: () => call('POST', '/v1/guardian/invite/close-account', Ok),
  guardianConsentPage: (token: string) =>
    get(`/v1/guardian/consent/${enc(token)}`, GuardianConsentPage),
  guardianConsentDecide: (token: string, body: unknown) =>
    call('POST', `/v1/guardian/consent/${enc(token)}`, GuardianDecisionResponse, { body }),
  guardianPanel: () => get('/v1/guardian/panel', GuardianPanel),
  guardianApprovals: () => get('/v1/guardian/approvals', GuardianApprovals),
  guardianRequestDecide: (body: unknown) =>
    call('POST', '/v1/guardian/requests/decision', Ok, { body }),
  guardianRevoke: (body: unknown) => call('POST', '/v1/guardian/approvals/revoke', Ok, { body }),
  dataOverview: (child?: string) => get('/v1/me/data', DataOverview, { child }),
  dataRequest: (body: unknown) => call('POST', '/v1/me/data-requests', Ok, { body }),
  dataRequestWithdraw: (id: string) => call('POST', `/v1/me/data-requests/${enc(id)}/withdraw`, Ok),
  consentRevoke: (id: string) => call('POST', `/v1/me/consents/${enc(id)}/revoke`, Ok),
  suspension: () => get('/v1/me/suspension', SuspensionInfo),
  readingBreak: () => get('/v1/me/reading-break', ReadingBreak),

  // --- okuma
  home: (q: Partial<HomeQuery>): Promise<HomeIssue> =>
    get('/v1/home', HomeIssueSchema, {
      corner: q.corner,
      level: q.level,
      section: q.section,
      date: q.date,
    }),
  theme: () => get('/v1/theme', ThemePage),
  corner: (corner: Corner, q: Partial<CornerQuery>) =>
    get(`/v1/corners/${corner}`, CornerPage, { level: q.level, section: q.section, sort: q.sort }),
  list: (date: string, q: Partial<ListQuery>) =>
    get(`/v1/lists/${date}`, ListPage, {
      corner: q.corner,
      level: q.level,
      section: q.section,
      kind: q.kind,
    }),
  work: (workId: string) => get(`/v1/works/${encodeURIComponent(workId)}`, WorkPage),
  part: (workId: string, partNo: number) =>
    get(`/v1/works/${encodeURIComponent(workId)}/parts/${partNo}`, PartPage),

  // --- okur katılımı (dilim 3)
  progress: (partId: string, body: { scrollPct: number; activeSeconds: number }) =>
    call('POST', `/v1/parts/${partId}/progress`, ProgressResponse, { body }),
  voteState: (partId: string) => get(`/v1/parts/${partId}/vote`, VoteView),
  vote: (partId: string, body: unknown) => call('POST', `/v1/parts/${partId}/vote`, Ok, { body }),
  voteWithdraw: (partId: string) => call('DELETE', `/v1/parts/${partId}/vote`, Ok),
  comments: (partId: string) => get(`/v1/parts/${partId}/comments`, CommentsPage),
  comment: (partId: string, body: unknown) =>
    call('POST', `/v1/parts/${partId}/comments`, Ok, { body }),
  commentDelete: (partId: string) => call('DELETE', `/v1/parts/${partId}/comments`, Ok),
  reportContext: (q: ReportContextQuery) =>
    get('/v1/reports/context', ReportContext, {
      subjectType: q.subjectType,
      subjectId: q.subjectId,
    }),
  report: (body: unknown) => call('POST', '/v1/reports', Ok, { body }),
  follow: (workId: string, on: boolean) =>
    call(on ? 'PUT' : 'DELETE', `/v1/works/${workId}/follow`, Ok),
  readingList: (workId: string, on: boolean) =>
    call(on ? 'PUT' : 'DELETE', `/v1/works/${workId}/reading-list`, Ok),
  block: (penName: string, on: boolean) =>
    call(on ? 'PUT' : 'DELETE', `/v1/authors/${encodeURIComponent(penName)}/block`, Ok),
  search: (q: SearchQuery) =>
    get('/v1/search', SearchResult, {
      q: q.q,
      corner: q.corner,
      level: q.level,
      language: q.language,
      section: q.section,
      status: q.status,
      season: q.season?.toString(),
    }),
  library: () => get('/v1/me/library', LibraryPage),
  author: (penName: string) => get(`/v1/authors/${encodeURIComponent(penName)}`, AuthorPage),
  notifications: () => get('/v1/me/notifications', NotificationsPage),
  notificationOpen: (id: string) =>
    call('POST', `/v1/me/notifications/${id}/read`, NotificationOpened, { body: {} }),
  notificationsReadAll: () => call('POST', '/v1/me/notifications/read-all', Ok, { body: {} }),

  // --- stüdyo: yazım (dilim 4)
  studio: () => get('/v1/studio', StudioHome),
  wizard: () => get('/v1/studio/options', WizardOptions),
  createWork: (body: unknown) => call('POST', '/v1/studio/works', CreateWorkResponse, { body }),
  studioWork: (workId: string) => get(`/v1/studio/works/${enc(workId)}`, StudioWork),
  patchWork: (workId: string, body: unknown) =>
    call('PATCH', `/v1/studio/works/${enc(workId)}`, Ok, { body }),
  editor: (workId: string, partNo: number) =>
    get(`/v1/studio/works/${enc(workId)}/parts/${partNo}`, EditorState),
  saveDraft: (workId: string, partNo: number, body: unknown) =>
    call('PUT', `/v1/studio/works/${enc(workId)}/parts/${partNo}/draft`, SaveDraftResponse, {
      body,
    }),
  deleteDraft: (workId: string, partNo: number) =>
    call('DELETE', `/v1/studio/works/${enc(workId)}/parts/${partNo}`, Ok),
  scripture: (q: string, language: string) =>
    get('/v1/studio/scripture', ScriptureResults, { q, language }),
  submitCheck: (workId: string, partNo: number) =>
    get(`/v1/studio/works/${enc(workId)}/parts/${partNo}/submit`, SubmitCheck),
  submit: (workId: string, partNo: number, body: unknown) =>
    call('POST', `/v1/studio/works/${enc(workId)}/parts/${partNo}/submit`, SubmitResponse, {
      body,
    }),
  reschedule: (workId: string, partNo: number, body: unknown) =>
    call('PUT', `/v1/studio/works/${enc(workId)}/parts/${partNo}/schedule`, SubmitResponse, {
      body,
    }),
  cancelSchedule: (workId: string, partNo: number) =>
    call('DELETE', `/v1/studio/works/${enc(workId)}/parts/${partNo}/schedule`, Ok),
  calendar: (workId: string) => get(`/v1/studio/works/${enc(workId)}/calendar`, WorkCalendar),
  withdraw: (workId: string, partNo: number) =>
    call('POST', `/v1/studio/works/${enc(workId)}/parts/${partNo}/withdraw`, Ok, { body: {} }),
  authorReview: (workId: string, partNo: number) =>
    get(`/v1/studio/works/${enc(workId)}/parts/${partNo}/review`, AuthorReviewStatus),
  typoFix: (workId: string, partNo: number) =>
    get(`/v1/studio/works/${enc(workId)}/parts/${partNo}/typo-fix`, TypoFixState),
  submitTypoFix: (workId: string, partNo: number, text: string) =>
    call('POST', `/v1/studio/works/${enc(workId)}/parts/${partNo}/typo-fix`, Ok, {
      body: { text },
    }),

  // --- yayın denetimi (dilim 5)
  queue: (q: Record<string, string | undefined>) => get('/v1/review/queue', QueuePage, q),
  queueNext: () => call('POST', '/v1/review/queue/next', TakeResponse, { body: {} }),
  take: (id: string) => call('POST', `/v1/review/submissions/${enc(id)}/take`, Ok, { body: {} }),
  submission: (id: string) => get(`/v1/review/submissions/${enc(id)}`, ReviewSubmission),
  readEnd: (id: string) =>
    call('POST', `/v1/review/submissions/${enc(id)}/read-end`, Ok, { body: {} }),
  passages: (id: string, body: unknown) =>
    call('PUT', `/v1/review/submissions/${enc(id)}/passages`, Ok, { body }),
  handoff: (id: string, reason: string) =>
    call('POST', `/v1/review/submissions/${enc(id)}/handoff`, Ok, { body: { reason } }),
  safeguardingNotice: (id: string, body: unknown) =>
    call('POST', `/v1/review/submissions/${enc(id)}/safeguarding`, Ok, { body }),
  decisionContext: (id: string) =>
    get(`/v1/review/submissions/${enc(id)}/decision`, DecisionContext),
  decide: (id: string, body: unknown) =>
    call('POST', `/v1/review/submissions/${enc(id)}/decision`, DecisionResponse, { body }),
  guide: (q?: string) => get('/v1/review/guide', GuidePage, { q }),
  guideAcknowledge: () => call('POST', '/v1/review/guide/acknowledge', Ok, { body: {} }),
  guideUpsert: (body: unknown) => call('PUT', '/v1/review/guide/entries', Ok, { body }),
  metrics: (q: Record<string, string | undefined>) => get('/v1/review/metrics', Metrics, q),
  metricsCsv: (q: Record<string, string | undefined>) =>
    call('GET', '/v1/review/metrics/export', z.string(), { query: q, text: true }),
  // --- kurul, itiraz, şikâyet, yorum denetimi (dilim 7)
  boardList: (q: Record<string, string | undefined>) => get('/v1/review/board', BoardList, q),
  boardCase: (id: string) => get(`/v1/review/board/${enc(id)}`, BoardCase),
  boardVote: (id: string, body: unknown) =>
    call('POST', `/v1/review/board/${enc(id)}/vote`, Ok, { body }),
  boardRecuse: (id: string, body: unknown) =>
    call('POST', `/v1/review/board/${enc(id)}/recuse`, Ok, { body }),
  boardFinalize: (id: string, body: unknown) =>
    call('POST', `/v1/review/board/${enc(id)}/finalize`, BoardFinalizeResponse, { body }),
  reviewAppeals: () => get('/v1/review/appeals', AppealList),
  reviewAppeal: (id: string) => get(`/v1/review/appeals/${enc(id)}`, AppealReview),
  appealResult: (id: string, body: unknown) =>
    call('POST', `/v1/review/appeals/${enc(id)}/result`, Ok, { body }),
  appealEscalate: (id: string, body: unknown) =>
    call('POST', `/v1/review/appeals/${enc(id)}/escalate`, Ok, { body }),
  commentQueue: () => get('/v1/review/comments', CommentQueue),
  commentDecide: (id: string, body: unknown) =>
    call('POST', `/v1/review/comments/${enc(id)}/decision`, Ok, { body }),
  commentBan: (id: string, body: unknown) =>
    call('POST', `/v1/review/comments/${enc(id)}/ban`, Ok, { body }),
  commentSafeguarding: (id: string, body: unknown) =>
    call('POST', `/v1/review/comments/${enc(id)}/safeguarding`, Ok, { body }),
  reportQueue: () => get('/v1/review/reports', ReportQueue),
  reportResolve: (body: unknown) => call('POST', '/v1/review/reports/resolve', Ok, { body }),

  // --- yazar: istatistik, yorum yanıtı, itiraz, geri çekme (dilim 7)
  workStats: (workId: string, q: Record<string, string | undefined>) =>
    get(`/v1/studio/works/${enc(workId)}/stats`, WorkStats, q),
  authorComments: (workId?: string) => get('/v1/studio/comments', AuthorComments, { workId }),
  commentReply: (id: string, body: string) =>
    call('POST', `/v1/studio/comments/${enc(id)}/reply`, Ok, { body: { body } }),
  commentHide: (id: string) =>
    call('POST', `/v1/studio/comments/${enc(id)}/hide-commenter`, Ok, { body: {} }),
  appealForm: (id: string) => get(`/v1/studio/appeals/${enc(id)}`, AppealForm),
  appealFile: (id: string, body: unknown) =>
    call('POST', `/v1/studio/appeals/${enc(id)}`, Ok, { body }),
  appealWithdraw: (id: string) =>
    call('POST', `/v1/studio/appeals/${enc(id)}/withdraw`, Ok, { body: {} }),
  retireContext: (workId: string) => get(`/v1/studio/works/${enc(workId)}/retire`, RetireContext),
  retire: (workId: string, body: unknown) =>
    call('POST', `/v1/studio/works/${enc(workId)}/retire`, RetireResponse, { body }),

  // --- Faz 3 (dilim 12)
  translationPage: (workId: string) =>
    get(`/v1/studio/works/${enc(workId)}/translations`, TranslationPage),
  translationGrant: (workId: string, body: unknown) =>
    call('PUT', `/v1/studio/works/${enc(workId)}/translation-grant`, Ok, { body }),
  translationRevoke: (workId: string, body: unknown) =>
    call('POST', `/v1/studio/works/${enc(workId)}/translation-revoke`, Ok, { body }),
  translationClaim: (body: unknown) =>
    call('POST', '/v1/studio/translations/claim', TranslationClaimResponse, { body }),
  translationRelease: (claimId: string) =>
    call('POST', `/v1/studio/translations/${enc(claimId)}/release`, Ok, { body: {} }),
  workTranslations: (workId: string) =>
    get(`/v1/works/${enc(workId)}/translations`, WorkTranslations),
  mediaPage: () => get('/v1/studio/media', MediaPage),
  mediaStart: (body: unknown) =>
    call('POST', '/v1/studio/media/uploads', MediaUploadState, { body }),
  mediaState: (id: string) => get(`/v1/studio/media/uploads/${enc(id)}`, MediaUploadState),
  mediaLink: (body: unknown) => call('POST', '/v1/studio/media/link', MediaUploadState, { body }),
  mediaReset: (id: string) =>
    call('POST', `/v1/studio/media/${enc(id)}/reset`, MediaUploadState, { body: {} }),
  mediaOrder: (ids: string[]) => call('POST', '/v1/studio/media/order', Ok, { body: { ids } }),
  mediaRemove: (id: string) => call('POST', `/v1/studio/media/${enc(id)}/remove`, Ok, { body: {} }),
  mediaAttach: (id: string, body: unknown) =>
    call('POST', `/v1/studio/media/${enc(id)}/attach`, Ok, { body }),
  mediaDetach: (id: string, body: unknown) =>
    call('POST', `/v1/studio/media/${enc(id)}/detach`, Ok, { body }),
  /** Dosya parçası (ham bayt). Yanıt gövdesi ve durum kodu olduğu gibi döner. */
  mediaChunk: (id: string, offset: number, body: ArrayBuffer) =>
    raw('PUT', `/v1/studio/media/uploads/${enc(id)}`, { query: { offset: String(offset) }, body }),
  mediaFile: (id: string) => raw('GET', `/v1/media/${enc(id)}/file`),
  partMedia: (workId: string, partNo: number) =>
    get(`/v1/works/${enc(workId)}/parts/${partNo}/media`, PartMediaList),
  critiqueDesk: () => get('/v1/studio/critiques', CritiqueDesk),
  critiqueCreate: (body: unknown) => call('POST', '/v1/studio/critiques', Ok, { body }),
  critiqueEdit: (id: string, body: unknown) =>
    call('PUT', `/v1/studio/critiques/${enc(id)}`, Ok, { body }),
  critiqueSubmit: (id: string) =>
    call('POST', `/v1/studio/critiques/${enc(id)}/submit`, Ok, { body: {} }),
  critiqueReply: (id: string, body: unknown) =>
    call('POST', `/v1/studio/critiques/${enc(id)}/reply`, Ok, { body }),
  critiqueQueue: () => get('/v1/review/critiques', CritiqueQueue),
  critiqueDecide: (id: string, body: unknown) =>
    call('POST', `/v1/review/critiques/${enc(id)}/decision`, Ok, { body }),
  workCritiques: (workId: string) => get(`/v1/works/${enc(workId)}/critiques`, WorkCritiques),

  // --- ortak eser ve ortak kimlik (dilim 13)
  contributors: (workId: string) =>
    get(`/v1/studio/works/${enc(workId)}/contributors`, ContributorsPage),
  contributorInvite: (workId: string, body: unknown) =>
    call('POST', `/v1/studio/works/${enc(workId)}/contributors`, Ok, { body }),
  contributorShares: (workId: string, body: unknown) =>
    call('PUT', `/v1/studio/works/${enc(workId)}/contributors/shares`, Ok, { body }),
  contributorRemove: (workId: string, accountId: string) =>
    call('POST', `/v1/studio/works/${enc(workId)}/contributors/${enc(accountId)}/remove`, Ok, {
      body: {},
    }),
  contributions: () => get('/v1/studio/contributions', ContributionsPage),
  contributionAccept: (workId: string, body: unknown) =>
    call('POST', `/v1/studio/contributions/${enc(workId)}/accept`, Ok, { body }),
  contributionDecline: (workId: string) =>
    call('POST', `/v1/studio/contributions/${enc(workId)}/decline`, Ok, { body: {} }),
  contributionLeave: (workId: string) =>
    call('POST', `/v1/studio/contributions/${enc(workId)}/leave`, Ok, { body: {} }),
  oidcInteraction: () => oidcCall('GET', '/v1/oidc/interactions/current', InteractionView),
  oidcConfirm: () =>
    oidcCall('POST', '/v1/oidc/interactions/current/confirm', InteractionResult, {
      consent: true,
    }),
  oidcAbort: () => oidcCall('POST', '/v1/oidc/interactions/current/abort', InteractionResult, {}),
  connections: () => get('/v1/account/connections', ConnectionsPage),
  connectionRevoke: (clientId: string) =>
    call('POST', `/v1/account/connections/${enc(clientId)}/revoke`, Ok, { body: {} }),
  oauthClients: () => get('/v1/admin/oauth-clients', OAuthClientsPage),
  oauthClientCreate: (body: unknown) =>
    call('POST', '/v1/admin/oauth-clients', OAuthClientCreated, { body }),
  oauthClientStatus: (clientId: string, body: unknown) =>
    call('POST', `/v1/admin/oauth-clients/${enc(clientId)}/status`, Ok, { body }),
  apiKeyCreate: (clientId: string, body: unknown) =>
    call('POST', `/v1/admin/oauth-clients/${enc(clientId)}/keys`, ApiKeyCreated, { body }),
  apiKeyRevoke: (keyId: string) =>
    call('POST', `/v1/admin/api-keys/${enc(keyId)}/revoke`, Ok, { body: {} }),

  // --- Faz 2 (dilim 11)
  badges: () => get('/v1/me/badges', BadgesPage),
  archive: (q: Record<string, string | undefined>) => get('/v1/archive', ArchivePage, q),
  littlePens: (eser?: string) => get('/v1/little-pens', LittlePensPage, { eser }),
  workshops: () => get('/v1/workshops', WorkshopsPage),
  workshopRegister: (id: string) =>
    call('POST', `/v1/workshops/${enc(id)}/register`, RegisterResult, { body: {} }),
  workshopUnregister: (id: string) =>
    call('POST', `/v1/workshops/${enc(id)}/unregister`, Ok, { body: {} }),
  adminWorkshops: () => get('/v1/admin/workshops', WorkshopsAdmin),
  adminWorkshopCreate: (body: unknown) => call('POST', '/v1/admin/workshops', Ok, { body }),
  adminWorkshopCancel: (id: string, reason: string) =>
    call('POST', `/v1/admin/workshops/${enc(id)}/cancel`, Ok, { body: { reason } }),
  adminWorkshopRecording: (id: string, url: string) =>
    call('POST', `/v1/admin/workshops/${enc(id)}/recording`, Ok, { body: { url } }),
  adminWorkshopAttendance: (id: string, body: unknown) =>
    call('POST', `/v1/admin/workshops/${enc(id)}/attendance`, Ok, { body }),
  adminWorkshopComplete: (id: string) =>
    call('POST', `/v1/admin/workshops/${enc(id)}/complete`, Ok, { body: {} }),
  adminLanguages: () => get('/v1/admin/languages', LanguagesPage),
  adminLanguageSave: (body: unknown) => call('POST', '/v1/admin/languages', Ok, { body }),
  adminLanguageCheck: (code: string, body: unknown) =>
    call('POST', `/v1/admin/languages/${enc(code)}/checks`, Ok, { body }),
  adminLanguageOpen: (code: string, target: string) =>
    call('POST', `/v1/admin/languages/${enc(code)}/open`, Ok, { body: { target } }),
  adminRegionSave: (body: unknown) => call('POST', '/v1/admin/regions', Ok, { body }),
  adminRegionOpen: (code: string) =>
    call('POST', `/v1/admin/regions/${enc(code)}/open`, Ok, { body: {} }),
  adminAnalytics: (q: Record<string, string | undefined>) =>
    get('/v1/admin/analytics', AnalyticsPage, q),
  adminAnalyticsExport: (q: Record<string, string | undefined>) =>
    get('/v1/admin/analytics/export', DataExportFile, q),
  adminQuestionsExport: () =>
    call('POST', '/v1/admin/analytics/questions', DataExportFile, { body: {} }),
  applications: () => get('/v1/studio/applications', ApplicationPage),
  apply: (body: unknown) => call('POST', '/v1/studio/applications', ApplyResponse, { body }),
  applicationWithdraw: (id: string) =>
    call('POST', `/v1/studio/applications/${enc(id)}/withdraw`, Ok, { body: {} }),
  anthologyInvitation: (id: string) => get(`/v1/studio/anthology/${enc(id)}`, AnthologyInvitation),
  anthologyRespond: (id: string, body: unknown) =>
    call('POST', `/v1/studio/anthology/${enc(id)}`, Ok, { body }),
  anthologyWithdraw: (id: string) =>
    call('POST', `/v1/studio/anthology/${enc(id)}/withdraw`, Ok, { body: {} }),
  littlePensMine: () => get('/v1/little-pens/mine', LittlePensSubmitPage),
  littlePenSubmit: (body: unknown) => call('POST', '/v1/little-pens', Ok, { body }),
  littlePenWithdraw: (workId: string) =>
    call('POST', `/v1/little-pens/${enc(workId)}/withdraw`, Ok),
  littlePenResubmit: (workId: string, text: string) =>
    call('POST', `/v1/little-pens/${enc(workId)}/resubmit`, Ok, { body: { text } }),
  littlePenConsent: (token: string) =>
    get(`/v1/little-pens/consent/${enc(token)}`, LittlePenConsentPage),
  littlePenConsentDecide: (token: string, approve: boolean) =>
    call('POST', `/v1/little-pens/consent/${enc(token)}`, Ok, { body: { approve } }),
  reviewApplications: () => get('/v1/review/applications', ApplicationsBoard),
  applicationVerdict: (id: string, body: unknown) =>
    call('POST', `/v1/review/applications/${enc(id)}/verdict`, Ok, { body }),
  applicationRecuse: (id: string) =>
    call('POST', `/v1/review/applications/${enc(id)}/recuse`, Ok, { body: {} }),
  secondReviews: (id?: string) => get('/v1/review/second-reviews', SecondReviewPage, { id }),
  secondReviewSave: (id: string, body: unknown) =>
    call('POST', `/v1/review/second-reviews/${enc(id)}`, Ok, { body }),
  secondReviewSample: () =>
    call('POST', '/v1/review/second-reviews/sample', SampleResult, { body: {} }),
  shifts: (hafta?: string) => get('/v1/review/shifts', ShiftsPage, { hafta }),
  shiftAssign: (body: unknown) => call('POST', '/v1/review/shifts', Ok, { body }),
  shiftCancel: (id: string) =>
    call('POST', `/v1/review/shifts/${enc(id)}/cancel`, Ok, { body: {} }),
  shiftHandover: (id: string, reason: string) =>
    call('POST', `/v1/review/shifts/${enc(id)}/handover`, Ok, { body: { reason } }),
  shiftBackup: (id: string) =>
    call('POST', `/v1/review/shifts/${enc(id)}/backup`, Ok, { body: {} }),
  child: (linkId: string) => get(`/v1/guardian/children/${enc(linkId)}`, ChildPage),
  childSettings: (linkId: string, body: unknown) =>
    call('PUT', `/v1/guardian/children/${enc(linkId)}/settings`, Ok, { body }),
  childFreeze: (linkId: string, frozen: boolean) =>
    call('POST', `/v1/guardian/children/${enc(linkId)}/freeze`, Ok, { body: { frozen } }),
  teacher: () => get('/v1/teacher', TeacherPage),
  institutions: (q: string) => get('/v1/institutions', InstitutionResults, { q }),
  teacherApply: (body: unknown) => call('POST', '/v1/teacher', Ok, { body }),
  adminTeachers: () => get('/v1/admin/teachers', TeachersAdmin),
  adminTeacherDecide: (inst: string, acc: string, body: unknown) =>
    call('POST', `/v1/admin/teachers/${enc(inst)}/${enc(acc)}`, Ok, { body }),
  adminAnthologies: (seasonId: string) =>
    get(`/v1/admin/seasons/${enc(seasonId)}/anthologies`, AnthologyAdmin),
  adminAnthologyCreate: (seasonId: string, body: unknown) =>
    call('POST', `/v1/admin/seasons/${enc(seasonId)}/anthologies`, Ok, { body }),
  adminAnthologyPrinted: (id: string) =>
    call('POST', `/v1/admin/anthologies/${enc(id)}/printed`, Ok, { body: {} }),
  adminAnthologyExport: (id: string) =>
    get(`/v1/admin/anthologies/${enc(id)}/export`, DataExportFile),
};

/** 404 ise sayfa "bulunamadı" gösterir; diğer hatalar error.tsx'e gider. */
export async function orNotFound<T>(p: Promise<T>): Promise<T> {
  try {
    return await p;
  } catch (e) {
    if (e instanceof ApiFailure && (e.status === 404 || e.status === 400)) notFound();
    throw e;
  }
}
