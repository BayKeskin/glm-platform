# Yönetim paneli (K) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `yonetim` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## K-01 Yönetim ana sayfası
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim` · Tuval: `K01.dc.html`
- **Gösterilen:** Sezonun dönemi ve sonraki geçiş tarihi; günün sayıları (yeni hesap, gelen bölüm, yayımlanan bölüm, etkin okur); denetim kuyruğu durumu; açık uyarılar (süre aşımı, boş vardiya, hile işareti, koruma vakası sayısı, yasal süresi yaklaşan talep, yapay zekâ bütçesi); son yönetim işlemleri.
- **Sorulan:** Yok.
- **Eylemler:** Uyarı → ilgili ekran.
- **Durumlar:** Görünüm göreve göre sınırlıdır: koruma vakalarının yalnızca sayısı görünür, ayrıntısı koruma sorumlusundadır.

## K-02 Program ve sezon kurulumu
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/sezon` · Tuval: `K02.dc.html`
- **Gösterilen:** Programlar; sezonlar ve durumları; sezonun dönem çizelgesi; geçiş için eksikler listesi.
- **Sorulan:** Program: ad* (dil dil), kısa ad*, düzenleyen*, bölge, varsayılan dil*, saat dilimi*. Sezon: yıl*, ad*, tema ilanı*, yazım başlangıcı ve bitişi*, tamamlama bitişi*, okur dönemi bitişi*, hakem dönemi bitişi*, sonuç tarihi*, itiraz günü*.
- **Eylemler:** Kaydet; Temayı ilan et; Sonraki döneme geç (onaylı); Süre uzat (gerekçe* ve ikinci onay).
- **Durumlar:** Tarihler sıralı değilse hata; eksik varken geçiş kapalı (onaysız tema, editörsüz kategori, kapanmamış hakem turu, yedek koruma sorumlusu yok); kilitli sezonda kural alanları salt okunur.

## K-03 Tema ve kaynaklar
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/tema` · Tuval: `K03.dc.html`
- **Gösterilen:** Dil bazında tema metni ve onay durumu; kaynak listesi.
- **Sorulan:** Tema başlığı*, tema metni*; kaynak: tür* (ayet, hadis, yazım rehberi, örnek metin, örnek soru, sık yapılan hatalar), başlık*, metin*, ilgili tür ve düzey, sıra.
- **Eylemler:** Kaydet; İlmî onaya gönder; Onayla (ilmî ekip); Dile çevir.
- **Durumlar:** Onaysız tema ilan edilemez; çevirisi olmayan dilde varsayılan dil gösterilir.

## K-04 Kategoriler
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/kategoriler` · Tuval: `K04.dc.html`
- **Gösterilen:** Tür × düzey × bölüm × dil tablosu: açık mı, ağırlıklar, o kategorideki eser sayısı, atanmış uzman editör sayısı.
- **Sorulan:** Açık ya da kapalı*; hakem ağırlığı* ve okur ağırlığı* (toplam 1); en az oy*; okur başına oy sınırı; tam sıralama kamuya açık mı.
- **Eylemler:** Kaydet; Tür tanımını düzenle (uzunluk sınırları, yayın biçimi, editör modu).
- **Durumlar:** Uzman editörü olmayan kategori açılamaz; yazım dönemi başladıktan sonra kategori kapatılamaz.

