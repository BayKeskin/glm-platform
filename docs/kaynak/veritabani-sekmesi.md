Veritabanı
Genel ilkeler
Şemanın tamamı, çalıştırılabilir SQL olarak klasörünüzdeki qlm-schema.sql dosyasındadır (PostgreSQL 16, 78 tablo, 3 görünüm, 5 tetikleyici). Bu sekme o dosyanın okunabilir özetidir; alan türleri ve kısıtların tamamı için dosyaya bakılır.
Doğrulama. Dosya gerçek bir PostgreSQL 16 sunucusuna hatasız yüklendi ve altı kural örnek veriyle sınandı: kararsız yayın, gerekçesiz ret, sürüm değiştirme, editör ile hakemin aynı kişide birleşmesi ve sezon başına ikinci bölümlü eser reddedildi; karardan sonra yayın başarılı oldu. Başarım ve yük sınaması yapılmadı.
İlke
Uygulama
Adlandırma
Tablo ve alan adları İngilizce, küçük harf ve alt çizgi; açıklamalar Türkçe
Anahtarlar
Bütün ana anahtarlar UUID; denetim kaydı sıra numaralı
Zaman
Bütün zaman alanları saat dilimli (UTC); "gün" hesabı programın saat dilimiyle yapılır
Çok dilli etiketler
Tür, düzey, dal gibi kısa adlar name_i18n alanında dil koduyla tutulur; tema ve hukuki metin gibi uzun içerikler dil başına ayrı satırdır
Bölge kuralları
Yaş eşikleri regions tablosundadır; kodda sabit yaş yoktur
Sezon kuralları
Haftalık ara, üç gün kuralı, süreler seasons.rules alanındadır ve yazım dönemi başlayınca kilitlenir
Değiştirilemez kayıtlar
part_revisions, review_decisions ve audit_log güncellenemez; tetikleyici engeller
Yayın kuralı
Bir bölüm ancak "yayınla" kararı olan sürümle published durumuna geçebilir; tetikleyici engeller
Görev ayrımı
Aynı sezonda editör ve hakem görevi birlikte verilemez; itirazı ilk kararı veren inceleyemez
Silme
Kişisel veri silinir ya da anonimleştirilir; karar, puan ve denetim kayıtları saklanır. Oylar silinmez, invalid işaretlenir
Veri görünümleri
Okur reader_parts, hakem judge_blind_parts, editör editor_queue görünümünü kullanır; ana tablolara doğrudan erişmez
Ham olaylar
Okuma olayları analitik depoda tutulur; PostgreSQL'de yalnızca okur başına bölüm özeti (reading_progress) ve günlük toplamlar vardır
Şemada varsayılan, karar bekleyen noktalar
Oy ölçeği. Belge üç sorunun yanıt ölçeğini belirtmiyor. Şemada her soru 1-5 arası puandır; evet-hayır seçilirse yalnızca kısıt değişir.

Hakem puan ölçeği. Her ölçüt 0-100 arası tutulur; ağırlıklı toplam ayrıca saklanır.

Katılım sınırı. Sınır, eser yayına girdiğinde veritabanında zorlanır; taslak aşamasında uygulama uyarır.

Düzenlilik ek puanı. Belgedeki yüzde 5 ek puan work_results.regularity_bonus alanında ayrı tutulur; nasıl hesaplanacağı sezon kuralıdır.

