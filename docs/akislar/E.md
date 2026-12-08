# E. Sıralama, hakemlik ve ödül

## E1. Günlük liste hesabı (Faz 1)

Ekranlar: O-04, K-08. Tablolar: part_daily_stats, work_daily_scores, daily_lists, daily_list_entries, ranking_formulas.

1. Programın saat dilimine göre gün kapanınca toplu iş çalışır.
2. Her bölüm için günün toplamları çıkarılır: doğrulanmış tekil okur (rozet ağırlığıyla), oy ortalaması, önceki bölümden devam oranı.
3. Her eser için dört bileşen ve son 7 günün verisiyle günlük puan hesaplanır; girdiler puanla birlikte saklanır.
4. Her kategori için İlk 10, Yeni Eserler (ilk 7 günündeki eserler) ve Okurların Keşfi (az okunan, yüksek beğenilen) listeleri oluşturulur.
5. Listeler sabah yayımlanır. Listeye giren eserin yazarına bildirim gider; profilde "Günün İlk 10'u" işareti görünür.

| Durum | Sistem ne yapar |
|---|---|
| Bölüm 300 kelimenin altında | O günün puanına sayılmaz |
| Eser üç gün kuralıyla liste dışı | Puanı hesaplanır ama listeye alınmaz |
| Eser yarışma dışı, geri çekilmiş ya da yarışmadan çıkarılmış | Listeye alınmaz |
| Kategoride 10'dan az uygun eser | Liste olduğu kadar yayımlanır |
| Oy sayısı en az oy şartının altında | Beğeni bileşeni sıfır sayılır (Varsayım) |
| Puan eşitliği | Sırasıyla beğeni bileşeni, devam bileşeni, daha erken gönderim saati |
| Şüpheli işaretli oy ve okumalar | Hesaba katılmaz; inceleme sonunda temize çıkarsa sonraki günlerin penceresine girer, geçmiş liste yeniden yayımlanmaz |
| Toplu iş başarısız oldu | Yeniden denenir; veri sorumlusuna uyarı; liste gecikirse önceki günün listesi tarihiyle kalır |
| Analitik depo gecikmeli | Hesap, veri tamamlanana kadar bekler; eksik veriyle liste yayımlanmaz |
| Liste yayımlandıktan sonra hata bulundu | Liste elle değiştirilmez. Aynı girdilerle yeniden hesaplanır; fark varsa düzeltilmiş liste gerekçesiyle ve denetim kaydıyla yayımlanır |
| Formül sezon içinde değiştirilmek isteniyor | Sistem izin vermez; kilitli formül yalnızca sonraki sezonda değişir |
| Düzey değişikliğiyle kategori değiştiren eser | Yeni kategoride sonraki günden itibaren hesaplanır |

## E2. Hile incelemesi (Faz 1 temel; Faz 2 gelişmiş)

Ekranlar: K-08. Tablolar: fraud_flags, votes, sanctions.

1. Sistem sinyalleri işaretler: aynı cihazdan çok hesap, aynı ağdan yoğunluk, ani artış, çok hızlı okuma, toplu kampanya, otomasyon.
2. Veri sorumlusu işareti, kanıtıyla birlikte inceler (K-08).
3. Karar verir: temiz ya da doğrulandı.

| Durum | Sistem ne yapar |
|---|---|
| Temiz | Oylar geçerli olur |
| Doğrulandı, yazarın bilgisi yok | Oylar geçersiz sayılır; yazara bilgi verilir |
| Doğrulandı, yazarın bilgisi dahilinde | Kurula gider; eser yarışmadan çıkarılabilir (C7) |
| Aynı ağ: okul, yurt, aile | Tek başına gerekçe değildir; başka sinyal yoksa temiz |
| Yazar "bana oy verin" kampanyası yapıyor | Şikâyetle gelir; uyarı, tekrarında yaptırım |
| Yazar işarete itiraz eder | C5 akışı; ilk kararı vermemiş kişi inceler |
| İnceleme liste yayımlandıktan sonra bitti | Geçmiş listeler değişmez; dönem sonu okur puanı geçersiz oylar olmadan hesaplanır |

