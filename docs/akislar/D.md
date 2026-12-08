# D. Okuyucu akışları

## D1. Keşif (Faz 1)

Ekranlar: O-01, O-02, O-03, O-04, O-10, O-16. Tablolar: reader_parts, daily_lists, categories, themes.

1. Okur ana sayfayı açar: tema, Günün İlk 10'u, Yeni Eserler, Okurların Keşfi, rastgele öneriler (O-01).
2. Tür ve düzey seçerek kategori sayfasına geçer (O-03) ya da arama yapar (O-10).
3. Bir esere girer (O-05).

| Durum | Sistem ne yapar |
|---|---|
| Giriş yapmamış ziyaretçi | Yetişkin düzeyi dışındaki yayımlanmış eserleri okuyabilir (Varsayım); oy, yorum, takip için hesap istenir. Okuması listeye sayılmaz |
| Kategoride onaylanmış eser yok | Boş durum metni: "Henüz onaylanmış hikâye bulunmamaktadır." (türe göre uyarlanır) ve varsa yazım dönemi tarihi |
| Sezon henüz ilan edilmedi | Ana sayfada arşiv ve duyuru gösterilir |
| Çocuk hesabı | Yaşına kapalı düzeyler listelenmez ve aranamaz; doğrudan bağlantıyla da açılmaz |
| İlkokul düzeyi | Çocuk hesabı olamayacağı için bu sayfalar veli ve öğretmen hesabına "birlikte okuyun" notuyla sunulur |
| Çocuk kategorilerinde sıralama | Tam liste gösterilmez; yalnızca ilk 3 eser rumuzla |
| Okurun içerik dillerinde eser yok | Diğer dillerdeki eserler ayrı başlık altında önerilir |
| Günün listesi henüz hesaplanmadı | Bir önceki günün listesi tarihiyle gösterilir |
| Engellenen kullanıcının eseri | Eser görünür (engelleme yalnızca yorumları gizler) |

## D2. Okuma ve okuma doğrulaması (Faz 1; çevrimdışı ve sesli okuma Faz 2)

Ekranlar: O-05 → O-06. Tablolar: reading_progress, reader_daily_activity; ham olaylar analitik depoda.

1. Okur bölümü açar; kaldığı yerden devam eder (O-06).
2. Uygulama etkin süreyi ve kaydırma derinliğini aralıklarla sunucuya bildirir.
3. Sunucu, bölüm uzunluğuna göre makul süre ve sona ulaşma koşulu sağlanınca okumayı "doğrulanmış" sayar.
4. Bölüm sonunda oy formu ve yorumlar açılır.

| Durum | Sistem ne yapar |
|---|---|
| Okur sona hızla kaydırdı | Okuma doğrulanmaz; oy formu kapalı kalır, "oy vermek için bölümü okuyun" notu |
| Sekme arka planda ya da ekran kapalı | Süre sayılmaz |
| Okuma birkaç oturumda tamamlandı | Süreler toplanır |
| Bölüm okunurken yayından kaldırıldı | Okur bilgilendirilir; okuma kaydı geçersizdir |
| Bölüm okunurken yazım düzeltmesi yayımlandı | Okur yeni sürümü görür; okuma kaydı korunur |
| Önceki bölümü okumadan sonraki bölüm | Okunabilir; "devam" bileşeninde sayılmaz |
| Çevrimdışı okuma (Faz 2) | Olaylar cihazda birikir, bağlantı gelince gönderilir. Cihaz saati tutarsızsa okuma doğrulanmaz |
| Aynı hesap iki cihazda aynı anda | Tek okuma sayılır |
| Yazar kendi eserini okur | Sayılmaz, oy veremez |
| Görevli (editör, hakem) okur | Okuyabilir; hakemin o sezon yarışan esere oyu ve yorumu kapalıdır |
| Çocuk hesabında günlük süre üst sınırı doldu | Nazik bir mola ekranı; veli ayarından değiştirilebilir |

## D3. Oy verme (Faz 1)

Ekranlar: O-07. Tablolar: votes, fraud_flags, account_badges.

1. Okuma doğrulandıktan sonra üç soru gösterilir.
2. Okur yanıtlar ve gönderir. Oyun ağırlığı o anda sabitlenir.