1. Dil, bölge, kimlik ve onay
Tablo
Amaç
Başlıca alanlar ve kurallar
languages
Desteklenen diller
Kod, yazım yönü, ui_enabled, content_enabled (editör havuzu hazırsa açılır), kelime sayım yöntemi
regions
Ülke kuralları
En küçük hesap yaşı, veli onayı yaşı, rumuz zorunluluğu yaşı, tam oy yaşı, doğrulama kanalları, veri yerleşimi, hukuk incelemesi tarihi, is_open
accounts
Hesap
E-posta ya da telefon (en az biri), durum, doğum tarihi, bölge, arayüz dili, saat dilimi, yarışma dışı işareti, analitik takma kimliği
account_verifications
Doğrulama kodları
Kanal, hedef, kod özeti, deneme sayısı, süre
profiles
Görünen profil
Rumuz (benzersiz), gerçek ad (şifreli), show_real_name, okunan içerik dilleri
devices
Cihazlar
Parmak izi özeti, platform, bildirim anahtarı; hile tespiti ve bildirim için
guardian_links
Veli bağı
Çocuk, veli, davet adresi, durum (bekliyor, onaylandı, reddedildi, geri alındı, süresi doldu), hatırlatma sayısı
legal_documents
Hukuki metinler
Tür, sürüm, dil, bölge, yürürlük tarihi
consents
Rıza ve onay kayıtları
Hesap, metin sürümü, onayı veren (veli olabilir), ilgili eser ya da ödül, geri alma tarihi
institutions
Okul ve kurumlar
Tür, ad, bölge, doğrulama
institution_members
Kurum üyeleri
Öğretmen ya da yönetici; onay tarihi
account_blocks
Yorum gizleme
Kimin kimi engellediği
2. Program, sezon ve roller
Tablo
Amaç
Başlıca alanlar ve kurallar
programs
Program (ör. Tefrika)
Kısa ad, düzenleyen, bölge, varsayılan dil, saat dilimi
seasons
Yıllık sezon
Durum (taslak, ilan, yazım, tamamlama, okur, hakem, sonuç, arşiv), dönem tarihleri, itiraz günü, rules, kilit tarihi
themes
Tema metni
Sezon ve dil başına bir satır; ilmî ekip onayı
theme_resources
Tema kaynakları
Ayet, hadis, yazım rehberi, örnek metin, örnek soru, sık yapılan hatalar
crafts
Üretici dalları
Yazar, şair, çizer, senarist, metin yazarı, yönetmen, çevirmen; basamak unvanları
account_crafts
Kişinin daldaki basamağı
Aday, Üretici, Usta; geçerlilik tarihi (yıllık yenileme)
rank_applications
Yazarlar Bölümü ve terfi başvurusu
Özgeçmiş, örnek metin, yayınlar, durum, karar notu
staff_roles
Görevler
Üstad, koordinatör, editör, kurul üyesi, hakem, eleştirmen, moderatör, veri, koruma, hukuk sorumlusu, mentor; program, sezon, dil, dal kapsamı; uzmanlık
conflict_declarations
Çıkar çatışması beyanı
Beyan eden, ilgili kişi, neden
editor_shifts
Editör vardiyaları
Kişi, dil, başlangıç ve bitiş
genres
Türler
Yayın biçimi (tek parça, bölümlü), editör modu, kelime, dize, sayfa sınırları, bölüm alt sınırı
levels
Düzeyler
Okur yaş aralığı, içerik ölçüsü
categories
Tür, düzey, bölüm ve dil birleşimi
Açık mı, hakem ve okur ağırlığı (toplamı 1), en az oy, okur başına oy sınırı, tam sıralama kamuya açık mı
ranking_formulas
Günlük liste formülü
season_excluded_days tablosu, kesinti ya da bakım nedeniyle "sayılmayan gün" kayıtlarını tutar (sezon, gün, neden, işaretleyen); üç gün kuralı ve süreklilik puanı bu günleri yok sayar.
Dört ağırlık, geriye bakış günü, parametreler, kilit tarihi
3. Eser ve bölüm
Tablo
Amaç
Başlıca alanlar ve kurallar
media_assets
Görsel, video, dosya
Depo anahtarı, tür, boyut, durum
works
Eser
Yazar, gönderen (Küçük Kalemler), sezon, kategori, tür, düzey, bölüm, dil, ad, tanıtım, tahmini bölüm sayısı, durum, yarışma dışı, listede mi, çeviri ise aslı
ai_declarations
Yapay zekâ beyanı
Kullanılmadı, yazım denetimi, fikir aşaması, diğer; açıklama
work_parts
Bölüm (tek parça eserde 1 satır)
Sıra, "son bölüm", durum, çalışma kopyası, yayımlanan sürüm, zamanlama, ilk gönderim saati, yazım düzeltme süresi
part_revisions
Gönderilen sürüm
Sürüm numarası, tür (ilk, yeniden gönderim, yazım düzeltmesi), metin, kelime ve dize sayısı, içerik özeti; değiştirilemez
part_media
Sürüme bağlı medya
Sıra, açıklama
scripture_sources
Doğrulanmış ayet ve hadis kaynakları
Kaynak etiketi, dil, metin, meal kaynağı, sıhhat notu, doğrulayan
scripture_citations
Eserdeki alıntılar
Yazarın seçtiği ya da taramanın bulduğu; eşleşme durumu
content_licenses
Kullanım izinleri
Platform, antoloji, soru aktarımı, çeviri; rıza kaydına bağlı
4. Yayın denetimi
Tablo
Amaç
Başlıca alanlar ve kurallar
submissions
Denetime giren gönderim
Bölüm, sürüm, tür, durum, dil, gereken uzmanlık, hedef (6 saat) ve sınır (24 saat) zamanı, atanan editör
ai_calls
Yapay zekâ çağrı kaydı
Amaç, konu, sağlayıcı, model, istem sürümü, maliyet, durum
screening_reports
Ön tarama raporu
İşaret (yeşil, sarı, kırmızı, taranmadı), editör notu, bulgular, benzerlik, üretim ihtimali, önerilen düzey
review_decisions
Editör, kurul ve itiraz kararları
Sonuç (yayınla, düzeltme iste, düzeyi değiştir, reddet, kurula aktar), rehber maddesi, yazara not (ret ve düzeltmede zorunlu), inceleme süresi; değiştirilemez
board_cases
Yayın kurulu dosyaları
Neden, acil mi, sonuç, rehber güncellemesi gerekir mi
board_votes
Kurul üyelerinin oyları
Üye, oy, not
appeals
İtirazlar
Konu (yayın kararı, sonuç, yaptırım, hile işareti, başvuru), gerekçe, son tarih, ilk karar veren, inceleyen (farklı kişi olmalı)
second_reviews
Yüzde 5 ikinci inceleme
Örneklenen karar, ikinci editör, uyuşuyor mu
publishing_guide_entries
Yayın Rehberi
Madde kodu, dil, sürüm, örnek kararlar, kaynak kurul dosyası
sanctions
Yaptırımlar
Tür, neden, hesaba bildirilen gerekçe, süre, kaldırılma
5. Katılım ve sıralama
Tablo
Amaç
Başlıca alanlar ve kurallar
reading_progress
Okur başına bölüm özeti
Kaydırma yüzdesi, etkin süre, verified_read (sunucu kararı), çevrimdışı eşitleme
votes
Oylar
Tür (üç soru ya da beğendim), üç yanıt, ağırlık, durum (geçerli, şüpheli, geçersiz); okur başına bölümde tek oy
comments
Yorumlar
Beğendiğim yön, geliştirilebilecek yön, yazar yanıtı, durum, ön denetim gerekli mi, tarama işareti
follows
Eser takibi
Bildirim açık mı
reading_list_items
Okuma listesi
reports
Şikâyetler
Konu, neden, durum, sonuç notu
badges, account_badges
Düzenli okur rozetleri
Kademe, gereken gün, oy ağırlığı
reader_daily_activity
Günlük okur etkinliği
Etkin süre, okunan bölüm; rozet hesabı için
fraud_flags
Hile işaretleri
Sinyal, kanıt, durum, yazarın bilgisi var mı
part_daily_stats
Bölüm günlük toplamları
Doğrulanmış okur, oy ortalaması, devam oranı
work_daily_scores
Eser günlük puanı
Dört bileşen, toplam, uygunluk, girdiler (yeniden hesaplama için)
daily_lists, daily_list_entries
Günlük listeler
Kategori, gün, tür (ilk 10, yeni eserler, okurların keşfi), formül sürümü, sıra
6. Hakemlik ve ödül
Tablo
Amaç
Başlıca alanlar ve kurallar
judging_rounds
Değerlendirme turu
Kategori, aşama (ön eleme, final), eser başına hakem, fark eşiği, kısa liste büyüklüğü
blind_codes
Kör kod eşleşmesi
Eser ile kod; hakemler bu tabloya erişemez
judge_assignments
Hakem ataması
Hakem, kod, üçüncü hakem mi, durum (atandı, sürüyor, gönderildi, çekildi), çekilme nedeni
judge_scores
Hakem puanı
Beş ölçüt, ağırlıklı toplam, ciddi doğruluk hatası (açıklaması zorunlu), gerekçe, yazarla paylaşılsın mı, kilit
work_results
Eser sonucu
Okur puanı, hakem puanı, düzenlilik ek puanı, birleşik puan, sıra, uygunluk ve nedeni, puan dökümü
awards
Ödüller
İlk üç ve Okurların Seçimi; çocuk için ad ilanı onayı; teslim durumu; geri alma
anthologies, anthology_items
Antoloji
Seçilen eserler, ayrı antoloji izni, davet durumu, dışa aktarım dosyası
7. Topluluk ve sistem
Tablo
Amaç
Başlıca alanlar ve kurallar
workshops, workshop_registrations
Atölyeler
Yaş aralığı, yürütücü, kayıt dosyası, katılım
critiques
Eleştirmen yazıları (Faz 3)
Eleştirmen, eser, durum; denetimden geçer
notifications
Bildirimler
Tür, kanal, planlanan zaman (sessiz saatlere göre), gönderim, okunma
notification_preferences, notification_settings
Bildirim tercihleri
Tür başına kanal; sessiz saatler ve günlük üst sınır
data_requests
Veri sahibi talepleri
Erişim, düzeltme, silme, dışa aktarma, eser kaldırma; son tarih
copyright_claims
Telif şikâyetleri
Şikâyet eden, eser, asıl kaynak, sonuç
safeguarding_cases
Koruma vakaları
Endişe türü, önem, veliyle iletişim, yetkili kuruma bildirim; yalnızca koruma sorumlusu erişir
audit_log
Denetim kaydı
Kim, hangi rolle, ne yaptı, önceki ve sonraki değer, gerekçe; yalnızca eklenir
8. Görünümler ve tetikleyiciler
Ad
Tür
İşlev
reader_parts
Görünüm
Yalnızca yayımlanmış bölümler, yayımlanan sürümün metni ve rumuz
judge_blind_parts
Görünüm
Tamamlanmış eserlerin kodu ve metni; yazar, rumuz, okur puanı yok
editor_queue
Görünüm
İnceleme bekleyen gönderimler, son tarama işaretiyle
part_revisions_immutable
Tetikleyici
Sürüm güncellenemez
review_decisions_immutable
Tetikleyici
Karar güncellenemez ve silinemez
audit_log_immutable
Tetikleyici
Denetim kaydı güncellenemez ve silinemez
work_parts_require_decision
Tetikleyici
Yayın kararı olmayan sürüm yayımlanamaz
staff_roles_editor_judge
Tetikleyici
Aynı sezonda editör ve hakem görevi birleşemez
9. Faza göre tablolar
Faz
Kullanıma giren tablolar
Faz 1
Kimlik ve onay tablolarının tamamı (kurumlar hariç), program ve sezon, tür, düzey, kategori, eser ve bölüm, denetim tablolarının tamamı, okuma, oy, yorum, takip, şikâyet, günlük listeler, hakemlik, sonuç, bildirim, denetim kaydı
Faz 2
institutions, institution_members, rank_applications, account_crafts (basamak ilerlemesi), editor_shifts, second_reviews, badges, anthologies, workshops, scripture_sources (tam kapsam)
Faz 3
works.original_work_id (çeviri), media_assets ve part_media (görsel, video), critiques, birden çok program ve bölge
Tabloların hepsi ilk günden kurulur; faz yalnızca hangi özelliğin açıldığını belirler. Sonradan tablo eklemek kolaydır, ama ilişkileri sonradan değiştirmek pahalıdır.
