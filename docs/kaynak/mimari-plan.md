Tefrika Platform — Yazılım Mimarisi Planı
 · 
1. Özet
Bu plan, klasördeki iki belgeye dayanır: "Yazılım Mimarisi İçin Başlangıç" (içerik türleri, üretici türleri, yetki basamakları, "hiçbir şey doğrudan yayına girmez" kuralı) ve "Tefrika: Yıllık Temalı Yazı Platformu" proje önerisi, Taslak 3 (yıllık döngü, tür ve düzey kategorileri, üç kademeli denetim, günlük ilk 10 listesi, okur oyu, kör hakemlik, etik kurallar, çocukların korunması).
Mimarinin dayandığı yedi karar:
Platform ve program ayrımı. Tefrika kalıcı platformdur; Tefrika onun üzerinde çalışan, kuralları yapılandırmayla tanımlanan bir programdır. Tema, takvim, tür ve düzey kategorileri, liste formülü ve puan ağırlıkları koda gömülmez, sezon ayarı olarak tutulur. Böylece her yıl yeni tema, başka ülkede başka bir program ya da ileride film ve senaryo programları aynı çekirdekte açılabilir. Bu, iki belgeyi birlikte okuyuşumdan çıkan bir yorumdur; onayınıza bağlıdır.

Önce yayın denetimi. İçerik bir durum makinesinden geçer; denetim kararı olmadan hiçbir içerik okur tarafına ulaşamaz. Bu kural arayüzde değil, veri katmanında uygulanır.

Dört ayrı arayüz, tek API. Okuyucu (web ve mobil), Yazar Stüdyosu, yayın ve yönetim panelleri (editör, kurul, hakem, moderatör, Üstad) aynı arka uca bağlanır; her birinin yetkisi ve veri görünümü ayrıdır.

Modüler monolit ile başlangıç. İlk günden mikroservis kurmak bu ekip ve ölçek için gereksiz yük getirir. Modül sınırları net bir tek uygulama ile başlanır; okuma olayları, sıralama ve yapay zekâ işleri kuyruk arkasında ayrı işçiler olarak çalışır ve gerektiğinde ayrı servise çıkarılır.

Çok dillilik üç katmanda. Arayüz dili, içerik dili ve bölgesel kurallar (yaş eşikleri, veri mevzuatı, saat dilimi) birbirinden bağımsız modellenir. Sağdan sola yazım ilk günden desteklenir.

Yapay zekâ tek geçitten, karar insanda. Bütün yapay zekâ çağrıları sağlayıcıdan bağımsız bir geçitten geçer; kişisel veri ayıklanır, her çıktı kayda alınır. Yapay zekâ yalnızca işaret ve not üretir; yayın, ret ve ödül kararlarını insan verir.

Okuma tarafı önbellekten, yazma tarafı kuyruktan. Yayımlanmış bölümler CDN üzerinden sunulur; okuma, oy ve yorum olayları kuyruğa yazılır. Yük arttıkça yalnızca ilgili parça büyütülür.

İlk sürüm için önerim, Tefrika önerisindeki pilotla aynı kapsamdır: Türkçe, yalnızca metin, lise ve yetişkin düzeyi, hikâye ile bir iki tür. Çok dillilik ve diğer içerik türleri için altyapı ilk günden hazır olur, ama açılışları editör kapasitesine bağlanır.
2. Gereksinimler ve kapsam
Belgelerden gelenler
Konu
Belgedeki tanım
Mimariye etkisi
İçerik türleri
Hikâye, roman, şiir, senaryo, tiyatro metni, animasyon sosyal medya filmi, kısa film, uzun metraj film; Tefrika'da ayrıca deneme, mektup, soru yazısı
Tür, sabit bir liste değil, tanımlanabilir bir kayıttır: yayın biçimi (tek parça ya da bölümlü), uzunluk sınırları, editör aracı, medya gereksinimi
Üretici türleri
Yazar, şair, çizer, senarist, metin yazarı, yönetmen
Bir kişi birden çok dalda farklı basamakta olabilir; rol, kişi × dal × basamak olarak tutulur
Yetki basamakları
Okuyucu, Aday, Üretici, Usta Üretici, Üstad, Editör, Eleştirmen
Kapsamlı rol sistemi; görünen ad dala göre üretilir (Yazar Adayı, Usta Şair)
Yayın kuralı
Hiçbir içerik doğrudan yayına girmez; boş sayfada "Henüz onaylanmış hikâye bulunmamaktadır."
Varsayılan durum "yayında değil"; boş durum metinleri her tür ve dil için yerelleştirilir
Denetim
Yapay zekâ ön taraması, yayın editörü, yayın kurulu; hedef 6 saat, en geç 24 saat
Kuyruk, yönlendirme (ilahiyat, pedagoji), vardiya, süre takibi, itiraz
Bölümlü yayın
Her gün bir bölüm, zamanlama, en az 300 kelime, 24 saat içinde yalnızca yazım düzeltmesi
Bölüm sürümleri değiştirilemez kayıt olarak tutulur; zamanlayıcı
Günlük ilk 10
Gerçek okuma %35, beğeni %35, devam %20, süreklilik %10; son 7 gün; formül dönem boyunca sabit
Olay toplama hattı, sürümlenmiş formül, yeniden hesaplanabilir günlük anlık görüntü
Okur oyu
Üç soruluk oy, sonuna kadar okuma koşulu, hile tespiti
Okuma doğrulama sinyalleri, şüpheli oy işaretleme
Hakemlik
Kör değerlendirme, iki hakem, eşik aşılırsa üçüncü hakem
Anonimleştirilmiş ayrı veri görünümü; okur puanı hakemden gizlenir
Yaş kuralları
10 altı hesap açamaz; 10-13 ve 14-17 veli onayı; rumuz; özel mesaj yok
Yaş ve veli onayı kimlik katmanının parçası; çocuk verisi varsayılan olarak gizli
Hukuk
KVKK (6698), FSEK (5846), münhasır olmayan kullanım izni, antoloji için ayrı izin
İzin ve rıza kayıtları, kaldırma talebi, veri sahibi talepleri
Ortak hesap
Doğru Soru ve haritalı okuma platformuyla ortak kullanılabilecek hesap altyapısı
Kimlik ayrı bir servis olarak kurulur (tek oturum açma)
Sizin eklediğiniz gereksinimler
Çok dilli ve dünyanın her yerinde kullanılabilir

Ölçeklenebilir

Web arayüzü ve mobil uygulama

Yazar ve okuyucu için ayrı araçlar ve arayüzler

