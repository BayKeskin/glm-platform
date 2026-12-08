# B. Üretici akışları

## B1. Eser başlatma (Faz 1)

Ekranlar: S-01 → S-02 → S-03. Tablolar: works, ai_declarations, consents, content_licenses, account_crafts.

1. Kullanıcı Stüdyo'ya ilk girişinde ilgili dalda "Aday" olur (Yazar Adayı, Şair Adayı).
2. "Yeni eser" der; sihirbaz sırayla sorar: bölüm (Yazarlar Bölümü ya da Herkesin Kalemi), tür, düzey, dil, ad, tanıtım, tahmini bölüm sayısı (S-02).
3. Yapay zekâ kullanım beyanını doldurur.
4. Platformda yayın için kullanım iznini ve yarışma şartnamesini onaylar.
5. Eser "taslak" olarak açılır; yazar ilk bölüme geçer (S-03, S-04).

| Durum | Sistem ne yapar |
|---|---|
| Sezon yazım döneminde değil | Eser başlatılabilir ama gönderim kapalıdır; açılış tarihi gösterilir. Tema ilan edilmemişse yalnızca program dışı taslak tutulabilir |
| Seçilen tür ve düzey kategorisi bu sezon kapalı | Seçenek pasif görünür, "bu yıl açık değil" notuyla |
| Katılım sınırı dolu (bir bölümlü, bir tek parça eser) | Üçüncü eser başlatılamaz; "yarışma dışı" olarak yazma seçeneği sunulur |
| Yazarlar Bölümü seçildi ama kabul yok | Başvuruya yönlendirilir (B10); eser Herkesin Kalemi'nde başlatılabilir |
| Senaryo türü, Herkesin Kalemi'nde | Seçilemez; yalnızca Yazarlar Bölümü'nde |
| Yazar 10-13 yaşında | Hikâyede haftada iki bölüm kuralı gösterilir; yetişkin düzeyi seçilemez (Varsayım: çocuk yazar yalnızca kendi yaş düzeyine kadar yazar) |
| Hesap "yarışma dışı" işaretli | Eser kendiliğinden yarışma dışı açılır; listelere ve ödüle girmez |
| Seçilen dil içerik gönderimine kapalı | Dil seçilemez |
| Tanıtım 100 kelimeyi aşıyor | Kaydedilemez; sayaç gösterilir |
| Yapay zekâ beyanı "büyük ölçüde üretildi" | Eser kabul edilmez; kural açıklanır |
| Yazar izinleri onaylamaz | Eser açılmaz |
| Eser daha önce başka yarışmada ödül almış | Yazar beyan eder; "evet" ise yalnızca yarışma dışı açılabilir |

## B2. Bölüm yazma ve gönderme (Faz 1)

Ekranlar: S-04 → S-05 → S-06. Tablolar: work_parts, part_revisions, submissions, scripture_citations.

1. Yazar bölümü yazar; metin sürekli otomatik kaydedilir (S-04).
2. Ayet ya da hadis eklerken alıntı bloğunu kullanır ve kaynağı seçer.
3. "Gönder" ya da "Zamanla" der. Sistem ön denetimleri yapar: kelime sayısı, günlük sınır, dönem.
4. Onay ekranında özet görür, "son bölüm" olup olmadığını işaretler (S-05).
5. Gönderilen metin değiştirilemez bir sürüm olur; gönderim saati kaydedilir ve denetim başlar (C1).
6. Yazar durumu izler (S-06). Yayımlanınca bildirim alır.

