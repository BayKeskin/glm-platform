import { createReadStream } from 'node:fs';
import { connect, type Socket } from 'node:net';

export type ScanResult =
  | { kind: 'clean'; engine: string }
  | { kind: 'infected'; engine: string; signature: string }
  /** Sağlayıcıya ulaşılamadı ya da yapılandırılmamış: dosya yayına girmez, sonra yeniden denenir. */
  | { kind: 'unavailable'; engine: string; reason: string };

/** Zararlı yazılım tarama sağlayıcısı. Karar sağlayıcıda; "temiz" demeyen dosya yayına girmez. */
export interface MalwareScanner {
  readonly name: string;
  scan(path: string): Promise<ScanResult>;
}

/** Canlıda sağlayıcı tanımsızsa: hiçbir dosya temiz sayılmaz (güvenli varsayılan). */
export class UnconfiguredScanner implements MalwareScanner {
  readonly name = 'none';
  async scan(): Promise<ScanResult> {
    return {
      kind: 'unavailable',
      engine: this.name,
      reason: 'Zararlı yazılım tarama sağlayıcısı tanımlı değil (SCAN_DRIVER / CLAMD_HOST).',
    };
  }
}

const EICAR = Buffer.from(
  'X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*',
  'latin1',
);

/** Yalnızca geliştirme ve sınama: EICAR sınama imzasını yakalar, gerisini temiz sayar. Canlıda kullanılmaz. */
export class DevScanner implements MalwareScanner {
  readonly name = 'dev';
  async scan(path: string): Promise<ScanResult> {
    let carry = Buffer.alloc(0);
    for await (const chunk of createReadStream(path)) {
      const buf = Buffer.concat([carry, chunk as Buffer]);
      if (buf.includes(EICAR))
        return { kind: 'infected', engine: this.name, signature: 'Eicar-Test-Signature' };
      carry = buf.subarray(Math.max(0, buf.length - EICAR.length));
    }
    return { kind: 'clean', engine: this.name };
  }
}

export type ClamdTarget = { host: string; port: number; socket?: string; timeoutMs?: number };

/**
 * ClamAV (clamd) INSTREAM istemcisi. Not: clamd'nin `StreamMaxLength` değeri en büyük video sınırından
 * (şimdi 200 MB) büyük olmalıdır; aksi hâlde dosya "taranamadı" sayılır, temiz sayılmaz.
 */
export class ClamdScanner implements MalwareScanner {
  readonly name = 'clamav';
  constructor(private readonly t: ClamdTarget) {}

  scan(path: string): Promise<ScanResult> {
    const engine = this.name;
    const timeout = this.t.timeoutMs ?? 120_000;
    return new Promise((resolve) => {
      let done = false;
      const sock: Socket = this.t.socket
        ? connect({ path: this.t.socket })
        : connect({ host: this.t.host, port: this.t.port });
      const finish = (r: ScanResult) => {
        if (done) return;
        done = true;
        sock.destroy();
        resolve(r);
      };
      const fail = (reason: string) => finish({ kind: 'unavailable', engine, reason });
      sock.setTimeout(timeout, () => fail('clamd zaman aşımına uğradı.'));
      sock.on('error', (e) => fail(`clamd'ye ulaşılamadı: ${e.message}`));
      let reply = '';
      sock.on('data', (d) => {
        reply += d.toString('utf8');
      });
      sock.on('close', () => {
        const msg = reply.replace(/\0/g, '').trim();
        if (/OK$/.test(msg)) return finish({ kind: 'clean', engine });
        const found = /^stream:\s*(.+?)\s+FOUND$/.exec(msg);
        if (found) return finish({ kind: 'infected', engine, signature: found[1] ?? 'unknown' });
        fail(`clamd beklenmeyen yanıt verdi: ${msg || 'yanıt yok'}`);
      });
      sock.on('connect', async () => {
        try {
          sock.write('zINSTREAM\0');
          for await (const chunk of createReadStream(path, { highWaterMark: 64 * 1024 })) {
            const c = chunk as Buffer;
            const len = Buffer.alloc(4);
            len.writeUInt32BE(c.length);
            if (!sock.write(Buffer.concat([len, c])))
              await new Promise<void>((r) => sock.once('drain', () => r()));
          }
          sock.write(Buffer.alloc(4));
        } catch (e) {
          fail(`Dosya clamd'ye gönderilemedi: ${(e as Error).message}`);
        }
      });
    });
  }
}
