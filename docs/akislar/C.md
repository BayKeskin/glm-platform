# C. Denetim akışları

## C1. Yapay zekâ ön taraması (Faz 1)

Ekran yok (arka plan). Tablolar: submissions, ai_calls, screening_reports, scripture_citations, safeguarding_cases.

1. Gönderim kuyruğa girer; hedef (6 saat) ve sınır (24 saat) zamanları hesaplanır.
2. Metin, kişisel veriler ayıklanarak yapay zekâ geçidine gönderilir.
3. Tarama şunlara bakar: intihal ve benzerlik, müstehcenlik, şiddet, hakaret ve nefret söylemi, kişisel bilgi, ayet ve hadis alıntıları, düzeye uygunluk, yapay zekâ ile üretilmiş olma ihtimali, koruma işaretleri.
4. Rapor yazılır: yeşil, sarı ya da kırmızı işaret, kısa editör notu, işaretli pasajlar.
5. Gereken uzmanlık belirlenir (ayet ya da hadis varsa ilahiyat; ilkokul ve ortaokul düzeyi ise pedagoji) ve gönderim editör kuyruğuna düşer.

| Durum | Sistem ne yapar |
|---|---|
| Yapay zekâ yanıt vermez ya da hata döner | İki kez yeniden denenir; olmazsa "taranmadı" işaretiyle editöre gider. Bölüm bekletilmez |
| Sağlayıcı içeriği işlemeyi reddeder | "Taranmadı" ve "sağlayıcı reddetti" notuyla editöre gider |
| Koruma işareti (istismar, kendine zarar, zorbalık) | Editör kuyruğundan bağımsız olarak koruma sorumlusuna öncelikli bildirim açılır (F6) |
| Ayet ya da hadis kaynak veritabanıyla eşleşmiyor | "Doğrulanamadı" ya da "metin farklı" olarak işaretlenir; ilahiyat editörüne yönlenir |
| Yüksek benzerlik: yazarın kendi önceki bölümüyle | Bilgi notu; ihlal sayılmaz |
| Yüksek benzerlik: başka eserle ya da dış kaynakla | Kırmızı işaret; benzer pasajlar yan yana gösterilir |
| Yüksek benzerlik: daha önce reddedilen kendi içeriğiyle | "Reddedilen içerik yeniden gönderilmiş olabilir" notu |
| Dil, eserin beyan edilen dilinden farklı | Sarı işaret; editör karar verir |
| Yazım düzeltmesi gönderimi | Yalnızca değişen kısım taranır |
| Günlük yapay zekâ bütçesi aşıldı | Veri sorumlusuna uyarı; ön tarama gün sonuna kadar durur, içerik "taranmadı" işaretiyle editöre ve moderatöre gider (insan denetimi durdurulmaz). Hocam'ın kararı, 2026-12-09 |
| Bu dil için ön tarama sınanmamış | Dil içerik gönderimine açılamaz (F4); bu duruma düşülmez |

## C2. Editöre atama ve inceleme (Faz 1; vardiya ve uzmanlık yönlendirmesi Faz 2)

Ekranlar: Y-01 → Y-02 → Y-03. Tablolar: submissions, editor_shifts, conflict_declarations, review_decisions.

1. Nöbetteki editör kuyruğu açar; gönderimler sınır zamanına göre sıralıdır (Y-01).
2. Bir gönderimi alır; gönderim ona kilitlenir.
3. Metni, tarama raporunu, yazarın önceki kararlarını ve eserin önceki bölümlerini görür (Y-02).
4. Bölümü okur ve karar verir (C3).

| Durum | Sistem ne yapar |
|---|---|
| Editör yazarı tanıyor ya da beyanlı çıkar çatışması var | Gönderim kuyruğunda görünmez. Sonradan fark ederse "devret" der; gönderim başkasına geçer |
| Gereken uzmanlıkta editör nöbette yok | Gönderim bekler; hedef süre aşılırsa koordinatöre uyarı. Sınır yaklaşırsa uzman editör nöbet dışı çağrılır |
| Editör gönderimi aldı ama karar vermedi | 60 dakika işlem yoksa kilit düşer, gönderim kuyruğa döner (Varsayım) |
| Hedef süre (6 saat) aşıldı | Kuyrukta sarı; gösterge panelinde sayılır |
| Sınır süre (24 saat) yaklaşıyor | 20. saatte koordinatöre uyarı; gönderim kuyruğun başına alınır |
| Sınır süre aşıldı | Kayda geçer; yazara gecikme bildirimi gider. Bölüm kendiliğinden yayımlanmaz |
| Tek editör var ve yazar onun yakını | Gönderim yayın kuruluna gider |
| Editör okuma süresi çok kısa | Kayda geçer; ikinci inceleme örneklemesinde öne alınır. Editör yeşil işarete dayanarak okumadan onaylayamaz: karar düğmesi metnin sonuna gelinmeden açılmaz |
| Aynı eserin önceki bölümlerine başka editör bakmış | Önceki kararlar ve notlar görünür; mümkünse aynı editöre atanır |
| Yazar gönderimi geri aldı | Editör henüz almadıysa kuyruktan çıkar; aldıysa geri alma kapalıdır |

