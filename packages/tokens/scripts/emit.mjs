// dist/tokens.css (web) ve dist/tokens.json (mobil) üretir. Elle düzenlenmez.
import { writeFileSync } from 'node:fs';
import { tokens } from '../dist/index.js';

const { color, font, type, space, layout, motion, floatingShadow } = tokens;
const kebab = (s) => s.replace(/[A-Z]/g, (m) => `-${m.toLowerCase()}`);
const theme = (c) =>
  Object.entries(c)
    .map(([k, v]) => `  --c-${kebab(k)}: ${v};`)
    .join('\n');

const lines = [];
lines.push('/* Üretilmiş dosya: packages/tokens/src/index.ts değiştirilir. */');
lines.push(':root {');
lines.push(theme(color.light));
for (const [k, v] of Object.entries(color.status)) lines.push(`  --c-${k}: ${v};`);
for (const [k, v] of Object.entries(font)) lines.push(`  --font-${k}: ${v};`);
for (const [k, v] of Object.entries(space)) lines.push(`  --s-${k}: ${v}px;`);
for (const [k, v] of Object.entries(type)) {
  lines.push(`  --t-${kebab(k)}-size: ${v.size}px;`);
  lines.push(`  --t-${kebab(k)}-line: ${v.line}px;`);
}
for (const [k, v] of Object.entries(layout))
  lines.push(`  --l-${kebab(k)}: ${k === 'readingMeasureCh' ? `${v}ch` : `${v}px`};`);
for (const [k, v] of Object.entries(motion)) lines.push(`  --m-${k}: ${v}ms;`);
lines.push(`  --shadow-floating: ${floatingShadow};`);
lines.push('}');
lines.push(`[data-theme='dark'] {\n${theme(color.dark)}\n}`);
lines.push(`[data-theme='sepia'] {\n${theme(color.sepia)}\n}`);
lines.push('@media (prefers-color-scheme: dark) {');
lines.push(`  :root:not([data-theme]) {\n${theme(color.dark).replace(/^/gm, '  ')}\n  }`);
lines.push('}');
lines.push('@media (max-width: 640px) {\n  :root {');
for (const [k, v] of Object.entries(type)) {
  if ('mobileSize' in v) {
    lines.push(`    --t-${kebab(k)}-size: ${v.mobileSize}px;`);
    lines.push(`    --t-${kebab(k)}-line: ${v.mobileLine}px;`);
  }
}
lines.push('  }\n}');
lines.push(
  '@media (prefers-reduced-motion: reduce) {\n  :root { --m-fast: 0ms; --m-base: 0ms; }\n}',
);

writeFileSync(new URL('../dist/tokens.css', import.meta.url), `${lines.join('\n')}\n`);
writeFileSync(
  new URL('../dist/tokens.json', import.meta.url),
  `${JSON.stringify(tokens, null, 2)}\n`,
);
console.log('tokens.css ve tokens.json üretildi');