| Durum | Sistem ne yapar |
|---|---|
| Bölüm 300 kelimenin altında | Gönderilebilir ama uyarı gösterilir: bu bölüm günlük listeye sayılmaz |
| Bugün zaten bir bölüm gönderildi | İkinci bölüm kabul edilmez; ertesi güne zamanlama önerilir |
| Yazar 10-13 yaşında ve haftalık iki bölüm doldu | Gönderim kapalı; sonraki hakkın tarihi gösterilir |
| Önceki bölüm hâlâ denetimde ya da "düzeltme istendi" durumunda | Yeni bölüm gönderilebilir, ama sırası gelmeden yayımlanmaz: bölümler numara sırasıyla yayına girer |
| Önceki bölüm reddedildi | Yeni bölüm gönderilemez; önce ret sonuçlanmalı (düzeltme, itiraz ya da bölümün yeniden yazılması) |
| Zamanlanan saat geldi | Sistem gönderir; gönderim saati zamanlanan saattir |
| Zamanlanan saatte dönem kapalı ya da hesap askıda | Bölüm taslağa döner, yazara bildirilir |
| Yazım dönemi bitti (tamamlama dönemi) | Yalnızca "son bölüm" işaretli bölüm gönderilebilir |
| Tamamlama dönemi de bitti | Gönderim kapalı; eser "tamamlanmadı" olur (B7) |
| Eser tamamlanmış ya da geri çekilmiş | Yeni bölüm eklenemez |
| Alıntı kaynağı veritabanında yok | Yazar serbest metinle kaynak yazar; alıntı "doğrulanmadı" işaretiyle ilahiyat editörüne gider |
| Bağlantı kesildi | Taslak cihazda saklanır, bağlantı gelince eşitlenir. İki cihazda farklı taslak varsa yazara ikisi gösterilir ve seçtirilir |
| Gönderim sırasında sunucu hatası | Taslak korunur; gönderim tekrar denenebilir, çift gönderim engellenir |
| Yazar gönderimi geri almak ister | Editör incelemeye başlamadan önce geri alınabilir; bölüm taslağa döner, gönderim saati sıfırlanır |
| Hesap askıya alındı | Gönderim kapalı; bekleyen gönderimler iptal edilir |

## B3. Tek parça eser gönderme (Faz 1: deneme; Faz 2: şiir, mektup, soru yazısı, senaryo)

Ekranlar: S-04 → S-05 → S-06. Tablolar: B2 ile aynı.

Akış B2 ile aynıdır; eser tek bölümden oluşur ve yayımlanınca "tamamlandı" olur.

| Durum | Sistem ne yapar |
|---|---|
| Uzunluk türün sınırları dışında (deneme 500-4.000 kelime, mektup 300-1.000, soru yazısı 150-500, senaryo en fazla 15 sayfa) | Gönderilemez; sayaç ve sınır gösterilir |
| Şiirde 3 şiir ya da 100 dize aşıldı | Gönderilemez |
| Yazım dönemi bitti | Gönderim kapalı |
| Soru yazısı | Yazara ayrıca sorulur: metnin Doğru Soru uygulamasında kullanılmasına izin veriyor mu (isteğe bağlı) |

## B4. Düzeltme isteği ve yeniden gönderim (Faz 1)

Ekranlar: S-06 → S-04 → S-05. Tablolar: review_decisions, part_revisions, submissions.

1. Editör "düzeltme iste" kararı verir; yazar notu görür (S-06).
2. Yazar metni düzeltir; editörün işaretlediği yerler editörde vurgulu görünür (S-04).
3. Yeniden gönderir; yeni sürüm oluşur ve mümkünse aynı editöre atanır.

| Durum | Sistem ne yapar |
|---|---|
| Günlük listede hangi saat esas alınır | İlk gönderim saati korunur; bekleme yazarın aleyhine işlemez |
| Yazar düzeltmeden aynı metni gönderir | İçerik özeti aynıysa gönderim kabul edilmez |
| Yazar düzeltme isteğine katılmıyor | İtiraz açar (C5); itiraz sürerken bölüm bekler |
| Yazar yanıt vermez | Bölüm "düzeltme istendi" durumunda kalır; üç gün kuralı işlemeye devam eder; 3 gün sonra hatırlatma |
| İkinci gönderimde de sorun var | Editör yeniden düzeltme isteyebilir ya da reddeder; üçüncü düzeltme isteğinde gönderim kurula aktarılır (Varsayım) |
| Dönem düzeltme beklenirken bitti | Düzeltme yine gönderilebilir (ilk gönderim dönem içindeydi); tamamlama dönemi sonuna kadar |
| Aynı içerik farklı biçimde yeniden gönderildi | Benzerlik denetimi yakalar; editöre "reddedilen içerikle benzer" notu düşer |

## B5. Yayımlanan bölümde yazım düzeltmesi (Faz 1)

Ekranlar: S-07. Tablolar: part_revisions, submissions.

1. Yayından sonraki 24 saat içinde yazar "yazım düzeltmesi" açar (S-07).
2. Düzeltir ve gönderir. Sistem iki sürüm arasındaki farkı çıkarır.
3. Editör yalnızca farkı görür ve onaylar. Onaylanınca yeni sürüm yayına girer; o zamana kadar eski sürüm yayında kalır.

