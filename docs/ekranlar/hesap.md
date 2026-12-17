# Hesap (H) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `hesap` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## H-01 Karşılama ve dil seçimi
- Faz: Faz 1 · Dilim: 2 · Yol: `/hos-geldiniz` · Tuval: `H01.dc.html`
- **Gösterilen:** Platformun bir cümlelik tanıtımı, yılın teması, "hesap açmadan göz at" seçeneği.
- **Sorulan:** Arayüz dili* (cihaz dilinden önerilir), ülke* (cihaz ayarından önerilir).
- **Eylemler:** Hesap aç → H-02; Giriş yap → H-10; Göz at → O-01.
- **Durumlar:** Ülke açık değilse "ülkenizde henüz açık değil" ve haber verme kaydı için e-posta alanı.

## H-02 Kayıt: temel bilgiler
- Faz: Faz 1 · Dilim: 2 · Yol: `/kayit` · Tuval: `H02.dc.html`
- **Gösterilen:** Neden doğum tarihi istendiğinin kısa açıklaması; şifre kuralları.
- **Sorulan:** Doğum tarihi* (gün, ay, yıl), e-posta ya da telefon* (bölgenin izin verdiği kanallar), şifre* (en az 10 karakter).
- **Eylemler:** Devam → yaşa göre H-03, H-04 ya da H-05.
- **Durumlar:** Geçersiz tarih, zayıf şifre, biçimi hatalı adres için alan altı uyarı. Kayıtlı adres için hesabın varlığını açık etmeyen genel ileti.

## H-03 Doğrulama kodu
- Faz: Faz 1 · Dilim: 2 · Yol: `/kayit/dogrulama` · Tuval: `H03.dc.html`
- **Gösterilen:** Kodun gönderildiği adresin maskeli hâli, kalan süre.
- **Sorulan:** 6 haneli kod*.
- **Eylemler:** Doğrula; Yeniden gönder (bekleme süresi sonunda); Diğer kanalı kullan; Adresi değiştir.
- **Durumlar:** Yanlış kod (kalan deneme sayısı), süresi dolmuş kod, beş yanlış denemede yeni kod zorunluluğu.

## H-04 Yaş engeli
- Faz: Faz 1 · Dilim: 6 · Yol: `/kayit/yas` · Tuval: `H04.dc.html`
- **Gösterilen:** "Bu yaşta hesap açılamıyor" açıklaması; veli ya da öğretmen aracılığıyla Küçük Kalemler yolunun anlatımı; veliye gösterilebilecek kısa bilgi.
- **Sorulan:** Yok. Doğum tarihi saklanmaz.
- **Eylemler:** Okumaya devam et → O-01 (ilkokul düzeyi veli ile birlikte); Veli ya da öğretmenim → H-02.
- **Durumlar:** Aynı cihazdan kısa süre içinde yeniden denemede bu ekran doğrudan gösterilir.

## H-05 Veli bilgisi
- Faz: Faz 1 · Dilim: 6 · Yol: `/kayit/veli` · Tuval: `H05.dc.html`
- **Gösterilen:** Veli onayının neden gerektiği, velinin neleri görebileceği, onay gelene kadar nelerin kapalı olduğu.
- **Sorulan:** Velinin e-postası ya da telefonu* (hesap adresiyle aynı olamaz), yakınlığı (anne, baba, yasal vasi).
- **Eylemler:** Daveti gönder → H-06.
- **Durumlar:** Hesap adresiyle aynı adres girilirse uyarı.

## H-06 Veli onayı bekleniyor
- Faz: Faz 1 · Dilim: 6 · Yol: `/kayit/veli-bekleniyor` · Tuval: `H06.dc.html`
- **Gösterilen:** Davetin gönderildiği maskeli adres, gönderim tarihi, davetin geçerlilik süresi; bu sürede yapılabilecekler (okuma) ve yapılamayacaklar (yazma, oy, yorum).
- **Sorulan:** Yok.
- **Eylemler:** Daveti yeniden gönder; Veli adresini değiştir; Okumaya başla → O-01.
- **Durumlar:** Davet süresi dolduysa "yeni davet gönder"; veli reddettiyse yaşa uygun bilgilendirme ve hesabın kapatıldığı bilgisi.

