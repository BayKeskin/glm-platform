import { createReadStream, createWriteStream } from 'node:fs';
import { mkdir, rename, rm, stat } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import type { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import {
  DeleteObjectCommand,
  GetObjectCommand,
  HeadObjectCommand,
  S3Client,
} from '@aws-sdk/client-s3';
import { Upload } from '@aws-sdk/lib-storage';

export type StoredObject = { stream: Readable; size: number };

/**
 * Taramadan geçmiş dosyaların kalıcı deposu. Yükleme sırasındaki parçalar her zaman yerel `incoming` dizininde
 * birikir; dosya taramayı ve çözümlemeyi geçince `put` ile depoya taşınır. Depo özeldir: dosyalar API üzerinden,
 * oturum ve yayın denetiminden sonra akıtılır, herkese açık adres yoktur.
 */
export interface ObjectStorage {
  readonly name: string;
  put(key: string, localPath: string, mimeType: string): Promise<void>;
  open(key: string): Promise<StoredObject | null>;
  delete(key: string): Promise<void>;
}

/** Geliştirme sürücüsü: `<dizin>/store/<anahtar>` altında diskte. */
export class LocalStorage implements ObjectStorage {
  readonly name = 'local';
  constructor(private readonly dir: () => string) {}
  private file(key: string) {
    return join(this.dir(), 'store', key);
  }
  async put(key: string, localPath: string, _mimeType?: string): Promise<void> {
    const to = this.file(key);
    await mkdir(dirname(to), { recursive: true });
    try {
      await rename(localPath, to);
    } catch {
      await pipeline(createReadStream(localPath), createWriteStream(to));
      await rm(localPath, { force: true });
    }
  }
  async open(key: string): Promise<StoredObject | null> {
    const p = this.file(key);
    const s = await stat(p).catch(() => null);
    return s ? { stream: createReadStream(p), size: s.size } : null;
  }
  async delete(key: string): Promise<void> {
    await rm(this.file(key), { force: true });
  }
}

/** S3 uyumlu depo (AWS S3, Cloudflare R2, MinIO). Büyük dosyalar parçalı yüklenir. */
export class S3Storage implements ObjectStorage {
  readonly name = 's3';
  constructor(
    private readonly bucket: string,
    private readonly client: S3Client,
  ) {}
  async put(key: string, localPath: string, mimeType: string): Promise<void> {
    await new Upload({
      client: this.client,
      params: {
        Bucket: this.bucket,
        Key: key,
        Body: createReadStream(localPath),
        ContentType: mimeType,
      },
    }).done();
    await rm(localPath, { force: true });
  }
  async open(key: string): Promise<StoredObject | null> {
    try {
      const head = await this.client.send(new HeadObjectCommand({ Bucket: this.bucket, Key: key }));
      const got = await this.client.send(new GetObjectCommand({ Bucket: this.bucket, Key: key }));
      return { stream: got.Body as Readable, size: Number(head.ContentLength ?? 0) };
    } catch (e) {
      const name = (e as { name?: string }).name;
      if (name === 'NotFound' || name === 'NoSuchKey') return null;
      throw e;
    }
  }
  async delete(key: string): Promise<void> {
    await this.client.send(new DeleteObjectCommand({ Bucket: this.bucket, Key: key }));
  }
}

export type S3Settings = {
  bucket: string;
  endpoint: string;
  region: string;
  accessKeyId: string;
  secretAccessKey: string;
  forcePathStyle: boolean;
};

export function createS3Storage(s: S3Settings): S3Storage {
  if (!s.bucket || !s.accessKeyId || !s.secretAccessKey)
    throw new Error(
      'S3 deposu için S3_BUCKET, S3_ACCESS_KEY_ID ve S3_SECRET_ACCESS_KEY ortam değişkenleri gerekir.',
    );
  return new S3Storage(
    s.bucket,
    new S3Client({
      region: s.region,
      endpoint: s.endpoint || undefined,
      forcePathStyle: s.forcePathStyle,
      credentials: { accessKeyId: s.accessKeyId, secretAccessKey: s.secretAccessKey },
    }),
  );
}