Yapay zekâ desteği

Belgeler arasında uzlaştırılması gereken noktalar
Basamaklar ve bölümler. Başlangıç belgesi Aday, Üretici, Usta, Üstad basamaklarını; Tefrika ise Yazarlar Bölümü ile Herkesin Kalemi'ni tanımlıyor. Önerim: Herkesin Kalemi katılımcısı "Aday", Yazarlar Bölümü'ne kabul edilen "Üretici" sayılır; Usta ve Üstad basamakları platform düzeyinde kalır.

Editör ve Eleştirmen. Tefrika'da yayın editörü ile hakem kesin olarak ayrılmış. Eleştirmen rolü belgede tanımsız; hakemden ve okurdan farkı netleştirilmeli (bkz. 11. bölüm).

Türkiye odağı ve küresel hedef. Tefrika'nın yaş eşikleri ve hukuk çerçevesi Türkiye'ye göre yazılmış. Küresel kullanımda bunlar bölgeye göre değişen ayarlar olmalı (bkz. 6. bölüm).

Metin dışı içerik. Çizer ve yönetmen dalları ile film türleri görsel ve video yüklemeyi gerektirir. Tefrika yalnızca metni kapsıyor; görsel ve video, depolama ve denetim açısından ayrı bir iş kalemidir.

3. Genel mimari
Mimari beş katmandan oluşur: istemciler, uç katman (CDN ve API geçidi), çekirdek uygulama, arka plan işçileri ve veri katmanı.
Okur tarafı yalnızca yayın denetiminden geçmiş içeriği görür; ön tarama, sıralama ve bildirim kuyruk arkasında çalışır, böylece yoğun saatlerde okuma yavaşlamaz.
Dört arayüz
Arayüz
Kullanıcı
Biçim
Öncelik
Okuyucu
Okur, veli, öğretmen
Sunucuda işlenen web sitesi ve mobil uygulama (iOS, Android)
Hız, okunabilirlik, arama motoru görünürlüğü, çevrimdışı okuma
Yazar Stüdyosu
Aday, Üretici, Usta Üretici
Web uygulaması (asıl yazım ortamı); mobilde taslak, bildirim ve yorum yanıtı
Yazım rahatlığı, taslak güvenliği, denetim durumunun görünürlüğü
Yayın paneli
Yayın editörü, yayın kurulu, yorum moderatörü
Web uygulaması
Kuyruk hızı, karar tutarlılığı, süre takibi
Hakem ve yönetim paneli
Hakem, Üstad, koordinatör, veri sorumlusu, koruma sorumlusu
Web uygulaması
Kör değerlendirme, sezon ayarları, denetim kayıtları
Okuyucu ve yazar arayüzleri ayrı uygulamalar gibi tasarlanır, ama aynı hesapla açılır: bir yazar aynı zamanda okurdur. Mobilde tek uygulama içinde iki mod öneriyorum; iki ayrı mağaza uygulaması bakım yükünü ikiye katlar.
Çekirdek modüller
Modül
Sorumluluk
Kimlik ve onay
Hesap, doğrulama, yaş, veli bağı, rumuz, rıza ve izin kayıtları; diğer Ufka Yolculuk uygulamalarıyla tek oturum açma
Rol ve yetki
Kişi × dal × basamak × dil kapsamlı roller; çıkar çatışması kısıtları
Program ve sezon
Tema, takvim, kategori (tür × düzey), kurallar, formül sürümleri
Eser ve bölüm
Eser, bölüm, değiştirilemez sürümler, zamanlama, çeviri bağları
Yayın denetimi
Durum makinesi, ön tarama raporu, editör kuyruğu, kararlar, kurula aktarma, itiraz
Okuma, oy ve yorum
Okuma ilerlemesi, üç soruluk oy, iki kısımlı yorum, şikâyet
Sıralama ve listeler
Günün İlk 10'u, Yeni Eserler, Okurların Keşfi, rastgele öneri; hile işaretleri
Hakem ve ödül
Kodlu eser dağıtımı, puanlama formu, gerekçe, puan birleştirme, sonuç ve puan dökümü
Bildirim
Uygulama içi, anlık bildirim, e-posta; çocuk hesapları için sessiz saatler
Arama ve keşif
Dile özgü arama, kategori sayfaları, öneriler
Yapay zekâ geçidi
Bütün model çağrıları için tek kapı (bkz. 7. bölüm)
Denetim kaydı
Kim, neyi, ne zaman, hangi gerekçeyle yaptı; yalnızca eklenebilir kayıt
Önerilen teknolojiler
Aşağıdakiler birer öneridir; ekibin deneyimine göre değiştirilebilir. Seçimlerde ölçüt, yaygın kullanılan ve kolay eleman bulunan araçlardır.
Katman
Öneri
Gerekçe
Mobil
Flutter
Ekibin mevcut deneyimi; tek kod tabanıyla iOS ve Android; sağdan sola yazım desteği
Okuyucu web
Sunucuda işleme yapan bir web çatısı (ör. Next.js)
Uzun metin okuma ve arama motoru görünürlüğü için Flutter web uygun değildir
Stüdyo ve paneller
Aynı web çatısı içinde ayrı uygulamalar; ProseMirror tabanlı zengin metin editörü
Ortak bileşen kütüphanesi; editörde sağdan sola yazım ve yapılandırılmış belge
Arka uç
TypeScript ile modüler monolit (ör. NestJS)
Web ile ortak dil ve tipler; modül sınırları zorlanabilir
Ana veritabanı
PostgreSQL
İlişkisel bütünlük, satır düzeyi yetki, tam metin ve vektör araması eklentileri
Önbellek ve kuyruk
Redis; ileride olay akışı için ayrı bir kuyruk sistemi
Basit başlangıç, yük arttıkça ayrıştırma
Arama
Çok dilli çözümleyicisi olan bir arama motoru (ör. OpenSearch ya da Meilisearch)
Türkçe, Arapça ve diğer diller için ayrı çözümleme
Dosya ve medya
S3 uyumlu nesne deposu ve CDN
Kapak görselleri, ileride çizim ve video
Analitik
Sütunlu bir analitik veritabanı (ör. ClickHouse)
Okuma olayları ve liste hesapları ana veritabanını yormaz
4. Yazar araçları ve arayüzü
Yazar Stüdyosu, üreticinin eseri başlatmasından ödül sonucuna kadar bütün işini tek yerde görmesini sağlar.
Yazım
Türe göre editör. Düzyazı için sade bir zengin metin editörü; şiir için dize ve kıta düzenini koruyan mod; senaryo ve tiyatro metni için sahne, karakter ve diyalog biçimlerini otomatik uygulayan mod. Editör türü, tür kaydındaki ayardan gelir.

