# Yayın paneli (Y) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `yayin` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## Y-01 Editör kuyruğu
- Faz: Faz 1 · Dilim: 5 · Yol: `/yayin` · Tuval: `Y01.dc.html`
- **Gösterilen:** İnceleme bekleyen gönderimler: eser adı, bölüm numarası, tür, düzey, kelime sayısı, tarama işareti (yeşil, sarı, kırmızı, taranmadı), gereken uzmanlık, gönderim türü (yeni, yeniden gönderim, yazım düzeltmesi), hedefe ve sınıra kalan süre, kilit durumu. Üstte: kuyruk büyüklüğü, süresi yaklaşanlar, benim açık işlerim.
- **Sorulan:** Filtreler: dil, düzey, tür, işaret, uzmanlık, gönderim türü.
- **Eylemler:** İncelemeye al → Y-02; Sıradakini ver.
- **Durumlar:** Kuyruk boşsa "bekleyen gönderim yok"; çıkar çatışması beyanlı yazarların gönderimleri listede yoktur; Yayın Rehberi'nin yeni sürümü okunmadıysa kuyruk kilitli ve "önce rehberi okuyun"; yazar kimliği yerine rumuz görünür.

## Y-02 İnceleme ekranı
- Faz: Faz 1 · Dilim: 5 · Yol: `/yayin/inceleme/[submissionId]` · Tuval: `Y02.dc.html`
- **Gösterilen:** Sol: bölüm metni, tarama bulguları metin üzerinde renkli işaretli. Sağ: tarama raporu (işaret, editör notu, bulgu listesi: kategori, önem, açıklama), benzerlikte eşleşen pasaj yan yana, ayet ve hadis alıntıları ve eşleşme durumu, önerilen düzey, yapay zekâ üretim ihtimali ("yalnızca inceleme işaretidir" notuyla). Alt: eser bilgisi, yapay zekâ beyanı, önceki bölümler, bu yazarın önceki kararları, yeniden gönderimde önceki sürümle fark, yazım düzeltmesinde yalnızca fark.
- **Sorulan:** Metinde pasaj işaretleme ve pasaja not.
- **Eylemler:** Karar ver → Y-03; Devret (neden*); Koruma bildirimi aç; Rehberde ara → Y-10.
- **Durumlar:** Taranmadıysa rapor yerine uyarı; karar düğmesi metnin sonuna gelinmeden kapalı; kilit süresi dolmak üzereyse uyarı; yazar gönderimi geri aldıysa ekran kapanır.

## Y-03 Karar formu
- Faz: Faz 1 · Dilim: 5 · Yol: `/yayin/inceleme/[submissionId]/karar` · Tuval: `Y03.dc.html`
- **Gösterilen:** Beş karar seçeneği; seçilen kararın sonucu; bu yazarın sezon içindeki ret sayısı.
- **Sorulan:** Karar*: Yayınla, Düzeltme iste, Düzeyi değiştir, Reddet, Kurula aktar. Düzeltme ve rette: Yayın Rehberi maddesi*, yazara not* (hazır kalıplardan başlatılabilir). Düzey değişikliğinde: yeni düzey*, gerekçe*. Kurula aktarmada: neden* (dinî açıdan tartışmalı, sınırda, tekrarlayan ihlal, diğer), acil mi, kurula not*. İç not (yazara görünmez).
- **Eylemler:** Kararı kaydet → Y-01; Geri.
- **Durumlar:** Zorunlu alan boşsa kayıt yok; yeni düzey sezonda kapalıysa seçilemez; üçüncü rette "kurula gidecek" bilgisi; kaydedilen karar değiştirilemez uyarısı.

## Y-04 Kurul dosyaları
- Faz: Faz 1 · Dilim: 7 · Yol: `/yayin/kurul` · Tuval: `Y04.dc.html`
- **Gösterilen:** Açık dosyalar: konu, neden, acil işareti, açan editör, açılış tarihi, oy durumu; karara bağlanmış dosyalar arşivi; haftalık toplantı gündemi.
- **Sorulan:** Filtre: neden, durum.
- **Eylemler:** Dosya → Y-05.
- **Durumlar:** Üyenin çekildiği dosyalar görünmez.