## K-05 Kurallar ve formül
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/kurallar` · Tuval: `K05.dc.html`
- **Gösterilen:** Sezon kuralları ve günlük liste formülü; kilit durumu; önceki sezonun değerleri.
- **Sorulan:** Haftalık ara hakkı*; liste dışı kalma günü* (3); bölüm alt sınırı* (300 kelime); yaşa göre yazım sıklığı*; yazım düzeltme süresi* (24 saat); denetim hedef ve sınır süresi* (6 ve 24 saat); katılım sınırı*; düzenlilik ek puanı* (%5); formül ağırlıkları*: gerçek okuma, beğeni, devam, süreklilik (toplam 1); geriye bakış günü* (7); rozet ağırlıkları; 10-13 yaş beğeni ağırlığı; hakem puan farkı eşiği*.
- **Eylemler:** Kaydet; Kilitle (geri alınamaz, ikinci onay); Kamuya açık açıklamayı önizle.
- **Durumlar:** Kilitliyse salt okunur ve "dönem boyunca değiştirilemez" notu.

## K-06 Roller ve görevler
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/roller` · Tuval: `K06.dc.html`
- **Gösterilen:** Tanımlı roller ve her rolde kaç kişi olduğu; görevliler: kişi, görev, kapsam, uzmanlık alanları, başlangıç ve bitiş, iki adımlı doğrulama durumu; bekleyen öğretmen ve kurum doğrulamaları; dallarda Üstad atamaları.
- **Sorulan:** Yeni rol adı*; hesap* (rumuz); rol* (tanımlı rollerden); program, sezon, dil, dal kapsamı; uzmanlık alanları (etiket, öneriyle); süre; görevden almada gerekçe*.
- **Eylemler:** Rol ekle (Üstad ya da koordinatör); Görev ver; Görevden al; Öğretmeni ya da kurumu doğrula; Hesabı yarışma dışı işaretle (neden*).
- **Durumlar:** Editör ve hakem çakışmasında engel; kişinin yarışan eseri varsa uyarı; son koordinatör kaldırılamaz.

## K-07 Dil ve bölge yönetimi
- Faz: Faz 2 · Dilim: 11 · Yol: `/yonetim/dil-bolge` · Tuval: `K07.dc.html`
- **Gösterilen:** Diller: arayüz açık mı, içerik açık mı, açılış şartları denetim listesi. Bölgeler: yaş eşikleri, doğrulama kanalları, hukuk incelemesi tarihi, açık mı.
- **Sorulan:** Dil: kod*, ad*, yazım yönü*, arama çözümleyicisi, kelime sayım yöntemi. Bölge: en küçük hesap yaşı*, veli onayı yaşı*, rumuz zorunluluğu yaşı*, tam oy yaşı*, kanallar*, veri yerleşimi*, hukuk incelemesi tarihi*.
- **Eylemler:** Arayüz için aç; İçerik için aç; Bölgeyi aç.
- **Durumlar:** Şartlar tamamlanmadan açma düğmesi kapalı ve eksikler listeli.