Ayet ve hadis bloğu. Yazar alıntıyı serbest metin olarak değil, kaynak seçerek ekler. Böylece kaynak zorunluluğu kendiliğinden sağlanır ve ilahiyat editörüne yönlendirme kesinleşir.

Taslak güvenliği. Sürekli otomatik kayıt, sürüm geçmişi, mobilde çevrimdışı taslak ve sonradan eşitleme.

Canlı sayaçlar. Kelime, dize ve sayfa sınırları türün kurallarına göre gösterilir (ör. bölüm için en az 300 kelime).

Yazım yardımı. Yazım denetimi ve dil bilgisi önerileri. Tefrika'nın etik kuralı gereği metin üreten yapay zekâ araçları stüdyoda sunulmaz; yazım denetimi kullanımı beyan formuna otomatik işlenir.

Yayın süreci
Eser başlatma sihirbazı. Tür, düzey, ad, tanıtım (en fazla 100 kelime), tahmini bölüm sayısı, yapay zekâ beyanı ve telif izni.

Bölüm takvimi. Bölümleri önceden yazıp zamanlama, haftalık ara hakkının takibi, üç gün kuralı için uyarı, "son bölüm" işareti.

Denetim durumu. Her bölümün hangi aşamada olduğu, editör notu, düzeltme isteği ve yeniden gönderim; itiraz formu ve 7 günlük süre sayacı.

24 saatlik düzeltme. Yayımlanan bölümde yalnızca yazım düzeltmesine izin veren, değişikliği önceki sürümle karşılaştırıp editöre gösteren kısıtlı mod.

Geri bildirim ve gelişim
Eser istatistikleri. Okunma, sonuna kadar okuma oranı, bölümden bölüme devam oranı, üç sorunun ortalamaları, liste geçmişi.

Yorumlar. "Beğendiğim yön" ve "Geliştirilebilecek yön" ayrımıyla; yazar yanıtı.

Basamak ilerlemesi. Aday, Üretici, Usta Üretici yolunda hangi ölçütlerin karşılandığı; Yazarlar Bölümü başvurusu.

Kaynaklar. Tema sayfası, yazım rehberleri, örnek metinler, atölye takvimi ve kayıtları.

Çeviri yönetimi. Yazarın eserinin başka dillere çevrilmesine izin vermesi ve çevirileri görmesi (bkz. 6. bölüm).

Çizer, senarist ve yönetmen için
Bu dallar ikinci aşamada açılır. Stüdyo şu eklentilerle genişler: görsel yükleme ve sayfa sıralama (çizer), sahne listesi ve görsel taslak panosu (senarist, yönetmen), video yükleme ve işleme. Film türlerinde ilk adım olarak yalnızca senaryo metninin ve dış video bağlantısının kabul edilmesini öneririm; video barındırma ve video denetimi maliyetli ayrı bir iştir.
5. Okuyucu araçları ve arayüzü
Keşif
Ana sayfa. Tema, Günün İlk 10'u, Yeni Eserler, Okurların Keşfi ve her gün birkaç rastgele öneri. Onaylanmış içerik yoksa yerelleştirilmiş boş durum metni gösterilir.

Tür ve düzey sayfaları. Her kategori ayrı sayfadır. Düzey filtresi hesabın yaşına göre sınırlanır: çocuk hesabı yetişkin düzeyini görmez.

Dil seçimi. Arayüz dili ile okumak istenen içerik dilleri ayrı ayrı seçilir.

Arama. Eser, yazar rumuzu, tür ve tema üzerinden; dile özgü çözümleme ile.

Okuma
Okuma görünümü. Yazı tipi ve boyutu, satır aralığı, açık ve koyu tema, sağdan sola diller için ayna düzen. Arap harfli alıntılar için uygun yazı tipi.

İlerleme eşitleme. Kaldığı yer web ve mobil arasında eşitlenir.

Takip ve bildirim. Eseri takip etme, yeni bölüm bildirimi, kişisel okuma listesi.

Çevrimdışı okuma. Mobilde bölümleri indirme; okuma olayları bağlantı gelince gönderilir.

Sesli dinleme. Metinden sese okuma; erişilebilirlik ve küçük yaş düzeyleri için değerlidir.

Erişilebilirlik. Ekran okuyucu desteği, yeterli karşıtlık, klavye ile gezinme.

Katılım
Üç soruluk oy. "Tema ile bağı güçlü mü?", "Beni düşündürdü mü?", "Başkasına önerir miyim?" Oy düğmesi yalnızca okuma koşulu sağlandığında açılır. 10-13 yaş için yalnızca "beğendim".

İki kısımlı yorum. Çocukların eserlerine yapılan ve çocukların yazdığı yorumlar ön denetimden geçer.

Şikâyet. Her bölüm ve yorumda bildirme düğmesi; aynı gün inceleme kuyruğuna düşer.

Düzenli okur rozetleri. Tefrika'daki aşamalı rozetler ve oy ağırlığı etkisi.

Özel mesaj yoktur. Bu bir arayüz tercihi değil, sistemde hiç bulunmayan bir özelliktir.

Veli ve öğretmen modu
Veli, bağlı çocuk hesabının etkinliğini görür ve onayları yönetir.

Öğretmen, sınıf adına "Küçük Kalemler" gönderimi yapar; bu sayfa yoruma ve oylamaya kapalıdır.

İlkokul düzeyi eserler veli ve öğretmen hesabıyla, çocukla birlikte okunur ve oylanır.

Okuma doğrulaması
Liste ve oy kuralları "gerçek okuma"ya dayandığı için istemci şu sinyalleri toplar: sayfada geçen etkin süre, kaydırma derinliği, bölüm uzunluğuna göre makul okuma hızı, uygulamanın ön planda olması. Sinyaller sunucuda değerlendirilir; istemcinin "okundu" beyanına tek başına güvenilmez.
6. Çok dillilik ve küresel kullanım
"Çok dilli" üç ayrı şeydir ve ayrı modellenmelidir. Bir kullanıcı arayüzü Almanca kullanıp Türkçe ve Arapça eser okuyabilir, Almanya'nın yaş ve veri kurallarına tabi olabilir.
Katman
Ne
Nasıl
Arayüz dili
Düğmeler, menüler, bildirimler, e-postalar, boş durum metinleri, hata mesajları
Çeviri dosyaları ve çoğul kuralları için standart biçim (ICU); web, mobil ve e-posta aynı çeviri kaynağını kullanır
İçerik dili
Eserin yazıldığı dil; tema metni, yazım rehberi, Yayın Rehberi
Her eser tek bir dil etiketi taşır; çeviriler asıl esere bağlı ayrı baskılardır
Bölge
Yaş eşikleri, veli onayı biçimi, veri mevzuatı, saat dilimi, doğrulama yöntemi
Ülke bazlı kural kümesi; kimlik modülü hesabın bölgesine göre uygular
İlk günden yapılması gerekenler
Bunlar sonradan eklenmesi pahalı olan kararlardır; ilk sürüm yalnızca Türkçe açılsa bile baştan kurulmalıdır.
Sağdan sola yazım. Arapça, Farsça ve Urduca için arayüz ayna düzeni, editörde çift yönlü metin, Türkçe metin içinde Arapça alıntı.

