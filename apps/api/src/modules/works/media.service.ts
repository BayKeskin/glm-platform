import { createHash } from 'node:crypto';
import { createReadStream } from 'node:fs';
import { mkdir, open, rm } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import type { Readable } from 'node:stream';
import { Injectable, Logger, NotFoundException } from '@nestjs/common';
import type {
  MediaAttachBody,
  MediaItem,
  MediaLinkBody,
  MediaOrderBody,
  MediaPage,
  MediaRule,
  MediaUploadBody,
  MediaUploadState,
  Ok,
} from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { config } from '../../core/config';
import { mediaBackends } from '../../core/media';
import type { ProbeInfo } from '../../core/media/probe';
import { EDITABLE } from './draft.service';
import { WorksBase } from './works-base';

const iso = (d: Date | string) => new Date(d).toISOString();

type Rules = {
  image: { mime: string[]; maxBytes: number } | null;
  video: { mime: string[]; maxBytes: number; maxSeconds: number; afterScript: boolean } | null;
  link: boolean;
};

/** `genres.media_rules` JSON'unu güvenli biçime çevirir; boşsa tür medya kabul etmez. */
export function parseRules(raw: unknown): Rules | null {
  if (!raw || typeof raw !== 'object') return null;
  const r = raw as Record<string, Record<string, unknown> | boolean | undefined>;
  const strs = (v: unknown) =>
    Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : [];
  const n = (v: unknown, d: number) => (typeof v === 'number' && v > 0 ? v : d);
  const img = r.image && typeof r.image === 'object' ? r.image : null;
  const vid = r.video && typeof r.video === 'object' ? r.video : null;
  return {
    image: img ? { mime: strs(img.mime), maxBytes: n(img.maxBytes, 5_000_000) } : null,
    video: vid
      ? {
          mime: strs(vid.mime),
          maxBytes: n(vid.maxBytes, 200_000_000),
          maxSeconds: n(vid.maxSeconds, 600),
          afterScript: vid.afterScript === true,
        }
      : null,
    link: r.link === true,
  };
}

/** Dosyanın ilk baytları bildirilen türle uyuşuyor mu (işleme aşamasındaki temel denetim). */
export function sniff(mime: string, head: Buffer): boolean {
  const is = (...b: number[]) => b.every((x, i) => head[i] === x);
  if (mime === 'image/png') return is(0x89, 0x50, 0x4e, 0x47);
  if (mime === 'image/jpeg') return is(0xff, 0xd8, 0xff);
  if (mime === 'image/gif') return head.subarray(0, 3).toString() === 'GIF';
  if (mime === 'image/webp')
    return head.subarray(0, 4).toString() === 'RIFF' && head.subarray(8, 12).toString() === 'WEBP';
  if (mime === 'video/mp4') return head.subarray(4, 8).toString() === 'ftyp';
  if (mime === 'video/webm') return is(0x1a, 0x45, 0xdf, 0xa3);
  return false;
}

/** Çözümlenen kodek ve kap, bildirilen MIME türüyle uyuşuyor mu. */
export function codecMatches(mime: string, info: ProbeInfo): boolean {
  const codec = info.codec ?? '';
  const box = (info.container ?? '').split(',');
  if (mime === 'image/png') return codec === 'png';
  if (mime === 'image/jpeg') return codec === 'mjpeg';
  if (mime === 'image/gif') return codec === 'gif';
  if (mime === 'image/webp') return codec === 'webp';
  if (mime === 'video/mp4') return box.includes('mp4');
  if (mime === 'video/webm') return box.includes('webm');
  return false;
}

/** Görsel için en çok piksel (bozulmuş "dekompresyon bombası" dosyalara karşı). */
const MAX_PIXELS = 50_000_000;
/** İşlemede takılı kalan (sağlayıcıya ulaşılamamış) dosyalar bu süreden sonra yeniden denenir. */
const RETRY_AFTER_MS = 5 * 60_000;