| Durum | Sistem ne yapar |
|---|---|
| Hesap doğrulanmamış | Oy kapalı; doğrulamaya yönlendirilir |
| Yaş 10-13 | Üç soru yerine tek "beğendim" düğmesi; sınırlı ağırlık |
| İlkokul düzeyi eser | Yalnızca veli ve öğretmen hesapları oy verir |
| Tek parça türde kategori başına 10 eser sınırı doldu | Oy kapalı; okur önceki oylarından birini geri alabilir |
| Okur oyunu değiştirmek ister | 24 saat içinde değiştirebilir (Varsayım); sonrasında sabit |
| Bölüm ya da eser yayından kalktı | Oylar hesap dışı kalır, silinmez |
| Eser yarışma dışı | Oy verilebilir, yazara gösterilir; listeye ve ödüle sayılmaz |
| Okur dönemi bitti | Oy formu kapanır; "oylama sona erdi" notu |
| Şüpheli örüntü (çok kısa sürede çok oy, aynı cihazdan çok hesap) | Oy kabul edilir ama "şüpheli" işaretlenir (E2); okura bir şey gösterilmez |
| Yorum hakkı kaldırılmış okur | Oy verebilir |
| Askıdaki hesap | Oy veremez |

## D4. Yorum yazma (Faz 1)

Ekranlar: O-08. Tablolar: comments.

1. Okur iki alanlı formu doldurur: "Beğendiğim yön", "Geliştirilebilecek yön" (en az biri).
2. Yorum C9 akışına girer.

| Durum | Sistem ne yapar |
|---|---|
| Bölüm okunmamış | Yorum formu kapalı |
| Yaş 10-13 | Yorum yazabilir (Varsayım); her zaman ön denetimli |
| Yorum beklemede | Yalnızca yazana "onay bekliyor" etiketiyle görünür |
| Aynı bölüme ikinci yorum | Bir okur bir bölüme bir yorum; düzenleyebilir (düzenleme yeniden denetlenir) |
| Okur yorumunu siler | Hemen kalkar; yazarın yanıtı da gizlenir |
| Küçük Kalemler eseri | Yorum ve oy kapalı |
| Çocuğun eserine yetişkin yorumu | Ön denetimli; formda yaşa uygun dil hatırlatması |

## D5. Şikâyet ve engelleme (Faz 1)

Ekranlar: O-09. Tablolar: reports, account_blocks.

| Durum | Sistem ne yapar |
|---|---|
| Okur bölümü, yorumu ya da profili şikâyet eder | Neden seçer, isterse açıklama yazar; C6 akışı |
| Aynı içeriği ikinci kez şikâyet | Kabul edilmez; önceki şikâyetin durumu gösterilir |
| Okur bir kullanıcıyı engeller | O kullanıcının yorumları okura gösterilmez; karşı tarafa bildirilmez |
| Yazar kendi eserine yorum yapanı engeller | Yorum yazar için gizlenir ama yayında kalır; kaldırılması için şikâyet gerekir |

## D6. Takip ve bildirim (Faz 1)

Ekranlar: O-05, O-11, O-13, H-13. Tablolar: follows, reading_list_items, notifications.

| Durum | Sistem ne yapar |
|---|---|
| Okur eseri takip eder | Yeni bölüm yayımlanınca bildirim alır |
| Sessiz saatler | Bildirim sabaha ertelenir |
| Çocuk hesabında günlük bildirim sınırı doldu | Kalan bildirimler uygulama içinde birikir |
| Takip edilen eser tamamlandı, geri çekildi ya da kaldırıldı | Tek bir bilgi bildirimi; takip kapanır |
| Bildirim izni cihazda kapalı | Uygulama içi bildirim merkezi kullanılır |
| Çok takipçili eser | Bildirimler kuyruktan kademeli gönderilir |

## D7. Düzenli okur rozetleri (Faz 2)

Ekranlar: O-14. Tablolar: reader_daily_activity, badges, account_badges.

| Durum | Sistem ne yapar |
|---|---|
| Okur gün içinde en az belirlenen süre okudu | Gün sayılır |
| Gereken gün sayısına ulaştı | Rozet kazanır; sonraki oylarının ağırlığı artar. Geçmiş oylar değişmez |
| Bir gün kaçırdı | Seri sıfırlanmaz, kazanılmış rozet kalır (Varsayım: toplam gün sayılır, kesintisiz seri aranmaz; çocuklarda baskıyı azaltır) |
| Sayılan süre yalnızca uygulamayı açık tutmak | Sayılmaz; doğrulanmış okuma süresi esas alınır |
| Hesap hile nedeniyle yaptırım aldı | Rozet ağırlığı sıfırlanır |
| Yeni sezon | Rozetler sezonluktur; sıfırdan başlar |

## D8. Atölyeye katılım (Faz 2)

Ekranlar: O-17. Tablolar: workshops, workshop_registrations.

| Durum | Sistem ne yapar |
|---|---|
| Kullanıcı kaydolur | Katılım bağlantısı ve hatırlatma alır |
| Kontenjan dolu | Bekleme listesi; kayıt sonradan izlenebilir |
| Çocuk hesabı | Yalnızca yaş aralığına uygun, grup hâlindeki ve kayda alınan atölyeler görünür; veliye bilgi gider |
| Atölye iptal | Kayıtlılara bildirim |