## C3. Editör kararları (Faz 1)

Ekranlar: Y-03. Tablolar: review_decisions, work_parts, works, notifications.

| Karar | Sistem ne yapar | Yazar ne görür |
|---|---|---|
| Yayınla | Bölüm yayına girer; önceki bölüm henüz yayında değilse sırasını bekler. Takipçilere bildirim gider. Yazım düzeltme süresi başlar | "Yayımlandı" |
| Düzeltme iste | Bölüm "düzeltme istendi" olur; editörün notu ve işaretlediği pasajlar yazara gider (B4) | Not, işaretli yerler, "düzelt ve yeniden gönder" |
| Düzeyi değiştir | Eser yeni düzeye taşınır, bölüm yayımlanır. Önceki bölümler de taşınır; günlük liste puanları yeni kategoride sıfırdan başlar (Varsayım) | Yeni düzey ve gerekçe; itiraz hakkı |
| Reddet | Bölüm yayımlanmaz; gerekçe ve Yayın Rehberi maddesi zorunludur | Gerekçe, itiraz düğmesi ve 7 günlük süre |
| Kurula aktar | Kurul dosyası açılır (C4); yazara "kurul incelemesinde" bilgisi gider | "Yayın kurulunda", tahmini süre |

| Durum | Sistem ne yapar |
|---|---|
| Ret ya da düzeltmede gerekçe boş | Karar kaydedilemez |
| Yazarın aynı sezonda ikinci reddi | Editöre "tekrarlayan ihlal" uyarısı; üçüncüde kendiliğinden kurula gider (Varsayım) |
| Düzey değişikliği ilk bölümden sonra | Eser bütünüyle taşınır; okurlara bilgi notu gösterilir |
| Yeni düzey o sezon kapalı | Düzey değiştirilemez; editör düzeltme ister ya da kurula aktarır |
| Yeni düzey yazarın yaşına kapalı | Kural yoktur (düzey okura göredir); çocuk yazarın yetişkin düzeyine taşınması gerekiyorsa kurula gider |
| Editör kararını yanlış verdi | Karar değiştirilemez; koordinatör onayıyla yeni bir karar eklenir, ikisi de kayıtta kalır |
| Yayınla kararı verildi ama yazar o arada eseri geri çekti | Bölüm yayımlanmaz |

## C4. Yayın kurulu (Faz 1'de çevrimiçi karar; haftalık toplantı düzeni Faz 2)

Ekranlar: Y-04 → Y-05. Tablolar: board_cases, board_votes, review_decisions, publishing_guide_entries.

1. Dosya açılır: dinî açıdan tartışmalı içerik, sınırda vaka, tekrarlayan ihlal, itiraz ya da ikinci inceleme uyuşmazlığı.
2. Üç üye (ilmî danışman, edebiyatçı, pedagog) metni, raporu ve editörün notunu görür (Y-05).
3. Her üye görüşünü ve oyunu yazar. Çoğunlukla karar çıkar.
4. Karar gerekçesiyle kaydedilir; yazara bildirilir; gerekiyorsa Yayın Rehberi'ne örnek karar eklenir (C10).

| Durum | Sistem ne yapar |
|---|---|
| Acil dosya | Haftalık toplantı beklenmez; üyelere bildirim gider, 24 saat içinde çevrimiçi karar |
| Olağan dosya | Haftalık toplantı gündemine girer; yazara tahmini tarih bildirilir |
| Üye yazarla çıkar çatışması içinde | Çekilir; yedek üye atanır |
| Üyeler üç farklı görüşte | İlmî konuda ilmî danışmanın, pedagojik konuda pedagogun görüşü belirleyicidir; diğer konularda "düzeltme iste" uygulanır (Varsayım) |
| Kurul karar verene kadar yazım dönemi bitti | İlk gönderim saati esas alınır; yazar hak kaybetmez |
| Kurul kararına itiraz | Kurul son mercidir; yazar yalnızca yeni bilgi sunarak bir kez yeniden inceleme isteyebilir (Varsayım) |

