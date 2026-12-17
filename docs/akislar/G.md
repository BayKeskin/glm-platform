# G. Faz 3 akışları

## G1. Çeviri

Ekranlar: S-16, Y-02. Tablolar: works.original_work_id, content_licenses, account_crafts.

1. Asıl yazar eserinin çevrilmesine izin verir ve hedef dilleri seçer (S-16).
2. Çevirmen dalında basamağı olan kullanıcı çeviriyi üstlenir.
3. Çeviri, asıl esere bağlı ayrı bir eser olarak bölüm bölüm gönderilir ve hedef dilde denetimden geçer.
4. Yayımlanınca okur, eserin dil seçeneklerinden çeviriye geçebilir.

| Durum | Sistem ne yapar |
|---|---|
| Yazar izin vermemiş | Çeviri başlatılamaz |
| Aynı dile iki çevirmen | İlk üstlenen çalışır; 30 gün bölüm gelmezse üstlenme düşer (Varsayım) |
| Hedef dil içerik gönderimine kapalı | Çeviri başlatılamaz |
| Asıl eser kaldırıldı ya da yarışmadan çıkarıldı | Çeviriler de yayından kalkar |
| Asıl bölümde yazım düzeltmesi yapıldı | Çevirmene bildirim |
| Makine çevirisi | Yalnızca yazarın izniyle, "makine çevirisi" etiketiyle ve insan denetiminden geçerek; yarışmaya ve listelere girmez |
| Çeviride ayet ve hadis | Hedef dildeki doğrulanmış kaynaktan alınır; çevirmen kendi çevirmez |
| Yarışma | Sıralamaya yalnızca asıl dildeki eser girer; çeviri okumaları asıl eserin puanına sayılmaz (Varsayım) |
| Yazar izni geri alır | Yayımlanmış çeviriler için yazara seçenek: kalsın ya da kaldırılsın; yeni bölüm çevrilemez |

## G2. Görsel ve video içerik (çizer, senarist, yönetmen)

Ekranlar: S-17, Y-02. Tablolar: media_assets, part_media, genres.

1. Üretici görsel ya da video yükler; dosya işlenir (boyutlandırma, zararlı içerik denetimi).
2. Film türlerinde önce senaryo metni gönderilir; video sonradan eklenir.
3. Denetim: görsel ve video için ayrı ön tarama; editör bütününü izler.

| Durum | Sistem ne yapar |
|---|---|
| Dosya türü ya da boyutu sınır dışı | Yükleme reddedilir |
| Yükleme yarıda kesildi | Kaldığı yerden sürer |
| İşleme başarısız | Yazara bildirim; yeniden yükleme |
| Görselde gerçek kişi, çocuk yüzü ya da kişisel bilgi | Ön tarama işaretler; editör düzeltme ister |
| Video süresi türün sınırını aşıyor | Gönderilemez |
| Müzik ya da görüntüde üçüncü kişi telifi | Üretici beyan eder; şüphede hukuk sorumlusuna |
| Dış video bağlantısı | İlk aşamada yalnızca bağlantı kabul edilir; bağlantı kırılırsa bölüm "yayında değil" olur |
| Denetim süresi | Metinden uzundur; hedef ve sınır süreleri tür kaydında ayrı tanımlanır |
| Ortak eser (senarist ve yönetmen) | Eser sahipliği birden çok hesaba paylaştırılır; bu, şemaya ek tablo gerektirir (ortak yazarlık) |

## G3. Ülke programları ve çok bölge

Ekranlar: K-02, K-07. Tablolar: programs, regions.

| Durum | Sistem ne yapar |
|---|---|
| Yeni ülkede program açılır | Kendi saat dilimi, takvimi, kategorileri ve editör havuzuyla |
| Kullanıcı başka ülkenin programına katılmak ister | Programın bölge kuralı izin veriyorsa; yaş kuralları kullanıcının kendi bölgesine göre |
| İki programın günü farklı saatte kapanır | Her programın listesi kendi saat diliminde hesaplanır |
| Bölge veri yerleşimi şartı getirir | O bölgenin kimlik verisi ayrı bölgede tutulur |

## G4. Eleştirmen yazısı

Ekranlar: O-05 (eleştiriler sekmesi), Y-02. Tablolar: critiques, staff_roles.

| Durum | Sistem ne yapar |
|---|---|
| Eleştirmen tamamlanmış bir eser hakkında yazı yazar | Yazı denetimden geçer, imzalı yayımlanır |
| Eser henüz hakem değerlendirmesinde | Eleştiri yayımlanmaz; sonuç ilanından sonra açılır |
| Eleştirmenin yazarla çıkar çatışması var | Yazamaz |
| Yazar eleştiriye itiraz eder | Yanıt hakkı; hakaret içeriyorsa şikâyet |

## G5. Ortak kimlik ve açık arayüz

| Durum | Sistem ne yapar |
|---|---|
| Kullanıcı Doğru Soru ya da haritalı okuma hesabıyla girer | Tek oturum açma; Tefrika'ya özgü onaylar ilk girişte ayrıca alınır |
| Diğer uygulamada hesap kapatıldı | Tefrika hesabı için kullanıcıya ayrıca sorulur |
| Dış sistem veri ister (yarışma kaydı, kitap dizisi) | Yalnızca belgelenmiş arayüzden, kapsamı sınırlı anahtarla; kişisel veri için kullanıcı izni |