Yazı tipleri. Latin, Arap ve Kiril alfabelerini kapsayan bir yazı tipi ailesi; ayet alıntıları için ayrı, doğrulanmış bir mushaf yazı tipi.

Metin ölçümü. Kelime sayısı, okuma süresi ve en az uzunluk kuralları dile göre hesaplanır; boşlukla ayrılmayan dillerde kelime sayımı farklıdır.

Saat dilimi ve "gün". Günlük liste, günlük bölüm ve üç gün kuralı bir "gün" tanımına dayanır. Önerim: gün sınırı kullanıcının değil, programın saat dilimine göre belirlenir ve sezon ayarında tutulur.

Dile özgü arama. Her dil için ayrı çözümleyici; Türkçe için büyük-küçük harf ve ek kuralları, Arapça için harekesiz arama.

Tarih ve sayı biçimleri. Yerel biçimler; istenirse hicrî takvim gösterimi.

Çeviri
Çeviri, asıl esere bağlı ayrı bir baskıdır; kendi dilinde yeniden denetimden geçer.

"Çevirmen" ayrı bir üretici dalı olarak eklenebilir; çeviri için asıl yazarın izni kayda alınır.

Makine çevirisi yalnızca taslak üretir ve okura "makine çevirisi" etiketiyle, yazarın izniyle gösterilir. Yarışma sıralamasına yalnızca asıl dildeki eser girer.

Bir dil ne zaman açılır
Bir dilin açılması teknik değil, editoryal bir karardır. Belgedeki "hiçbir şey denetimsiz yayımlanmaz" kuralı gereği bir dilde içerik kabul edebilmek için o dilde şunlar hazır olmalıdır: en az iki yayın editörü, Yayın Rehberi'nin çevirisi, o dilde sınanmış yapay zekâ ön taraması, kullanım şartları ve yaş kuralları. Mimari bunu "dil kaydı" ile destekler: bir dil, arayüz için açık ama içerik gönderimine kapalı olabilir.
Bölgesel kurallar ve veri
Yaş eşikleri ülkeye göre değişir. Tefrika'daki 10, 14 ve 18 eşikleri Türkiye için yazılmış. Başka ülkelerde çocukların çevrimiçi rızası için farklı yaşlar geçerlidir (ABD'de 13 yaş altı için ayrı kurallar, AB ülkelerinde 13 ile 16 arasında değişen eşikler). Eşikler bölge ayarı olmalı, hukuk ekibi her açılan ülke için doğrulamalıdır.

Veri yerleşimi. Başlangıçta tek bölgede barındırma ve küresel CDN yeterlidir. Kişisel verinin ülke içinde kalmasını isteyen bölgeler için kimlik verisi bölgeye göre ayrılabilecek şekilde tasarlanır.

Doğrulama. SMS her ülkede aynı güvenilirlikte ve maliyette değildir; e-posta ve uygulama içi doğrulama seçenekleri birlikte sunulur.

Düşük bant genişliği. Hafif sayfalar, sıkıştırılmış görseller ve çevrimdışı okuma; birçok ülkede asıl cihaz düşük donanımlı Android telefondur.

7. Yapay zekâ katmanı
İlke
Tefrika belgesindeki ilke mimarinin kuralıdır: yapay zekâ ön tarama yapar ve not üretir; yayımlama, reddetme, puanlama ve ödül kararlarını insan verir. Sistem, yapay zekâ çıktısıyla otomatik yayın ya da otomatik ret yapacak bir yol içermez.
Yapay zekâ geçidi
Bütün model çağrıları tek bir iç servisten geçer. Bu servis:
Sağlayıcıdan bağımsızdır; model ya da sağlayıcı değiştirmek uygulamanın geri kalanını etkilemez.

Gönderimden önce kişisel verileri ayıklar (ad, rumuz, iletişim bilgisi, hesap kimliği).

Her çağrının girdisini, çıktısını, istem sürümünü ve model sürümünü kayda alır; böylece hangi kararın neye dayandığı sonradan incelenebilir.

Görev başına bütçe ve hız sınırı uygular; maliyet görünür olur.

Sağlayıcı yanıt vermezse içerik beklemez, "taranmadı" işaretiyle editör kuyruğuna düşer.

Kullanım alanları
Alan
İş
Çıktı
Not
Ön tarama
Müstehcenlik, şiddet, hakaret, nefret söylemi, kişisel bilgi, düzeye uygunluk
Yeşil, sarı ya da kırmızı işaret ve editör notu
İlgili pasajlar metinde işaretlenir
Benzerlik
Platformdaki eserlerle ve dış kaynaklarla benzerlik
Benzer pasajlar ve kaynakları
İntihal kararı editörün ve kurulundur
Ayet ve hadis
Alıntıların bulunması ve kaynakla karşılaştırılması
Eşleşen kaynak ya da "doğrulanamadı"
Karşılaştırma, modelin hafızasıyla değil, doğrulanmış bir kaynak veritabanıyla yapılır
Üretim ihtimali
Yapay zekâ ile yazılmış olma ihtimali, üslupta ani değişim
Yalnızca inceleme işareti
Bu tür tespit araçları yanlış sonuç verebilir; tek başına yaptırım gerekçesi olamaz
Yorum denetimi
Yorumların ön taraması
Moderatör kuyruğunda öncelik
Çocuklarla ilgili yorumlar her durumda insan onayından geçer
Hile tespiti
Olağan dışı okuma ve oy örüntüleri
Şüpheli oy uyarısı
Büyük ölçüde istatistiksel yöntemlerle; veri sorumlusu inceler
Koruma
İstismar, kendine zarar verme ya da zorbalık işareti
Koruma sorumlusuna öncelikli bildirim
Yanlış alarm kabul edilir, kaçırma kabul edilmez
Editör yardımı
Benzer geçmiş kararların ve Yayın Rehberi maddelerinin getirilmesi
Öneri
Karar tutarlılığını artırır
Yazar yardımı
Yazım ve dil bilgisi denetimi
Öneri
Metin üretimi sunulmaz
Okur yardımı
Öneriler, "önceki bölümlerde" özeti, sesli okuma, anlamsal arama
Kişiselleştirme
Özetler yalnızca yayımlanmış bölümlerden üretilir
Çeviri
Taslak çeviri
Çevirmen için başlangıç metni
İnsan onayı olmadan yayımlanmaz
Kalite ölçümü
Ön taramanın işe yarayıp yaramadığı ölçülmelidir. Editör kararları etiketli veri oluşturur: yeşil işaretli bölümlerin ne kadarı reddedildi, kırmızı işaretlilerin ne kadarı yayımlandı. Belgede öngörülen haftalık yüzde 5'lik ikinci inceleme, aynı zamanda yapay zekânın sınama kümesi olur. Model ya da istem değiştirilmeden önce bu küme üzerinde denenir. Her yeni dil için ayrı sınama kümesi gerekir.
Veri şartları
Sağlayıcıyla, eserlerin model eğitiminde kullanılmayacağını içeren veri işleme sözleşmesi yapılır.