| Durum | Sistem ne yapar |
|---|---|
| 24 saat geçti | Düzeltme kapalı |
| Değişiklik yazım düzeltmesini aşıyor (kelime sayısı farkı eşiğin üstünde) | Gönderilemez; yazara kural hatırlatılır |
| Editör farkı içerik değişikliği sayar | Reddeder; eski sürüm yayında kalır |
| Aynı bölüm için ikinci düzeltme | 24 saat içinde bir kez (Varsayım) |
| Oylar ve okumalar | Değişmez; aynı bölüme aittir |

## B6. Düzenli yayın kuralları (Faz 1)

Ekranlar: S-08. Tablolar: works.listed, work_daily_scores.

| Durum | Sistem ne yapar |
|---|---|
| Yazar haftada bir gün ara verir | Hak kullanılmış sayılır; süreklilik puanı etkilenmez |
| Aynı hafta ikinci gün bölüm gelmez | Süreklilik puanı düşer; yazara uyarı |
| Üç gün üst üste bölüm yok | Eser günlük listeden çıkar (listed = false); okunmaya devam eder |
| Düzenli yayına dönüş | Yeni bölüm yayımlandığında eser listeye yeniden girer |
| Gecikme denetimden kaynaklanıyor | Sayılan gönderim saatidir; denetimdeki bekleme gün kaçırma sayılmaz |
| 14-17 yaş "gün aşırı" yazmayı seçmiş | Kural iki günde bire göre işler |
| Dönem boyunca hiç aksatmayan yazar | Dönem sonunda düzenlilik ek puanı işlenir |

## B7. Eseri tamamlama ve dönem sonu (Faz 1)

Ekranlar: S-05, S-03. Tablolar: works, work_parts.

1. Yazar son bölümü "son" işaretiyle gönderir.
2. Bölüm yayımlanınca eser "tamamlandı" olur ve ödüle aday hâle gelir.
3. Okur döneminde okunmaya ve oylanmaya devam eder.

| Durum | Sistem ne yapar |
|---|---|
| Tamamlama dönemi bitti, son bölüm yok | Eser "tamamlanmadı"; okunur ama ödül dışı; yazara bildirilir |
| Son bölüm dönem içinde gönderildi ama denetimde | Gönderim saati esas alınır; yayımlanırsa eser tamamlanmış sayılır |
| Son bölüm reddedildi ve dönem bitti | Yazar düzeltip yeniden gönderebilir (B4); kesin ret olursa eser tamamlanmadı |
| Yazar yanlışlıkla "son" işaretledi | Bölüm yayımlanmadan önce işaret kaldırılabilir; yayımlandıktan sonra koordinatör onayı gerekir |
| Yazar "son"dan sonra bölüm eklemek ister | Eklenemez; yeni eser başlatması gerekir |
| Tahmini bölüm sayısından sapma | Sorun değil; bilgi amaçlıdır |

## B8. Eseri geri çekme ve kaldırma (Faz 1)

Ekranlar: S-15. Tablolar: works, data_requests, content_licenses.

| Durum | Sistem ne yapar |
|---|---|
| Yazar sezon içinde geri çeker | Uyarı: eser yarışmadan çıkar, geri alınamaz. Onaylarsa eser listelerden ve okumadan kalkar; bekleyen gönderimler iptal edilir |
| Yarışma bittikten sonra kaldırma talebi | Eser platformdan kaldırılır; sonuç kaydı kalır |
| Eser basılmış antolojide | Platformdan kaldırılır, basılı antoloji kapsam dışıdır |
| Eser ödül almış | Kaldırılabilir; ödül kaydı ve eser adı ilan sayfasında kalır |
| Geri çekilen eserin yerine yeni eser | Aynı sezonda yeni eser başlatılabilir, ama yazım dönemi içindeyse (katılım sınırı yalnızca etkin eserleri sayar) |
| Hakem değerlendirmesi sürerken geri çekme | Eser hakem listesinden çıkar; verilen puanlar saklanır ama kullanılmaz |

## B9. Küçük Kalemler gönderimi (Faz 2)

Ekranlar: V-05 → Y-01 → O-18. Tablolar: works (section = little_pens), consents.

1. Doğrulanmış öğretmen ya da veli, 10 yaşından küçük çocuğun eserini yükler (V-05).
2. Çocuğun yalnızca yaşı ve seçilen rumuzu girilir; ad, okul ve şehir gösterilmez.
3. Veli onayı alınır (öğretmen gönderiyorsa veliye onay bağlantısı gider).
4. Eser denetimden geçer (pedagoji uzmanlığı olan editör).
5. Küçük Kalemler sayfasında, yoruma ve oylamaya kapalı sergilenir (O-18).

