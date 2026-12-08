# Veli ve öğretmen (V) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `veli` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## V-01 Veli paneli
- Faz: Faz 1 temel; Faz 2 tam · Dilim: 6 · Yol: `/veli` · Tuval: `V01.dc.html`
- **Gösterilen:** Bağlı çocuk hesapları (rumuz, yaş grubu, hesap durumu); bekleyen onay talepleri; her çocuğun son etkinlik özeti.
- **Sorulan:** Yok.
- **Eylemler:** Çocuk → V-02; Onaylar → V-03; Çocuk adına veri talebi → H-14.
- **Durumlar:** Bağlı çocuk yoksa "davet bağlantısı bekleniyor" açıklaması.

## V-02 Çocuk etkinliği
- Faz: Faz 2 · Dilim: 11 · Yol: `/veli/[childId]` · Tuval: `V02.dc.html`
- **Gösterilen:** Çocuğun eserleri ve durumları; editör notları; aldığı ve yazdığı yorumlar; okuma süresi özeti; katıldığı atölyeler; yaptırımlar.
- **Sorulan:** Günlük süre üst sınırı; sessiz saatler; yorum yazma izni (açık ya da kapalı).
- **Eylemler:** Ayarları kaydet; Hesabı dondur; Onayı geri al.
- **Durumlar:** Onay geri alınırken yayımlanmış eserler için seçim: kalsın ya da kaldırılsın. Veli çocuğun taslağını görmez, yalnızca gönderilmiş metinleri görür (Varsayım).

## V-03 Onaylar
- Faz: Faz 1 · Dilim: 6 · Yol: `/veli/onaylar` · Tuval: `V03.dc.html`
- **Gösterilen:** Verilmiş onaylar ve tarihleri; bekleyen talepler: yeni sözleşme sürümü, antoloji izni, ödülde gerçek adın ilanı, atölye katılımı.
- **Sorulan:** Her talep için onay ya da ret*; ad ilanında ilan edilecek adın yazımı*.
- **Eylemler:** Onayla; Reddet; Onayı geri al.
- **Durumlar:** Son tarihi geçen talep "yanıtsız" sayılır ve varsayılan uygulanır (izin yok).

## V-04 Öğretmen: kurum doğrulama
- Faz: Faz 2 · Dilim: 11 · Yol: `/ogretmen/kurum` · Tuval: `V04.dc.html`
- **Gösterilen:** Doğrulamanın neden gerektiği; başvuru durumu.
- **Sorulan:** Okul* (arama ya da yeni ekleme: ad, şehir); görev*; kurum e-postası ya da görev belgesi*.
- **Eylemler:** Başvur.
- **Durumlar:** Beklemede; reddedildiyse gerekçe ve yeniden başvuru.

## V-05 Küçük Kalemler gönderimi
- Faz: Faz 2 · Dilim: 11 · Yol: `/ogretmen/gonderim` · Tuval: `V05.dc.html`
- **Gösterilen:** Kurallar: çocuğun adı, okulu ve şehri gösterilmez; eser yoruma ve oylamaya kapalı sergilenir; önceki gönderimler ve durumları.
- **Sorulan:** Çocuğun yaşı*; rumuz*; eser adı*; tür*; metin* (yazı ya da el yazısı fotoğrafının dökümü); velinin e-postası ya da telefonu* (öğretmen gönderiyorsa); "eser çocuğun kendi ürünüdür" beyanı*.
- **Eylemler:** Gönder; Toplu gönderim için yeni eser ekle.
- **Durumlar:** Veli onayı bekleniyor; denetimde; düzeltme istendi (öğretmene not); yayımlandı.

Y. Yayın paneli ekranları