Yurt dışına aktarım 6698 sayılı Kanun'a ve açılan diğer ülkelerin mevzuatına göre değerlendirilir; kullanım şartlarında yazar bilgilendirilir.

Yayımlanmamış eserler en hassas veridir; geçide erişim en az yetkiyle sınırlanır.

8. Veri modeli ve depolama
Ana varlıklar
Grup
Varlıklar
Not
Kişi
Hesap, profil (rumuz), veli bağı, rıza ve izin kayıtları, bölge
Gerçek kimlik ile görünen profil ayrı tablolardadır
Yetki
Dal, basamak, rol ataması (kişi × dal × basamak × dil), çıkar çatışması beyanı
Rol atamaları süreli olabilir ("Tefrika Yazarı" her yıl yenilenir)
Program
Program, sezon, tema, tür, düzey, kategori (tür × düzey), kural kümesi, formül sürümü
Kural ve formül sezon başında kilitlenir
İçerik
Eser, bölüm, sürüm, medya dosyası, çeviri bağı, yapay zekâ beyanı, kullanım izni
Sürüm değiştirilemez; her düzeltme yeni sürümdür
Denetim
Gönderim, ön tarama raporu, editör kararı, kurul kararı, itiraz, ikinci inceleme
Her karar gerekçesiyle saklanır
Katılım
Okuma olayı, okuma ilerlemesi, oy (üç yanıt), yorum, takip, şikâyet, rozet
Okuma olayları analitik depoda tutulur
Sıralama
Günlük puan, günlük liste anlık görüntüsü, şüpheli oy işareti
Anlık görüntü, girdileri ve formül sürümüyle birlikte saklanır
Hakemlik
Hakem ataması, kodlu eser, puan, gerekçe, birleşik puan, ödül
Kod ile eser eşleşmesi hakemlerin erişemediği ayrı bir tablodadır
Sistem
Denetim kaydı, bildirim, dil kaydı, bölge kuralı
Denetim kaydı yalnızca eklenebilir
İçerik durum makinesi
Her bölüm ve tek parça eser şu durumlardan geçer:
Taslak → Gönderildi → Ön taramada → Editör kuyruğunda → Karar
Karar beş sonuçtan biridir: Yayınla, Düzeltme iste (taslağa döner), Düzeyi değiştir, Reddet (itiraz açılabilir), Kurula aktar. Yayımlanan içerik için iki ek durum vardır: Yayından kaldırıldı (şikâyet ya da yazar talebi) ve Düzeltme denetiminde (24 saatlik yazım düzeltmesi).
Okuyucu tarafındaki bütün sorgular yalnızca "yayımlandı" durumundaki sürümleri görebilen ayrı bir veri görünümünden beslenir. Böylece bir yazılım hatası bile denetlenmemiş içeriği okura gösteremez.
Üç ayrı veri görünümü
Okur görünümü. Yalnızca yayımlanmış sürümler ve rumuzlar.

Hakem görünümü. Yalnızca kod numarası ve metin; yazar, rumuz ve okur puanı yoktur. Okur puanları hakem puanı kilitlenene kadar bu görünümde hiç bulunmaz.

Yayın görünümü. Editör için gönderim, tarama raporu ve yazarın geçmiş kararları; editörün çıkar çatışması beyan ettiği yazarlar kuyruğuna düşmez.

Sıralamanın yeniden hesaplanabilirliği
Belgedeki "liste yalnızca ilan edilmiş yöntemle hesaplanır ve elle değiştirilmez" kuralı için: formül sürümlenir, sezon başında kilitlenir, her günlük liste girdi verileriyle birlikte saklanır. Bir itirazda o günün listesi aynı girdilerle yeniden üretilebilir. Geçersiz sayılan oylar silinmez, işaretlenir; hesap dışı bırakıldıkları kayıtla görülür.
Depolama
Veri
Yer
İlişkisel veri (hesap, eser, karar, puan)
PostgreSQL; ana sunucu ve okuma kopyaları
Metin sürümleri
PostgreSQL'de yapılandırılmış belge olarak; yayımlananlar CDN önbelleğinde
Görsel, video, dışa aktarım dosyaları
Nesne deposu
Okuma ve etkileşim olayları
Analitik veritabanı; zamana göre bölümlenmiş
Arama dizini ve anlamsal vektörler
Arama motoru
Oturum, hız sınırı, kısa süreli sayaçlar
Redis
9. Ölçeklenebilirlik, altyapı ve işletim
Yük nereden gelir
Tefrika belgesi, yarışmanın her yıl yüz binlerce katılımcıya ulaştığını ve günde 100 ile 500'ün üstünde bölüm gelebileceğini söylüyor. Bu ölçekte yazma yükü küçüktür; asıl yük okumadadır: bölüm sayfaları, liste sayfaları ve okuma olayları. İnsan tarafındaki darboğaz ise editör kuyruğudur.
Parça
Yük biçimi
Ölçekleme yolu
Yayımlanmış bölüm ve liste sayfaları
Çok okunur, nadiren değişir
CDN önbelleği. Bölüm, 24 saatlik düzeltme süresinden sonra değişmez; listeler günde bir kez yenilenir
API
Dalgalı; sabah liste yayını ve akşam okuma saatlerinde zirve
Durumsuz sunucular, otomatik yatay ölçekleme
Okuma olayları
Çok sayıda küçük yazma
Kuyruğa toplu yazım, analitik depoya aktarım; ana veritabanına dokunmaz
Ön tarama
Bölüm başına bir iş, dış servise bağlı
Kuyruk ve işçi havuzu; yeniden deneme; sağlayıcı kesintisinde editöre düşme
Günlük sıralama
Günde bir toplu hesap, kategori başına
Zamanlanmış iş; sonuç anlık görüntü olarak saklanır
Bildirim
Yeni bölümde takipçilere toplu gönderim
Kuyruk, hız sınırı, sessiz saatler
Ana veritabanı
Orta düzey okuma ve yazma
Okuma kopyaları; büyük tabloların zamana göre bölümlenmesi
Editör kuyruğu
İnsan kapasitesi
Vardiya planı, dil ve uzmanlığa göre yönlendirme, süre göstergeleri
Büyüme basamakları
Pilot. Tek bölge, tek uygulama, tek veritabanı, CDN. Kuyruk ve işçiler aynı kod tabanında ayrı süreçlerdir.