| Durum | Sistem ne yapar |
|---|---|
| Veli onayı gelmez | Eser denetime girmez; öğretmene bildirilir |
| Metinde çocuğun ya da başkasının kişisel bilgisi var | Ön tarama işaretler; editör düzeltme ister |
| Çocuk 10 yaşına girer | Kendi hesabını açabilir; eski eserler isterse hesabına bağlanır (veli onayıyla) |
| Öğretmen toplu gönderim yapar | Her eser ayrı kayıt ve ayrı veli onayıdır |

## B10. Yazarlar Bölümü başvurusu ve yıllık yenileme (Faz 2)

Ekranlar: S-12 → Y-13. Tablolar: rank_applications, account_crafts.

1. Kullanıcı kısa özgeçmişini, yayın ya da eğitim bilgisini ve bir örnek metnini gönderir (S-12).
2. Editör kurulu inceler (Y-13) ve karar verir.
3. Kabulde kullanıcı o dalda "Üretici" olur; profilinde "Tefrika Yazarı" görünür. Statü sezon sonuna kadar geçerlidir.

| Durum | Sistem ne yapar |
|---|---|
| Ret | Gerekçe bildirilir; itiraz edebilir; Herkesin Kalemi'nde yazmaya devam eder |
| Başvuru beklerken yazım dönemi başladı | Herkesin Kalemi'nde eser başlatabilir; kabul sonrası yayımlanmış bölümü olan eser bölüm değiştiremez (Varsayım) |
| 18 yaşından küçük başvuru | Kabul edilmez (Varsayım: Yazarlar Bölümü yetişkinler içindir) |
| Yıllık yenileme | Sezon başında statü sona erer; önceki yıl kuralları ihlal etmemiş yazara tek adımlı yenileme sunulur, diğerleri yeniden başvurur |
| Kurul üyesi başvuranı tanıyor | Üye çekilir; başvuru diğer üyelere kalır |
| Aynı sezonda ikinci başvuru | Ret sonrası bir kez daha başvurulabilir (Varsayım) |

## B11. Basamak terfisi: Usta Üretici ve Üstad (Faz 2)

Ekranlar: S-12, K-06. Tablolar: rank_applications, account_crafts, staff_roles.

Belgeler terfi ölçütlerini tanımlamıyor. Aşağıdaki akış bir öneridir.

1. Üretici, ölçütleri karşıladığında Stüdyo'da terfi başvurusu açılır (ölçüt önerisi: en az iki tamamlanmış eser, bir ödül ya da kısa liste, yaptırımsız geçmiş).
2. O dalın Üstad'ı ya da yayın kurulu değerlendirir.
3. Kabulde "Usta" unvanı verilir (Usta Yazar, Usta Şair). Usta, mentorluk ve atölye yürütebilir.
4. Üstad başvuruyla olunmaz; koordinatör atar (F2). Üstad kendi dalında terfileri onaylar, Yayın Rehberi'ne katkı verir.

| Durum | Sistem ne yapar |
|---|---|
| Ağır yaptırım alan Usta | Unvan kurul kararıyla geri alınabilir; gerekçe ve itiraz hakkı |
| Bir kişi iki dalda | Her dalın basamağı ayrıdır: Usta Yazar ve Şair Adayı aynı kişi olabilir |
| Üstad kendi başvurusunu değerlendirecek durumda | Sistem engeller; başka dalın Üstad'ı ya da kurul bakar |

## B12. Yorumlara yanıt (Faz 1)

Ekranlar: S-10. Tablolar: comments.

| Durum | Sistem ne yapar |
|---|---|
| Yazar yoruma yanıt yazar | Yorum başına bir yanıt; 18 yaş altı yazar ya da yorumcu varsa yanıt ön denetimden geçer |
| Yazar yorumu uygunsuz buluyor | Şikâyet eder (D5); yazar yorumu kendisi silemez |
| Yazar yorumdan fikir aldı | Serbesttir; başka katılımcının eserinden alıntı ise intihal kuralı geçerlidir |

## B13. Yapay zekâ beyanını güncelleme (Faz 1)

Ekranlar: S-03. Tablolar: ai_declarations, audit_log.

| Durum | Sistem ne yapar |
|---|---|
| Yazar sonradan kullanım ekler | Beyan güncellenir, tarihiyle kaydedilir; editöre bilgi düşer |
| Editör beyan edilmemiş kullanımdan şüpheleniyor | Yazardan açıklama ister; karar kuruldadır. Kanıtlanırsa eser yarışmadan çıkarılır (C7) |
