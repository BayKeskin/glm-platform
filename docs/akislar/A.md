# A. Hesap ve kimlik

## A1. Kayıt (Faz 1; 10-13 yaş dalı Faz 2)

Ekranlar: H-01 → H-02 → H-03 → (H-04 | H-05 → H-06) → H-08 → H-09 → O-01. Tablolar: accounts, account_verifications, profiles, consents, guardian_links.

1. Ziyaretçi arayüz dilini ve ülkesini seçer (H-01). Ülke, cihaz ayarından önerilir.
2. Doğum tarihini, e-posta ya da telefonunu ve şifresini girer (H-02).
3. Sistem yaşı hesaplar ve bölge kuralına göre dalı belirler (aşağıdaki tablo).
4. Doğrulama kodu gönderilir; kullanıcı kodu girer (H-03).
5. Rumuzunu belirler, isterse okumak istediği içerik dillerini seçer (H-08).
6. Kullanım şartlarını ve aydınlatma metnini onaylar (H-09). Hesap etkinleşir.

| Durum | Sistem ne yapar |
|---|---|
| Yaş 10'un altında | Hesap açılmaz (H-04). Doğum tarihi saklanmaz. Veli ya da öğretmen aracılığıyla Küçük Kalemler yolu anlatılır. Aynı cihazdan kısa süre içinde farklı doğum tarihiyle yeniden deneme engellenir |
| Yaş 10-13 | Veli onayı zorunlu; yalnızca rumuz; oy yerine "beğendim"; hikâyede haftada iki bölüm. Akış A2'ye geçer |
| Yaş 14-17 | Veli onayı zorunlu; rumuz ya da ad seçilemez, profil rumuzla açılır (çocukların gerçek adı gösterilmez). Akış A2'ye geçer |
| Yaş 18 ve üstü | Veli adımı atlanır; profilde ad ya da rumuz seçilebilir |
| Bölge henüz açık değil | Kayıt alınmaz; "ülkenizde henüz açık değil" bilgisi ve istenirse haber verme kaydı |
| E-posta ya da telefon zaten kayıtlı | Aynı ekranda genel bir ileti gösterilir, kayıtlı adrese "giriş yapın ya da şifre sıfırlayın" iletisi gider (hesabın varlığı açık edilmez) |
| Doğrulama kodu yanlış | Beş denemeden sonra kod iptal edilir, yenisi istenir |
| Kod süresi doldu ya da ulaşmadı | Yeniden gönder (bekleme süresiyle); diğer kanala geçme seçeneği |
| Rumuz alınmış ya da uygunsuz | Öneri sunulur; uygunsuz sözcük listesiyle denetlenir |
| Kullanıcı sözleşmeyi onaylamadan çıkar | Hesap "doğrulama bekliyor" durumunda kalır; 30 gün sonra silinir (Varsayım) |
| Organizasyon çalışanı, editör, hakem ya da yakını | Hesap sonradan "yarışma dışı" işaretlenir (F2); kayıt sırasında sorulmaz |

## A2. Veli onayı (Faz 1: 14-17 yaş; Faz 2: 10-13 yaş)

Ekranlar: H-05 → H-06; veli tarafında H-07 → V-01. Tablolar: guardian_links, consents.

1. Çocuk, velisinin e-postasını ya da telefonunu girer (H-05).
2. Veliye, ne için onay istendiğini anlatan bir bağlantı gider.
3. Çocuk beklerken yalnızca okuyabilir; yazamaz, oy veremez, yorum yapamaz (H-06).
4. Veli bağlantıyı açar, metni okur, kendi kimliğini doğrular ve onay verir (H-07).
5. Çocuğun hesabı etkinleşir; veli isterse kendi hesabını açıp çocuğun etkinliğini izler (V-01).

| Durum | Sistem ne yapar |
|---|---|
| Veli reddeder | Çocuk hesabı kapatılır; çocuğa yaşına uygun bir bilgilendirme gösterilir |
| Veli yanıt vermez | 3. ve 7. günde hatırlatma; 14. günde davet süresi dolar, çocuk yeni davet gönderebilir (Varsayım) |
| Çocuk kendi adresini veli adresi olarak girer | Hesap adresiyle aynı adres kabul edilmez; veli doğrulamasında ayrı bir kanal kullanılır |
| Veli zaten hesap sahibi | Giriş yaparak onaylar; çocuk hesabı velinin paneline eklenir |
| Bir velinin birden çok çocuğu var | Her çocuk için ayrı bağ ve ayrı onay |
| Veli onayı sonradan geri alır | Hesap askıya alınır, yayımlanmış eserler için veliye seçenek sunulur: yayında kalsın ya da kaldırılsın |
| Çocuk 18 yaşına girer | Veli bağı sona erer; kullanıcıya bildirilir, kendi adına yeni onaylar istenir |
| Çocuk 14 yaşına girer | Oy biçimi ve yazım sıklığı kendiliğinden güncellenir |
| Bölge kuralı daha güçlü doğrulama ister | Veli kimlik doğrulaması bölge ayarındaki yöntemle yapılır |

