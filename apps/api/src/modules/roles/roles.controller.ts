import { Body, Controller, Get, Param, Post, UnauthorizedException } from '@nestjs/common';
import {
  GrantRoleBody,
  NoncompetingBody,
  type Ok,
  RevokeRoleBody,
  type RolesPage,
  RoleVerifyBody,
  TeacherDecisionBody,
  type TeachersAdmin,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { RolesService } from './roles.service';
import { TeachersAdminService } from './teachers.service';

const need = (s: SessionRef): string => {
  if (!s) throw new UnauthorizedException();
  return s.accountId;
};

/** K-06: roller ve görevler. */
@Controller('v1/admin')
export class RolesController {
  constructor(
    private readonly roles: RolesService,
    private readonly teachers: TeachersAdminService,
  ) {}

  @Get('roles')
  page(@Session() s: SessionRef): Promise<RolesPage> {
    return this.roles.page(need(s));
  }
  @Post('roles')
  grant(@Body(new ZodPipe(GrantRoleBody)) b: GrantRoleBody, @Session() s: SessionRef): Promise<Ok> {
    return this.roles.grant(need(s), b);
  }
  @Post('roles/:roleId/revoke')
  revoke(
    @Param('roleId') id: string,
    @Body(new ZodPipe(RevokeRoleBody)) b: RevokeRoleBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.roles.revoke(need(s), id, b);
  }
  @Post('verifications')
  verify(
    @Body(new ZodPipe(RoleVerifyBody)) b: RoleVerifyBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.roles.verify(need(s), b);
  }
  @Post('noncompeting')
  noncompeting(
    @Body(new ZodPipe(NoncompetingBody)) b: NoncompetingBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.roles.noncompeting(need(s), b);
  }
  @Get('teachers')
  teacherList(@Session() s: SessionRef): Promise<TeachersAdmin> {
    return this.teachers.page(need(s));
  }
  @Post('teachers/:institutionId/:accountId')
  teacherDecide(
    @Param('institutionId') inst: string,
    @Param('accountId') acc: string,
    @Body(new ZodPipe(TeacherDecisionBody)) b: TeacherDecisionBody,
    @Session() s: SessionRef,
  ): Promise<Ok> {
    return this.teachers.decide(need(s), inst, acc, b);
  }
}
