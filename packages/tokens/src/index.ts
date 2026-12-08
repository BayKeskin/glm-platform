/**
 * qLm tasarım belirteçleri. Tek kaynak budur: web (CSS değişkenleri), mobil (tokens.json)
 * ve e-posta şablonları buradan üretilir. Değerler Mimari Plan > Tasarım sekmesinden gelir.
 * Kural: bileşenlerde ham renk, boyut ya da yazı tipi yazılmaz; yalnızca bu belirteçler kullanılır.
 */

export const color = {
  light: {
    paper: '#FAF8F3', // zemin
    ink: '#1C1B19', // metin, başlık
    secondary: '#6B6760', // imza, tarih, açıklama, etiket
    line: '#E4E0D8', // ince ayırıcılar, alan kenarları
    lineStrong: '#D6D1C7', // yüzen blok çerçevesi, kılavuz noktalar
    accent: '#8A3B2A', // ekranın tek asıl eylemi, seçili durum, bölüm sonu işareti
    onAccent: '#FAF8F3',
  },
  dark: {
    paper: '#171614',
    ink: '#E9E5DC',
    secondary: '#A39E94',
    line: '#2E2C28',
    lineStrong: '#3A3833',
    accent: '#D98B73',
    onAccent: '#171614',
  },
  /** Yalnızca okuma görünümünde üçüncü tema. */
  sepia: {
    paper: '#F3EAD8',
    ink: '#3B2F22',
    secondary: '#6E5E4B',
    line: '#E2D6BE',
    lineStrong: '#D3C4A6',
    accent: '#8A3B2A',
    onAccent: '#F3EAD8',
  },
  /** Durum renkleri her zaman bir sözcükle birlikte kullanılır; tek başına anlam taşımaz. */
  status: {
    green: '#2F6B3F', // Yayımlandı, yeşil tarama işareti
    yellow: '#8A6100', // Düzeltme istendi, sarı işaret, süre uyarısı
    red: '#A12A2A', // Reddedildi, kırmızı işaret, hata
  },
} as const;

export const font = {
  serif: "Literata, 'Noto Serif', Georgia, serif", // okunacak her şey
  sans: "Inter, 'Noto Sans', system-ui, sans-serif", // arayüz
  arabic: "'Noto Naskh Arabic', serif",
} as const;

/** Tipografi kademeleri: [boyut, satır yüksekliği] px. */
export const type = {
  cover: { size: 40, line: 44, mobileSize: 30, mobileLine: 34, family: 'serif', weight: 600 }, // kapak başlığı
  title: { size: 28, line: 34, family: 'serif', weight: 600 }, // bölüm ve sayfa başlığı
  subtitle: { size: 20, line: 28, family: 'serif', weight: 600 }, // kart ve köşe başlıkları
  reading: { size: 19, line: 30, mobileSize: 18, mobileLine: 28, family: 'serif', weight: 400 }, // eser metni
  readingYoung: { size: 21, line: 34, family: 'serif', weight: 400 }, // ilkokul ve ortaokul düzeyi
  lede: { size: 17, line: 26, family: 'serif', weight: 400, italic: true }, // tanıtım, spot
  ui: { size: 15, line: 22, family: 'sans', weight: 400 }, // düğme, form, tablo
  label: { size: 12, line: 16, family: 'sans', weight: 500, tracking: 1.2, upper: true }, // üst başlık, durum, tarih
  menuItem: { size: 17, line: 22, family: 'serif', weight: 400 },
  menuGroup: { size: 11, line: 16, family: 'sans', weight: 500, tracking: 1.2, upper: true },
} as const;

/** Boşluk birimi 8: yalnızca bu adımlar kullanılır. */
export const space = { 1: 8, 2: 16, 3: 24, 4: 40, 5: 64, 6: 104 } as const;

export const layout = {
  maxWidth: 1200, // masaüstü 12 sütun
  pageWidth: 1120, // üst çubuk ve dergi sayfası
  readingColumn: 680, // okuma sütunu her zaman ortada
  readingMeasureCh: 66, // 60-70 karakter
  menuWidth: 300,
  radius: 4,
  rule: 1, // ayırıcı yalnızca 1 px yatay çizgi
  touch: 44, // en küçük dokunma hedefi (menü satırları dahil)
  logoBig: 52, // ana sayfada
  logoSmall: 28, // diğer ekranlarda
  focusRing: 2,
} as const;

export const motion = { fast: 150, base: 200 } as const; // yalnızca solma ve kısa kayma

/** Gölge yasaktır; tek istisna menü ve kitaplık yüzen bloğudur. */
export const floatingShadow = '0 12px 32px rgba(28, 27, 25, 0.10)';

export const tokens = { color, font, type, space, layout, motion, floatingShadow } as const;
export type Tokens = typeof tokens;