## A3. Giriş ve şifre (Faz 1)

Ekranlar: H-10, H-11, H-15. Tablolar: accounts, devices, audit_log.

1. Kullanıcı e-posta ya da telefon ve şifreyle girer (H-10).
2. Yeni cihazsa doğrulama kodu istenir; cihaz kaydedilir.
3. Görevli hesaplarda (editör, hakem, yönetim) iki adımlı doğrulama zorunludur.

| Durum | Sistem ne yapar |
|---|---|
| Yanlış şifre | Genel hata iletisi; art arda denemelerde artan bekleme süresi |
| Şifre unutuldu | Kayıtlı kanala sıfırlama bağlantısı (H-11); bütün oturumlar kapatılır |
| Hesap askıda | Giriş yapılır ama yalnızca gerekçe, süre ve itiraz yolu görünür (H-15) |
| Hesap veli onayı bekliyor | H-06 ekranına yönlendirilir |
| Hesap kapatılmış | Giriş yapılamaz; saklama süresi içindeyse geri alma seçeneği |
| Kullanım şartlarının yeni sürümü yayımlanmış | Girişten sonra onay istenir (H-09); onaylamazsa yalnızca okuyabilir |
| Görevlinin iki adımlı doğrulama cihazı kayıp | Koordinatör onayıyla sıfırlanır; denetim kaydına düşer |

## A4. Profil ve ayarlar (Faz 1)

Ekranlar: H-12, H-13. Tablolar: accounts, profiles, notification_preferences, notification_settings.

| Durum | Sistem ne yapar |
|---|---|
| Rumuz değiştirme | Sezon içinde yarışan eseri olan kullanıcı rumuzunu değiştiremez (hakem körlüğü ve liste tutarlılığı için). Sezon dışında yılda bir kez (Varsayım) |
| E-posta ya da telefon değiştirme | Yeni adres doğrulanır; eski adrese bilgi gider |
| Doğum tarihi düzeltme | Kullanıcı değiştiremez; destek talebi ve belgeyle düzeltilir (yaş kurallarını atlatmayı önler) |
| Ülke değiştirme | Yeni bölgenin kuralları uygulanır; gerekirse yeni onaylar istenir |
| Arayüz dili ve içerik dilleri | Hemen uygulanır |
| Bildirim tercihleri | Tür ve kanal bazında; çocuk hesabında sessiz saatler veli tarafından da ayarlanabilir |

## A5. Verilerim ve hesap silme (Faz 1)

Ekranlar: H-14, K-13. Tablolar: data_requests, works, audit_log.

1. Kullanıcı verilerinin bir kopyasını ister ya da hesabını silmek ister (H-14).
2. Kimlik yeniden doğrulanır. Talep kaydedilir; yasal süre sayacı başlar.
3. Silmede kullanıcıya eserleri için seçenek sorulur: kaldırılsın ya da rumuzla yayında kalsın.
4. Hukuk sorumlusu talebi işler (K-13); kullanıcıya sonuç bildirilir.

| Durum | Sistem ne yapar |
|---|---|
| Sezon sürerken silme | Uyarı: yarışan eser yarışmadan çekilmiş sayılır. Onaylarsa B8 akışı çalışır |
| Eser basılmış antolojide | Basılı antoloji kapsam dışıdır; kullanıcıya açıkça söylenir |
| Kullanıcı ödül kazanmış | Sonuç kaydı rumuzla saklanır; kişisel veriler silinir |
| Açık itiraz, yaptırım ya da koruma vakası var | İlgili kayıtlar yasal saklama süresince tutulur; kullanıcıya bildirilir |
| Çocuk hesabı için veli ister | Veli bağı doğrulanır, talep veli adına işlenir |
| Kullanıcı 30 gün içinde vazgeçer | Hesap geri açılır (Varsayım: 30 günlük bekleme) |
| Silme tamamlanır | Hesap ve profil silinir; oylar ve okuma kayıtları anonimleştirilir; karar ve denetim kayıtları kimliksiz saklanır |

## A6. Öğretmen ve okul hesabı (Faz 2)

Ekranlar: V-04, K-06. Tablolar: institutions, institution_members.

1. Yetişkin kullanıcı "öğretmenim" seçer, okulunu bulur ya da ekler (V-04).
2. Kurum e-postası ya da belgeyle başvurur.
3. Koordinatör doğrular (K-06). Öğretmen Küçük Kalemler gönderimi yapabilir (B9).

| Durum | Sistem ne yapar |
|---|---|
| Okul listede yok | Öğretmen ekler; koordinatör doğrulayana kadar beklemede kalır |
| Belge yetersiz | Gerekçeyle reddedilir; yeniden başvurabilir |
| Öğretmen okuldan ayrılır | Kurum yöneticisi ya da koordinatör üyeliği sonlandırır; eski gönderimler kalır |
| Veli öğretmen olmadan göndermek ister | Veli kendi çocuğu için gönderebilir; kurum alanı boş kalır |