/**
 * S-17 medya yükleme (G2). Dosya parçalar hâlinde yüklenir; sunucu alınan bayt sayısını tutar, kesilen yükleme
 * kaldığı yerden sürer. Tamamlanınca işleme: tür ve baytlar bildirilenle uyuşmalı. Üçüncü kişi telifi ve görünen
 * kişi izni beyanı ile erişilebilirlik açıklaması her dosyada zorunludur. Dış video bağlantısı yalnızca bağlantıdır.
 */
@Injectable()
export class MediaService {
  constructor(private readonly base: WorksBase) {}

  private get db() {
    return this.base.db;
  }

  /** Yükleme sırasında parçaların biriktiği yerel yol; dosya taramayı geçince nesne deposuna taşınır. */
  private path(key: string): string {
    return join(config.mediaDir, 'incoming', key);
  }

  private async dropFiles(key: string): Promise<void> {
    await rm(this.path(key), { force: true });
    await mediaBackends()
      .storage.delete(key)
      .catch((e) => new Logger('Medya').error(`Depodan silinemedi (${key}): ${e}`));
  }

  private async rulesFor(genre: string): Promise<Rules | null> {
    const g = await this.db
      .selectFrom('genres')
      .select('media_rules')
      .where('code', '=', genre)
      .executeTakeFirst();
    return parseRules(g?.media_rules);
  }

