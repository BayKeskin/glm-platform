# Yazar Stüdyosu (S) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `studyo` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## S-01 Stüdyo ana sayfası
- Faz: Faz 1 · Dilim: 4 · Yol: `/studyo` · Tuval: `S01.dc.html`
- **Gösterilen:** Sezon dönemi ve kalan gün; eserlerim (durum, son bölüm, bekleyen iş); yapılacaklar (düzeltme isteği, bugünün bölümü, itiraz süresi); bu haftanın yayın düzeni (ara hakkı, üç gün kuralı uyarısı); dünkü liste durumu; dallardaki basamaklar; tema ve rehber kısayolları.
- **Sorulan:** Yok.
- **Eylemler:** Yeni eser → S-02; Eser → S-03; Yapılacak → ilgili ekran.
- **Durumlar:** İlk giriş: karşılama, "Yazar Adayı oldunuz" bilgisi ve rehber. Yazım dönemi kapalı: açılış tarihi. Hesap askıda ya da sonraki yıl yasağında: gönderim kapalı notu. Katılım sınırı dolu: "Yeni eser" yerine açıklama.

## S-02 Eser başlatma sihirbazı
- Faz: Faz 1 · Dilim: 4 · Yol: `/studyo/yeni` · Tuval: `S02.dc.html`
- **Gösterilen:** Adım göstergesi; her seçimin kısa açıklaması; türün uzunluk kuralları; düzeyin içerik ölçüsü; "düzey yazanın değil okurun yaşıdır" notu.
- **Sorulan:** 1) Bölüm* (Yazarlar Bölümü, Herkesin Kalemi). 2) Tür*. 3) Düzey*. 4) Dil*. 5) Eser adı* (en fazla 80 karakter). 6) Tanıtım* (en fazla 100 kelime). 7) Tahmini bölüm sayısı* (bölümlü türde). 8) Yayın sıklığı (14-17 yaş: her gün ya da gün aşırı). 9) Yapay zekâ beyanı*: kullanmadım, yazım denetiminde, fikir aşamasında, diğer (açıklama). 10) "Bu eser başka bir yarışmada ödül almadı". 11) Özgünlük beyanı. 12) Platformda yayın izni* ve yarışma şartnamesi*. 13) Soru yazısında: Doğru Soru'da kullanım izni (isteğe bağlı).
- **Eylemler:** Geri; Devam; Taslağı kaydet; Eseri oluştur → S-04.
- **Durumlar:** Kapalı kategori pasif ve "bu yıl açık değil"; Yazarlar Bölümü kabul yoksa kilitli ve "başvur" bağlantısı; senaryo yalnızca Yazarlar Bölümü'nde; yarışma dışı hesapta "bu eser yarışma dışı olacak" bilgisi; ödül beyanı "aldı" ise yalnızca yarışma dışı seçeneği.

## S-03 Eser yönetimi
- Faz: Faz 1 · Dilim: 4 · Yol: `/studyo/eser/[workId]` · Tuval: `S03.dc.html`
- **Gösterilen:** Eser bilgileri; durum; bölüm listesi (numara, başlık, durum etiketi, gönderim ve yayın saati, kelime sayısı, okunma ve beğeni); liste durumu (listede ya da liste dışı ve nedeni); yapay zekâ beyanı; verilen izinler.
- **Sorulan:** Düzenlenebilir: tanıtım, tahmini bölüm sayısı, yapay zekâ beyanı. Ad, tür, düzey ve bölüm ilk gönderimden sonra kilitlidir.
- **Eylemler:** Yeni bölüm → S-04; Bölüm → S-04 ya da S-06; Takvim → S-08; İstatistik → S-09; Yorumlar → S-10; Geri çek → S-15.
- **Durumlar:** Tamamlandı: "yeni bölüm" yok. Tamamlanmadı: "ödül dışı" açıklaması. Düzey editör tarafından değiştirildiyse eski ve yeni düzey, gerekçe.

## S-04 Bölüm editörü
- Faz: Faz 1; şiir ve senaryo modları Faz 2 · Dilim: 4 · Yol: `/studyo/eser/[workId]/[partNo]` · Tuval: `Editor.dc.html`
- **Gösterilen:** Yazı alanı; canlı sayaç (kelime, dize ya da sayfa ve türün sınırları); "kaydedildi" göstergesi ve saati; düzeltme isteği varsa editör notu ve işaretli pasajlar; yan panelde tema, rehber ve önceki bölümün sonu; yazım denetimi önerileri.
- **Sorulan:** Bölüm başlığı (isteğe bağlı, en fazla 80 karakter); metin*; ayet ve hadis bloğunda: kaynak seçimi* (arama ile) ya da elle kaynak*.
- **Eylemler:** Gönder → S-05; Zamanla → S-05; Önizle (okurun göreceği biçim); Sürüm geçmişi; Taslağı sil.
- **Durumlar:** 300 kelime altında "listeye sayılmaz" uyarısı; sınır aşımında gönder kapalı; çevrimdışı "cihazda saklandı"; iki cihaz çakışmasında karşılaştırma ve seçim; gönderilmiş bölüm salt okunur. Metin üreten yapay zekâ aracı yoktur.

