/** Saat dilimi hesapları: programın saat diliminde gün başı ve yerel saatten an. Sunucu ve web aynı işlevi kullanır. */
const utcOf = (day: string) => Date.parse(`${day}T00:00:00Z`);

function offsetMs(tz: string, at: Date): number {
  const p = Object.fromEntries(
    new Intl.DateTimeFormat('en-US', {
      timeZone: tz,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    })
      .formatToParts(at)
      .map((x) => [x.type, x.value]),
  );
  const asUtc = Date.UTC(
    Number(p.year),
    Number(p.month) - 1,
    Number(p.day),
    Number(p.hour),
    Number(p.minute),
    Number(p.second),
  );
  return asUtc - Math.floor(at.getTime() / 1000) * 1000;
}

/** Yerel duvar saatinden (YYYY-MM-DD ve dakika cinsinden gün içi konum) an. */
function wallToInstant(day: string, minutes: number, tz: string): Date {
  const guess = new Date(utcOf(day) + minutes * 60_000);
  const first = new Date(guess.getTime() - offsetMs(tz, guess));
  return new Date(guess.getTime() - offsetMs(tz, first));
}

/** Saat dilimindeki günün başlangıç anı (00:00 yerel). */
export const zonedDayStart = (day: string, tz: string): Date => wallToInstant(day, 0, tz);

/** "2027-03-12T09:30" biçimindeki yerel zamanı o saat diliminin anına çevirir; biçim bozuksa null. */
export function localToInstant(local: string, tz: string): string | null {
  const m = /^(\d{4}-\d{2}-\d{2})T(\d{2}):(\d{2})/.exec(local);
  if (!m) return null;
  const t = wallToInstant(m[1] ?? '', Number(m[2]) * 60 + Number(m[3]), tz);
  return Number.isNaN(t.getTime()) ? null : t.toISOString();
}

/** Bir anın saat dilimindeki yerel gösterimi: "YYYY-MM-DDTHH:mm" (datetime-local girdisi için). */
export function instantToLocal(iso: string, tz: string): string {
  const p = Object.fromEntries(
    new Intl.DateTimeFormat('en-CA', {
      timeZone: tz,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
    })
      .formatToParts(new Date(iso))
      .map((x) => [x.type, x.value]),
  );
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
}
