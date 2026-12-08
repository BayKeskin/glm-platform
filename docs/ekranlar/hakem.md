# Hakem paneli (J) ekranları
Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.
Tasarım: tuvalde `hakem` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).

## J-01 Çıkar çatışması beyanı
- Faz: Faz 1 · Dilim: 10 · Yol: `/hakem/beyan` · Tuval: `J01.dc.html`
- **Gösterilen:** Hakemlik etik kuralları: çıkar çatışması, gizlilik, tarafsızlık, katılımcılarla ilişki; değerlendirme ölçütleri ve ağırlıkları.
- **Sorulan:** Akrabalık, öğrencilik, iş ilişkisi ya da yakın arkadaşlık bulunan katılımcılar (rumuz ya da ad ile arama, neden*); "başka çatışmam yok" beyanı*; gizlilik taahhüdü*.
- **Eylemler:** İmzala → J-02.
- **Durumlar:** İmzalanmadan atama görünmez.

## J-02 Atanan eserler
- Faz: Faz 1 · Dilim: 10 · Yol: `/hakem` · Tuval: `J02.dc.html`
- **Gösterilen:** Eser listesi: kod numarası, tür, düzey, uzunluk, durum (başlanmadı, sürüyor, gönderildi), tur kapanış tarihi; ilerleme özeti.
- **Sorulan:** Yok.
- **Eylemler:** Eser → J-03.
- **Durumlar:** Yazar adı, rumuz, okur puanı, liste geçmişi ve yorumlar hiçbir yerde yoktur. Tur kapandıysa salt okunur.

## J-03 Eser okuma ve puanlama
- Faz: Faz 1 · Dilim: 10 · Yol: `/hakem/[blindCode]` · Tuval: `J03.dc.html`
- **Gösterilen:** Eserin tamamı (bütün bölümler art arda), ayet ve hadis alıntılarının eşleşme durumu; yanında puanlama formu ve ölçüt açıklamaları.
- **Sorulan:** Tema ile bağ* (%20), İçerik doğruluğu* (%20), Edebî değer* (%25), Özgünlük* (%20), Okura etkisi* (%15), her biri 0-100; "ciddi doğruluk hatası var" işareti ve açıklaması*; kısa gerekçe* (en az 50 karakter); "gerekçem yazara iletilebilir" işareti.
- **Eylemler:** Taslağı kaydet; Puanı gönder (kilitlenir); Çekil → J-04.
- **Durumlar:** Ağırlıklı toplam canlı gösterilir; gönderilen puan değiştirilemez (kilit açma koordinatörden); doğruluk hatası işaretlenince "eser ödül alamayacak" uyarısı.

## J-04 Çekilme
- Faz: Faz 1 · Dilim: 10 · Yol: `/hakem/[blindCode]/cekilme` · Tuval: `J04.dc.html`
- **Gösterilen:** Çekilmenin sonucu: eser başka hakeme atanır, kurula bildirilir.
- **Sorulan:** Neden*: eser sahibini tanıdım, uzmanlık alanım değil, süre, diğer; açıklama.
- **Eylemler:** Çekil; Vazgeç.
- **Durumlar:** Puan gönderildikten sonra çekilme koordinatör onayı ister.

## J-05 Final kurul ekranı
- Faz: Faz 1 · Dilim: 10 · Yol: `/hakem/final` · Tuval: `J05.dc.html`
- **Gösterilen:** Kategorinin kısa listesi (kodla); ön eleme puan ortalamaları; kurul üyelerinin puanları (kendi puanını verdikten sonra); puan farkı büyük olan eserler.
- **Sorulan:** J-03 ile aynı puanlama; kurul notu.
- **Eylemler:** Puanı gönder; Tutanağı onayla.
- **Durumlar:** İlkokul ve ortaokul düzeyinde pedagog üye puan vermeden tur kapanmaz; "ödüle değer eser yok" kararı seçeneği (oybirliğiyle).

K. Yönetim paneli ekranları