Ülke çapı. Okuma kopyaları, ayrı analitik depo, arama motoru, işçi havuzlarının ayrı ölçeklenmesi.

Çok bölge. İkinci bölgede okuma kopyası ve API; kimlik verisinin bölgeye göre ayrılması; gerekirse sıralama ve olay toplamanın ayrı servise çıkarılması.

Her basamağa, önceki basamaktaki ölçümler gerektirdiğinde geçilir. Erken bölme, küçük bir ekibin hızını düşürür.
İşletim
Ortamlar. Geliştirme, deneme ve canlı ortam; altyapı kod olarak tanımlanır.

Sürekli teslim. Otomatik sınama ve aşamalı yayın; özellik bayraklarıyla yeni tür, düzey ve dillerin kontrollü açılması.

Gözlem. Günlük kayıtları, ölçümler, hata izleme. Teknik göstergelerin yanında editoryal göstergeler: kuyrukta bekleyen bölüm, ortalama ve en uzun bekleme süresi (hedef 6 saat, sınır 24 saat), düzeltme ve ret oranları.

Yedekleme. Veritabanı için zamana dönük kurtarma, nesne deposu için sürümleme; yılda en az bir geri yükleme tatbikatı. Yayımlanmamış eserin kaybı yazar için telafisizdir.

Yarışma günleri. Yazım döneminin son günü, sonuç ilanı ve tema ilanı öngörülebilir zirvelerdir; öncesinde yük sınaması yapılır.

Maliyet. En değişken kalemler yapay zekâ çağrıları, SMS doğrulaması ve (açılırsa) video barındırmadır; üçü için ayrı bütçe sınırı ve uyarı konur.

10. Güvenlik, gizlilik, telif ve içerik denetimi
Kimlik ve yetki
Ortak kimlik servisi. Hesap altyapısı Doğru Soru ve haritalı okuma platformuyla paylaşılacağı için kimlik, standart bir tek oturum açma protokolüyle (OpenID Connect) ayrı bir servis olarak kurulur.

Doğrulama. Telefon ya da e-posta; yönetim ve yayın panelleri için iki adımlı doğrulama zorunludur.

Yetki. Rol (kim) ve kapsam (hangi dal, dil, düzey, sezon) birlikte denetlenir. Belgedeki ayrımlar sistem kuralıdır: yayın editörü hakem olarak atanamaz; organizasyon çalışanı ve yakını "yarışma dışı" işaretiyle yazar; çıkar çatışması beyan edilen eser ilgili kişiye gösterilmez.

Üstad yetkisi. Geniş yetkili hesapların her işlemi denetim kaydına düşer; günlük listeyi ya da puanı elle değiştirecek bir işlev sistemde bulunmaz.

Çocukların korunması
Yaş, hesap açılışında alınır ve hesabın görebildiği düzeyleri, oy biçimini ve yazım sıklığını belirler.

Veli onayı kaydı saklanır; veli hesabı çocuğun hesabına bağlanır.

Çocukların gerçek adı, okulu, fotoğrafı ve şehri hiçbir okur sorgusunda dönmez; bu alanlar okur veri görünümünde yoktur.

Kullanıcılar arası özel mesaj yoktur; yorumlar denetimlidir; mentorluk yalnızca kayıt altındaki grup atölyelerinde yapılır.

Koruma sorumlusu için ayrı, öncelikli ve erişimi kısıtlı bir bildirim kuyruğu bulunur.

Hileye karşı
Doğrulanmış hesap, okuma koşulu, hız sınırları.

Aynı cihaz ve ağdan gelen hesapların işaretlenmesi; ani artış uyarıları; toplu oy örüntüleri.

Okul ve yurt gibi ortak ağlarda çok sayıda gerçek kullanıcı aynı ağdan gelir. Bu yüzden ağ eşleşmesi tek başına geçersizlik gerekçesi değil, inceleme işaretidir.

Cihaz bilgisi toplamak gizlilik mevzuatıyla sınırlıdır; hangi verinin toplanacağı aydınlatma metninde açıkça yazılır.

Kişisel veri
İletim sırasında ve depoda şifreleme; kişisel alanlar için alan düzeyinde şifreleme.

Veri azaltma: analitik depoda hesap kimliği yerine takma kimlik kullanılır.

Veri sahibi talepleri (erişim, düzeltme, silme, dışa aktarma) için hazır iş akışı.

Saklama süreleri: reddedilen içerik, yapay zekâ kayıtları ve olay verileri için süre tanımlanır.

Hesap silme ile eserin kaldırılması ayrı işlemlerdir; basılmış antoloji belgedeki istisnadır.

Telif
Her gönderimde verilen kullanım izni, sürümüyle birlikte kayda geçer: platformda yayın için münhasır olmayan izin, antoloji için ayrı izin, ticari yayın için sistem dışında yazılı sözleşme.

Yazarın kaldırma talebi ve üçüncü kişilerin telif şikâyeti için ayrı iş akışları.

Kopyalamaya karşı ölçülü önlemler: toplu indirmeye karşı hız sınırı, otomatik taramaya karşı koruma. Metnin kopyalanmasını tümüyle engellemek mümkün değildir; asıl koruma, yayın tarihini ve sürümünü kanıtlayan kayıttır.

Uygulama güvenliği
Girdi doğrulama, zengin metnin sunucuda temizlenmesi, dosya yüklemelerinde tür ve zararlı içerik denetimi.