## S-05 Gönderim onayı
- Faz: Faz 1 · Dilim: 4 · Yol: `/studyo/eser/[workId]/[partNo]/gonder` · Tuval: `S05.dc.html`
- **Gösterilen:** Özet: eser, bölüm numarası, kelime sayısı, listeye sayılıp sayılmayacağı; tahmini denetim süresi; "gönderdikten sonra metin değiştirilemez; yayından sonra 24 saat içinde yalnızca yazım düzeltmesi" hatırlatması; bugünkü ve haftalık hak durumu.
- **Sorulan:** Şimdi gönder ya da zamanla* (tarih ve saat); "Bu son bölüm" işareti; "Bu bölümü ben yazdım" onayı*.
- **Eylemler:** Gönder; Zamanla; Vazgeç.
- **Durumlar:** Bugün bölüm gönderildiyse yalnızca zamanlama; haftalık hak dolu (10-13 yaş) ise sonraki tarih; tamamlama döneminde "son bölüm" zorunlu; dönem kapalıysa gönderim yok; önceki bölüm reddedilmişse engel ve nedeni; "son bölüm" seçilince "eser tamamlanacak, sonra bölüm eklenemez" ikinci onayı.

## S-06 Denetim durumu ve editör notu
- Faz: Faz 1 · Dilim: 5 · Yol: `/studyo/eser/[workId]/[partNo]/denetim` · Tuval: `S06.dc.html`
- **Gösterilen:** Aşama çizgisi (gönderildi, ön taramada, incelemede, karar); gönderim saati; tahmini karar zamanı; karar ve tarihi; editörün yazara notu; Yayın Rehberi maddesi; işaretlenen pasajlar; itiraz için kalan süre. Editörün kimliği ve yapay zekâ raporunun ham hâli gösterilmez.
- **Sorulan:** Yok.
- **Eylemler:** Düzelt ve yeniden gönder → S-04; İtiraz et → S-11; Gönderimi geri al (inceleme başlamadıysa).
- **Durumlar:** Süre aşımında özür ve "gönderim saatiniz korunuyor" notu; kurulda ise tahmini tarih; düzey değişikliğinde yeni düzey; yayımlanmışsa yayın saati ve yazım düzeltme süresi.

## S-07 Yazım düzeltmesi
- Faz: Faz 1 · Dilim: 5 · Yol: `/studyo/eser/[workId]/[partNo]/duzeltme` · Tuval: `S07.dc.html`
- **Gösterilen:** Yayımlanmış metin; kalan süre; "yalnızca yazım hatası düzeltilebilir" kuralı; yapılan değişikliklerin canlı fark görünümü.
- **Sorulan:** Metin düzeltmeleri.
- **Eylemler:** Düzeltmeyi gönder; Vazgeç.
- **Durumlar:** 24 saat geçtiyse kapalı; değişiklik eşiği aşıyorsa gönder kapalı ve açıklama; düzeltme denetimdeyken "eski sürüm yayında" notu; reddedilirse gerekçe.

## S-08 Bölüm takvimi
- Faz: Faz 1 · Dilim: 4 · Yol: `/studyo/eser/[workId]/takvim` · Tuval: `S08.dc.html`
- **Gösterilen:** Yazım dönemi takvimi: yayımlanan, denetimdeki, zamanlanmış ve boş günler; bu haftanın ara hakkı; üç gün kuralına kalan gün; dönemin bitişi; düzenlilik durumu.
- **Sorulan:** Zamanlanmış bölümün tarihi ve saati.
- **Eylemler:** Zamanlamayı değiştir; Zamanlamayı iptal et; Boş güne bölüm yaz → S-04.
- **Durumlar:** Liste dışı kalındıysa neden ve "nasıl dönerim"; "sayılmayan gün" (kesinti) işaretleri.

## S-09 İstatistikler
- Faz: Faz 1 · Dilim: 7 · Yol: `/studyo/eser/[workId]/istatistik` · Tuval: `S09.dc.html`
- **Gösterilen:** Eser ve bölüm bazında: doğrulanmış okur, sonuna kadar okuma oranı, önceki bölümden devam oranı, üç sorunun ayrı ortalamaları, oy sayısı; günlük puanın dört bileşeni; liste geçmişi; takipçi sayısı.
- **Sorulan:** Tarih aralığı.
- **Eylemler:** Yok.
- **Durumlar:** En az oy sayısının altında ortalama gösterilmez. Kimin oy verdiği hiçbir zaman gösterilmez. Geçersiz sayılan oy varsa sayısı ve itiraz bağlantısı.