## E3. Hakem turu hazırlığı (Faz 1)

Ekranlar: K-09, J-01. Tablolar: judging_rounds, blind_codes, judge_assignments, conflict_declarations, staff_roles.

1. Okur dönemi bitince koordinatör her kategori için ön eleme turunu açar (K-09).
2. Sistem tamamlanmış ve uygun eserlere kör kod üretir.
3. Hakemler çıkar çatışması beyanını imzalar (J-01).
4. Sistem her eseri en az iki hakeme dağıtır: uzmanlığa, dile ve iş yüküne göre; beyanlı çatışmalar dışarıda bırakılır.

| Durum | Sistem ne yapar |
|---|---|
| Hakem beyanı imzalamadı | Atama yapılmaz, eserleri göremez |
| Hakem o sezon yayın editörüydü | Hakem rolü verilemez (veritabanı engeller) |
| Hakem o sezon yarışıyor | Hakem olamaz; ya da hesabı yarışma dışına alınır |
| Yeterli hakem yok | Koordinatöre uyarı; tur açılmaz ya da kapanış tarihi uzatılır |
| İlkokul ve ortaokul düzeyi | Final kurulunda en az bir pedagog ya da öğretmen olmadan tur açılmaz |
| Tamamlanmamış, yarışma dışı, yarışmadan çıkarılmış eser | Kod üretilmez |
| Eserde yazarı ele veren bilgi var (ad, rumuz) | Kod üretiminde taranır; koordinatör metinde maskeleme yapar |

## E4. Kör puanlama (Faz 1)

Ekranlar: J-02 → J-03 → J-04. Tablolar: judge_blind_parts, judge_assignments, judge_scores.

1. Hakem atanan eserleri kod numarasıyla görür (J-02).
2. Eseri bütün olarak okur ve beş ölçütte puan verir: tema ile bağ, içerik doğruluğu, edebî değer, özgünlük, okura etkisi (J-03).
3. Kısa gerekçesini yazar, yazara iletilip iletilmeyeceğini seçer.
4. Gönderir; puan kilitlenir.

| Durum | Sistem ne yapar |
|---|---|
| Hakem eser sahibini tanıdı | "Çekiliyorum" der, nedenini yazar (J-04); eser başka hakeme atanır, kurula bildirilir |
| İki hakemin puan farkı eşiği aşıyor | Eser üçüncü hakeme gider; birleşik hakem puanı üç puanın ortancasıdır (Varsayım) |
| Hakem ciddi doğruluk hatası işaretledi | Açıklama zorunlu; ilahiyatçı kurul üyesi doğrular. Doğrulanırsa eser ödül alamaz |
| Hakem süresinde puanlamadı | Hatırlatmalar; kapanışa 3 gün kala koordinatöre uyarı; eser yeniden atanır |
| Hakem puanını değiştirmek ister | Tur kapanmadan koordinatör kilidi açabilir; denetim kaydına düşer |
| Hakem okur puanını ya da yazarı görmek ister | Görünüm bu veriyi içermez; puanlar kilitlenene kadar okur puanı hiçbir hakem ekranında yoktur |
| Hakem eseri platformda arayıp yazarını bulabilir | Hakem hesabında değerlendirme süresince o kategorinin okur sayfaları kapalıdır (Varsayım) |
| Hakem değerlendirme sırasında yazarla iletişim kurdu | Etik ihlali; koordinatör görevden alır, puanları iptal edilir |
| Ön eleme bitti | Her kategoride kısa liste belirlenir; final kuruluna geçer (J-05) |
| Final kurulu | 3-5 üye kısa listedeki eserleri aynı ölçütlerle puanlar; ortalama alınır |

## E5. Puan birleştirme ve sonuç (Faz 1)

Ekranlar: K-10, O-15, S-13. Tablolar: work_results, awards.