## K-08 Liste denetimi ve hile incelemesi
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/liste-denetimi` · Tuval: `K08.dc.html`
- **Gösterilen:** Günün listeleri ve hesap durumu; her eserin dört bileşen puanı ve girdileri; açık hile işaretleri: sinyal, puan, ilgili eser, kanıt (aynı cihazdaki hesap sayısı, oy zamanları, okuma süreleri).
- **Sorulan:** İşaret için sonuç*: temiz, doğrulandı; yazarın bilgisi dahilinde mi*; not*.
- **Eylemler:** Sonucu kaydet; Oyları geçersiz say; Kurula aktar; Listeyi aynı girdilerle yeniden hesapla; Düzeltilmiş listeyi gerekçesiyle yayımla; Günü "sayılmayan gün" işaretle (kesinti).
- **Durumlar:** Listeyi elle sıralama ya da puan girme işlevi yoktur; toplu iş başarısızsa hata ve yeniden çalıştırma.

## K-09 Hakem turu yönetimi
- Faz: Faz 1 · Dilim: 10 · Yol: `/yonetim/hakem-turu` · Tuval: `K09.dc.html`
- **Gösterilen:** Kategori bazında turlar: aşama, durum, uygun eser sayısı, hakem sayısı, beyanı imzalayanlar, tamamlanan puanlama oranı, üçüncü hakeme giden eserler, çekilmeler.
- **Sorulan:** Eser başına hakem sayısı*; puan farkı eşiği*; kısa liste büyüklüğü*; açılış ve kapanış*; final kurulu üyeleri*.
- **Eylemler:** Kodları üret; Dağıt (otomatik) ve elle düzelt; Turu aç; Hatırlatma gönder; Yeniden ata; Puan kilidini aç (gerekçe*); Turu kapat ve kilitle.
- **Durumlar:** Yeterli hakem yoksa uyarı; pedagog üye eksikse çocuk düzeylerinde tur açılamaz; kod-eser eşleşmesi yalnızca koordinatöre açıktır.

## K-10 Sonuç hesaplama ve ilan
- Faz: Faz 1 · Dilim: 10 · Yol: `/yonetim/sonuclar` · Tuval: `K10.dc.html`
- **Gösterilen:** Kategori bazında önizleme: eser, okur puanı, hakem puanı, ek puan, birleşik puan, sıra, uygunluk ve nedeni; eşitlikler; ilanı bekleten açık dosyalar.
- **Sorulan:** İlan tarihi*; eşitlikte kurul kararı.
- **Eylemler:** Hesapla; Onayla (koordinatör ve veri sorumlusu ayrı ayrı); İlan et; İtiraz sonrası yeniden hesapla.
- **Durumlar:** Açık hile incelemesi, itiraz ya da telif şikâyeti olan kategoride ilan kapalı; elle puan değiştirme yoktur.

## K-11 Ödül ve antoloji
- Faz: Faz 1 ödül; Faz 2 antoloji · Dilim: 10 · Yol: `/yonetim/oduller` · Tuval: `K11.dc.html`
- **Gösterilen:** Ödüller: kategori, tür, eser, kazananın iletişim izni, ad ilanı onayı, teslim durumu. Antoloji: seçilen eserler, izin durumu (davet edildi, izin verdi, reddetti, yanıtsız).
- **Sorulan:** Teslim durumu; antoloji adı*; eser seçimi; izin için son tarih*; sıra.
- **Eylemler:** Kazananla iletişime geç; Veliden ad ilanı onayı iste; İzin daveti gönder; Dışa aktar (dizgi için yapılandırılmış metin, EPUB); Ödülü geri al (kurul kararı*).
- **Durumlar:** İzinsiz eser dışa aktarıma girmez; ödül geri alınınca sıradaki eser önerilir.

## K-12 Koruma vakaları
- Faz: Faz 1 · Dilim: 9 · Yol: `/yonetim/koruma` · Tuval: `K12.dc.html`
- **Gösterilen:** Yalnızca koruma sorumlusuna: açık vakalar (kaynak, endişe türü, önem, süre), ilgili içerik, hesabın yaş grubu ve veli bağı, önceki vakalar.
- **Sorulan:** Önem derecesi*; notlar; veliyle iletişim tarihi; yetkili kuruma bildirim tarihi; kapanış gerekçesi*.
- **Eylemler:** Üstlen; Veliyle iletişim kaydı ekle; Yetkili kuruma bildirildi olarak işaretle; Hesabı dondur; Kapat.
- **Durumlar:** Acil vakada sayaç ve yükseltme uyarısı; bu ekrana erişimlerin tamamı denetim kaydına düşer.

## K-13 Veri talepleri ve telif şikâyetleri
- Faz: Faz 1 · Dilim: 9 · Yol: `/yonetim/veri-talepleri` · Tuval: `K13.dc.html`
- **Gösterilen:** Veri talepleri: tür, hesap, talep tarihi, yasal son tarih, durum. Telif şikâyetleri: şikâyet eden, eser, asıl kaynak, yazarın açıklaması, durum.
- **Sorulan:** Sonuç*; sonuç notu*; telifte karar*: haklı, asılsız.
- **Eylemler:** Veri dosyasını hazırla; Silmeyi uygula; Yazardan açıklama iste; Eseri kaldır; Kurula aktar (intihal).
- **Durumlar:** Son tarihi yaklaşan talepler üstte; saklama zorunluluğu olan kayıtlar silme özetinde ayrı gösterilir.

## K-14 Yaptırımlar
- Faz: Faz 1 · Dilim: 9 · Yol: `/yonetim/yaptirimlar` · Tuval: `K14.dc.html`
- **Gösterilen:** Yaptırımlar: hesap (rumuz), tür, neden, tarih, süre, itiraz durumu; hesabın ihlal geçmişi.
- **Sorulan:** Tür*; neden*; ilgili içerik; hesaba bildirilecek gerekçe*; süre.
- **Eylemler:** Yaptırım uygula; Kaldır (gerekçe*).
- **Durumlar:** Yarışmadan çıkarma, sonraki yıl yasağı ve ödül geri alma yalnızca kurul kararı kaydıyla uygulanabilir.

## K-15 Denetim kaydı
- Faz: Faz 1 · Dilim: 9 · Yol: `/yonetim/denetim-kaydi` · Tuval: `K15.dc.html`
- **Gösterilen:** İşlem listesi: zaman, yapan, görevi, işlem, konu, önceki ve sonraki değer, gerekçe.
- **Sorulan:** Filtre: kişi, işlem türü, konu, tarih.
- **Eylemler:** Dışa aktar.
- **Durumlar:** Salt okunur; kayıt silme ya da düzenleme işlevi yoktur.

## K-16 Analiz paneli
- Faz: Faz 2 · Dilim: 11 · Yol: `/yonetim/analiz` · Tuval: `K16.dc.html`
- **Gösterilen:** Katılım (hesap, yazar, okur), kategori bazında eser ve bölüm sayısı, tamamlanma oranı, okurun bir eseri takip ettiği gün, denetim süreleri, düzeltme ve ret oranları, hile girişimleri, yapay zekâ maliyeti (bölüm başına), eserlerde öne çıkan konular ve sorular.
- **Sorulan:** Sezon; tarih aralığı; kırılım (düzey, tür, bölge, dil).
- **Eylemler:** Dışa aktar; Soru yazılarını Doğru Soru'ya aktar (izinli olanlar).
- **Durumlar:** Küçük gruplarda veri gizlenir; kişi düzeyinde veri yoktur.

## K-17 Hukuki metinler
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/hukuki-metinler` · Tuval: `K17.dc.html`
- **Gösterilen:** Metinler: tür, sürüm, dil, bölge, yürürlük tarihi, onaylayan kullanıcı oranı.
- **Sorulan:** Tür*; sürüm*; dil*; bölge; başlık*; metin*; yürürlük tarihi*; değişiklik özeti*.
- **Eylemler:** Taslak kaydet; Yayımla.
- **Durumlar:** Yayımlanan sürüm değiştirilemez; sezon içinde şartname değişikliği uyarısı.

