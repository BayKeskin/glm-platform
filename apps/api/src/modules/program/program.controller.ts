import {
  Body,
  Controller,
  Delete,
  Get,
  Param,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  AdvanceBody,
  CancelSeasonBody,
  type CategoriesPage,
  CategoryBody,
  type Dashboard,
  type DraftSaved,
  ExtendBody,
  LegalDraftBody,
  type LegalPage,
  LegalPublishBody,
  LockRulesBody,
  NewCategoryBody,
  type Ok,
  ProgramBody,
  type RulesPage,
  type RulesPreview,
  SaveRulesBody,
  type ScriptureAdminPage,
  ScriptureAdminQuery,
  ScriptureBody,
  SeasonBody,
  type SeasonCreated,
  SeasonSelectQuery,
  type SeasonsPage,
  SuggestionDecisionBody,
  type ThemeAdminPage,
  ThemeBody,
  ThemeResourceBody,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { DashboardService } from './dashboard.service';
import { LegalService } from './legal.service';
import { RulesService } from './rules.service';
import { ScriptureService } from './scripture.service';
import { SeasonService } from './season.service';
import { ThemeService } from './theme.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/**
 * Yönetim paneli: K-01…K-05, K-17, K-19. Görev denetimi servislerde yapılır (403); her yazma
 * işlemi denetim kaydına düşer.
 */
@Controller('v1/admin')
export class ProgramController {
  constructor(
    private readonly dash: DashboardService,
    private readonly seasons: SeasonService,
    private readonly themes: ThemeService,
    private readonly rules: RulesService,
    private readonly legal: LegalService,
    private readonly scripture: ScriptureService,
  ) {}

  @Get('dashboard')
  dashboard(@Session() s: SessionRef): Promise<Dashboard> {
    return this.dash.get(need(s));
  }

  // ---- K-02
  @Get('seasons')
  seasonsPage(
    @Query(new ZodPipe(SeasonSelectQuery)) q: SeasonSelectQuery,
    @Session() s: SessionRef,
  ): Promise<SeasonsPage> {
    return this.seasons.page(need(s), q.season);
  }
  @Put('program')
  saveProgram(
    @Body(new ZodPipe(ProgramBody)) b: ProgramBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.saveProgram(need(s), b);
  }
  @Post('seasons')
  createSeason(
    @Body(new ZodPipe(SeasonBody)) b: SeasonBody,
    @Session() s: SessionRef,
  ): Promise<SeasonCreated> {
    return this.seasons.create(need(s), b);
  }
  @Put('seasons/:seasonId')
  saveSeason(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(SeasonBody)) b: SeasonBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.save(need(s), id, b);
  }
  @Post('seasons/:seasonId/announce')
  announce(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(AdvanceBody)) b: AdvanceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.announce(need(s), id, b);
  }
  @Post('seasons/:seasonId/advance')
  advance(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(AdvanceBody)) b: AdvanceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.advance(need(s), id, b);
  }
  @Post('seasons/:seasonId/extensions')
  extend(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(ExtendBody)) b: ExtendBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.extend(need(s), id, b);
  }
  @Post('extensions/:extensionId/approve')
  approveExtension(@Param('extensionId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.seasons.approveExtension(need(s), id);
  }
  @Post('seasons/:seasonId/cancel')
  cancel(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(CancelSeasonBody)) b: CancelSeasonBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.seasons.cancel(need(s), id, b);
  }

  // ---- K-03
  @Get('seasons/:seasonId/themes')
  themePage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<ThemeAdminPage> {
    return this.themes.page(need(s), id);
  }
  @Put('seasons/:seasonId/themes/:language')
  saveTheme(
    @Param('seasonId') id: string,
    @Param('language') lang: string,
    @Body(new ZodPipe(ThemeBody)) b: ThemeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.save(need(s), id, lang, b);
  }
  @Post('seasons/:seasonId/themes/:language/review')
  themeReview(
    @Param('seasonId') id: string,
    @Param('language') lang: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.requestReview(need(s), id, lang);
  }
  @Post('seasons/:seasonId/themes/:language/approve')
  themeApprove(
    @Param('seasonId') id: string,
    @Param('language') lang: string,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.approve(need(s), id, lang);
  }
  @Post('seasons/:seasonId/resources')
  createResource(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(ThemeResourceBody)) b: ThemeResourceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.createResource(need(s), id, b);
  }
  @Put('resources/:resourceId')
  saveResource(
    @Param('resourceId') id: string,
    @Body(new ZodPipe(ThemeResourceBody)) b: ThemeResourceBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.saveResource(need(s), id, b);
  }
  @Delete('resources/:resourceId')
  deleteResource(@Param('resourceId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.themes.deleteResource(need(s), id);
  }

  // ---- K-04
  @Get('seasons/:seasonId/categories')
  categories(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<CategoriesPage> {
    return this.themes.categories(need(s), id);
  }
  @Post('seasons/:seasonId/categories')
  createCategory(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(NewCategoryBody)) b: NewCategoryBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.createCategory(need(s), id, b);
  }
  @Put('categories/:categoryId')
  saveCategory(
    @Param('categoryId') id: string,
    @Body(new ZodPipe(CategoryBody)) b: CategoryBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.themes.saveCategory(need(s), id, b);
  }

  // ---- K-05
  @Get('seasons/:seasonId/rules')
  rulesPage(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<RulesPage> {
    return this.rules.page(need(s), id);
  }
  @Put('seasons/:seasonId/rules')
  saveRules(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(SaveRulesBody)) b: SaveRulesBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rules.save(need(s), id, b);
  }
  @Post('seasons/:seasonId/rules/lock')
  lockRules(
    @Param('seasonId') id: string,
    @Body(new ZodPipe(LockRulesBody)) b: LockRulesBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.rules.lock(need(s), id, b);
  }
  @Get('seasons/:seasonId/rules/preview')
  preview(@Param('seasonId') id: string, @Session() s: SessionRef): Promise<RulesPreview> {
    return this.rules.preview(need(s), id);
  }

  // ---- K-17
  @Get('legal')
  legalPage(@Session() s: SessionRef): Promise<LegalPage> {
    return this.legal.page(need(s));
  }
  @Post('legal/drafts')
  saveDraft(
    @Body(new ZodPipe(LegalDraftBody)) b: LegalDraftBody,
    @Session() s: SessionRef,
  ): Promise<DraftSaved> {
    return this.legal.saveDraft(need(s), b);
  }
  @Delete('legal/drafts/:draftId')
  deleteDraft(@Param('draftId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.legal.deleteDraft(need(s), id);
  }
  @Post('legal/drafts/:draftId/publish')
  publishDraft(
    @Param('draftId') id: string,
    @Body(new ZodPipe(LegalPublishBody)) b: LegalPublishBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.legal.publish(need(s), id, b);
  }

  // ---- K-19
  @Get('scripture')
  scripturePage(
    @Query(new ZodPipe(ScriptureAdminQuery)) q: ScriptureAdminQuery,
    @Session() s: SessionRef,
  ): Promise<ScriptureAdminPage> {
    return this.scripture.page(need(s), q);
  }
  @Post('scripture')
  addScripture(
    @Body(new ZodPipe(ScriptureBody)) b: ScriptureBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.scripture.add(need(s), b);
  }
  @Post('scripture/suggestions/:suggestionId')
  decide(
    @Param('suggestionId') id: string,
    @Body(new ZodPipe(SuggestionDecisionBody)) b: SuggestionDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.scripture.decide(need(s), id, b);
  }
  @Put('scripture/:sourceId')
  editScripture(
    @Param('sourceId') id: string,
    @Body(new ZodPipe(ScriptureBody)) b: ScriptureBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.scripture.edit(need(s), id, b);
  }
  @Post('scripture/:sourceId/verify')
  verifyScripture(@Param('sourceId') id: string, @Session() s: SessionRef): Promise<Ok> {
    return this.scripture.verify(need(s), id);
  }
}