## C5. İtiraz (Faz 1)

Ekranlar: S-11 → Y-06. Tablolar: appeals, review_decisions.

1. Yazar ret, düzey değişikliği, yayından kaldırma, yaptırım ya da geçersiz sayılan oy kararına 7 gün içinde gerekçeli itiraz eder (S-11).
2. İtiraz, ilk kararı vermemiş bir editöre ya da kurula atanır (Y-06).
3. İnceleyen karar verir: karar yerinde, karar kaldırıldı ya da kısmen değiştirildi.
4. Sonuç gerekçesiyle yazara bildirilir.

| Durum | Sistem ne yapar |
|---|---|
| 7 gün geçti | İtiraz formu kapalı; karar kesinleşir |
| İlk kararı veren dışında editör yok | İtiraz kurula gider |
| İtiraz kabul: ret kaldırıldı | Bölüm başka bir editörün incelemesine girer; yayımlanırsa ilk gönderim saati geçerlidir |
| İtiraz kabul: yayından kaldırma geri alındı | Bölüm yeniden yayına girer; kaldırıldığı günler üç gün kuralında sayılmaz |
| İtiraz reddedildi | Karar kesinleşir; aynı karara ikinci itiraz açılamaz |
| Yazar itirazı geri çeker | Kapanır; karar kesinleşir |
| İtiraz sürerken yazar düzeltip yeniden gönderdi | İtiraz kendiliğinden kapanır |
| Sonuçlara itiraz (puan, sıralama) | E6 akışı |

## C6. Şikâyet ve yayından kaldırma (Faz 1)

Ekranlar: O-09 → Y-08 → Y-02. Tablolar: reports, work_parts, review_decisions, audit_log.

1. Okur yayımlanmış bölümü ya da yorumu şikâyet eder (O-09).
2. Şikâyet aynı gün bir editörün kuyruğuna düşer (Y-08).
3. Editör inceler: yerinde değilse kapatır; yerindeyse bölümü yayından kaldırır ya da kurula aktarır.
4. Şikâyet edene sonuç, yazara gerekçe bildirilir.

| Durum | Sistem ne yapar |
|---|---|
| Aynı içeriğe çok sayıda şikâyet | Tek dosyada birleşir; eşik aşılırsa öncelik yükselir. İçerik kendiliğinden kaldırılmaz (toplu şikâyet kampanyasına karşı) |
| Çocuk güvenliği şikâyeti | Koruma sorumlusuna da gider (F6); en yüksek öncelik |
| Ağır ihlal yayında (kriz) | Editör hemen kaldırır; CDN önbelleği temizlenir; koordinatöre bildirim; olay kaydı açılır; bölümü onaylayan karar ikinci incelemeye alınır |
| İntihal şikâyeti | C7 akışı |
| Şikâyet eden yazarın rakibi | Şikâyet yine incelenir; kötüye kullanım örüntüsü varsa şikâyet edene yaptırım |
| Asılsız şikâyetleri tekrarlayan hesap | Şikâyet hakkı süreli kaldırılır |
| Kaldırılan bölüm bölümlü eserin ortasında | Sonraki bölümler yayında kalır; okura "bu bölüm yayında değil" notu gösterilir. Yazar düzeltilmiş sürüm gönderebilir |
| Misafir (hesapsız) şikâyeti | Yalnızca telif ve çocuk güvenliği için kabul edilir, e-posta doğrulamasıyla |

## C7. İhlal ve yaptırım (Faz 1)

Ekranlar: K-14, Y-05. Tablolar: sanctions, works, awards, appeals.

| İhlal | Karar mercii | Yaptırım |
|---|---|---|
| Uygunsuz yorum | Moderatör | Yorum silinir; tekrarında yorum hakkı süreli ya da süresiz kaldırılır |
| Mahzurlu içerik göndermek | Editör; tekrarında kurul | Bölüm yayımlanmaz; tekrarında hesap askıya alınır |
| Beyan edilmemiş yapay zekâ kullanımı | Kurul | Eser yarışmadan çıkarılır |
| İntihal | Kurul | Eser yarışmadan çıkarılır, sonraki yıl yarışamaz; ödül verilmişse geri alınır |
| Sahte hesap, oy ve okunma hilesi | Veri sorumlusu; yazarın bilgisi varsa kurul | Şüpheli oylar geçersiz sayılır; yazarın bilgisi dahilindeyse eser yarışmadan çıkarılır |
| Editörün ya da hakemin çıkar çatışmasını gizlemesi | Koordinatör | Görevden alınır; verdiği ilgili kararlar yeniden incelenir |