## S-10 Yorumlar ve yanıt
- Faz: Faz 1 · Dilim: 7 · Yol: `/studyo/yorumlar` · Tuval: `S10.dc.html`
- **Gösterilen:** Eserin yayımlanmış yorumları bölüm bazında; yanıtlanmamış olanlar.
- **Sorulan:** Yanıt metni (en fazla 500 karakter).
- **Eylemler:** Yanıtla; Yorumu şikâyet et; Yorumcunun yorumlarını gizle.
- **Durumlar:** Yanıt ön denetimdeyse "onay bekliyor". Yazar yorum silemez.

## S-11 İtiraz formu
- Faz: Faz 1 · Dilim: 7 · Yol: `/studyo/itiraz/[decisionId]` · Tuval: `S11.dc.html`
- **Gösterilen:** İtiraz edilen karar, gerekçesi, tarihi; kalan süre; itirazın ilk kararı vermemiş kişilerce inceleneceği bilgisi.
- **Sorulan:** İtiraz gerekçesi* (en az 50 karakter); ek açıklama ya da kaynak.
- **Eylemler:** İtirazı gönder; İtirazı geri çek.
- **Durumlar:** Süre dolduysa form kapalı; aynı karara ikinci itiraz yok; sonuçlandıysa sonuç ve gerekçe.

## S-12 Yazarlar Bölümü ve terfi başvurusu
- Faz: Faz 2 · Dilim: 11 · Yol: `/studyo/basvuru` · Tuval: `S12.dc.html`
- **Gösterilen:** Başvuru koşulları; mevcut basamak; terfi ölçütlerinin karşılanma durumu; önceki başvurular ve sonuçları.
- **Sorulan:** Dal*; kısa özgeçmiş* (en fazla 300 kelime); yayımlanmış eserler ya da alınan eğitim* (ad, yer, yıl); örnek metin* (yapıştırma ya da dosya); doğruluk beyanı*.
- **Eylemler:** Başvur; Başvuruyu geri çek; Yenile (yıllık).
- **Durumlar:** 18 yaş altında kapalı; açık başvuru varken ikincisi yok; rette gerekçe ve itiraz.

## S-13 Sonuç ve puan dökümü
- Faz: Faz 1 · Dilim: 10 · Yol: `/studyo/eser/[workId]/sonuc` · Tuval: `S13.dc.html`
- **Gösterilen:** Eserin kategorisi; okur puanı ve oy sayısı; hakem puanı ve beş ölçütün ortalamaları; düzenlilik ek puanı; ağırlıklar; birleşik puan; sıra (yetişkin kategorilerinde); hakem gerekçeleri (hakem izin verdiyse, kimliksiz); uygun değilse nedeni.
- **Sorulan:** Yok.
- **Eylemler:** İtiraz et → S-11; Dökümü indir.
- **Durumlar:** Sonuç ilan edilmediyse "değerlendirme sürüyor"; çocuk kategorisinde sıra yalnızca ilk 3 için.

## S-14 Antoloji izni
- Faz: Faz 2 · Dilim: 11 · Yol: `/studyo/antoloji/[invitationId]` · Tuval: `S14.dc.html`
- **Gösterilen:** Antolojinin adı ve kapsamı; iznin ne anlama geldiği (münhasır olmayan, yalnızca bu baskı için); baskıdan sonra geri alınamayacağı; yanıt için son tarih.
- **Sorulan:** İzin veriyorum ya da vermiyorum*; kitapta görünecek ad* (rumuz ya da ad); iletişim adresi (yazar nüshası için).
- **Eylemler:** Yanıtı gönder.
- **Durumlar:** 18 yaş altında yanıtı veli verir; son tarih geçtiyse "yanıt alınamadı, eser antolojiye girmedi".

## S-15 Eseri geri çekme
- Faz: Faz 1 · Dilim: 7 · Yol: `/studyo/eser/[workId]/geri-cek` · Tuval: `S15.dc.html`
- **Gösterilen:** Sonuçların açık listesi: eser okumadan kalkar, yarışmadan çıkar, geri alınamaz; oylar ve yorumlar gizlenir; basılı antoloji kapsam dışıdır.
- **Sorulan:** Neden (isteğe bağlı); eser adını yazarak onay*; şifre*.
- **Eylemler:** Geri çek; Vazgeç.
- **Durumlar:** Hakem değerlendirmesi sürüyorsa ek uyarı; ödüllü eserde "ödül kaydı ilan sayfasında kalır" notu.

