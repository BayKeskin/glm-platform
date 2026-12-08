/**
 * Kişisel veri ayıklama. Yapay zekâ geçidine giden her metin önce buradan geçer (değişmez kural 5).
 * Yer tutucular ayıklanan türü söyler; sayaç ai_calls kaydında tutulmaz, yalnızca metin gönderilmez.
 */
const RULES: [RegExp, string][] = [
  [/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/g, '[e-posta]'],
  [/\bhttps?:\/\/[^\s)]+|\bwww\.[^\s)]+/gi, '[bağlantı]'],
  [/\bTR\d{2}(?:\s?\d{4}){5}\s?\d{2}\b/gi, '[iban]'],
  // Telefon: +90 5xx xxx xx xx, 05xx…, 0 212 …
  [/(?:\+?90[\s-]?|\b0[\s-]?)\(?\d{3}\)?[\s-]?\d{3}[\s-]?\d{2}[\s-]?\d{2}\b/g, '[telefon]'],
  // T.C. kimlik no: 11 hane, ilk hane 0 değil
  [/\b[1-9]\d{10}\b/g, '[kimlik-no]'],
];

export function redactPersonal(text: string): { text: string; redacted: number } {
  let n = 0;
  let out = text;
  for (const [re, label] of RULES)
    out = out.replace(re, () => {
      n++;
      return label;
    });
  return { text: out, redacted: n };
}