## K-18 Atölye yönetimi
- Faz: Faz 2 · Dilim: 11 · Yol: `/yonetim/atolyeler` · Tuval: `K18.dc.html`
- **Gösterilen:** Atölyeler: başlık, yürütücü, tarih, kayıtlı sayısı, kayıt dosyası durumu.
- **Sorulan:** Başlık*; açıklama; dil*; tür; yaş aralığı*; yürütücü*; tarih ve saat*; kontenjan; katılım bağlantısı*; kayıt dosyası.
- **Eylemler:** Oluştur; İptal et; Kaydı yükle; Katılımı işaretle.
- **Durumlar:** Çocuklu atölyede kayıt yüklenmeden "tamamlandı" yapılamaz.

## K-19 Ayet ve hadis kaynakları
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/kaynaklar` · Tuval: `K19.dc.html`
- **Gösterilen:** Kaynak listesi: tür, kaynak etiketi, dil, doğrulama durumu; editörlerin "eklenmesi önerilir" işaretlediği alıntılar.
- **Sorulan:** Tür* (ayet, hadis); kaynak etiketi*; dil*; metin*; meal ya da çeviri kaynağı*; hadis için sıhhat notu; "kullanılmaz" işareti ve nedeni.
- **Eylemler:** Ekle; Düzelt (yeni sürüm); Doğrula (ilmî ekip); Öneriyi kabul et ya da reddet.
- **Durumlar:** Doğrulanmamış kaynak yazara sunulmaz; yalnızca ilmî ekip görevlisi düzenleyebilir.

## K-20 Uygulamalar ve dış anahtarlar
- Faz: Faz 3 · Dilim: 13 · Yol: `/yonetim/uygulamalar` · Tuval: `K20.dc.html`
- **Gösterilen:** Keşif adresi; kayıtlı uygulamalar: ad, tür (web, mobil, hizmet), yönlendirme adresleri, kapsamlar, 18 yaş altına açık mı, durum, izin veren kullanıcı sayısı; her uygulamanın dış anahtarları: önek, kapsam, son kullanma, son kullanım, iptal.
- **Sorulan:** Yeni uygulama: ad*, tür*, yönlendirme adresleri (web ve mobilde*; yalnızca https), kapsamlar*, 18 yaş altına açık. Anahtar: kapsamlar*, süre (gün, en çok 365)*. Askıya alma ve etkinleştirme: gerekçe*.
- **Eylemler:** Uygulamayı kaydet (sır bir kez gösterilir); Anahtar üret (bir kez gösterilir); Anahtarı iptal et; Askıya al; Etkinleştir.
- **Durumlar:** Yalnızca Üstad; her işlem denetim kaydına yazılır; sır ve anahtar sayfadan ayrılınca bir daha gösterilmez; 18 yaş altına açma için hukuk onayı notu; askıdaki uygulamanın anahtarları ve jetonları geçersiz.

## K-21 Ekibe davet
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/ekip-daveti` · Tuval: `K21.dc.html`
- **Gösterilen:** Kayıt kipi (yalnızca davetle ya da herkese açık) ve davetin geçerlilik süresi; gönderilen davetler: adres, not, davet eden, tarih, son gün, durum (açık, kullanıldı, geri alındı, süresi doldu); davetle verilecek rol ve verilip verilmediği.
- **Sorulan:** E-posta adresi*; not; rol (tanımlı rollerden, isteğe bağlı); rol dili; rol yalnızca bu sezon için.
- **Eylemler:** Davet gönder; Daveti geri al.
- **Durumlar:** Hesabı olan adrese davet gönderilmez; aynı adrese yeni davet eskisinin yerine geçer; Üstad ve koordinatör rolünü yalnızca koordinatör verir; rol hesap açılınca bütün görev kurallarıyla verilir, verilemezse nedeni görünür ve rol K-06'dan elle verilir.

## K-22 Kullanıcılar
- Faz: Faz 1 · Dilim: 8 · Yol: `/yonetim/kullanicilar` · Tuval: `K22.dc.html`
- **Gösterilen:** Bütün hesaplar: rumuz, e-posta ya da telefon, durum, roller, son giriş; tek hesapta bilgiler, roller, askı.
- **Sorulan:** Arama, durum ve rol süzgeci. Yeni hesap: e-posta*, rumuz*, doğum tarihi*. Düzenleme: rumuz*, e-posta*, doğum tarihi*, gerekçe*. Askı: gerekçe*, süre. Silme: eserlerin durumu*, gerekçe*, onay için rumuzun kendisi*.
- **Eylemler:** Hesap aç; Bilgileri düzelt; Şifre bağlantısı üret; Rol ver ve kaldır; Askıya al ve askıyı kaldır; Hesabı sil.
- **Durumlar:** Yalnızca süperadmin; her işlem ve her hesap açılışı denetim kaydına yazılır; kendi hesabı değiştirilemez; süperadmin rolü kaldırılmadan hesap askıya alınamaz ve silinemez; 18 yaş altı buradan açılmaz; şifre bağlantısı bir kez gösterilir; gerçek ad gösterilmez.