## Y-05 Kurul dosya ayrıntısı
- Faz: Faz 1 · Dilim: 7 · Yol: `/yayin/kurul/[caseId]` · Tuval: `Y05.dc.html`
- **Gösterilen:** İlgili metin ve tarama raporu; editörün notu ve kararı; yazarın itiraz gerekçesi (itirazsa); ikinci incelemede iki editörün kararı; diğer üyelerin görüşleri (kendi oyunu verdikten sonra); ilgili rehber maddeleri ve benzer geçmiş kararlar.
- **Sorulan:** Oy* (yayınla, düzeltme iste, reddet; itirazda: karar yerinde, karar kaldırılsın); görüş*; "Yayın Rehberi'ne örnek karar eklensin" işareti ve önerilen metin; yaptırım önerisi (ihlal dosyasında).
- **Eylemler:** Oyu kaydet; Çekil (neden*); Kararı kesinleştir (çoğunluk oluşunca).
- **Durumlar:** Üyeler üç farklı görüşteyse belirleyici üye kuralı gösterilir; acil dosyada kalan süre.

## Y-06 İtiraz inceleme
- Faz: Faz 1 · Dilim: 7 · Yol: `/yayin/itirazlar/[appealId]` · Tuval: `Y06.dc.html`
- **Gösterilen:** İtiraz edilen karar, kararı verenin gerekçesi, yazarın itirazı, ilgili metin ve rapor, süre.
- **Sorulan:** Sonuç*: karar yerinde, karar kaldırıldı, kısmen değiştirildi; gerekçe*.
- **Eylemler:** Sonucu kaydet; Kurula aktar.
- **Durumlar:** İlk kararı veren kişi bu ekranı açamaz.

## Y-07 Yorum denetim kuyruğu
- Faz: Faz 1 · Dilim: 7 · Yol: `/yayin/yorumlar` · Tuval: `Y07.dc.html`
- **Gösterilen:** Bekleyen yorumlar: iki alanın metni, hangi esere ve bölüme yazıldığı, tarama işareti ve notu, yorumcunun ve eser sahibinin yaş grubu, yorumcunun önceki ihlalleri.
- **Sorulan:** Karar*: yayınla, reddet; rette neden* (kişiye yönelik, alay, inanç sorgulama, kişisel bilgi, yaşa uygun değil, diğer).
- **Eylemler:** Karar ver; Yorum hakkını kaldır (süre*); Koruma bildirimi aç.
- **Durumlar:** Çocukla ilgili yorumlar üstte; kuyruk eşiği aştıysa uyarı.

## Y-08 Şikâyet kuyruğu
- Faz: Faz 1 · Dilim: 7 · Yol: `/yayin/sikayetler` · Tuval: `Y08.dc.html`
- **Gösterilen:** Açık şikâyetler: içerik türü, neden, şikâyet sayısı (birleştirilmiş), ilk şikâyet zamanı, öncelik; şikâyet edenlerin açıklamaları.
- **Sorulan:** Sonuç*: yersiz, yayından kaldır, düzeltme iste, kurula aktar, hukuk sorumlusuna yönlendir; gerekçe*; şikâyet edene iletilecek kısa yanıt.
- **Eylemler:** İçeriği aç → Y-02; Sonucu kaydet.
- **Durumlar:** Çocuk güvenliği şikâyetleri en üstte ve koruma sorumlusuna kopyalı; kötüye kullanım şüphesinde şikâyet edenin geçmişi.

## Y-09 İkinci inceleme
- Faz: Faz 2 · Dilim: 11 · Yol: `/yayin/ikinci-inceleme` · Tuval: `Y09.dc.html`
- **Gösterilen:** Örneklenen gönderimin metni ve tarama raporu. İlk editörün kararı gösterilmez.
- **Sorulan:** Kendi kararı*; kısa not.
- **Eylemler:** Kaydet; kayıttan sonra ilk kararla karşılaştırma görünür.
- **Durumlar:** Kararlar farklıysa "kurul dosyası açıldı" bilgisi.

