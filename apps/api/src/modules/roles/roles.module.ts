import { Module } from '@nestjs/common';
import { ProgramModule } from '../program/program.module';
import { RolesController } from './roles.controller';
import { RolesService } from './roles.service';
import { TeachersAdminService } from './teachers.service';

@Module({
  imports: [ProgramModule],
  controllers: [RolesController],
  providers: [RolesService, TeachersAdminService],
})
export class RolesModule {}
