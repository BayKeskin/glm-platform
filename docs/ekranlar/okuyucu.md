# Okuyucu (O) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `okuyucu` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## O-01 Ana sayfa
- Faz: Faz 1 · Dilim: 0 · Yol: `/` · Tuval: `Main.dc.html`
- **Gösterilen:** Yılın teması ve kısa tanıtımı; sezonun hangi dönemde olduğu ve kalan gün; takip edilen eserlerin yeni bölümleri; Günün İlk 10'u (seçili kategori); Yeni Eserler; Okurların Keşfi; günün rastgele önerileri; duyurular. Kapak yazısının altında köşelere bağlantı veren sade bir "Köşeler" kutusu. Düzey ve kaldığınız yer menüdedir.
- **Sorulan:** Köşe (Köşeler kutusundan ya da menüden); düzey ve içerik dili menüden seçilir.
- **Eylemler:** Eser kartı → O-05; Tema → O-02; Liste başlığı → O-04; Kategori → O-03.
- **Durumlar:** Onaylanmış eser yoksa boş durum metni ve yazım dönemi tarihi; sezon ilan edilmediyse arşiv ve duyuru; misafirde "hesap aç" çağrısı; çocuk hesabında yaşına kapalı düzeyler hiç görünmez.

## O-02 Tema sayfası
- Faz: Faz 1 · Dilim: 1 · Yol: `/tema` · Tuval: `O02.dc.html`
- **Gösterilen:** Tema başlığı ve metni; ayet ve hadis seçkisi (kaynaklarıyla); örnek sorular; türlere göre yazım rehberleri, örnek metinler, sık yapılan hatalar; sezon takvimi; açık kategoriler; ödüller.
- **Sorulan:** Yok.
- **Eylemler:** Yazmaya başla → S-02; Eserleri oku → O-03; Yarışma şartnamesi.
- **Durumlar:** Tema seçilen dilde yoksa programın varsayılan dilinde gösterilir, notuyla.

## O-03 Kategori sayfası
- Faz: Faz 1 · Dilim: 1 · Yol: `/kose/[corner]` · Tuval: `O03.dc.html`
- **Gösterilen:** Tür ve düzey başlığı, düzeyin okur yaşı açıklaması; eser kartları (ad, rumuz, tanıtım, bölüm sayısı, durum: sürüyor ya da tamamlandı, son bölüm tarihi, rozetler: "Günün İlk 10'u", "Tefrika Yazarı").
- **Sorulan:** Bölüm (Yazarlar Bölümü, Herkesin Kalemi); sıralama (en yeni, bugünün listesi, tamamlananlar); dil.
- **Eylemler:** Eser kartı → O-05.
- **Durumlar:** Boş durum: "Henüz onaylanmış hikâye bulunmamaktadır." (türe göre); ilkokul düzeyinde "çocuğunuzla birlikte okuyun" notu; çocuk kategorilerinde sıralama seçeneği yok.