## Y-10 Yayın Rehberi
- Faz: Faz 1 · Dilim: 5 · Yol: `/yayin/rehber` · Tuval: `Y10.dc.html`
- **Gösterilen:** Maddeler (kod, başlık, metin), örnek kararlar, sürüm geçmişi, düzey ölçüleri, ayet ve hadis kullanım ilkeleri, kutsal şahsiyetlerin anlatımına dair ilkeler.
- **Sorulan:** Arama. Kurul üyesi ve Üstad için: madde metni, örnek karar, yürürlük tarihi.
- **Eylemler:** Okudum, onaylıyorum (yeni sürümde); Madde ekle ya da güncelle (yetkili).
- **Durumlar:** Sezon içinde katılımcı aleyhine değişiklik uyarısı; çeviri onay bekliyorsa o dilde eski sürüm yürürlükte.

## Y-11 Vardiya çizelgesi
- Faz: Faz 2 · Dilim: 11 · Yol: `/yayin/vardiya` · Tuval: `Y11.dc.html`
- **Gösterilen:** Haftalık çizelge: gün, vardiya (sabah, öğle, akşam), editör, dil, uzmanlık; boş vardiyalar.
- **Sorulan:** Koordinatör: vardiyaya editör atama. Editör: devir talebi (neden*).
- **Eylemler:** Kaydet; Devret; Yedek çağır.
- **Durumlar:** Hafta sonu boşsa kırmızı uyarı; uzmanlık gereken dilde uzman yoksa uyarı.

## Y-12 Kuyruk göstergeleri
- Faz: Faz 1 · Dilim: 5 · Yol: `/yayin/gostergeler` · Tuval: `Y12.dc.html`
- **Gösterilen:** Bekleyen gönderim sayısı; ortalama ve en uzun bekleme; 6 saat hedefini tutturma oranı; 24 saati aşanlar; günlük gelen bölüm; karar dağılımı (yayın, düzeltme, ret, kurul); editör başına karar sayısı ve ortalama okuma süresi; tarama işareti ile editör kararının uyumu; yorum kuyruğu; ikinci inceleme uyuşmazlık oranı.
- **Sorulan:** Tarih aralığı; dil; kategori.
- **Eylemler:** Dışa aktar.
- **Durumlar:** Eşik aşımlarında vurgu.

## Y-13 Başvuru değerlendirme
- Faz: Faz 2 · Dilim: 11 · Yol: `/yayin/basvurular` · Tuval: `Y13.dc.html`
- **Gösterilen:** Yazarlar Bölümü ve terfi başvuruları: dal, hedef basamak, özgeçmiş, yayınlar, örnek metin, platformdaki geçmişi (tamamlanan eserler, ödüller, yaptırımlar), diğer üyelerin görüşleri.
- **Sorulan:** Karar*: kabul, ret; gerekçe* (rette başvurana iletilir).
- **Eylemler:** Kararı kaydet; Çekil.
- **Durumlar:** Başvuranı tanıyan üye çekilir; yıllık yenilemede yalnızca önceki yılın özeti.

## Y-14 Eleştiri denetimi
- Faz: Faz 3 · Dilim: 12 · Yol: `/yayin/elestiriler` · Tuval: `Y14.dc.html`
- **Gösterilen:** Denetim bekleyen eleştiriler: eser, eleştirmenin rumuzu, başlık, tam metin, gönderim tarihi. Editör kendi yazdığı yazıyı görmez.
- **Sorulan:** Karar*: yayımla, düzeltme iste; eleştirmene not (düzeltme isteğinde gerekçe*).
- **Eylemler:** Kararı kaydet → Y-01.
- **Durumlar:** Kuyruk boşsa "denetim bekleyen eleştiri yok"; başka editör karar verdiyse kuyruk yenilenir.

J. Hakem paneli ekranları
