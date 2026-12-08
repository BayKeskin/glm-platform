import { Body, Controller, Get, Param, Post, Put, UnauthorizedException } from '@nestjs/common';
import {
  type NotificationOpened,
  type NotificationSettings,
  NotificationSettingsBody,
  type NotificationsPage,
  type Ok,
  Uuid,
} from '@qlm/contracts';
import { Session, type SessionRef } from '../../core/auth';
import { ZodPipe } from '../../core/zod.pipe';
import { NotifyService } from './notify.service';

@Controller('v1/me/notification-settings')
export class NotifyController {
  constructor(private readonly notify: NotifyService) {}

  /** H-13 */
  @Get()
  get(@Session() s: SessionRef): Promise<NotificationSettings> {
    if (!s) throw new UnauthorizedException();
    return this.notify.settings(s.accountId);
  }

  @Put()
  async put(
    @Session() s: SessionRef,
    @Body(new ZodPipe(NotificationSettingsBody)) body: NotificationSettingsBody,
  ): Promise<Ok> {
    if (!s) throw new UnauthorizedException();
    await this.notify.save(s.accountId, body);
    return { ok: true };
  }
}

@Controller('v1/me/notifications')
export class NotificationsController {
  constructor(private readonly notify: NotifyService) {}

  /** O-13 */
  @Get()
  list(@Session() s: SessionRef): Promise<NotificationsPage> {
    if (!s) throw new UnauthorizedException();
    return this.notify.list(s.accountId);
  }

  @Post('read-all')
  async readAll(@Session() s: SessionRef): Promise<Ok> {
    if (!s) throw new UnauthorizedException();
    await this.notify.readAll(s.accountId);
    return { ok: true };
  }

  @Post(':id/read')
  open(
    @Param('id', new ZodPipe(Uuid)) id: string,
    @Session() s: SessionRef,
  ): Promise<NotificationOpened> {
    if (!s) throw new UnauthorizedException();
    return this.notify.open(s.accountId, id);
  }
}