| Durum | Sistem ne yapar |
|---|---|
| Her yaptırım | Gerekçe hesaba bildirilir; itiraz hakkı ve süresi gösterilir |
| Yaptırım itirazla kaldırıldı | Eser ve haklar geri yüklenir; kaçırılan günler yazarın aleyhine sayılmaz |
| Yarışmadan çıkarılan eser | Okunmaya devam edip etmeyeceğine kurul karar verir; intihalde yayından da kaldırılır |
| Ödül geri alındı | Sıradaki eser yükselir (E6); ilan sayfası güncellenir |
| Askıya alınan hesabın yayımlanmış eserleri | Yayında kalır; yeni gönderim, oy ve yorum kapalıdır |
| Sonraki yıl yasağı | Sezon açıldığında eser başlatma kapalıdır; okuma serbest |
| Yeni hesapla yasağı aşma | Cihaz ve doğrulama eşleşmesiyle işaretlenir; veri sorumlusu inceler |

## C8. İkinci inceleme (Faz 2)

Ekranlar: Y-09. Tablolar: second_reviews, board_cases.

1. Her hafta kararların yüzde 5'i rastgele seçilir; kısa okuma süreli ve yeni editör kararları örneklemde ağırlıklıdır.
2. İkinci editör ilk kararı görmeden kendi kararını verir.
3. Kararlar karşılaştırılır.

| Durum | Sistem ne yapar |
|---|---|
| Kararlar aynı | Kayda geçer |
| Kararlar farklı | Kurul dosyası açılır; kurul konuşur, gerekirse Yayın Rehberi güncellenir |
| İlk karar "yayınla" idi, kurul sakıncalı buldu | Bölüm yayından kaldırılır; yazara gerekçe ve itiraz hakkı |
| İlk karar "reddet" idi, kurul yayımlanabilir buldu | Bölüm yayımlanır; ilk gönderim saati geçerlidir; yazara bildirilir |
| Bir editörde uyuşmazlık oranı yüksek | Koordinatöre rapor; eğitim ya da görev değişikliği |

## C9. Yorum denetimi (Faz 1)

Ekranlar: Y-07. Tablolar: comments, ai_calls, sanctions.

| Durum | Sistem ne yapar |
|---|---|
| Yorumcu ve eser sahibi 18 yaş ve üstü | Yorum ön taramadan geçer; yeşilse hemen yayımlanır, sarı ya da kırmızıysa moderatör kuyruğuna düşer |
| Yorumcu ya da eser sahibi 18 yaşından küçük | Yorum her durumda moderatör onayından sonra yayımlanır |
| Moderatör reddeder | Yorumcuya gerekçe gider; yorum yayımlanmaz |
| Yayımlanmış yorum şikâyet edildi | Moderatör inceler; siler ya da şikâyeti kapatır |
| Yorum yazarı hedef alıyor ya da inancını sorguluyor | Silinir; tekrarında yorum hakkı kaldırılır |
| Yorumda kişisel bilgi var | Yayımlanmaz |
| Moderatör kuyruğu birikti | Gösterge uyarır; yayın editörleri ortak havuzdan destek verir |
| Yorum koruma endişesi içeriyor | Koruma sorumlusuna bildirim (F6) |

## C10. Yayın Rehberi güncellemesi (Faz 1)

Ekranlar: Y-10. Tablolar: publishing_guide_entries.

| Durum | Sistem ne yapar |
|---|---|
| Kurul yeni bir ilke kararı verir | Rehber maddesine örnek karar eklenir ya da yeni madde açılır; sürüm numarası artar |
| Rehber güncellendi | Bütün editörlere bildirim; editör yeni sürümü okuduğunu onaylamadan kuyruğa giremez |
| Sezon içinde katılımcı aleyhine değişiklik | Yapılmaz; yeni ilke sonraki sezondan itibaren geçerlidir. Açıklayıcı örnek eklemek serbesttir |
| Rehber başka dile çevrilecek | Çeviri ilmî danışman onayından geçmeden o dilde yürürlüğe girmez |
