import assert from 'node:assert/strict';
import { test } from 'node:test';
import { addDays, computeCadence, dayIn, dayStart, studioRules, weekStart } from './rules';

const base = {
  today: '2027-03-12', // cuma
  pace: 'daily' as const,
  excluded: new Set<string>(),
  rules: { weeklyBreak: 1, maxMissedDays: 3 },
};

test('kurallar seasons.rules içinden okunur, eksik anahtar varsayılana düşer', () => {
  const r = studioRules({ weekly_break: 2, typo_fix_hours: 12 });
  assert.equal(r.weeklyBreak, 2);
  assert.equal(r.typoFixHours, 12);
  assert.equal(r.maxMissedDays, 3);
});

test('gün hesabı hafta başını pazartesi alır', () => {
  assert.equal(weekStart('2027-03-12'), '2027-03-08');
  assert.equal(addDays('2027-03-01', -1), '2027-02-28');
});

test('saat diliminde gün ve gün başlangıcı', () => {
  assert.equal(dayIn('Europe/Istanbul', '2027-03-11T21:30:00Z'), '2027-03-12');
  assert.equal(dayStart('2027-03-12', 'Europe/Istanbul').toISOString(), '2027-03-11T21:00:00.000Z');
});

test('her gün gönderen eser listeden çıkmaz ve ara kullanmaz', () => {
  const days = ['2027-03-08', '2027-03-09', '2027-03-10', '2027-03-11', '2027-03-12'];
  const r = computeCadence({ ...base, submissionDays: days });
  assert.equal(r.cadence?.delisted, false);
  assert.equal(r.cadence?.breakUsed, 0);
  assert.equal(r.cadence?.daysLeft, 3);
});

test('bir boş gün ara hakkıdır, ikincisi hakkı aşar', () => {
  const one = computeCadence({
    ...base,
    submissionDays: ['2027-03-08', '2027-03-10', '2027-03-11', '2027-03-12'],
  });
  assert.equal(one.cadence?.breakUsed, 1);
  assert.equal(one.cadence?.overBreak, false);
  const two = computeCadence({
    ...base,
    submissionDays: ['2027-03-08', '2027-03-11', '2027-03-12'],
  });
  assert.equal(two.cadence?.breakUsed, 2);
  assert.equal(two.cadence?.overBreak, true);
});

test('üst üste üç boş gün eseri listeden çıkarır', () => {
  const r = computeCadence({ ...base, submissionDays: ['2027-03-08'] });
  assert.equal(r.cadence?.delisted, true);
  assert.equal(r.cadence?.daysLeft, 0);
  const warn = computeCadence({ ...base, submissionDays: ['2027-03-08', '2027-03-09'] });
  assert.equal(warn.cadence?.delisted, false);
  assert.equal(warn.cadence?.daysLeft, 1);
});

test('kesinti günü sayılmaz ve seriyi bozmaz', () => {
  const r = computeCadence({
    ...base,
    submissionDays: ['2027-03-08'],
    excluded: new Set(['2027-03-10']),
  });
  assert.equal(r.cadence?.delisted, false);
  assert.equal(r.missed.has('2027-03-10'), false);
});

test('gün aşırı tempoda iki günde bir gönderim yeterlidir', () => {
  const r = computeCadence({
    ...base,
    pace: 'alternate',
    submissionDays: ['2027-03-08', '2027-03-10', '2027-03-12'],
  });
  assert.equal(r.cadence?.breakUsed, 0);
  assert.equal(r.cadence?.delisted, false);
});

test('gönderim yoksa düzenlilik hesaplanmaz', () => {
  assert.equal(computeCadence({ ...base, submissionDays: [] }).cadence, null);
});
