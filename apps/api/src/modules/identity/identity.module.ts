import { Logger, Module, type OnModuleDestroy, type OnModuleInit } from '@nestjs/common';
import { config } from '../../core/config';
import { DefaultMailer, Mailer } from '../../core/mailer';
import { NotifyModule } from '../notify/notify.module';
import { AdminBase } from '../program/admin-base';
import { AuthService } from './auth.service';
import { ChildService } from './child.service';
import { DataService } from './data.service';
import { GuardianService } from './guardian.service';
import { IdentityController } from './identity.controller';
import { IdentityService } from './identity.service';
import { OidcController } from './oidc/oidc.controller';
import { OidcService } from './oidc/oidc.service';
import { OidcAdminService } from './oidc/oidc-admin.service';
import { OpenApiService } from './oidc/open-api.service';
import { Phase2IdentityController } from './phase2.controller';
import { ProfileService } from './profile.service';
import { TeacherService } from './teacher.service';

/** Kimlik ve onay: hesap, doğrulama, oturum, yaş, veli bağı, rumuz, rıza kayıtları. */
@Module({
  imports: [NotifyModule],
  controllers: [IdentityController, Phase2IdentityController, OidcController],
  providers: [
    IdentityService,
    AuthService,
    ProfileService,
    GuardianService,
    DataService,
    ChildService,
    TeacherService,
    AdminBase,
    OidcService,
    OidcAdminService,
    OpenApiService,
    { provide: Mailer, useClass: DefaultMailer },
  ],
  exports: [IdentityService, AuthService, GuardianService, OidcService],
})
export class IdentityModule implements OnModuleInit, OnModuleDestroy {
  private timer: NodeJS.Timeout | null = null;
  constructor(private readonly guardian: GuardianService) {}
  /** Davet süresi, hatırlatma ve reddedilen hesabın kapanışı dakikada bir (GUARDIAN_WORKER=0 ile kapanır). */
  onModuleInit() {
    if (!config.guardianWorker) return;
    this.timer = setInterval(() => {
      this.guardian.tick().catch((e) => new Logger('Veli').error(`Veli çalışması başarısız: ${e}`));
    }, 60_000);
    this.timer.unref();
  }
  onModuleDestroy() {
    if (this.timer) clearInterval(this.timer);
  }
}
