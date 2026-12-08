import { config } from '../config';
import { DisabledProbe, FfprobeProbe, type MediaProbe } from './probe';
import { ClamdScanner, DevScanner, type MalwareScanner, UnconfiguredScanner } from './scanner';
import { createS3Storage, LocalStorage, type ObjectStorage } from './storage';

export type MediaBackends = { storage: ObjectStorage; scanner: MalwareScanner; probe: MediaProbe };

let current: MediaBackends | null = null;

function build(): MediaBackends {
  const storage: ObjectStorage =
    config.storageDriver === 's3'
      ? createS3Storage({
          bucket: config.s3Bucket,
          endpoint: config.s3Endpoint,
          region: config.s3Region,
          accessKeyId: config.s3AccessKeyId,
          secretAccessKey: config.s3SecretAccessKey,
          forcePathStyle: config.s3ForcePathStyle,
        })
      : new LocalStorage(() => config.mediaDir);
  if (storage.name === 'local' && process.env.NODE_ENV === 'production')
    throw new Error(
      'Canlıda yerel disk deposu kullanılamaz: STORAGE_DRIVER=s3 ve S3_* değişkenlerini tanımlayın.',
    );
  const scanner: MalwareScanner =
    config.scanDriver === 'clamd'
      ? new ClamdScanner({
          host: config.clamdHost,
          port: config.clamdPort,
          socket: config.clamdSocket || undefined,
        })
      : config.scanDriver === 'dev' && process.env.NODE_ENV !== 'production'
        ? new DevScanner()
        : new UnconfiguredScanner();
  const probe: MediaProbe =
    config.probeDriver === 'off' ? new DisabledProbe() : new FfprobeProbe(config.ffprobePath);
  return { storage, scanner, probe };
}

/** Sağlayıcılar ilk kullanımda ortam değişkenlerinden kurulur; sınamalar `setMediaBackends` ile değiştirir. */
export function mediaBackends(): MediaBackends {
  current ??= build();
  return current;
}
export function setMediaBackends(b: Partial<MediaBackends> | null): void {
  current = b ? { ...mediaBackends(), ...b } : null;
}
export type { MalwareScanner, MediaProbe, ObjectStorage };
