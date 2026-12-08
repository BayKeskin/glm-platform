import { execFile } from 'node:child_process';

export type ProbeInfo = {
  /** İlk akışın codec adı (png, mjpeg, h264, vp9 …). */
  codec: string | null;
  /** Kap biçimi adı (ffprobe `format_name`). */
  container: string | null;
  durationMs: number | null;
  width: number | null;
  height: number | null;
  hasVideoStream: boolean;
};

export type ProbeResult =
  | { kind: 'ok'; info: ProbeInfo }
  /** Dosya biçim çözümlemesinden geçmedi (bozuk ya da sahte). */
  | { kind: 'unreadable' }
  /** ffprobe çalıştırılamadı: dosya yayına girmez, sonra yeniden denenir. */
  | { kind: 'unavailable'; reason: string };

/** Gerçek süre, boyut ve biçim çözümlemesi. İstemcinin bildirdiği değerlere güvenilmez. */
export interface MediaProbe {
  probe(path: string): Promise<ProbeResult>;
}

type FfStream = {
  codec_type?: string;
  codec_name?: string;
  width?: number;
  height?: number;
  duration?: string;
};

export function parseFfprobe(json: string): ProbeResult {
  let o: { streams?: FfStream[]; format?: { format_name?: string; duration?: string } };
  try {
    o = JSON.parse(json);
  } catch {
    return { kind: 'unreadable' };
  }
  const streams = o.streams ?? [];
  const v = streams.find((s) => s.codec_type === 'video');
  if (!v) return { kind: 'unreadable' };
  const secs = Number(o.format?.duration ?? v.duration);
  return {
    kind: 'ok',
    info: {
      codec: v.codec_name ?? null,
      container: o.format?.format_name ?? null,
      durationMs: Number.isFinite(secs) && secs > 0 ? Math.round(secs * 1000) : null,
      width: v.width ?? null,
      height: v.height ?? null,
      hasVideoStream: true,
    },
  };
}

export class FfprobeProbe implements MediaProbe {
  constructor(
    private readonly bin: string,
    private readonly timeoutMs = 30_000,
  ) {}
  probe(path: string): Promise<ProbeResult> {
    return new Promise((resolve) => {
      execFile(
        this.bin,
        ['-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', path],
        { timeout: this.timeoutMs, maxBuffer: 4 * 1024 * 1024 },
        (err, stdout) => {
          if (err) {
            const e = err as NodeJS.ErrnoException & { killed?: boolean; code?: string | number };
            if (e.code === 'ENOENT' || e.killed)
              return resolve({
                kind: 'unavailable',
                reason: `ffprobe çalıştırılamadı: ${e.message}`,
              });
            return resolve({ kind: 'unreadable' });
          }
          resolve(parseFfprobe(stdout));
        },
      );
    });
  }
}

/** ffprobe yapılandırılmamış (PROBE_DRIVER=off). */
export class DisabledProbe implements MediaProbe {
  async probe(): Promise<ProbeResult> {
    return { kind: 'unavailable', reason: 'Medya çözümlemesi kapalı (PROBE_DRIVER=off).' };
  }
}
