# Sistem genelinde hata ve istisna senaryoları

Bu durumlar her akışta ortaya çıkabilir; tek tek akışlarda tekrarlanmamıştır.

| Durum | Sistem ne yapar |
|---|---|
| Oturum süresi doldu | Kullanıcı girişe yönlendirilir; yarım kalan form ve taslak korunur |
| Yetkisiz erişim (bağlantıyı elle yazma) | "Bulunamadı" gösterilir; içeriğin varlığı açık edilmez. Görevli hesaplarda denetim kaydına düşer |
| Aynı işlem iki kez gönderildi (çift tıklama, ağ tekrarı) | Her yazma işlemi tekil anahtar taşır; ikincisi yok sayılır |
| İki kişi aynı kaydı aynı anda değiştiriyor | İkinci kayıt reddedilir, güncel durum gösterilir (editör kilidi, kurul oyu, sezon ayarı) |
| Bağlantı yok | Okuyucu: indirilen içerik okunur. Stüdyo: taslak cihazda saklanır. Paneller: yalnızca çevrimiçi çalışır |
| Sunucu hatası | Anlaşılır hata iletisi ve olay numarası; kullanıcının yazdığı metin kaybolmaz |
| Planlı bakım | Önceden duyuru; yazım döneminde bakım süresi gün kaçırma sayılmaz |
| Uzun kesinti | Koordinatör etkilenen günleri "sayılmayan gün" olarak işaretler; üç gün kuralı ve süreklilik puanı buna göre hesaplanır |
| Yapay zekâ sağlayıcısı kesintisi | Gönderimler "taranmadı" işaretiyle editöre gider; yorumlar moderatör onayına düşer |
| Bildirim gönderilemedi | Yeniden denenir; uygulama içi bildirim her zaman yazılır |
| CDN eski içerik gösteriyor | Yayından kaldırma ve düzeltmede önbellek hemen temizlenir |
| Hız sınırı aşıldı | Kısa süreli engel ve bekleme süresi bilgisi; şüpheli ise hile işareti |
| Desteklenmeyen eski uygulama sürümü | Güncelleme istenir; okuma sürer, gönderim ve oy kapalıdır |
| Saat dilimi farkı | Kullanıcıya her tarih kendi saatinde, "program saati" notuyla gösterilir |
| Yaz saati geçişi ve gün sınırı | Gün, programın saat dilimindeki takvim günüdür; 23 ya da 25 saatlik gün olağan sayılır |
| Kullanıcı yaş sınırını geçti (10, 14, 18) | Haklar doğum gününde kendiliğinden güncellenir; kullanıcıya ve veliye bildirilir |
| Görevli hesabı ele geçirildi şüphesi | Koordinatör hesabı dondurur; son işlemleri denetim kaydından incelenir, gerekirse geri alınır |
| Veri ihlali şüphesi | Olay planı: erişimin kesilmesi, kapsamın belirlenmesi, yasal bildirim süreleri; hukuk sorumlusu yürütür |
| Geri yükleme gerekti | Zamana dönük kurtarma; kurtarma noktası ile olay arasındaki gönderimler için yazarlara bildirim |
