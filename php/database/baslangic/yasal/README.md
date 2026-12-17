# Taslak yasal metinler (hukuk onayı gerekir)

Bu klasördeki metinler **taslaktır**. Hukuk ekibinin incelemesi ve onayı olmadan yayımlanmaz.

- Kurulum (`/kurulum` ya da `php artisan qlm:baslangic`) bu dosyaları `legal_drafts` tablosuna **taslak** olarak yazar; kullanıcı hiçbirini görmez.
- Hukuk sorumlusu (`legal_officer` rolü) metni K-17 ekranında düzenler ve yayımlar. Yayımlanan sürüm `legal_documents`'a geçer ve bir daha değişmez.
- Başlıkta `[TASLAK]` ya da metinde `[[...]]` yer tutucusu kaldıkça API yayımlamayı reddeder (`legal_draft_unfinished`). Yer tutucular: veri sorumlusunun unvanı, adresi, KEP adresi, başvuru e-postası, barındırma ülkesi, e-posta/SMS sağlayıcısı, saklama süreleri.
- Kayıt ekranı (H-09) yalnızca yürürlükteki `terms` ve `privacy_notice` metinlerini gösterir; bölge (`regions.is_open`) hukuk incelemesi tarihi girilmeden açılamaz. Yani metinler yayımlanmadan kimse kayıt olamaz.

Biçim: dosyanın başında `---` arasında `kind`, `version`, `title`; altında düz metin. Paragraflar boş satırla ayrılır; **ilk paragraf** kayıt ekranında özet olarak gösterilir.

## Hukuk ekibi için denetim listesi

1. Veri sorumlusu kimliği, adres, KEP, başvuru kanalı (KVKK md. 10, 13).
2. Yurt dışına aktarım (KVKK md. 9, 7499 sayılı Kanun değişikliği sonrası): Cloudflare (ağ, güvenlik, dosya deposu), yapay zekâ sağlayıcısı (ön tarama; kişisel veri ayıklanarak eser metni), e-posta/SMS sağlayıcısı, barındırma. Standart sözleşmelerin imzalanıp Kurul'a bildirimi.
3. VERBİS kaydı gerekip gerekmediği.
4. Kişisel veri saklama ve imha politikası; metindeki süreler bununla aynı olmalı.
5. 18 yaş altı: veli onayı biçimi (yetişkin hesabıyla doğrulama), çocuk verisinin en aza indirilmesi, gerçek adın hiçbir yanıtta dönmemesi.
6. Yarışma şartnamesi ve yayın izni: telif, ödül vergisi, antoloji izni ayrı.
7. Tüketici mevzuatı ve 5651 sayılı Kanun (yer sağlayıcı yükümlülükleri, şikâyet ve kaldırma süreci).