## S-16 Çeviri yönetimi
- Faz: Faz 3 · Dilim: 12 · Yol: `/studyo/eser/[workId]/ceviri` · Tuval: `S16.dc.html`
- **Gösterilen:** Eserin çevirileri: dil, çevirmen rumuzu, durum, yayımlanan bölüm sayısı; çevirmen görünümünde: üstlenilebilir eserler.
- **Sorulan:** Yazar: çeviriye izin* ve hedef diller; makine çevirisine izin. Çevirmen: üstlenme onayı*.
- **Eylemler:** İzin ver; İzni geri al; Çeviriyi üstlen; Çeviri bölümü yaz → S-04 (asıl metin yan panelde).
- **Durumlar:** Hedef dil kapalıysa seçilemez; üstlenme süresi dolduysa düştüğü bilgisi.

## S-17 Medya yükleme
- Faz: Faz 3 · Dilim: 12 · Yol: `/studyo/medya` · Tuval: `S17.dc.html`
- **Gösterilen:** Yüklenen dosyalar (küçük görünüm, boyut, işleme durumu); türün dosya kuralları (biçim, boyut, süre).
- **Sorulan:** Dosya*; sıra; açıklama metni (erişilebilirlik için*); üçüncü kişi telifi beyanı*; görünen kişiler için izin beyanı*; dış video bağlantısı.
- **Eylemler:** Yükle; Sırala; Kaldır; Bölüme ekle.
- **Durumlar:** Biçim ya da boyut hatası; kesilen yüklemeyi sürdürme; işleme hatasında yeniden yükleme.

## S-18 Eleştirmen masası
- Faz: Faz 3 · Dilim: 12 · Yol: `/studyo/elestiri` · Tuval: `S18.dc.html`
- **Gösterilen:** Eleştirmenin yazıları (başlık, eser, durum: taslak, denetimde, yayımlandı, düzeltme bekliyor; editör notu; eser yazarının yanıtı); sonucu açıklanmış, çıkar çatışması olmayan yazılabilir eserler.
- **Sorulan:** Eser*; başlık*; yazı* (en az 100 karakter).
- **Eylemler:** Taslak aç; Taslağı kaydet; Denetime gönder.
- **Durumlar:** Eleştirmen görevi yoksa erişim yok; çocuğun (18 yaş altı) ve Küçük Kalemler eserleri listede yok; sonucu ilan edilmemiş eser listede yok; reddedilen yazı düzeltilip yeniden gönderilir.

## S-19 Ortak yazarlar ve paylar
- Faz: Faz 3 · Dilim: 13 · Yol: `/studyo/eser/[workId]/ortak-yazarlar` · Tuval: `S19.dc.html`
- **Gösterilen:** Eserin katkıcıları: rumuz, rol, ödül payı (yüzde), durum (davet edildi, kabul etti, reddetti, ayrıldı); payların toplamı; gönderime hazır olup olmadığı; payların kilitli olup olmadığı.
- **Sorulan:** Davet: rumuz*, rol*, ödül payı* (yüzde); ilk davette sorumlu yazarın kendi rolü*. Pay düzenleme: her katkıcı için pay* (sorumlu yazarın payı kalandır, toplam yüzde yüz).
- **Eylemler:** Davet et; Payları kaydet; Davetten çıkar (ikinci onayla); Eser yönetimine dön → S-03.
- **Durumlar:** İlk gönderimden sonra paylar kilitli, ekran yalnızca okunur ("değişiklik koordinatörden"); üç kişi doluysa davet kapalı; Küçük Kalemler ve çeviri eserinde ortak yazar yok; katkıcı (sorumlu yazar değil) yalnızca listeyi görür ve S-20'ye yönlenir; pay değişince o katkıcının kabulü düşer.

## S-20 Ortak eser davetleri
- Faz: Faz 3 · Dilim: 13 · Yol: `/studyo/ortak-eserler` · Tuval: `S20.dc.html`
- **Gösterilen:** Bekleyen davetler: eser, sorumlu yazarın rumuzu, rol, önerilen ödül payı, davet tarihi; ortak yazarı olunan eserler: rol, pay, kilit durumu.
- **Sorulan:** Kabulde "payımı ve rumuzumun eserde görünmesini onaylıyorum"*.
- **Eylemler:** Kabul et; Reddet; Eserden ayrıl (gönderimden önce, ikinci onayla).
- **Durumlar:** Davet yoksa "bekleyen davet yok"; pay arada değiştiyse kabul olmaz, yeni pay gösterilir; sezon katılım hakkı doluysa kabul olmaz; paylar kilitliyse ayrılma kapalı.

V. Veli ve öğretmen ekranları