Gizli anahtarların merkezi yönetimi, en az yetki ilkesi, bağımlılık taraması.

Canlıya çıkmadan önce bağımsız sızma testi; çocuk verisi işlendiği için bu adım atlanmamalıdır.

11. Belgelerde düşünülmemiş, önerilen ek detaylar
Yapı ve roller
Tefrika ile Tefrika'nın ilişkisi. İki belge birbirine atıf yapmıyor. Plan, Tefrika'yı Tefrika üzerinde bir program sayıyor; ad, alan adı ve marka kararı buna göre verilmeli.

Basamak atlama kuralları. Aday'dan Üretici'ye, Üretici'den Usta'ya geçişin ölçütü nedir, kararı kim verir, basamak geri alınabilir mi? Sistemde bir "terfi başvurusu ve kararı" iş akışı gerekir.

Eleştirmen rolü. Tanımı yok. Önerim: eleştirmen, tamamlanmış eserler hakkında imzalı ve uzun değerlendirme yazısı yayımlayan, ödül puanına etkisi olmayan ayrı bir roldür; eleştiri yazıları da denetimden geçer.

Editörün basamağı. Editör bir dalın Usta'sı mı olmalı, yoksa ayrı bir görev mi? Tefrika ikincisini ima ediyor.

Çevirmen dalı. Küresel hedef varsa üretici dalları listesine eklenmeli.

Kurumsal hesaplar. Okul ve öğretmen hesabı (Küçük Kalemler için), ileride yayınevi ve yapım şirketi hesapları.

İçerik
Doğrulanmış ayet ve hadis kaynağı. Hem yazarın alıntı eklemesi hem ön tarama için ortak, ilmî ekipçe onaylanmış bir kaynak veritabanı. Bu, sistemin en değerli ve en çok emek isteyen bileşenlerinden biridir.

Görsel ve video denetimi. Metin için tasarlanan üç kademeli denetim, çizim ve film için yeniden tanımlanmalı: süre tahmini, editör niteliği ve yapay zekâ taraması farklıdır.

Seriler ve evrenler. Bir romanın devam kitabı, ortak karakterler, bir senaryonun kaynak hikâyeyle bağı.