  // ------------------------------------------------------------ sayfa
  async page(accountId: string): Promise<MediaPage> {
    const [rows, attach, genres, works] = await Promise.all([
      this.db
        .selectFrom('media_assets')
        .selectAll()
        .where('owner_account_id', '=', accountId)
        .where('status', '<>', 'deleted')
        .where('kind', 'in', ['image', 'video', 'link'])
        .orderBy('sort_order')
        .orderBy('created_at')
        .execute(),
      this.db
        .selectFrom('work_part_media as m')
        .innerJoin('work_parts as p', 'p.id', 'm.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['m.media_id', 'w.id as work_id', 'w.title', 'p.part_no'])
        .where('w.author_account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('genres')
        .select(['code', 'name_i18n', 'media_rules', 'review_target_hours', 'review_limit_hours'])
        .where('media_rules', 'is not', null)
        .orderBy('code')
        .execute(),
      this.db
        .selectFrom('works as w')
        .select(['w.id', 'w.title', 'w.genre_code'])
        .where('w.author_account_id', '=', accountId)
        .where('w.status', 'in', ['draft', 'active'])
        .where('w.original_work_id', 'is', null)
        .orderBy('w.created_at', 'desc')
        .execute(),
    ]);
    const rules: MediaRule[] = [];
    for (const g of genres) {
      const r = parseRules(g.media_rules);
      if (!r) continue;
      rules.push({
        genre: g.code,
        genreName: (g.name_i18n as Record<string, string>)[config.defaultLanguage] ?? g.code,
        image: r.image,
        video: r.video,
        link: r.link,
        reviewTargetHours: g.review_target_hours,
        reviewLimitHours: g.review_limit_hours,
      });
    }
    const allowed = new Set(rules.map((r) => r.genre));
    const mine = works.filter((w) => allowed.has(w.genre_code));
    const parts = mine.length
      ? await this.db
          .selectFrom('work_parts')
          .select(['work_id', 'part_no', 'title'])
          .where(
            'work_id',
            'in',
            mine.map((w) => w.id),
          )
          .orderBy('part_no')
          .execute()
      : [];
    const items: MediaItem[] = rows.map((m) => ({
      id: m.id,
      kind: m.kind as MediaItem['kind'],
      fileName: m.file_name,
      mimeType: m.mime_type,
      byteSize: Number(m.byte_size),
      receivedBytes: Number(m.received_bytes),
      status: m.status as MediaItem['status'],
      failureReason: m.failure_reason,
      altText: m.alt_text,
      externalUrl: m.external_url,
      thirdPartyDeclared: m.third_party_declared,
      personsDeclared: m.persons_declared,
      sortOrder: m.sort_order,
      createdAt: iso(m.created_at),
      attachedTo: attach
        .filter((a) => a.media_id === m.id)
        .map((a) => ({ workId: a.work_id, workTitle: a.title, partNo: a.part_no })),
    }));
    return {
      items,
      rules,
      works: mine.map((w) => ({
        workId: w.id,
        title: w.title,
        genre: w.genre_code,
        parts: parts
          .filter((p) => p.work_id === w.id)
          .map((p) => ({ partNo: p.part_no, title: p.title })),
      })),
    };
  }

  private state(m: {
    id: string;
    status: string;
    received_bytes: number | string | bigint;
    byte_size: number | string | bigint;
    failure_reason: string | null;
  }): MediaUploadState {
    return {
      id: m.id,
      status: m.status as MediaUploadState['status'],
      receivedBytes: Number(m.received_bytes),
      byteSize: Number(m.byte_size),
      failureReason: m.failure_reason,
    };
  }

  /** Eserin türü bu medyayı kabul ediyor mu; film türünde video, senaryo metni yayımlanana dek eklenmez. */
  private async checkWork(
    accountId: string,
    workId: string,
    kind: 'image' | 'video' | 'link',
    durationSeconds?: number,
  ): Promise<Rules> {
    const w = await this.base.ownWork(accountId, workId);
    if (w.original_work_id) throw new NotFoundException();
    const r = await this.rulesFor(w.genre_code);
    if (!r || (kind === 'image' && !r.image) || (kind !== 'image' && !r.video && !r.link))
      throw apiError(
        422,
        'media_not_allowed',
        'Bu eser türü bu tür dosya kabul etmiyor. Tür kurallarındaki biçimlere bakın.',
      );
    if ((kind === 'video' || kind === 'link') && r.video) {
      if (durationSeconds && durationSeconds > r.video.maxSeconds)
        throw apiError(
          422,
          'video_too_long',
          `Video bu türün süre sınırını aşıyor (en çok ${r.video.maxSeconds} saniye). Kısaltıp yeniden gönderin.`,
          { durationSeconds: 'Süre sınırı aşıldı.' },
        );
      if (r.video.afterScript) {
        const pub = await this.db
          .selectFrom('work_parts')
          .select('id')
          .where('work_id', '=', workId)
          .where('status', '=', 'published')
          .limit(1)
          .executeTakeFirst();
        if (!pub)
          throw apiError(
            409,
            'script_first',
            'Bu türde önce senaryo metni yayımlanır; video sonradan eklenir. Senaryo yayımlanınca yeniden deneyin.',
          );
      }
    }
    return r;
  }

  private async nextOrder(accountId: string): Promise<number> {
    const r = await this.db
      .selectFrom('media_assets')
      .select((eb) => eb.fn.max('sort_order').as('m'))
      .where('owner_account_id', '=', accountId)
      .executeTakeFirst();
    return Number(r?.m ?? -1) + 1;
  }

  // ------------------------------------------------------------ yükleme
  async start(accountId: string, b: MediaUploadBody): Promise<MediaUploadState> {
    const me = await this.base.author(accountId);
    if (await this.base.block(accountId, me.status))
      throw apiError(
        403,
        'blocked',
        'Hesabınız şu anda dosya yükleyemiyor. Ayrıntıyı bildirimlerinizde bulabilirsiniz.',
      );
    const kind = b.mimeType.startsWith('image/')
      ? 'image'
      : b.mimeType.startsWith('video/')
        ? 'video'
        : null;
    if (!kind)
      throw apiError(
        422,
        'bad_type',
        'Bu dosya türü kabul edilmiyor. Tür kurallarındaki biçimlerden birini seçin.',
        { file: 'Biçim desteklenmiyor.' },
      );
    const r = await this.checkWork(accountId, b.workId, kind, b.durationSeconds);
    const rule = kind === 'image' ? r.image : r.video;
    if (!rule || !rule.mime.includes(b.mimeType))
      throw apiError(
        422,
        'bad_type',
        'Bu dosya biçimi bu tür için kabul edilmiyor. Tür kurallarındaki biçimlerden birini seçin.',
        { file: 'Biçim desteklenmiyor.' },
      );
    if (b.byteSize > rule.maxBytes)
      throw apiError(
        422,
        'too_large',
        `Dosya boyutu sınırı aşıyor (en çok ${Math.floor(rule.maxBytes / 1_000_000)} MB). Küçültüp yeniden yükleyin.`,
        { file: 'Dosya çok büyük.' },
      );
    const id = crypto.randomUUID();
    const m = await this.db
      .insertInto('media_assets')
      .values({
        id,
        owner_account_id: accountId,
        kind,
        storage_key: `${accountId}/${id}`,
        mime_type: b.mimeType,
        byte_size: b.byteSize,
        checksum: '',
        status: 'receiving',
        file_name: b.fileName,
        alt_text: b.altText,
        third_party_declared: true,
        persons_declared: true,
        sort_order: await this.nextOrder(accountId),
        duration_ms: b.durationSeconds ? b.durationSeconds * 1000 : null,
      })
      .returning(['id', 'status', 'received_bytes', 'byte_size', 'failure_reason'])
      .executeTakeFirstOrThrow();
    return this.state(m);
  }

  private async own(accountId: string, id: string) {
    const m = await this.db
      .selectFrom('media_assets')
      .selectAll()
      .where('id', '=', id)
      .where('owner_account_id', '=', accountId)
      .where('status', '<>', 'deleted')
      .executeTakeFirst();
    if (!m) throw new NotFoundException();
    return m;
  }

  async uploadState(accountId: string, id: string): Promise<MediaUploadState> {
    return this.state(await this.own(accountId, id));
  }

  /** Bir parça yazar. `offset`, sunucunun bildiği bayt sayısıyla aynı olmalıdır; değilse istemci durumu sorup sürer. */
  async chunk(
    accountId: string,
    id: string,
    offset: number,
    data: Buffer,
  ): Promise<MediaUploadState> {
    const m = await this.own(accountId, id);
    if (m.status !== 'receiving')
      throw apiError(
        409,
        'not_receiving',
        'Bu yükleme artık dosya almıyor. Durumuna bakın; gerekirse yeniden başlatın.',
      );
    const have = Number(m.received_bytes);
    if (offset !== have)
      throw apiError(
        409,
        'offset_mismatch',
        `Yükleme sırası kaymış: sunucu ${have} bayt aldı. Yüklemeyi bu noktadan sürdürün.`,
      );
    if (!data.length || have + data.length > Number(m.byte_size))
      throw apiError(
        422,
        'bad_chunk',
        'Parça boyutu beklenenle uyuşmuyor. Yüklemeyi son alınan noktadan sürdürün.',
      );
    const file = this.path(m.storage_key);
    await mkdir(dirname(file), { recursive: true });
    const fh = await open(file, have === 0 ? 'w' : 'r+');
    try {
      await fh.write(data, 0, data.length, have);
    } finally {
      await fh.close();
    }
    const received = have + data.length;
    await this.db
      .updateTable('media_assets')
      .set({ received_bytes: received, updated_at: new Date() })
      .where('id', '=', id)
      .where('received_bytes', '=', String(have))
      .execute();
    if (received === Number(m.byte_size)) return this.process(id);
    return {
      id,
      status: 'receiving',
      receivedBytes: received,
      byteSize: Number(m.byte_size),
      failureReason: null,
    };
  }

  /**
   * İşleme hattı: bayt imzası, zararlı yazılım taraması, gerçek süre ve boyut çözümlemesi, sonra nesne deposuna taşıma.
   * Bir adım "temiz" demedikçe dosya `ready` olmaz (veritabanı tetikleyicisi de zorlar). Sağlayıcıya ulaşılamazsa
   * dosya `processing` kalır ve çalışan yeniden dener; bulaşık ya da sahte dosya `rejected` olur ve yeniden yüklenir.
   */
  private async process(id: string): Promise<MediaUploadState> {
    const m = await this.db
      .updateTable('media_assets')
      .set({ status: 'processing', updated_at: new Date() })
      .where('id', '=', id)
      .where('status', 'in', ['receiving', 'processing'])
      .returning(['storage_key', 'mime_type', 'kind', 'byte_size', 'duration_ms'])
      .executeTakeFirst();
    if (!m)
      return this.state(
        await this.db
          .selectFrom('media_assets')
          .selectAll()
          .where('id', '=', id)
          .executeTakeFirstOrThrow(),
      );
    const log = new Logger('Medya');
    const size = Number(m.byte_size);
    const settle = async (
      status: 'processing' | 'rejected' | 'failed',
      reason: string | null,
      dropFile: boolean,
    ): Promise<MediaUploadState> => {
      await this.db
        .updateTable('media_assets')
        .set({ status, failure_reason: reason, updated_at: new Date() })
        .where('id', '=', id)
        .where('status', '=', 'processing')
        .execute();
      if (dropFile) await this.dropFiles(m.storage_key);
      return { id, status, receivedBytes: size, byteSize: size, failureReason: reason };
    };
    const { scanner, probe, storage } = mediaBackends();
    const file = this.path(m.storage_key);
    try {
      // 1. Bayt imzası bildirilen türle uyuşmalı
      const fh = await open(file, 'r');
      const head = Buffer.alloc(16);
      try {
        await fh.read(head, 0, 16, 0);
      } finally {
        await fh.close();
      }
      if (!sniff(m.mime_type, head))
        return settle(
          'rejected',
          'Dosyanın içeriği bildirilen biçimle uyuşmuyor. Doğru dosyayı seçip yeniden yükleyin.',
          true,
        );
      // 2. Zararlı yazılım taraması: temiz denmedikçe ilerlenmez
      const scan = await scanner.scan(file);
      if (scan.kind === 'infected') {
        log.warn(`Zararlı dosya reddedildi: medya ${id}, imza ${scan.signature}`);
        return settle(
          'rejected',
          'Dosyada zararlı yazılım bulundu ve reddedildi. Dosyayı temizleyip yeniden yükleyin.',
          true,
        );
      }
      if (scan.kind === 'unavailable') {
        log.error(`Tarama yapılamadı, dosya bekletiliyor: medya ${id}: ${scan.reason}`);
        return settle('processing', null, false);
      }
      // 3. Gerçek biçim, boyut ve süre (istemcinin bildirdiğine güvenilmez)
      let info: ProbeInfo | null = null;
      const pr = await probe.probe(file);
      if (pr.kind === 'unreadable')
        return settle(
          'rejected',
          'Dosya çözümlenemedi; bozuk ya da bildirilen biçimde değil. Dosyayı kontrol edip yeniden yükleyin.',
          true,
        );
      if (pr.kind === 'unavailable') {
        log.error(`Çözümleme yapılamadı: medya ${id}: ${pr.reason}`);
        if (config.mediaStrict) return settle('processing', null, false);
      } else {
        info = pr.info;
        if (!codecMatches(m.mime_type, info))
          return settle(
            'rejected',
            'Dosyanın gerçek biçimi bildirilenle uyuşmuyor. Doğru dosyayı seçip yeniden yükleyin.',
            true,
          );
        if (info.width && info.height && info.width * info.height > MAX_PIXELS)
          return settle('rejected', 'Çözünürlük çok yüksek. Küçültüp yeniden yükleyin.', true);
        if (m.kind === 'video' && info.durationMs === null)
          return settle(
            'rejected',
            'Videonun süresi belirlenemedi. Dosyayı yeniden dışa aktarıp yükleyin.',
            true,
          );
      }
      // 4. Sağlama toplamı ve kalıcı depoya taşıma
      const h = createHash('sha256');
      for await (const c of createReadStream(file)) h.update(c as Buffer);
      await storage.put(m.storage_key, file, m.mime_type);
      const done = await this.db
        .updateTable('media_assets')
        .set({
          status: 'ready',
          failure_reason: null,
          checksum: h.digest('hex'),
          scanned_at: new Date(),
          scan_engine: scan.engine,
          width: info?.width ?? null,
          height: info?.height ?? null,
          duration_ms: info?.durationMs ?? m.duration_ms,
          updated_at: new Date(),
        })
        .where('id', '=', id)
        .where('status', '=', 'processing')
        .executeTakeFirst();
      if (!done.numUpdatedRows) await this.dropFiles(m.storage_key);
      return { id, status: 'ready', receivedBytes: size, byteSize: size, failureReason: null };
    } catch (e) {
      log.error(`İşleme başarısız: medya ${id}: ${e}`);
      return settle('failed', 'Dosya işlenemedi. Yeniden yüklemeyi deneyin.', false);
    }
  }

  /** Çalışan: sağlayıcıya ulaşılamadığı için `processing`te bekleyen dosyaları yeniden dener. */
  async processDue(): Promise<number> {
    const rows = await this.db
      .selectFrom('media_assets')
      .select('id')
      .where('status', '=', 'processing')
      .where('updated_at', '<', new Date(Date.now() - RETRY_AFTER_MS))
      .orderBy('updated_at')
      .limit(10)
      .execute();
    for (const r of rows) await this.process(r.id);
    return rows.length;
  }

  async link(accountId: string, b: MediaLinkBody): Promise<MediaUploadState> {
    const r = await this.checkWork(accountId, b.workId, 'link', b.durationSeconds);
    if (!r.link)
      throw apiError(
        422,
        'media_not_allowed',
        'Bu tür dış video bağlantısı kabul etmiyor. Dosya yüklemeyi deneyin.',
      );
    if (new URL(b.url).protocol !== 'https:')
      throw apiError(
        422,
        'bad_url',
        'Yalnızca https bağlantıları kabul edilir. Güvenli bir bağlantı girin.',
        { url: 'https ile başlamalı.' },
      );
    const id = crypto.randomUUID();
    await this.db
      .insertInto('media_assets')
      .values({
        id,
        owner_account_id: accountId,
        kind: 'link',
        storage_key: `link:${id}`,
        mime_type: 'text/uri-list',
        byte_size: 0,
        checksum: createHash('sha256').update(b.url).digest('hex'),
        status: 'ready',
        external_url: b.url,
        alt_text: b.altText,
        third_party_declared: true,
        persons_declared: true,
        sort_order: await this.nextOrder(accountId),
        duration_ms: b.durationSeconds ? b.durationSeconds * 1000 : null,
      })
      .execute();
    return { id, status: 'ready', receivedBytes: 0, byteSize: 0, failureReason: null };
  }

  async reset(accountId: string, id: string): Promise<MediaUploadState> {
    const m = await this.own(accountId, id);
    if (!['rejected', 'failed', 'processing'].includes(m.status))
      throw apiError(
        409,
        'not_failed',
        'Yalnızca başarısız yükleme yeniden başlatılır. Dosyayı kaldırıp yenisini yükleyebilirsiniz.',
      );
    await this.dropFiles(m.storage_key);
    await this.db
      .updateTable('media_assets')
      .set({
        status: 'receiving',
        scanned_at: null,
        scan_engine: null,
        width: null,
        height: null,
        received_bytes: 0,
        failure_reason: null,
        checksum: '',
        updated_at: new Date(),
      })
      .where('id', '=', id)
      .execute();
    return {
      id,
      status: 'receiving',
      receivedBytes: 0,
      byteSize: Number(m.byte_size),
      failureReason: null,
    };
  }

  async order(accountId: string, b: MediaOrderBody): Promise<Ok> {
    await this.db.transaction().execute(async (trx) => {
      for (const [i, id] of b.ids.entries())
        await trx
          .updateTable('media_assets')
          .set({ sort_order: i })
          .where('id', '=', id)
          .where('owner_account_id', '=', accountId)
          .execute();
    });
    return { ok: true };
  }

  async remove(accountId: string, id: string): Promise<Ok> {
    const m = await this.own(accountId, id);
    const used = await this.db
      .selectFrom('part_media')
      .select('media_id')
      .where('media_id', '=', id)
      .limit(1)
      .executeTakeFirst();
    if (used)
      throw apiError(
        409,
        'in_use',
        'Bu dosya gönderilmiş bir bölümde kullanılıyor ve kaldırılamaz. Bölümü düzeltme için yeniden açtırabilirsiniz.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx.deleteFrom('work_part_media').where('media_id', '=', id).execute();
      await trx
        .updateTable('media_assets')
        .set({ status: 'deleted', updated_at: new Date() })
        .where('id', '=', id)
        .execute();
    });
    if (m.kind !== 'link') await this.dropFiles(m.storage_key);
    return { ok: true };
  }

  // ------------------------------------------------------------ bölüme ekle
  private async editablePart(accountId: string, b: MediaAttachBody) {
    const w = await this.base.ownWork(accountId, b.workId);
    const part = await this.db
      .selectFrom('work_parts')
      .select(['id', 'status'])
      .where('work_id', '=', w.id)
      .where('part_no', '=', b.partNo)
      .executeTakeFirst();
    if (!part) throw new NotFoundException();
    if (!EDITABLE.includes(part.status))
      throw apiError(
        409,
        'not_editable',
        'Gönderilmiş bölüme dosya eklenemez. Düzeltme istenirse bölüm yeniden açılır.',
      );
    return { w, part };
  }

  async attach(accountId: string, id: string, b: MediaAttachBody): Promise<Ok> {
    const m = await this.own(accountId, id);
    if (m.status !== 'ready')
      throw apiError(
        409,
        'not_ready',
        'Dosya henüz hazır değil. İşleme bitince bölüme ekleyebilirsiniz.',
      );
    const { w, part } = await this.editablePart(accountId, b);
    const r = await this.rulesFor(w.genre_code);
    if (
      !r ||
      (m.kind === 'image' && !r.image) ||
      (m.kind === 'video' && !r.video) ||
      (m.kind === 'link' && !r.link)
    )
      throw apiError(
        422,
        'media_not_allowed',
        'Bu eser türü bu tür dosya kabul etmiyor. Tür kurallarındaki biçimlere bakın.',
      );
    if (
      m.kind === 'video' &&
      r.video &&
      m.duration_ms &&
      m.duration_ms > r.video.maxSeconds * 1000 + 500
    )
      throw apiError(
        422,
        'video_too_long',
        `Videonun gerçek süresi bu türün sınırını aşıyor (en çok ${r.video.maxSeconds} saniye). Kısaltıp yeniden yükleyin.`,
      );
    await this.db
      .insertInto('work_part_media')
      .values({ part_id: part.id, media_id: id, sort_order: m.sort_order, caption: b.caption })
      .onConflict((oc) => oc.columns(['part_id', 'media_id']).doUpdateSet({ caption: b.caption }))
      .execute();
    return { ok: true };
  }

  async detach(accountId: string, id: string, b: MediaAttachBody): Promise<Ok> {
    await this.own(accountId, id);
    const { part } = await this.editablePart(accountId, b);
    await this.db
      .deleteFrom('work_part_media')
      .where('part_id', '=', part.id)
      .where('media_id', '=', id)
      .execute();
    return { ok: true };
  }

  // ------------------------------------------------------------ dosya sunumu
  /** Yayımlanmış bölümün hazır medyası herkese; diğerleri yalnızca sahibine. Bağlantılar dosya değildir. */
  async file(
    accountId: string | null,
    id: string,
  ): Promise<{ stream: Readable; mime: string; size: number; name: string }> {
    const pub = await this.db
      .selectFrom('reader_part_media')
      .select('media_id')
      .where('media_id', '=', id)
      .limit(1)
      .executeTakeFirst();
    const m = await this.db
      .selectFrom('media_assets')
      .selectAll()
      .where('id', '=', id)
      .where('kind', 'in', ['image', 'video'])
      .where('status', '=', 'ready')
      .where('scanned_at', 'is not', null)
      .executeTakeFirst();
    if (!m || (!pub && m.owner_account_id !== accountId)) throw new NotFoundException();
    const obj = await mediaBackends().storage.open(m.storage_key);
    if (!obj) throw new NotFoundException();
    return { stream: obj.stream, mime: m.mime_type, size: obj.size, name: m.file_name ?? 'dosya' };
  }
}
