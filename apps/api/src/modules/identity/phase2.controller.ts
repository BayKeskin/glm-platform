import {
  Body,
  Controller,
  Get,
  Param,
  Post,
  Put,
  Query,
  UnauthorizedException,
} from '@nestjs/common';
import {
  ChildFreezeBody,
  type ChildPage,
  ChildSettingsBody,
  InstitutionQuery,
  type InstitutionResults,
  type Ok,
  TeacherApplyBody,
  type TeacherPage,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { uuid } from '../program/admin-base';
import { ChildService } from './child.service';
import { TeacherService } from './teacher.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** Faz 2 veli ve öğretmen uçları: V-02 çocuk etkinliği, V-04 kurum doğrulama. */
@Controller('v1')
export class Phase2IdentityController {
  constructor(
    private readonly child: ChildService,
    private readonly teacher: TeacherService,
  ) {}

  // ---- V-02
  @Get('guardian/children/:linkId')
  childPage(@Param('linkId') id: string, @Session() s: SessionRef): Promise<ChildPage> {
    return this.child.page(need(s), uuid(id));
  }
  @Put('guardian/children/:linkId/settings')
  childSettings(
    @Param('linkId') id: string,
    @Body(new ZodPipe(ChildSettingsBody)) b: ChildSettingsBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.child.saveSettings(need(s), uuid(id), b);
  }
  @Post('guardian/children/:linkId/freeze')
  childFreeze(
    @Param('linkId') id: string,
    @Body(new ZodPipe(ChildFreezeBody)) b: ChildFreezeBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.child.freeze(need(s), uuid(id), b.frozen);
  }

  // ---- V-04
  @Get('teacher')
  teacherPage(@Session() s: SessionRef): Promise<TeacherPage> {
    return this.teacher.page(need(s));
  }
  @Get('institutions')
  institutions(
    @Query(new ZodPipe(InstitutionQuery)) q: InstitutionQuery,
    @Session() s: SessionRef,
  ): Promise<InstitutionResults> {
    need(s);
    return this.teacher.search(q.q);
  }
  @Post('teacher')
  teacherApply(
    @Body(new ZodPipe(TeacherApplyBody)) b: TeacherApplyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.teacher.apply(need(s), b);
  }
}