Dışa aktarım hattı. Antoloji için seçilen eserlerin dizgiye uygun biçimde (InDesign'a alınabilir yapılandırılmış metin, EPUB) dışa aktarılması; elle kopyalamayı ve hatayı önler.

Arşiv ve kalıcı adresler. Geçmiş yılların eserleri için değişmeyen bağlantılar.

Küresel kullanım
"Gün" tanımı. Günlük liste ve günlük bölüm kuralı hangi saat dilimine göre işler? (bkz. 6. bölüm)

Dil başına editör kapasitesi. Bir dil ancak editörü varsa içerik kabul eder.

Ülkeye göre yaş ve rıza kuralları. Hukuk incelemesi her yeni ülke için ayrı yapılmalı.

Ülke bazlı programlar. Aynı anda Türkiye'de Tefrika, başka bir ülkede farklı takvimli bir program yürüyebilir; sıralamalar program içinde kalır.

Ödeme ve ödül. Farklı ülkelerdeki kazananlara ödül ulaştırma, vergi ve belge işleri platform dışında çözülmeli; sistem yalnızca sonucu ve iletişim iznini tutar.

Kullanıcı deneyimi
Bildirim stratejisi. Hangi olay kime, hangi kanaldan gider; çocuk hesaplarında sessiz saatler ve günlük üst sınır.

Mağaza kuralları. Kullanıcı içeriği barındıran mobil uygulamalardan mağazalar şikâyet etme ve engelleme işlevleri ile içerik denetimi bekler; çocuklara yönelik uygulamalar için ek şartlar vardır. Tasarım baştan buna göre yapılmalı.

Engelleme. Özel mesaj olmasa da bir okurun belirli bir kullanıcının yorumlarını görmemeyi seçebilmesi.

Erişilebilirlik ve sesli okuma. Görme engelli okurlar ve küçük yaş düzeyleri için.

Okuma alışkanlığı baskısı. "Her gün giriş yapan hesabın oyunun ağırlığı artar" kuralı, özellikle çocuklarda sağlıksız kullanım alışkanlığını teşvik edebilir. Rozetlerin yaş grubuna göre yumuşatılmasını ve günlük süre üst sınırını öneririm.

İşletme
Editör iş yükü araçları. Vardiya çizelgesi, nöbet devri, kişi başı karar süresi, yüzde 5'lik ikinci inceleme örneklemesi, Yayın Rehberi'nin panel içinde aranabilir olması.

Kurum için analiz paneli. Belgedeki "kitleyi tanımak" hedefi için: gençlerin hangi temaları yazdığı, hangi soruları sorduğu. Yalnızca toplu ve anonim veriyle.

Soru yazılarının Doğru Soru'ya aktarımı. Belgede anılıyor; yazarın izni ve bir aktarım arayüzü gerekir.

Destek ve itiraz masası. İtirazların "ilk kararı vermemiş kişilerce" incelenmesi sistemde zorlanmalı.

Kriz planı. Mahzurlu bir içerik yayına girerse: hızlı kaldırma, CDN önbelleğinin temizlenmesi, kayıt ve bildirim adımları.

Kural değişikliği yönetimi. Kullanım şartları ve Yayın Rehberi sürümlenir; her kullanıcının hangi sürümü kabul ettiği saklanır.

Açık arayüz. Ufka Yolculuk'un diğer sistemleriyle (yarışma kaydı, kitap dizisi) veri alışverişi için belgelenmiş bir API.

12. Yol haritası
Fazlar Tefrika önerisindeki üç yıllık başlangıç planıyla hizalıdır. Süre vermiyorum; süreler ekibin büyüklüğüne ve hizmet alımı kararına bağlıdır.
Faz 0: Karar ve tasarım
bölümdeki açık kararların verilmesi


Dört arayüz için tıklanabilir ön tasarımlar; yazar, okur ve editörle deneme

Yayın Rehberi'nin ilk sürümü ve örnek kararlar

Kullanım şartları, aydınlatma metni, izin metinleri

Yapay zekâ sağlayıcılarının örnek metinlerle denenmesi; veri işleme şartlarının görüşülmesi

Ayet ve hadis kaynak veritabanının kapsamı

Faz 1: Pilot
Kapsam: Türkçe, yalnızca metin, Herkesin Kalemi, lise ve yetişkin düzeyi, hikâye ile bir iki tür, 30-45 günlük yazım dönemi, 1-2 editör.
Bileşen
Pilotta olan
Sonraya kalan
Kimlik
Doğrulama, yaş, rumuz, 14-17 için veli onayı
10-13 yaş, veli paneli, öğretmen hesabı
Stüdyo
Düzyazı editörü, eser başlatma, bölüm zamanlama, denetim durumu, istatistik
Şiir ve senaryo modları, çeviri, görsel ve video
Denetim
Ön tarama, editör kuyruğu, beş karar, itiraz, denetim kaydı
Vardiya çizelgesi, uzmanlığa göre yönlendirme, ikinci inceleme örneklemesi
Okuyucu
Web ve mobil okuma, üç soruluk oy, iki kısımlı yorum, takip, bildirim
Çevrimdışı okuma, sesli okuma, öneriler
Listeler
Günün İlk 10'u, Yeni Eserler, Okurların Keşfi; temel hile işaretleri
Gelişmiş örüntü tespiti
Hakemlik
Kör puanlama paneli (yazım dönemi bittikten sonra, ikinci sürüm olarak)
Üçüncü hakem otomasyonu, puan dökümü sayfası
Altyapı
Tek bölge, CDN, yedekleme, gözlem; çok dillilik ve sağdan sola yazım altyapısı hazır
İkinci arayüz dili, okuma kopyaları, analitik depo
Pilotta ölçülecekler belgede sayılmıştır: gelen eser ve bölüm sayısı, denetimde bekleme süresi, düzeltme ve ret oranları, okurun bir eseri kaç gün takip ettiği, tamamlanma oranı, hile girişimleri, memnuniyet. Bunlara iki ölçüm eklenmesini öneririm: ön tarama işaretleriyle editör kararlarının uyumu ve bölüm başına yapay zekâ maliyeti.
Faz 2: Genişleme
İlkokul ve ortaokul düzeyleri, veli ve öğretmen modu, Küçük Kalemler

Yazarlar Bölümü: başvuru, editör kurulu, yıllık yenileme, basamak ilerlemesi

Diğer türler ve türe özgü editör modları

Editörler heyeti araçları; yayın kurulu iş akışı

Antoloji dışa aktarım hattı; arşiv

İkinci ve üçüncü arayüz dili

Faz 3: Küresel ve çok biçimli
Başka dillerde içerik kabulü (dil başına editör havuzu ile) ve çeviri

Çizer ve yönetmen dalları; görsel ve video

Çok bölgeli barındırma; ülke bazlı programlar

Doğru Soru ve haritalı okuma platformuyla ortak kimlik; açık API

13. Açık kararlar ve riskler
Mimariyi etkileyen kararlar
Karar
Neden önemli
Önerim
Tefrika ile Tefrika'nın ilişkisi
Veri modelinin ve markanın temeli
Tefrika platform, Tefrika program
Geliştirmeyi kim yapacak
Teknoloji seçimi ekibin deneyimine bağlı
Kurum içi çekirdek ekip ve hizmet alımı birlikte; mimari ve veri sahipliği kurumda kalır
İlk arayüz dilleri ve içerik dilleri
Editör kadrosu ve hukuk incelemesi buna göre planlanır
İçerik Türkçe ile başlar; arayüz için ikinci dil Faz 2'de
Barındırma yeri ve veri yerleşimi
KVKK ve yurt dışı aktarım; gecikme süresi
Hukuk ekibiyle birlikte; kimlik verisi ayrılabilir tasarlanır
Yapay zekâ sağlayıcısı
Türkçe ve dinî metinlerde başarı, veri şartları, maliyet
Faz 0'da örnek metinlerle karşılaştırmalı deneme; geçit sayesinde sonradan değiştirilebilir
Görsel ve video kapsamı
Depolama, denetim ve maliyet
Faz 3; önce senaryo metni ve dış bağlantı
Basamak atlama ölçütleri
Rol sistemi ve stüdyo ekranları
Ölçütler ve karar mercii yazılı hâle getirilmeli
Eleştirmen rolünün tanımı
Ayrı içerik türü ve yetki gerektirir
İmzalı değerlendirme yazısı; puana etkisiz
"Gün" sınırı ve saat dilimi
Günlük liste ve bölüm kuralları
Programın saat dilimi
Mobilde yazar aracı
Tek uygulama ya da iki uygulama
Tek uygulama, iki mod
Tefrika önerisinin 14. bölümündeki kararlar (tema, açılacak kategoriler, puan ağırlıkları, yazım dönemi süresi) mimariyi etkilemez; hepsi sezon ayarıdır ve sonradan değiştirilebilir.
Riskler
Risk
Etki
Önlem
Editör kuyruğunun yetişmemesi
24 saat sınırı aşılır, günlük yazım düzeni bozulur
Gönderim saatinin esas alınması (belgede var); kuyruk göstergeleri; kategori açılışlarının editör kapasitesine bağlanması
Ön taramanın dinî içerikte yanılması
Yanlış güven ya da gereksiz alarm
Karar her zaman editörde; doğrulanmış kaynak veritabanı; sınama kümesiyle ölçüm
Çocuk verisinde ihlal
Hukuki ve itibari zarar
Veri azaltma, ayrı veri görünümleri, sızma testi, koruma sorumlusu iş akışı
Oy ve okuma hilesi
Listelere ve ödüle güven kaybı
Çok sinyalli doğrulama, işaretle ve incele yaklaşımı, yeniden hesaplanabilir listeler
Kapsamın erken büyümesi
Pilotun gecikmesi
Faz 1 kapsamının sabitlenmesi; çok dil, medya ve çocuk düzeylerinin altyapıda hazır ama kapalı tutulması
Tek sağlayıcıya bağımlılık
Fiyat ya da şart değişikliğinde kilitlenme
Yapay zekâ geçidi, S3 uyumlu depolama, standart veritabanı
Küresel açılışta hukuki farklar
Bir ülkede hizmetin durdurulması
Bölge kural kümesi; ülke bazlı hukuk incelemesi olmadan kayıt açılmaması
Bu planın sınırları
Plan yalnızca klasördeki iki belgeye ve mesajınızdaki gereksinimlere dayanır; bütçe, ekip büyüklüğü ve takvim bilgisi olmadığı için maliyet ve süre tahmini içermez.

Teknoloji adları öneridir; karşılaştırmalı bir değerlendirme yapılmamıştır.

Hukuki konular (yaş eşikleri, veri aktarımı, mağaza şartları) genel bilgiye dayanır ve hukuk ekibince doğrulanmalıdır.