## O-04 Liste sayfası
- Faz: Faz 1 · Dilim: 1 · Yol: `/liste/[date]` · Tuval: `O04.dc.html`
- **Gösterilen:** Liste adı (Günün İlk 10'u, Yeni Eserler, Okurların Keşfi), listenin tarihi, kategori; sıra numarasıyla eser kartları; "bu liste nasıl hesaplanır" açıklaması (dört bileşen ve ağırlıkları).
- **Sorulan:** Kategori; tarih (geçmiş günlerin listeleri).
- **Eylemler:** Eser → O-05.
- **Durumlar:** Bugünün listesi hazır değilse dünkü liste tarihiyle; 10'dan az eser varsa olduğu kadar; çocuk kategorilerinde yalnızca ilk 3; düzeltilmiş listede gerekçe notu.

## O-05 Eser sayfası
- Faz: Faz 1 · Dilim: 1 · Yol: `/eser/[workId]` · Tuval: `O05.dc.html`
- **Gösterilen:** Ad, rumuz ve yazar rozeti, tür, düzey, dil, tanıtım, durum, bölüm listesi (numara, başlık, yayın tarihi, okundu işareti), okurun ilerlemesi, toplam okur ve beğeni özeti, liste geçmişi, yapay zekâ kullanım beyanı, çeviri dilleri (Faz 3), eleştiriler (Faz 3).
- **Sorulan:** Yok.
- **Eylemler:** Oku ya da devam et → O-06; Takip et; Okuma listesine ekle; İndir (Faz 2); Paylaş; Şikâyet et → O-09; Yazar → O-12.
- **Durumlar:** Tamamlanmadı: "ödül dışı" etiketi. Yarışma dışı: etiket. Yayından kaldırılmış bölüm: listede "yayında değil". Geri çekilmiş ya da kaldırılmış eser: "bu eser yayında değil". Yaşa kapalı düzey: "bulunamadı". Yazar kendi eserinde "Stüdyo'da aç" görür.

## O-06 Bölüm okuma
- Faz: Faz 1 · Dilim: 1 · Yol: `/eser/[workId]/[partNo]` · Tuval: `Bolum.dc.html`
- **Gösterilen:** Eser adı, bölüm numarası ve başlığı, metin (ayet ve hadis blokları kaynağıyla ayrı biçimde), okuma ilerlemesi, tahmini okuma süresi; sonda: önceki ve sonraki bölüm, oy formu (O-07), yorumlar (O-08).
- **Sorulan:** Okuma ayarları: yazı tipi, boyut, satır aralığı, tema (açık, koyu, sepya).
- **Eylemler:** Sonraki bölüm; Sesli dinle (Faz 2); Şikâyet et; Takip et.
- **Durumlar:** Sonraki bölüm yoksa "yeni bölüm yayımlanınca haber ver"; son bölümde "eser tamamlandı"; okuma doğrulanmadıysa oy alanında "oy vermek için bölümü okuyun"; bölüm okunurken kaldırıldıysa bilgi; çevrimdışı okumada şerit; çocukta günlük süre dolduysa mola ekranı.

## O-07 Oy formu
- Faz: Faz 1 · Dilim: 3 · Yol: `/eser/[workId]/[partNo]#oy` · Tuval: `O07.dc.html`
- **Gösterilen:** Üç soru; oyun nasıl kullanıldığına dair bir cümle.
- **Sorulan:** "Tema ile bağı güçlü mü?", "Beni düşündürdü mü?", "Başkasına önerir miyim?"* (her biri 1-5). 10-13 yaşta yalnızca "Beğendim".
- **Eylemler:** Oyu gönder; (24 saat içinde) Oyu değiştir.
- **Durumlar:** Hesap doğrulanmamış → doğrulama çağrısı; kategori başına 10 eser sınırı dolu → önceki oyların listesi ve geri alma; oylama kapalı → "oylama sona erdi"; yazarın kendi eseri → form yok; ilkokul düzeyi → yalnızca veli ve öğretmen; verilmiş oy → yanıtların özeti.

## O-08 Yorumlar ve yorum formu
- Faz: Faz 1 · Dilim: 3 · Yol: `/eser/[workId]/[partNo]#yorumlar` · Tuval: `O08.dc.html`
- **Gösterilen:** Yayımlanmış yorumlar (rumuz, tarih, "Beğendiğim yön", "Geliştirilebilecek yön"), yazarın yanıtı; yorum kurallarının özeti.
- **Sorulan:** Beğendiğim yön, Geliştirilebilecek yön (en az biri*, her biri en fazla 500 karakter).
- **Eylemler:** Gönder; Düzenle; Sil; Yorumu şikâyet et; Kullanıcının yorumlarını gizle.
- **Durumlar:** Bölüm okunmadıysa form kapalı; bekleyen yorum yalnızca sahibine "onay bekliyor" etiketiyle; reddedilen yorumda gerekçe; yorum hakkı kaldırılmışsa süre bilgisi; çocuğun eserinde yaşa uygun dil hatırlatması; yorum yoksa "ilk yorumu siz yazın".

## O-09 Şikâyet formu
- Faz: Faz 1 · Dilim: 3 · Yol: `/sikayet` · Tuval: `O09.dc.html`
- **Gösterilen:** Şikâyet edilen içeriğin kısa alıntısı; şikâyetin nasıl işleneceği.
- **Sorulan:** Neden* (mahzurlu içerik, intihal, yanlış düzey, ayet ya da hadis hatası, kişisel bilgi, taciz, oy hilesi, çocuk güvenliği, diğer); açıklama (intihalde asıl kaynak*).
- **Eylemler:** Gönder.
- **Durumlar:** Aynı içerik daha önce şikâyet edildiyse önceki şikâyetin durumu; misafirde yalnızca telif ve çocuk güvenliği, e-posta doğrulamasıyla.

## O-10 Arama
- Faz: Faz 1 · Dilim: 3 · Yol: `/arama` · Tuval: `O10.dc.html`
- **Gösterilen:** Sonuçlar: eserler, yazarlar (rumuz), tema kaynakları.
- **Sorulan:** Arama metni; filtreler: tür, düzey, dil, bölüm, durum, sezon.
- **Eylemler:** Sonuç → O-05 ya da O-12.
- **Durumlar:** Sonuç yoksa öneriler; çocuk hesabında yaşa kapalı düzeyler sonuçlarda yer almaz; yayımlanmamış içerik hiçbir zaman aranmaz.

## O-11 Kitaplığım
- Faz: Faz 1; indirilenler Faz 2 · Dilim: 3 · Yol: `/kitapligim` · Tuval: `O11.dc.html`
- **Gösterilen:** Sekmeler: Okumaya devam, Takip ettiklerim, Okuma listem, İndirilenler, Oy verdiklerim.
- **Sorulan:** Yok.
- **Eylemler:** Eser → O-05; Takibi bırak; Listeden çıkar; İndirmeyi sil.
- **Durumlar:** Boş sekmelerde yönlendirme; kaldırılan eser gri ve "yayında değil".

## O-12 Yazar profili
- Faz: Faz 1 · Dilim: 3 · Yol: `/yazar/[penName]` · Tuval: `O12.dc.html`
- **Gösterilen:** Rumuz (ya da yetişkin seçtiyse ad), dallardaki unvanlar (Yazar Adayı, Tefrika Yazarı, Usta Şair), kısa özgeçmiş, eserleri, "Günün İlk 10'u" işaretleri, ödülleri.
- **Sorulan:** Yok.
- **Eylemler:** Eser → O-05; Profili şikâyet et; Yorumlarını gizle.
- **Durumlar:** 18 yaş altı yazarda yalnızca rumuz ve eserler; özgeçmiş, şehir, okul, fotoğraf yok. Mesaj gönderme düğmesi hiçbir profilde yoktur.

## O-13 Bildirimler
- Faz: Faz 1 · Dilim: 3 · Yol: `/bildirimler` · Tuval: `O13.dc.html`
- **Gösterilen:** Bildirim listesi (tür simgesi, kısa metin, zaman, okunmadı işareti).
- **Sorulan:** Yok.
- **Eylemler:** Bildirime dokun → ilgili ekran; Tümünü okundu say; Ayarlar → H-13.
- **Durumlar:** Bildirim yoksa boş durum.

## O-14 Rozetlerim
- Faz: Faz 2 · Dilim: 11 · Yol: `/rozetlerim` · Tuval: `O14.dc.html`
- **Gösterilen:** Kazanılan rozetler, sonraki rozet için kalan gün, bu sezon okunan gün sayısı, rozetin oy ağırlığına etkisinin açıklaması.
- **Sorulan:** Yok.
- **Eylemler:** Yok.
- **Durumlar:** Çocuk hesabında seri ve "kaçırma" vurgusu yapılmaz; yalnızca toplam gösterilir.

## O-15 Sonuçlar ve ödüller
- Faz: Faz 1 · Dilim: 10 · Yol: `/sonuclar` · Tuval: `O15.dc.html`
- **Gösterilen:** Kategori bazında ilk 3 ve Okurların Seçimi (eser, rumuz ya da ad); puanlama yönteminin açıklaması; itiraz süresi.
- **Sorulan:** Kategori; sezon.
- **Eylemler:** Eser → O-05; (yazarsa) Puan dökümüm → S-13.
- **Durumlar:** İlan bekletilen kategoride "inceleme sürüyor"; çocuk kategorilerinde tam sıralama yok; ödül geri alındıysa güncelleme notu; "ödüle değer eser bulunamadı" durumu.

## O-16 Arşiv
- Faz: Faz 2 · Dilim: 11 · Yol: `/arsiv` · Tuval: `O16.dc.html`
- **Gösterilen:** Geçmiş sezonlar: tema, ödüllü eserler, antoloji bilgisi.
- **Sorulan:** Sezon; kategori.
- **Eylemler:** Eser → O-05 (oy ve yorum kapalı).
- **Durumlar:** Yazarının kaldırdığı eser listede ad ve ödülle kalır, metni açılmaz.

## O-17 Atölyeler
- Faz: Faz 2 · Dilim: 11 · Yol: `/atolyeler` · Tuval: `O17.dc.html`
- **Gösterilen:** Yaklaşan atölyeler (başlık, yürütücü, tarih, tür, yaş aralığı, kontenjan), geçmiş atölye kayıtları.
- **Sorulan:** Yok.
- **Eylemler:** Kaydol; Kaydı iptal et; Kaydı izle.
- **Durumlar:** Kontenjan dolu → bekleme listesi; çocuk hesabında yalnızca yaşına uygun atölyeler ve "velinize bilgi verilecek" notu.

## O-18 Küçük Kalemler
- Faz: Faz 2 · Dilim: 11 · Yol: `/kucuk-kalemler` · Tuval: `O18.dc.html`
- **Gösterilen:** 10 yaşından küçük çocukların eserleri: ad, rumuz, yaş; metin.
- **Sorulan:** Yok.
- **Eylemler:** Oku.
- **Durumlar:** Oy, yorum, sıralama ve paylaşım yoktur; okul ve şehir bilgisi gösterilmez.

S. Yazar Stüdyosu ekranları