1. Hakem puanları kilitlenince koordinatör hesaplamayı başlatır (K-10).
2. Okur puanı: yazım dönemindeki günlük başarı ve tamamlandıktan sonraki okur oylarının ortalaması; en az oy şartıyla.
3. Birleşik puan: kategorinin hakem ve okur ağırlıklarıyla (hikâyede yarı yarıya; diğer türlerde Yazarlar Bölümü'nde 70'e 30, Herkesin Kalemi'nde 60'a 40); düzenlilik ek puanı eklenir.
4. Her kategoride ilk 3 ve yalnızca okur puanıyla "Okurların Seçimi" belirlenir.
5. Koordinatör ve veri sorumlusu önizlemeyi onaylar; sonuçlar ilan edilir (O-15). Her yazar kendi puan dökümünü görür (S-13).

| Durum | Sistem ne yapar |
|---|---|
| Eserde ciddi doğruluk hatası | Sıralamaya girmez; yazara gerekçe bildirilir |
| En az oy şartı sağlanmadı | Okur puanı hesaplanmaz; eser yalnızca hakem puanıyla sıralanmaz, sıralama dışı kalır (Varsayım) |
| Puan eşitliği | Hakem puanı yüksek olan; yine eşitse içerik doğruluğu puanı; yine eşitse ödül paylaşılır |
| Kategoride 3'ten az uygun eser | Olduğu kadar ödül verilir; kurul "ödüle değer eser yok" kararı da verebilir |
| Okurların Seçimi ile birincilik aynı eser | İkisi de verilir |
| Çocuk kategorisi | Yalnızca ilk 3 rumuzla duyurulur; tam sıralama yayımlanmaz. Gerçek ad için veliden ayrıca yazılı onay istenir |
| Veli ad ilanına onay vermedi | Ödül rumuzla ilan edilir |
| Açık hile incelemesi ya da itiraz var | O kategorinin ilanı bekletilir |
| Yazar hesabını silmiş | Sonuç rumuzla kalır; ödül teslimi için iletişim yoksa "ulaşılamadı" |

## E6. Sonuca itiraz ve ödül (Faz 1)

Ekranlar: S-11, S-13, K-11. Tablolar: appeals, awards, work_results.

| Durum | Sistem ne yapar |
|---|---|
| Yazar puan dökümünü ister | Kendi eserinin bileşen puanlarını ve (hakem izin verdiyse) gerekçeleri görür; hakem kimliği gösterilmez |
| Yazar 7 gün içinde itiraz eder | İlk değerlendirmeyi yapmamış kişilerce incelenir; hesap hatası varsa düzeltilir, hakem takdiri yeniden puanlanmaz |
| İtiraz sıralamayı değiştirdi | Sonuç gerekçesiyle güncellenir; etkilenen yazarlara bildirilir |
| Ödül sonradan geri alındı (intihal) | Sıradaki eser yükselir; ilan güncellenir |
| Ödül teslimi | Koordinatör kazananla iletişime geçer; teslim durumu işlenir. Ödeme sistem dışında yapılır |
| Kazanan ödülü reddeder | Kayda geçer; sıralama değişmez |
| Ödüllü yazarla kitap dizisi görüşmesi | Sistem dışında yazılı sözleşme; sistemde yalnızca not |

## E7. Antoloji (Faz 2)

Ekranlar: K-11, S-14. Tablolar: anthologies, anthology_items, content_licenses, consents.

1. Koordinatör antolojiye girecek eserleri seçer (K-11).
2. Her yazara ayrı ve açık antoloji izni sorulur (S-14).
3. İzin verilen eserler dizgiye uygun biçimde dışa aktarılır.

| Durum | Sistem ne yapar |
|---|---|
| Yazar izin vermez ya da yanıtlamaz | Eser antolojiye girmez; platformdaki yayını etkilenmez |
| Yazar 18 yaşından küçük | İzni veli verir |
| Yazar baskıdan önce izni geri alır | Eser çıkarılır |
| Yazar baskıdan sonra izni geri almak ister | Basılmış antoloji kapsam dışıdır; sonraki baskılar için geçerlidir |
| Editör antoloji için metinde düzeltme ister | Yazarın onayıyla; platformdaki sürüm değişmez |