## H-07 Veli onay sayfası
- Faz: Faz 1 · Dilim: 6 · Yol: `/veli-onayi/[token]` · Tuval: `H07.dc.html`
- **Gösterilen:** Çocuğun rumuzu ve yaş grubu; platformun ne olduğu; çocuğun yapabilecekleri; toplanan veriler; çocuk koruma kuralları (özel mesaj yok, rumuz, denetimli yorum); velinin hakları.
- **Sorulan:** Velinin adı soyadı*, kimlik doğrulaması* (bölge kuralındaki yöntem), onay kutuları*: veli olduğunu beyan, aydınlatma metni, kullanım şartları, yarışma şartnamesi.
- **Eylemler:** Onaylıyorum; Onaylamıyorum; Veli hesabı aç → V-01.
- **Durumlar:** Bağlantı süresi dolmuş ya da kullanılmışsa bilgi; veli zaten hesap sahibiyse giriş yaparak onay.

## H-08 Profil kurulumu
- Faz: Faz 1 · Dilim: 2 · Yol: `/kayit/profil` · Tuval: `H08.dc.html`
- **Gösterilen:** Rumuzun herkese görüneceği bilgisi; 18 yaş altında gerçek adın gösterilmeyeceği notu.
- **Sorulan:** Rumuz* (3-24 karakter, benzersiz), okumak istediği içerik dilleri, ilgi duyduğu türler (isteğe bağlı), 18 yaş ve üstü için "adımla görün" seçeneği ve ad soyad.
- **Eylemler:** Devam → H-09.
- **Durumlar:** Rumuz alınmışsa öneriler; uygunsuz sözcükte uyarı.

## H-09 Sözleşme onayı
- Faz: Faz 1 · Dilim: 2 · Yol: `/kayit/sozlesme` · Tuval: `H09.dc.html`
- **Gösterilen:** Kullanım şartları ve aydınlatma metninin özeti ve tam metne bağlantı; sürüm ve yürürlük tarihi; önceki sürümden farkların özeti (güncellemede).
- **Sorulan:** Onay kutuları*: kullanım şartları, aydınlatma metni; isteğe bağlı: duyuru e-postaları.
- **Eylemler:** Onayla → O-01; Onaylamıyorum → yalnızca okuma modu.
- **Durumlar:** Çocuk hesabında yeni sürüm için "velinizin onayı bekleniyor".

## H-10 Giriş
- Faz: Faz 1 · Dilim: 2 · Yol: `/giris` · Tuval: `H10.dc.html`
- **Gösterilen:** Giriş formu.
- **Sorulan:** E-posta ya da telefon*, şifre*; yeni cihazda doğrulama kodu; görevli hesaplarda ikinci adım kodu.
- **Eylemler:** Giriş yap; Şifremi unuttum → H-11; Hesap aç → H-01.
- **Durumlar:** Hatalı girişte genel ileti; art arda denemede bekleme süresi; askıdaki hesap → H-15; veli onayı bekleyen hesap → H-06.

## H-11 Şifre sıfırlama
- Faz: Faz 1 · Dilim: 2 · Yol: `/sifre` · Tuval: `H11.dc.html`
- **Gösterilen:** Yönerge.
- **Sorulan:** E-posta ya da telefon*; bağlantıdan sonra yeni şifre* ve tekrarı*.
- **Eylemler:** Bağlantı gönder; Şifreyi kaydet → H-10.
- **Durumlar:** Her durumda aynı "kayıtlıysa bağlantı gönderildi" iletisi; süresi dolmuş bağlantı.

## H-12 Hesap ayarları
- Faz: Faz 1 · Dilim: 2 · Yol: `/hesap` · Tuval: `H12.dc.html`
- **Gösterilen:** Rumuz, ad görünürlüğü, e-posta ve telefon (maskeli), ülke, arayüz dili, içerik dilleri, saat dilimi, dallardaki basamaklar, bağlı veli ya da çocuk hesapları, oturum açık cihazlar.
- **Sorulan:** Değiştirilebilir alanlar: rumuz (kurala bağlı), içerik dilleri, arayüz dili, e-posta, telefon, şifre, ülke.
- **Eylemler:** Kaydet; Cihaz oturumunu kapat; Bildirimler → H-13; Verilerim → H-14.
- **Durumlar:** Sezon içinde yarışan eseri olanın rumuz alanı kilitli ve nedeni yazılı; doğum tarihi salt okunur, "düzeltme için destek" bağlantısı.

