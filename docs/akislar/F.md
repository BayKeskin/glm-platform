# F. Yönetim akışları

## F1. Sezon kurulumu ve yaşam döngüsü (Faz 1)

Ekranlar: K-02 → K-03 → K-04 → K-05. Tablolar: programs, seasons, themes, theme_resources, categories, ranking_formulas.

1. Koordinatör yeni sezonu açar, dönem tarihlerini girer (K-02).
2. Tema metnini, ayet ve hadis seçkisini, yazım rehberlerini ve örnekleri yükler; ilmî ekip onaylar (K-03).
3. Açılacak kategorileri seçer; her biri için hakem ve okur ağırlığını girer (K-04).
4. Kuralları ve günlük liste formülünü girer (K-05).
5. Temayı ilan eder: sezon "ilan edildi" olur.
6. Yazım dönemi başlangıcında kurallar ve formül kilitlenir.
7. Sonraki geçişler takvime göre yapılır: tamamlama, okur dönemi, hakem, sonuç, arşiv.

| Durum | Sistem ne yapar |
|---|---|
| Tema ilmî ekipçe onaylanmamış | İlan edilemez |
| Kategori açıldı ama o dilde ve uzmanlıkta editör yok | Uyarı; kategori açılamaz (ilkokul ve ortaokul için pedagoji, ayet ve hadis için ilahiyat editörü şartı) |
| Ağırlıkların toplamı 1 değil | Kaydedilemez |
| Kilitlendikten sonra kural değişikliği | Sistem izin vermez. Yalnızca katılımcı lehine süre uzatma, Üstad ve koordinatörün ortak onayı ve gerekçesiyle yapılabilir; herkese duyurulur |
| Dönem tarihi geldi ama açık iş var (denetimde bölümler) | Geçiş yapılır; açık gönderimler ilk gönderim saatine göre sonuçlanır |
| Hakem turu kapanmadan sonuç dönemine geçiş | Engellenir |
| Sezon iptal edilmek isteniyor | Yalnızca yazım dönemi başlamadan; sonrasında iptal yok, erken kapatma kurul kararıyla |
| Aynı programda iki etkin sezon | Olamaz; önceki sezon arşive geçmeden yenisinin yazım dönemi açılmaz. Tema ilanı çakışabilir |
| Arşive geçiş | Eserler arşiv sayfasında kalıcı adresle okunur; oy ve yorum kapanır |

## F2. Roller ve görevler (Faz 1)

Ekranlar: K-06. Tablolar: staff_roles, accounts.is_noncompeting, conflict_declarations, audit_log.

1. Koordinatör ya da Üstad bir hesaba görev verir: görev, kapsam (program, sezon, dil, dal), uzmanlık, süre.
2. Görevli hesabı "yarışma dışı" işaretlenir; iki adımlı doğrulama zorunlu olur.
3. Görevli, ilgili etik kuralları ve gizlilik taahhüdünü onaylar.

| Durum | Sistem ne yapar |
|---|---|
| Aynı sezonda editör ve hakem | Verilemez |
| Görevlinin birinci derece yakını | Görevli beyan eder; yakınının hesabı yarışma dışı işaretlenir |
| Görev verilen kişinin o sezon yarışan eseri var | Uyarı: eser yarışma dışına alınır ya da görev verilmez |
| Görev süresi doldu | Yetki kendiliğinden düşer; açık işleri yeniden atanır |
| Görevden alma | Gerekçeyle; kişinin açık kuyruğu boşaltılır. Çıkar çatışması gizlemeden dolayıysa verdiği kararlar yeniden incelemeye alınır |
| Üstad ataması | Yalnızca koordinatör; her dal için ayrı |
| Son koordinatörün yetkisi kaldırılmak isteniyor | Engellenir |
| Her yetki değişikliği | Denetim kaydına düşer |

## F3. Editör vardiyaları (Faz 2)

Ekranlar: Y-11, Y-12. Tablolar: editor_shifts, submissions.

| Durum | Sistem ne yapar |
|---|---|
| Koordinatör haftalık çizelgeyi girer | Sabah, öğle, akşam; hafta sonu en az bir editör |
| Bir vardiya boş | Uyarı; çizelge yayımlanabilir ama panelde kırmızı görünür |
| Editör vardiyasına gelmedi | 30 dakika işlem yoksa koordinatöre bildirim; yedek editöre çağrı |
| Kuyruk hedef süreyi aşacak hızda büyüyor | Gösterge uyarır; koordinatör ek editör çağırır |
| Editör hasta ya da izinli | Vardiya devredilir |

## F4. Dil ve bölge açma (Faz 2: arayüz dili; Faz 3: içerik dili ve yeni bölge)

Ekranlar: K-07, K-17. Tablolar: languages, regions, legal_documents, publishing_guide_entries.

1. Arayüz dili: çeviri dosyaları tamamlanır, hukuki metinler o dile çevrilir, dil arayüz için açılır.
2. İçerik dili: denetim listesi tamamlanınca açılır.
3. Bölge: hukuk incelemesi tarihi girilmeden açılamaz.

| İçerik dili için şart | Denetim |
|---|---|
| En az iki yayın editörü | O dil kapsamlı etkin editör sayısı |
| Yayın Rehberi çevirisi | İlmî danışman onaylı |
| Ön tarama sınaması | O dilde sınama kümesi sonucu kayıtlı |
| Kullanım şartları ve aydınlatma metni | O dilde yürürlükte |
| Arama çözümleyicisi | Tanımlı |

