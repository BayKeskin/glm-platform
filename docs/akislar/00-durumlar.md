# İçerik durum makinesi

Bütün üretici ve denetim akışları bu durumlar üzerinde çalışır. Bölüm durumu work_parts.status, eser durumu works.status alanındadır.

## Bölüm durumları

| Durum | Olay | Yeni durum | Kim |
|---|---|---|---|
| Taslak | Yazar gönderir | Gönderildi | Yazar |
| Taslak | Yazar ileri tarihe zamanlar | Zamanlandı | Yazar |
| Zamanlandı | Zamanı gelir | Gönderildi | Sistem |
| Zamanlandı | Zamanı gelir ama dönem kapanmış ya da hesap askıda | Taslak (yazara bildirim) | Sistem |
| Zamanlandı | Yazar zamanlamayı iptal eder | Taslak | Yazar |
| Gönderildi | Ön tarama başlar | Ön taramada | Sistem |
| Ön taramada | Rapor gelir | İncelemede | Sistem |
| Ön taramada | Yapay zekâ yanıt vermez (süre aşımı) | İncelemede, "taranmadı" işaretiyle | Sistem |
| İncelemede | Yayınla | Yayında | Editör |
| İncelemede | Düzeyi değiştir | Yayında (yeni düzeyde) | Editör |
| İncelemede | Düzeltme iste | Düzeltme istendi | Editör |
| İncelemede | Reddet | Reddedildi | Editör |
| İncelemede | Kurula aktar | Kurulda | Editör |
| Kurulda | Kurul kararı | Yayında, Düzeltme istendi ya da Reddedildi | Yayın kurulu |
| Düzeltme istendi | Yazar yeni sürüm gönderir | Gönderildi | Yazar |
| Reddedildi | İtiraz kabul edilir | İncelemede (başka editör) | İtiraz inceleyen |
| Yayında | 24 saat içinde yazım düzeltmesi gönderilir | Yayında kalır; yeni sürüm ayrıca denetlenir | Yazar |
| Yayında | Şikâyet, yaptırım ya da yazar talebi | Yayından kaldırıldı | Editör, kurul ya da yazar |
| Yayından kaldırıldı | İtiraz kabul edilir | Yayında | İtiraz inceleyen |

Kapalı durumlar: Reddedildi (itiraz süresi dolunca kesinleşir) ve Yayından kaldırıldı. Hiçbir durumdan Yayında durumuna editör ya da kurul kararı olmadan geçilemez; veritabanı tetikleyicisi bunu engeller.

## Eser durumları

| Durum | Olay | Yeni durum |
|---|---|---|
| Taslak | İlk bölüm (ya da tek parça eser) yayımlanır | Etkin |
| Etkin | "Son bölüm" işaretli bölüm yayımlanır; tek parça eserde yayımlanınca | Tamamlandı |
| Etkin | Tamamlama dönemi biter, son bölüm yok | Tamamlanmadı (okunur, ödül dışı) |
| Taslak, Etkin, Tamamlandı | Yazar geri çeker | Geri çekildi |
| Herhangi biri | İntihal, beyan edilmemiş yapay zekâ, yazarın bilgisi dahilinde hile | Yarışmadan çıkarıldı |
| Herhangi biri | Telif şikâyeti kabulü, veri silme talebi, ağır ihlal | Kaldırıldı |

## Sezon durumları

Taslak → İlan edildi → Yazım → Tamamlama → Okur dönemi → Hakem → Sonuç → Arşiv. Her geçiş koordinatörün onayıyla ve takvimdeki tarihte yapılır; geçişler F1 akışında anlatılır.
