# Öneri: Ortak eser (senarist ve yönetmen)

Durum: **onaylandı (Hocam: "Önerilerle git")**, backend uygulandı: bkz. `docs/kararlar.md` "Ortak eser". Aşağıdaki sorular önerideki yanıtlarla kapandı. Kaynak: `docs/akislar/G.md` G2 son satır ("eser sahipliği birden çok hesaba paylaştırılır; şemaya ek tablo gerekir"), `docs/kararlar.md` Dilim 12 "Ortak eser".

## Bugünkü durum

`works.author_account_id` tek hesaptır. Senarist ile yönetmen şimdilik ayrı eser yazar. Oy (`votes`) bölüme, ödül (`awards`) esere bağlıdır; ikisi de tek yazarı varsayar. Gerçek ad rızası ve ödül teslimi hesap başınadır.

## Karar gereken sorular

1. Ortak eserde kaç kişi, hangi roller? 2. Ödülün (ve unvan ilerlemesinin) paylaşımı. 3. Oy ve çıkar çatışması. 4. Çocuklar ortak eser yazabilir mi?

## Seçenekler

| | Seçenek | Artı | Eksi |
|---|---|---|---|
| A | **Bugünkü hâl:** her kişi ayrı eser | Kod yok | Film senaryosu + video tek eser olamaz; ortak çalışma görünmez |
| B | **Katkıcılar tablosu:** bir eser, birden çok hesap, her birinin rolü ve payı | Ödül, rozet, rıza kişi başına doğru işler; mevcut oy ve sıralama değişmez | Katılım sınırı, çıkar çatışması, ödül dağıtımı kodu genişler |
| C | Yalnızca "ad geçen" katkıcı (pay yok, ödül ilk yazarda) | En az iş | Ödül ilk yazara kalır; ikinci kişi haksız kalabilir |

## Öneri: B, şu kurallarla

- **Sahiplik:** `works.author_account_id` "sorumlu yazar" olarak kalır (gönderen, sihirbazı açan). Diğerleri `work_contributors`'a yazılır. Okur görünümleri değişmez; imza satırında rumuzlar yan yana görünür.
- **Davet ve kabul:** sorumlu yazar davet eder; herkes kabul etmeden eser gönderilemez. Davet edilen kabulde ayrıca rumuz görünürlüğünü ve payını onaylar.
- **Pilot sınırı:** en çok 3 kişi; yalnızca 18 yaş üstü hesaplar. **Küçük Kalemler'de ortak eser yok** (çocuk verisi kuralı, karışık yaş sorunu). Genişletmek ayrı karar.
- **Roller:** `author`, `screenwriter`, `director`, `illustrator`. Rol, `crafts` dalıyla uyumlu olmalı (kişinin o dalda aday ya da üstü olması).
- **Katılım sınırı:** eser her katkıcının sezon sınırından (bir bölümlü + bir tek parça) sayılır. Şimdiki benzersiz dizin yalnızca `author_account_id` içindir; katkıcılar için tetikleyici eklenir.
- **Oy:** okur oyu esere/bölüme gider, değişmez. **Hiçbir katkıcı** esere oy veremez, yorum puanı veremez (mevcut kendi eseri kuralı katkıcılara genişler). Hakem çıkar çatışması katkıcıların hepsine göre denetlenir (`conflicts` kontrolü).
- **Puan ve sıralama:** eserin tek puanı vardır; kişilere bölünmez. Her katkıcıya eser tam sayılır (basamak ilerlemesi, "Tefrika Yazarı" rozeti).
- **Ödül payı:** pay baz puan (10000 = %100) olarak yazılır, varsayılan eşit bölüşüm. Paylar **gönderimde kilitlenir**; sonra yalnızca koordinatör, gerekçeyle ve `audit_log` kaydıyla değiştirir. Toplam 10000 olmalı (tetikleyici). Ödül kaydı (`awards`) esere kalır; kişi başına teslimat `award_recipients`'te.
- **Gerçek ad ve teslim:** her alıcı kendi gerçek ad rızasını (`consents`) verir; vermeyen ödülü adıyla ilan edilmez, rumuzla kalır; ödül yine de ona ait. Biri reddederse payı diğerlerine eşit dağıtılmaz; koordinatör karar verir (para ya da fiziksel ödül olabilir).
- **Ayrılma:** gönderimden önce katkıcı ayrılırsa eser taslağa döner ve yeniden onay gerekir. Gönderimden sonra ayrılamaz (düzeltme kaydı yeni kayıttır, değiştirilemez kuralı); eserin geri çekilmesi herkesin onayını ister, yoksa koordinatör.
- **Hesap silme:** katkı adı anonimleştirilir, pay ve kayıt saklanır (oy ve karar kayıtları gibi).
- **Anlaşmazlık:** şikâyet yolu (O-09) mevcut; ortak eser anlaşmazlığı koordinatöre gider.

## Göç taslağı (sonraki boş numara, bugün 0026: 0024 PR #27'de, 0025 medya taramasında)

```sql
CREATE TABLE work_contributors (
  work_id     uuid NOT NULL REFERENCES works (id),
  account_id  uuid NOT NULL REFERENCES accounts (id),
  role_code   text NOT NULL CHECK (role_code IN ('author','screenwriter','director','illustrator')),
  share_bp    smallint NOT NULL CHECK (share_bp BETWEEN 0 AND 10000),
  status      text NOT NULL DEFAULT 'invited' CHECK (status IN ('invited','accepted','declined','left')),
  invited_at  timestamptz NOT NULL DEFAULT now(),
  accepted_at timestamptz,
  shares_locked_at timestamptz,
  PRIMARY KEY (work_id, account_id)
);
-- Tetikleyiciler: (1) kabul edenlerin payı toplamı = 10000 olmadan gönderilemez,
-- (2) hesap 18 yaş üstü ve eser Küçük Kalemler değil, (3) en çok 3 katkıcı,
-- (4) katılım sınırı, (5) shares_locked_at doluyken pay değişmez (koordinatör hariç, audit_log).

CREATE TABLE award_recipients (
  award_id    uuid NOT NULL REFERENCES awards (id),
  account_id  uuid NOT NULL REFERENCES accounts (id),
  share_bp    smallint NOT NULL,
  public_name_consent_id uuid REFERENCES consents (id),
  delivery_status text NOT NULL DEFAULT 'pending'
    CHECK (delivery_status IN ('pending','contacted','delivered','declined')),
  PRIMARY KEY (award_id, account_id)
);
-- Tek yazarlı eserde ödül ilanında satır otomatik açılır; awards.delivery_status eski kayıtlar için kalır.
```

Okur tarafı: `reader_work_contributors` görünümü (yalnızca rumuz ve rol; 18 yaş üstü zaten). Kod işi: sözleşme, davet/kabul ekranı (S-01 sihirbazına bir adım, ekran kodu belgeye işlenmeli), ödül ilanı (Y-12/K-xx) alıcı satırları, çıkar çatışması genişlemesi. Tahmin: bir dilim değil, yarım dilim.

## Hocam'a sorular

1. B'yi onaylıyor musunuz; üst sınır 3 kişi ve yalnızca yetişkin pilotta yeterli mi?
2. Paylar eşit mi varsayılsın, yoksa sorumlu yazar önerip herkes mi onaylasın (önerim: öner + onayla)?
3. Biri gerçek ad rızasını vermezse ödül ne olsun (önerim: pay ona ait, ilan rumuzla)?
4. Eleştirmen yazısı (G4) ve ödül kartı ortak eserde herkesi anmalı mı (önerim: evet, rumuzlarla)?