| Durum | Sistem ne yapar |
|---|---|
| Şartlardan biri eksik | Dil içerik gönderimine açılamaz |
| Açık dilde editör sayısı bire düştü | Koordinatöre uyarı; yeni eser başlatma o dilde durdurulur, süren eserler devam eder |
| Bölge açık değilken o ülkeden kayıt | Alınmaz (A1) |
| Bölgenin yaş kuralı değişti | Mevcut hesaplar yeni kurala göre yeniden değerlendirilir; gerekiyorsa veli onayı istenir |

## F5. Hukuki metin sürümleri (Faz 1)

Ekranlar: K-17, H-09. Tablolar: legal_documents, consents.

| Durum | Sistem ne yapar |
|---|---|
| Yeni sürüm yayımlanır | Yürürlük tarihiyle; kullanıcılar bir sonraki girişte onaylar |
| Kullanıcı yeni sürümü onaylamaz | Yalnızca okuyabilir; hesabını silebilir |
| Çocuk hesabı | Yeni sürümü veli onaylar |
| Sezon içinde yarışma şartnamesi değişikliği | Katılımcı aleyhine yapılamaz |

## F6. Koruma bildirimi (Faz 1)

Ekranlar: K-12. Tablolar: safeguarding_cases, reports, audit_log.

1. Kaynak: ön tarama işareti, editör ya da moderatör bildirimi, okur şikâyeti, veli.
2. Vaka açılır; koruma sorumlusuna anında bildirim gider (K-12).
3. Sorumlu içeriği ve bağlamı inceler, önem derecesini belirler.
4. Gerekirse veliyle iletişime geçer ya da ilgili mevzuata göre yetkili kuruma bildirir.
5. Vaka kapatılır; notlar yalnızca koruma sorumlusuna açıktır.

| Durum | Sistem ne yapar |
|---|---|
| Acil (kendine zarar, süren istismar işareti) | Çok kanallı bildirim; 1 saat içinde ele alınmazsa yedek sorumluya ve koordinatöre yükseltilir |
| Endişe kurmaca bir metinden kaynaklanıyor | Sorumlu bağlamı değerlendirir; yanlış alarm olarak kapatabilir |
| Endişe velinin kendisiyle ilgili | Veliyle iletişim kurulmaz; doğrudan yetkili kuruma bildirim |
| İçerik aynı zamanda yayın denetiminde | Editör kararı koruma vakasından bağımsız yürür; editör vaka ayrıntısını görmez |
| Yetişkin bir kullanıcı çocuğa yönelik uygunsuz yorum yazdı | Yorum yayımlanmaz, hesap askıya alınır, vaka açılır |
| Koruma sorumlusu yok ya da izinli | Yedek sorumlu tanımlı olmadan sezon açılamaz |

## F7. Veri talepleri ve telif şikâyeti (Faz 1)

Ekranlar: K-13. Tablolar: data_requests, copyright_claims, works.

| Durum | Sistem ne yapar |
|---|---|
| Erişim ya da dışa aktarma talebi | Kimlik doğrulanır; veriler dosya olarak hazırlanır; yasal süre içinde teslim |
| Düzeltme talebi | Hukuk sorumlusu işler |
| Silme talebi | A5 akışı |
| Yasal süre dolmak üzere | Hukuk sorumlusuna ve koordinatöre uyarı |
| Üçüncü kişiden telif şikâyeti | Form ve e-posta doğrulaması; hukuk sorumlusu inceler; yazardan açıklama istenir |
| Telif şikâyeti haklı | Eser kaldırılır; intihal ise C7 yaptırımı |
| Telif şikâyeti asılsız | Reddedilir; şikâyet edene gerekçe |
| Şikâyet sürerken eser ödül adayı | O kategorinin ilanı bekletilir |
| Resmî makam talebi | Hukuk sorumlusu yürütür; sistem dışı süreç, sistemde kayıt |

## F8. Ayet ve hadis kaynak veritabanı (Faz 1 çekirdek; Faz 2 tam kapsam)

Ekranlar: K-19. Tablolar: scripture_sources.

| Durum | Sistem ne yapar |
|---|---|
| İlmî ekip kaynak ekler | Kaynak etiketi, metin, meal kaynağı, sıhhat notu; doğrulayan kişi kaydedilir |
| Yazarın alıntısı veritabanında yok | İlahiyat editörü inceler; uygunsa "eklenmesi önerilir" diye işaretler |
| Uydurma olduğu bilinen rivayet | Veritabanında "kullanılmaz" notuyla tutulur; ön tarama eşleşirse kırmızı işaret |
| Kaynakta düzeltme | Sürümlenir; daha önce eşleşmiş alıntılar yeniden denetlenmez, yalnızca raporlanır |

## F9. Atölye ve mentorluk yönetimi (Faz 2)

Ekranlar: K-18. Tablolar: workshops, staff_roles.

| Durum | Sistem ne yapar |
|---|---|
| Koordinatör atölye açar | Yürütücü mentor ya da Usta olmalı |
| Çocukların katılabildiği atölye | Kayıt zorunlu; kayıt yüklenmeden atölye "tamamlandı" olmaz |
| Mentor bire bir görüşme ister | Sistem sunmaz; yalnızca grup atölyesi |

## F10. Kurum için analiz (Faz 2)

Ekranlar: K-16. Kaynak: analitik depo.

| Durum | Sistem ne yapar |
|---|---|
| Katılım, tamamlanma, denetim süresi, ret oranı, takip süresi | Toplu göstergeler |
| Temalar ve sorular (kitleyi tanımak) | Yalnızca yayımlanmış eserlerden, toplu ve anonim |
| Küçük gruplar | Bir kırılımda kişi sayısı eşiğin altındaysa gösterilmez |
| Soru yazılarının Doğru Soru'ya aktarımı | Yalnızca yazarı izin vermiş olanlar; aktarım kaydı tutulur |
