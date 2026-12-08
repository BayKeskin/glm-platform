import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 12 (Faz 3), G2 görsel ve video: S-17 medya yükleme. Yükleme kesilince kaldığı yerden sürer
 * (sunucu alınan bayt sayısını bilir); işleme sonunda dosya "hazır" ya da "reddedildi" olur.
 */

export const MediaKind = z.enum(['image', 'video', 'link']);
export type MediaKind = z.infer<typeof MediaKind>;
export const MediaStatus = z.enum([
  'receiving',
  'uploaded',
  'processing',
  'ready',
  'rejected',
  'failed',
]);
export type MediaStatus = z.infer<typeof MediaStatus>;

export const MediaRule = z.object({
  genre: z.string(),
  genreName: z.string(),
  image: z.object({ mime: z.array(z.string()), maxBytes: z.number().int() }).nullable(),
  video: z
    .object({
      mime: z.array(z.string()),
      maxBytes: z.number().int(),
      maxSeconds: z.number().int(),
      /** Film türlerinde önce senaryo metni yayımlanır; video sonradan eklenir. */
      afterScript: z.boolean(),
    })
    .nullable(),
  link: z.boolean(),
  /** Denetim süresi: hedef ve sınır ayrı verilir (metinden uzundur). */
  reviewTargetHours: z.number().int().nullable(),
  reviewLimitHours: z.number().int().nullable(),
});
export type MediaRule = z.infer<typeof MediaRule>;

export const MediaItem = z.object({
  id: Uuid,
  kind: MediaKind,
  fileName: z.string().nullable(),
  mimeType: z.string(),
  byteSize: z.number().int(),
  receivedBytes: z.number().int(),
  status: MediaStatus,
  failureReason: z.string().nullable(),
  altText: z.string().nullable(),
  externalUrl: z.string().nullable(),
  thirdPartyDeclared: z.boolean(),
  personsDeclared: z.boolean(),
  sortOrder: z.number().int(),
  createdAt: IsoDateTime,
  attachedTo: z.array(z.object({ workId: Uuid, workTitle: z.string(), partNo: z.number().int() })),
});
export type MediaItem = z.infer<typeof MediaItem>;

export const MediaPage = z.object({
  items: z.array(MediaItem),
  rules: z.array(MediaRule),
  /** Yazarın medya kabul eden türdeki eserleri ve bölümleri ("Bölüme ekle" için). */
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      genre: z.string(),
      parts: z.array(z.object({ partNo: z.number().int(), title: z.string().nullable() })),
    }),
  ),
});
export type MediaPage = z.infer<typeof MediaPage>;

const Declarations = z.object({
  /** Erişilebilirlik için açıklama metni (zorunlu). */
  altText: z.string().trim().min(5).max(500),
  /** Müzik ya da görüntüde üçüncü kişi telifi olmadığına ya da izin alındığına dair beyan. */
  thirdPartyDeclared: z.literal(true),
  /** Görünen kişiler için izin beyanı. */
  personsDeclared: z.literal(true),
});

export const MediaUploadBody = Declarations.extend({
  workId: Uuid,
  fileName: z.string().trim().min(1).max(200),
  mimeType: z.string().min(3).max(100),
  byteSize: z.number().int().positive(),
  /** Videoda istemcinin bildirdiği süre; tür sınırıyla karşılaştırılır. */
  durationSeconds: z.number().int().positive().max(86_400).optional(),
});
export type MediaUploadBody = z.infer<typeof MediaUploadBody>;

export const MediaLinkBody = Declarations.extend({
  workId: Uuid,
  url: z.url().max(500),
  durationSeconds: z.number().int().positive().max(86_400).optional(),
});
export type MediaLinkBody = z.infer<typeof MediaLinkBody>;

export const MediaUploadState = z.object({
  id: Uuid,
  status: MediaStatus,
  /** Sunucunun aldığı bayt sayısı: kesilen yükleme buradan sürer. */
  receivedBytes: z.number().int(),
  byteSize: z.number().int(),
  failureReason: z.string().nullable(),
});
export type MediaUploadState = z.infer<typeof MediaUploadState>;

export const MediaOrderBody = z.object({ ids: z.array(Uuid).min(1).max(200) });
export type MediaOrderBody = z.infer<typeof MediaOrderBody>;

export const MediaAttachBody = z.object({
  workId: Uuid,
  partNo: z.number().int().min(1),
  caption: z.string().trim().max(300).nullable().default(null),
});
export type MediaAttachBody = z.infer<typeof MediaAttachBody>;

/** O-06: yayımlanmış bölümün hazır medyası; açıklama metni her zaman vardır. */
export const PartMedia = z.object({
  id: Uuid,
  kind: MediaKind,
  mimeType: z.string(),
  altText: z.string(),
  caption: z.string().nullable(),
  externalUrl: z.string().nullable(),
  width: z.number().int().nullable(),
  height: z.number().int().nullable(),
});
export type PartMedia = z.infer<typeof PartMedia>;
export const PartMediaList = z.object({ items: z.array(PartMedia) });
export type PartMediaList = z.infer<typeof PartMediaList>;

/** Dosya baytları: JSON değildir; sözleşmede yalnızca yolun varlığı kayıtlıdır. */
export const MediaFile = z.unknown();
