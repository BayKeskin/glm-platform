import { randomUUID } from 'node:crypto';
import { Injectable } from '@nestjs/common';
import type {
  AuthNext,
  ChallengeInfo,
  Channel,
  LoginBody,
  LoginResponse,
  RegionsResponse,
  RegisterBody,
  RegisterResponse,
  VerifyBody,
  VerifyResponse,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import type { OnboardingRef } from '../../core/auth';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { Mailer } from '../../core/mailer';
import { hashPassword, newCode, newToken, sha256, verifyPassword } from '../../core/secrets';
import { rules } from './auth.rules';
import { ageOn, maskTarget, normalizeEmail, normalizePhone } from './identity.util';
import { pendingDocuments } from './legal';

type Purpose = 'register' | 'login' | 'contact_change';

const BAD_CREDENTIALS =
  'E-posta, telefon ya da şifre hatalı. Bilgilerinizi kontrol edip yeniden deneyin.';

@Injectable()
export class AuthService {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly mailer: Mailer,
  ) {}

  // ---------------------------------------------------------------- H-01
  async regions(): Promise<RegionsResponse> {
    const regions = await this.db.selectFrom('regions').selectAll().orderBy('code').execute();
    const languages = await this.db
      .selectFrom('languages')
      .select(['code', 'name_native'])
      .where('ui_enabled', '=', true)
      .execute();
    const theme = await this.db
      .selectFrom('themes')
      .select('title')
      .where('language_code', '=', config.defaultLanguage)
      .where('approved_at', 'is not', null)
      .orderBy('approved_at', 'desc')
      .executeTakeFirst();
    return {
      regions: regions.map((r) => ({
        code: r.code.trim(),
        name: (r.name_i18n as Record<string, string>)[config.defaultLanguage] ?? r.code,
        isOpen: r.is_open,
        defaultLanguage: r.default_language,
        channels: r.verification_channels.filter(
          (c): c is Channel => c === 'email' || c === 'phone',
        ),
      })),
      languages: languages.map((l) => ({ code: l.code, name: l.name_native })),
      themeTitle: theme?.title ?? null,
    };
  }

  async waitlist(regionCode: string, email: string): Promise<void> {
    await this.db
      .insertInto('region_waitlist')
      .values({ region_code: regionCode.toUpperCase(), email: normalizeEmail(email) })
      .onConflict((oc) => oc.doNothing())
      .execute();
  }

  // ---------------------------------------------------------------- H-02
  async register(body: RegisterBody): Promise<RegisterResponse> {
    const region = await this.db
      .selectFrom('regions')
      .selectAll()
      .where('code', '=', body.regionCode.toUpperCase())
      .executeTakeFirst();
    if (!region?.is_open) return { next: 'region_closed' };

    const birth = new Date(`${body.birthDate}T00:00:00Z`);
    const age = ageOn(birth);
    if (Number.isNaN(birth.getTime()) || age < 0 || age > 120)
      throw apiError(
        400,
        'validation',
        'Doğum tarihi geçerli görünmüyor. Gün, ay ve yılı yeniden girin.',
        {
          birthDate: 'Geçerli bir doğum tarihi girin.',
        },
      );
    // Doğum tarihi bu noktadan sonra yalnızca hesap açılırsa saklanır.
    if (age < (region.open_min_age ?? region.min_account_age)) return { next: 'age_block' };

    const channels = region.verification_channels;
    if (!channels.includes(body.channel))
      throw apiError(
        400,
        'validation',
        'Bu ülkede seçtiğiniz kanal kullanılamıyor. Diğer kanalı seçin.',
        {
          address: 'Bu kanal kullanılamıyor.',
        },
      );
    const address =
      body.channel === 'email'
        ? normalizeEmail(body.address)
        : normalizePhone(body.address, region.code);
    if (!address || (body.channel === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(address)))
      throw apiError(
        400,
        'validation',
        'Adres geçerli görünmüyor. Yazımı denetleyip yeniden deneyin.',
        {
          address:
            body.channel === 'email' ? 'Geçerli bir e-posta yazın.' : 'Geçerli bir telefon yazın.',
        },
      );

    const lang = await this.db
      .selectFrom('languages')
      .select('code')
      .where('code', '=', body.uiLanguage)
      .where('ui_enabled', '=', true)
      .executeTakeFirst();
    const uiLanguage = lang?.code ?? region.default_language;

    const column = body.channel === 'email' ? 'email' : 'phone';
    const existing = await this.db
      .selectFrom('accounts')
      .select(['id', 'status'])
      .where(column, '=', address)
      .executeTakeFirst();

    let accountId: string | null = null;
    // Her dalda bir scrypt özeti hesaplanır; yanıt süresinden adresin kayıtlı olduğu anlaşılmasın.
    const passwordHash = await hashPassword(body.password);
    if (existing) {
      const unverified =
        existing.status === 'pending_verification' && !(await this.hasVerified(existing.id));
      if (unverified) {
        // Doğrulanmamış kayıt: yeni bilgilerle yeniden başlatılır (kayıtta kişisel veri yoktur).
        await this.db
          .updateTable('accounts')
          .set({
            birth_date: body.birthDate,
            password_hash: passwordHash,
            region_code: region.code,
            ui_language: uiLanguage,
            timezone: region.default_timezone,
          })
          .where('id', '=', existing.id)
          .execute();
        accountId = existing.id;
      }
    } else {
      try {
        const row = await this.db
          .insertInto('accounts')
          .values({
            [column]: address,
            password_hash: passwordHash,
            birth_date: body.birthDate,
            region_code: region.code,
            ui_language: uiLanguage,
            timezone: region.default_timezone,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        accountId = row.id;
      } catch (e) {
        if ((e as { code?: string }).code !== '23505') throw e; // eşzamanlı kayıt: var sayılır
      }
    }

    if (accountId) {
      const c = await this.issueChallenge(accountId, body.channel, address, 'register');
      return { next: 'verify', ...pick(c) };
    }
    // Adres başka bir hesapta kayıtlı: hesabın varlığı açık edilmez. Aynı biçimde, doğru kodu
    // hiç gönderilmemiş sahte bir doğrulama kaydı döner; adrese "giriş yapın" iletisi gider.
    const owner = existing ?? (await this.accountByAddress(body.channel, address));
    const c = await this.issueChallenge(owner?.id ?? null, body.channel, address, 'register', {
      send: false,
    });
    await this.mailer.send({
      channel: body.channel,
      to: address,
      subject: 'qLm: bu adresle bir hesabınız var',
      body: `Bu adresle qLm'de zaten bir hesap var. Giriş yapın: ${config.webUrl}/giris — şifrenizi unuttuysanız: ${config.webUrl}/sifre`,
    });
    return { next: 'verify', ...pick(c) };
  }

  private async accountByAddress(channel: Channel, address: string) {
    return this.db
      .selectFrom('accounts')
      .select('id')
      .where(channel === 'email' ? 'email' : 'phone', '=', address)
      .executeTakeFirst();
  }

  private async hasVerified(accountId: string): Promise<boolean> {
    const r = await this.db
      .selectFrom('account_verifications')
      .select('id')
      .where('account_id', '=', accountId)
      .where('purpose', '=', 'register')
      .where('verified_at', 'is not', null)
      .limit(1)
      .executeTakeFirst();
    return !!r;
  }

  // ---------------------------------------------------------------- doğrulama kodu
  /**
   * Kod üretir ve gönderir. send:false (ya da hesap yok) iken kayıt gerçekten oluşur ama doğru kod
   * kimseye gitmez; dışarıdan gerçek kayıttan ayırt edilemez.
   */
  private async issueChallenge(
    accountId: string | null,
    channel: Channel,
    target: string,
    purpose: Purpose,
    opt: { send?: boolean; fingerprint?: string | null } = {},
  ): Promise<ChallengeInfo> {
    await this.assertChallengeBudget(target, purpose);
    const id = randomUUID();
    const code = newCode();
    const send = opt.send !== false && accountId !== null;
    // Sahte kayıt için hesap gerekir (yabancı anahtar); yoksa herhangi bir hesaba bağlanmaz, kayıt atlanır.
    if (accountId) {
      await this.db
        .updateTable('account_verifications')
        .set({ expires_at: new Date() })
        .where('account_id', '=', accountId)
        .where('purpose', '=', purpose)
        .where('verified_at', 'is', null)
        .where('expires_at', '>', new Date())
        .execute();
      await this.db
        .insertInto('account_verifications')
        .values({
          id,
          account_id: accountId,
          channel,
          target,
          purpose,
          device_fingerprint: opt.fingerprint ?? null,
          code_hash: sha256(`${id}:${send ? code : randomUUID()}`),
          expires_at: new Date(Date.now() + rules.codeTtlMs),
        })
        .execute();
    }
    if (send)
      await this.mailer.send({
        channel,
        to: target,
        subject: `qLm doğrulama kodunuz: ${code}`,
        body: `Doğrulama kodunuz: ${code}. Kod ${Math.round(rules.codeTtlMs / 60_000)} dakika geçerlidir. Siz istemediyseniz bu iletiyi yok sayın.`,
      });
    return {
      challengeId: id,
      maskedTarget: maskTarget(channel, target),
      expiresAt: new Date(Date.now() + rules.codeTtlMs).toISOString(),
      resendAt: new Date(Date.now() + rules.resendWaitMs).toISOString(),
      attemptsLeft: rules.codeMaxAttempts,
    };
  }

  /**
   * Aynı adrese aynı amaçla saatte en çok rules.challengeMaxPerWindow kod. Kayıtta hem yeni hem kayıtlı adres
   * için aynı sayılır (sahte kayıt da satır yazar), bu yüzden sınır hesabın varlığını açık etmez.
   */
  private async assertChallengeBudget(target: string, purpose: Purpose) {
    const r = await this.db
      .selectFrom('account_verifications')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('target', '=', target)
      .where('purpose', '=', purpose)
      .where('created_at', '>', new Date(Date.now() - rules.challengeWindowMs))
      .executeTakeFirstOrThrow();
    if (Number(r.n) >= rules.challengeMaxPerWindow)
      throw apiError(
        429,
        'throttled',
        'Bu adrese kısa sürede çok sayıda kod gönderildi. Bir saat sonra yeniden deneyin.',
      );
  }

  /** İletişim adresi değişikliği: yeni adrese kod gider. Adres başkasındaysa kod gitmez ama yanıt aynıdır. */
  async startContactChange(
    accountId: string,
    channel: Channel,
    target: string,
  ): Promise<ChallengeInfo> {
    const owner = await this.accountByAddress(channel, target);
    return this.issueChallenge(accountId, channel, target, 'contact_change', { send: !owner });
  }

  async challengeInfo(id: string): Promise<ChallengeInfo> {
    const v = await this.db
      .selectFrom('account_verifications')
      .selectAll()
      .where('id', '=', id)
      .where('verified_at', 'is', null)
      .executeTakeFirst();
    if (!v)
      throw apiError(
        404,
        'not_found',
        'Bu doğrulama isteği bulunamadı. Baştan başlayarak yeni bir kod isteyin.',
      );
    return {
      challengeId: v.id,
      maskedTarget: maskTarget(v.channel as Channel, v.target),
      expiresAt: new Date(v.expires_at).toISOString(),
      resendAt: new Date(new Date(v.created_at).getTime() + rules.resendWaitMs).toISOString(),
      attemptsLeft: Math.max(0, rules.codeMaxAttempts - v.attempts),
    };
  }

  async resend(id: string): Promise<ChallengeInfo> {
    const v = await this.db
      .selectFrom('account_verifications')
      .selectAll()
      .where('id', '=', id)
      .where('verified_at', 'is', null)
      .executeTakeFirst();
    if (!v)
      throw apiError(
        404,
        'not_found',
        'Bu doğrulama isteği bulunamadı. Baştan başlayarak yeni bir kod isteyin.',
      );
    const wait = new Date(v.created_at).getTime() + rules.resendWaitMs - Date.now();
    if (wait > 0)
      throw apiError(
        429,
        'throttled',
        `Yeni kod için ${Math.ceil(wait / 1000)} saniye beklemeniz gerekiyor. Süre dolunca yeniden deneyin.`,
      );
    // Sahte doğrulama kaydı (adres başka hesapta) yeniden gönderimde de gerçek koda dönüşmez.
    const purpose = v.purpose as Purpose;
    const decoy =
      purpose === 'register'
        ? await this.hasVerified(v.account_id)
        : purpose === 'contact_change'
          ? !!(await this.accountByAddress(v.channel as Channel, v.target))
          : false;
    return this.issueChallenge(v.account_id, v.channel as Channel, v.target, purpose, {
      fingerprint: v.device_fingerprint,
      send: !decoy,
    });
  }

  async verify(
    body: VerifyBody,
    who: OnboardingRef,
    userAgent: string | null,
  ): Promise<VerifyResponse> {
    const v = await this.db
      .selectFrom('account_verifications')
      .selectAll()
      .where('id', '=', body.challengeId)
      .where('verified_at', 'is', null)
      .executeTakeFirst();
    const wrong = () =>
      apiError(400, 'code_wrong', 'Kod geçerli değil. Kodu yeniden yazın ya da yeni kod isteyin.', {
        code: 'Kod geçerli değil.',
      });
    if (!v) throw wrong();
    if (new Date(v.expires_at).getTime() < Date.now())
      throw apiError(400, 'code_expired', 'Kodun süresi doldu. Yeni bir kod isteyin.', {
        code: 'Kodun süresi doldu.',
      });
    // İletişim adresi değişikliği oturumdaki hesaba aittir; başka biri denemeyi harcayamaz.
    if (v.purpose === 'contact_change' && who?.accountId !== v.account_id)
      throw apiError(
        403,
        'forbidden',
        'Bu işlem için giriş yapmanız gerekiyor. Giriş yapıp yeniden deneyin.',
      );
    const locked = () =>
      apiError(
        400,
        'code_locked',
        'Beş yanlış deneme yapıldı ve kod iptal edildi. Yeni bir kod isteyin.',
        {
          code: 'Kod iptal edildi.',
        },
      );
    // Deneme hakkı karşılaştırmadan önce ve tek sorguda düşülür: eşzamanlı isteklerle beş hak aşılamaz.
    const tried = await this.db
      .updateTable('account_verifications')
      .set((eb) => ({ attempts: eb('attempts', '+', 1) }))
      .where('id', '=', v.id)
      .where('verified_at', 'is', null)
      .where('attempts', '<', rules.codeMaxAttempts)
      .returning('attempts')
      .executeTakeFirst();
    if (!tried) throw locked();

    if (sha256(`${v.id}:${body.code}`) !== v.code_hash) {
      const left = rules.codeMaxAttempts - tried.attempts;
      if (left <= 0) throw locked();
      throw apiError(400, 'code_wrong', `Kod yanlış. ${left} deneme hakkınız kaldı.`, {
        code: 'Kod yanlış.',
      });
    }
    // Kod tek kullanımlık: eşzamanlı iki doğru istekten yalnızca biri oturum alır.
    if (!(await this.markVerified(v.id))) throw wrong();

    if (v.purpose === 'contact_change') {
      const col = v.channel === 'email' ? 'email' : 'phone';
      const before = await this.db
        .selectFrom('accounts')
        .select(col)
        .where('id', '=', v.account_id)
        .executeTakeFirstOrThrow();
      try {
        await this.db
          .updateTable('accounts')
          .set({ [col]: v.target })
          .where('id', '=', v.account_id)
          .execute();
      } catch (e) {
        if ((e as { code?: string }).code === '23505')
          throw apiError(409, 'conflict', 'Bu adres kullanılamıyor. Başka bir adres deneyin.');
        throw e;
      }
      const old = (before as Record<string, string | null>)[col];
      if (old)
        await this.mailer.send({
          channel: v.channel as Channel,
          to: old,
          subject: 'qLm: iletişim adresiniz değişti',
          body: 'Hesabınızın iletişim adresi değiştirildi. Siz yapmadıysanız şifrenizi hemen sıfırlayın.',
        });
      return { sessionToken: null, next: 'home' };
    }

    const acc = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select([
        'accounts.id',
        'accounts.status',
        'accounts.birth_date',
        'regions.guardian_until_age',
      ])
      .where('accounts.id', '=', v.account_id)
      .executeTakeFirstOrThrow();
    // Yaşa göre dal: veli onayı gereken hesap doğrulamadan sonra veli adımına geçer.
    if (
      v.purpose === 'register' &&
      acc.status === 'pending_verification' &&
      ageOn(new Date(acc.birth_date)) < acc.guardian_until_age
    )
      await this.db
        .updateTable('accounts')
        .set({ status: 'pending_guardian' })
        .where('id', '=', acc.id)
        .execute();

    const deviceId = await this.touchDevice(acc.id, body.deviceKey, v.device_fingerprint);
    const token = await this.issueSession(acc.id, deviceId, userAgent);
    return { sessionToken: token, next: await this.nextStep(acc.id) };
  }

  /** Kodu kullanılmış sayar; başka bir istek önce kullandıysa false. */
  private async markVerified(id: string): Promise<boolean> {
    const r = await this.db
      .updateTable('account_verifications')
      .set({ verified_at: new Date() })
      .where('id', '=', id)
      .where('verified_at', 'is', null)
      .returning('id')
      .executeTakeFirst();
    return !!r;
  }

  // ---------------------------------------------------------------- oturum, cihaz
  async touchDevice(
    accountId: string,
    deviceKey: string,
    fingerprint?: string | null,
  ): Promise<string> {
    const fp = fingerprint ?? sha256(deviceKey);
    const r = await this.db
      .insertInto('devices')
      .values({ account_id: accountId, fingerprint_hash: fp, platform: 'web' })
      .onConflict((oc) =>
        oc.columns(['account_id', 'fingerprint_hash']).doUpdateSet({ last_seen_at: new Date() }),
      )
      .returning('id')
      .executeTakeFirstOrThrow();
    return r.id;
  }

  async issueSession(
    accountId: string,
    deviceId: string | null,
    userAgent: string | null,
  ): Promise<string> {
    const token = newToken();
    await this.db
      .insertInto('sessions')
      .values({
        account_id: accountId,
        device_id: deviceId,
        token_hash: sha256(token),
        user_agent: userAgent?.slice(0, 300) ?? null,
        expires_at: new Date(Date.now() + rules.sessionTtlMs),
      })
      .execute();
    await this.db
      .updateTable('accounts')
      .set({ last_login_at: new Date() })
      .where('id', '=', accountId)
      .execute();
    return token;
  }

  async logout(sessionId: string | null): Promise<void> {
    if (!sessionId) return;
    await this.db
      .updateTable('sessions')
      .set({ revoked_at: new Date() })
      .where('id', '=', sessionId)
      .execute();
  }

  /** Hesabın şu an gitmesi gereken adım (kayıt akışı, sözleşme güncellemesi, askı). */
  async nextStep(accountId: string): Promise<AuthNext> {
    const a = await this.db
      .selectFrom('accounts')
      .select('status')
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    if (a.status === 'suspended') return 'suspended';
    if (a.status === 'pending_guardian') {
      // Rumuz önce kurulur: veli onay sayfası (H-07) çocuğun rumuzunu gösterir.
      const profile = await this.db
        .selectFrom('profiles')
        .select('account_id')
        .where('account_id', '=', accountId)
        .executeTakeFirst();
      if (!profile) return 'profile';
      const link = await this.db
        .selectFrom('guardian_links')
        .select('id')
        .where('child_account_id', '=', accountId)
        .where('status', '=', 'pending')
        .limit(1)
        .executeTakeFirst();
      return link ? 'guardian_waiting' : 'guardian';
    }
    if (a.status === 'pending_verification') {
      const p = await this.db
        .selectFrom('profiles')
        .select('account_id')
        .where('account_id', '=', accountId)
        .executeTakeFirst();
      return p ? 'terms' : 'profile';
    }
    return (await pendingDocuments(this.db, accountId)).length ? 'terms' : 'home';
  }

  // ---------------------------------------------------------------- H-10
  async login(body: LoginBody, userAgent: string | null): Promise<LoginResponse> {
    const id = body.identifier.trim();
    const isEmail = id.includes('@');
    const phone = isEmail ? null : normalizePhone(id, 'TR');
    // Bekleme anahtarı normalleştirilmiş adresten: "0555…", "+90555…", "555-…" aynı sayaca düşer.
    const key = sha256(
      `login:${isEmail ? normalizeEmail(id) : (phone ?? id.toLowerCase().replace(/\s/g, ''))}`,
    );
    const attempt = await this.beginAttempt(key);

    const acc =
      isEmail || phone
        ? await this.db
            .selectFrom('accounts')
            .select(['id', 'status', 'password_hash', 'email', 'phone', 'two_factor_enabled'])
            .where(
              isEmail ? 'email' : 'phone',
              '=',
              isEmail ? normalizeEmail(id) : (phone as string),
            )
            .executeTakeFirst()
        : undefined;
    // Hesap yokken de aynı işi yaparak yanıt süresinden varlık sızmasın.
    const ok = await verifyPassword(body.password, acc?.password_hash ?? DUMMY_HASH);
    if (!acc || !ok || acc.status === 'closed')
      throw apiError(401, 'bad_credentials', BAD_CREDENTIALS);
    await this.settleAttempt(attempt);

    const channel: Channel = acc.email ? 'email' : 'phone';
    const target = (acc.email ?? acc.phone) as string;
    const fp = sha256(body.deviceKey);
    const code = async (reason: 'new_device' | 'second_step' | 'unverified') => {
      const c = await this.issueChallenge(
        acc.id,
        channel,
        target,
        reason === 'unverified' ? 'register' : 'login',
        {
          fingerprint: fp,
        },
      );
      return {
        result: 'code' as const,
        reason,
        challengeId: c.challengeId,
        maskedTarget: c.maskedTarget,
        expiresAt: c.expiresAt,
      };
    };

    if (acc.status === 'pending_verification' && !(await this.hasVerified(acc.id)))
      return code('unverified');

    const known = await this.db
      .selectFrom('devices')
      .select('id')
      .where('account_id', '=', acc.id)
      .where('fingerprint_hash', '=', fp)
      .executeTakeFirst();
    const staff = await this.db
      .selectFrom('staff_roles')
      .select('id')
      .where('account_id', '=', acc.id)
      .where('revoked_at', 'is', null)
      .limit(1)
      .executeTakeFirst();
    // Görevli hesaplarda ikinci adım her girişte; diğerlerinde yalnızca yeni cihazda.
    // Varsayım: ikinci adım kodu da doğrulama kanalına gider (ayrı bir kimlik doğrulayıcı uygulaması sonra).
    if (staff || acc.two_factor_enabled) return code('second_step');
    if (!known) return code('new_device');

    const token = await this.issueSession(acc.id, known.id, userAgent);
    await this.db
      .updateTable('devices')
      .set({ last_seen_at: new Date() })
      .where('id', '=', known.id)
      .execute();
    return { result: 'ok', sessionToken: token, next: await this.nextStep(acc.id) };
  }

  /**
   * Parola denemesini başlatır: deneme önce başarısız olarak yazılır, sonra bekleme denetlenir. Böylece
   * eşzamanlı istekler birbirini görür ve bekleme süresi paralel denemeyle aşılamaz. Bekleme sürüyorsa
   * deneme kaydı geri alınır ve 429 döner. Başarılı denemede settleAttempt çağrılır.
   * Anahtar amaca göre önekli olmalı (login:…, password:…).
   */
  async beginAttempt(key: string): Promise<string> {
    const mine = await this.db
      .insertInto('login_attempts')
      .values({ key_hash: key, succeeded: false })
      .returning('id')
      .executeTakeFirstOrThrow();
    const since = new Date(Date.now() - rules.loginWindowMs);
    const rows = await this.db
      .selectFrom('login_attempts')
      .select(['id', 'succeeded', 'created_at'])
      .where('key_hash', '=', key)
      .where('created_at', '>', since)
      .where('id', '!=', mine.id)
      .orderBy('created_at', 'desc')
      .orderBy('id', 'desc')
      .execute();
    let fails = 0;
    for (const r of rows) {
      if (r.succeeded) break;
      fails++;
    }
    if (fails < rules.loginFreeFailures) return mine.id;
    const wait = Math.min(
      rules.loginBaseWaitMs * 2 ** (fails - rules.loginFreeFailures),
      rules.loginMaxWaitMs,
    );
    const left = new Date(rows[0]?.created_at ?? 0).getTime() + wait - Date.now();
    if (left <= 0) return mine.id;
    await this.db.deleteFrom('login_attempts').where('id', '=', mine.id).execute();
    throw apiError(
      429,
      'throttled',
      `Art arda çok sayıda hatalı deneme yapıldı. ${Math.ceil(left / 60_000) > 1 ? `${Math.ceil(left / 60_000)} dakika` : `${Math.ceil(left / 1000)} saniye`} sonra yeniden deneyin.`,
    );
  }

  async settleAttempt(id: string): Promise<void> {
    await this.db
      .updateTable('login_attempts')
      .set({ succeeded: true })
      .where('id', '=', id)
      .execute();
  }

  // ---------------------------------------------------------------- H-11
  async requestPasswordReset(identifier: string): Promise<void> {
    const id = identifier.trim();
    const isEmail = id.includes('@');
    const phone = isEmail ? null : normalizePhone(id, 'TR');
    if (!isEmail && !phone) return;
    const acc = await this.db
      .selectFrom('accounts')
      .select(['id', 'email', 'phone', 'status'])
      .where(isEmail ? 'email' : 'phone', '=', isEmail ? normalizeEmail(id) : (phone as string))
      .executeTakeFirst();
    if (!acc || acc.status === 'closed') return;
    const recent = await this.db
      .selectFrom('password_resets')
      .select('id')
      .where('account_id', '=', acc.id)
      .where('created_at', '>', new Date(Date.now() - rules.resendWaitMs))
      .executeTakeFirst();
    if (recent) return;
    const token = newToken();
    await this.db
      .insertInto('password_resets')
      .values({
        account_id: acc.id,
        token_hash: sha256(token),
        expires_at: new Date(Date.now() + rules.resetLinkTtlMs),
      })
      .execute();
    await this.mailer.send({
      channel: acc.email ? 'email' : 'phone',
      to: (acc.email ?? acc.phone) as string,
      subject: 'qLm: şifre sıfırlama bağlantısı',
      body: `Şifrenizi sıfırlamak için bağlantıya gidin (${Math.round(rules.resetLinkTtlMs / 60_000)} dakika geçerli): ${config.webUrl}/sifre?bag=${token}`,
    });
  }

  async confirmPasswordReset(token: string, password: string): Promise<void> {
    const r = await this.db
      .selectFrom('password_resets')
      .select(['id', 'account_id'])
      .where('token_hash', '=', sha256(token))
      .where('used_at', 'is', null)
      .where('expires_at', '>', new Date())
      .executeTakeFirst();
    if (!r)
      throw apiError(
        400,
        'link_expired',
        'Bu bağlantının süresi doldu. Yeni bir bağlantı isteyin.',
      );
    const hash = await hashPassword(password);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('password_resets')
        .set({ used_at: new Date() })
        .where('id', '=', r.id)
        .execute();
      await trx
        .updateTable('accounts')
        .set({ password_hash: hash, password_changed_at: new Date() })
        .where('id', '=', r.account_id)
        .execute();
      await trx
        .updateTable('sessions')
        .set({ revoked_at: new Date() })
        .where('account_id', '=', r.account_id)
        .where('revoked_at', 'is', null)
        .execute();
    });
  }
}

const pick = (c: ChallengeInfo) => ({
  challengeId: c.challengeId,
  maskedTarget: c.maskedTarget,
  expiresAt: c.expiresAt,
  resendAt: c.resendAt,
});

/** Var olmayan hesapta parola doğrulama süresini eşitlemek için. */
const DUMMY_HASH =
  'scrypt$AAAAAAAAAAAAAAAAAAAAAA==$AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA==';