## H-13 Bildirim ayarları
- Faz: Faz 1 · Dilim: 2 · Yol: `/hesap/bildirimler` · Tuval: `H13.dc.html`
- **Gösterilen:** Bildirim türleri: yeni bölüm, denetim kararı, düzeltme isteği, itiraz sonucu, listeye giriş, yorum ve yanıt, veli talepleri, duyurular.
- **Sorulan:** Her tür için kanal (uygulama içi, anlık, e-posta); sessiz saat aralığı; günlük anlık bildirim üst sınırı.
- **Eylemler:** Kaydet.
- **Durumlar:** Çocuk hesabında sessiz saatler dolu gelir, veli kilitleyebilir. Denetim kararı ve hukuki bildirimler kapatılamaz.

## H-14 Verilerim ve hesap silme
- Faz: Faz 1 · Dilim: 6 · Yol: `/hesap/verilerim` · Tuval: `H14.dc.html`
- **Gösterilen:** Hangi verilerin tutulduğu; verilen onaylar ve tarihleri; açık talepler ve durumları.
- **Sorulan:** Talep türü* (kopya iste, düzeltme, hesabı sil); silmede eserler için seçim* (kaldırılsın ya da rumuzla yayında kalsın); şifreyle yeniden doğrulama*.
- **Eylemler:** Talep gönder; Onayı geri al (onay bazında); Silmeden vazgeç (bekleme süresinde).
- **Durumlar:** Sezon içinde yarışan eser varsa uyarı; antolojide basılı eser varsa kapsam notu; açık itiraz ya da yaptırım varsa saklama notu.

## H-15 Askıya alınmış hesap
- Faz: Faz 1 · Dilim: 6 · Yol: `/hesap/askida` · Tuval: `H15.dc.html`
- **Gösterilen:** Yaptırımın türü, gerekçesi, başlangıç ve bitiş tarihi, itiraz için kalan süre.
- **Sorulan:** Yok.
- **Eylemler:** İtiraz et → S-11; Çıkış yap.
- **Durumlar:** İtiraz süresi dolduysa düğme kapalı.

## H-16 Uygulamayla giriş ve izin
- Faz: Faz 3 · Dilim: 13 · Yol: `/oidc/etkilesim/[uid]` · Tuval: `H16.dc.html`
- **Gösterilen:** Tefrika hesabıyla girmek isteyen uygulamanın adı; uygulamanın göreceği bilgiler sade dille (rumuz, yaş grubu, e-posta, yarışma kaydı); gerçek ad, okul, şehir ve doğum tarihinin hiçbir uygulamaya verilmediği notu; oturum yoksa giriş alanları.
- **Sorulan:** Oturum yoksa e-posta ya da telefon* ve şifre*.
- **Eylemler:** İzin ver ve devam et → uygulamaya döner; Vazgeç → uygulamaya "izin verilmedi" ile döner; Giriş yap (ikinci adım gerekirse H-10 kod adımı, sonra bu ekrana dönülür); Şifremi unuttum → H-11.
- **Durumlar:** 18 yaş altı hesapta uygulama çocuklara kapalıysa yalnızca açıklama ve Vazgeç; veli bağı onaylı değilse veli notu; çocuk hesabında e-posta ve yarışma kaydı listede görünmez; uygulama askıdaysa kapalı; istek 10 dakikadan eskiyse "uygulamaya dönüp yeniden başlayın".

## H-17 Bağlı uygulamalar
- Faz: Faz 3 · Dilim: 13 · Yol: `/hesap/bagli-uygulamalar` · Tuval: `H17.dc.html`
- **Gösterilen:** Tefrika hesabıyla girilen uygulamalar: ad, gördüğü bilgiler, izin tarihi.
- **Sorulan:** Yok.
- **Eylemler:** Bağlantıyı kaldır (ikinci onayla; uygulama bilgilere erişemez, oradaki oturum kapanır; Tefrika hesabı etkilenmez); Ayarlara dön → H-12.
- **Durumlar:** Bağlantı yoksa "hiçbir uygulamaya izin vermediniz"; karşı uygulamada hesap kapanınca bağlantı kendiliğinden kalkar ve bildirim gelir.

O. Okuyucu ekranları (web ve mobil)
