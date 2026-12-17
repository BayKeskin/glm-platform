# Öneri: Ortak kimlik ve açık arayüz (G5)

Durum: **onaylandı (Hocam: "Önerilerle git")**, backend uygulandı: bkz. `docs/kararlar.md` "Ortak kimlik" (öneriden sapmalar orada). Kaynak: `docs/akislar/G.md` G5, `docs/kaynak/mimari-plan.md` ("Ortak kimlik servisi… OpenID Connect"), `docs/kararlar.md` Dilim 12 "G5".

## Hedef

Kullanıcı Doğru Soru ya da haritalı okuma hesabıyla Tefrika'ya girer (tek oturum açma); bir uygulamada hesap kapanınca Tefrika ayrıca sorar; dış sistem yalnızca belgelenmiş arayüzden, kapsamı sınırlı anahtarla ve kullanıcı izniyle veri alır.

## Protokol seçenekleri

| | Seçenek | Artı | Eksi |
|---|---|---|---|
| 1 | **OpenID Connect** (Authorization Code + PKCE), Tefrika'dan ayrılan kimlik servisi | Standart; her uygulama kütüphaneyle bağlanır; mimari planda öngörülmüş | Ek servis işletmek gerekir |
| 2 | Kendi jetonumuz (özel protokol) | Hızlı başlar | Güvenlik açıklarının kaynağı olur; her karşı uygulama özel kod yazar |
| 3 | Hazır kimlik ürünü (Keycloak, Zitadel, Auth0) | Hazır yönetim, 2 adım, çok sayıda eklenti | Şifre özetleri ve yaş/veli modelimizi taşımak gerekir; kişisel veri üçüncü tarafta (Auth0) |

## Öneri

**Seçenek 1, uygulaması şöyle:**

- **Kimlik sağlayıcısı (IdP):** mevcut `identity` modülündeki hesap, 2 adımlı doğrulama, yaş ve veli mantığı korunur; üstüne sertifikalı açık kaynak `node-oidc-provider` ile OIDC uç noktaları (`/.well-known/openid-configuration`, JWKS, authorize, token, userinfo, end_session) eklenir. Önce aynı süreçte `apps/api` içinde modül, ikinci karşı uygulama bağlanırken ayrı dağıtım (`apps/identity`) olarak çıkarılır. Hesap veri modeli tek kalır, taşıma yok.
- **Karşı uygulamalar:** Doğru Soru ve haritalı okuma OIDC **istemcisi** (RP) olur; Tefrika'nın kendi web'i de aynı akışla iç istemci olur. Hangi uygulamanın IdP olacağı Hocam'ın kararı: öneri Tefrika hesapları esas olsun (en çok kişisel veri ve çocuk kuralı burada).
- **İmza ve jeton:** ES256, anahtar döndürme (JWKS, `kid`), kimlik jetonu 5 dk, erişim jetonu 10 dk, yenileme jetonu döner (kullanılınca değişir, tekrar kullanım tüm zinciri düşürür). Yalnızca `https`, kesin yönlendirme adresi eşleşmesi, `state` + `nonce` + PKCE zorunlu, örtük akış kapalı.
- **Çocuk verisi:** kapsamlar (scope) `openid`, `nickname` (rumuz), `age_band` (örn. `10-12`, `13-17`, `18+`), `email` (yalnızca 18 üstü ve izinle). **Gerçek ad, okul, şehir, doğum tarihi hiçbir kapsamda yok** (değişmez kural 4). 18 yaş altı hesaplar için üçüncü taraf istemciye jeton yalnızca veli onayıyla (`consents`) ve yalnızca `openid` + `nickname` + `age_band` verilir. Kullanıcı kimliği (`sub`) **istemciye özel** (pairwise) üretilir: uygulamalar arası kişi eşleştirmesi yapılamaz.
- **İzin akışı:** ilk girişte onay ekranı kapsamları sade dille sayar; onay `consents` kaydına (sürümlü metin) yazılır, kullanıcı hesap ayarından geri alabilir; geri alınca o istemcinin jetonları düşer. Tefrika'ya özgü onaylar (kullanım koşulları, yapay zekâ beyanı) ilk girişte ayrıca alınır; dış girişle hesap açan çocuk yaş sorusunu ve veli akışını (H-04…H-07) atlayamaz.
- **Diğer uygulamada hesap kapanması:** OIDC Back-Channel Logout + hesap silme olayı (imzalı `logout_token` ve `account_closed` olayı) alınır; Tefrika hesabı otomatik silinmez, kullanıcıya e-postayla "Tefrika hesabın sürsün mü?" sorulur, yanıt gelmezse 30 gün sonra askıya alınır (süre `regions` kuralı).
- **Hız ve kötüye kullanım:** authorize/token yolları Cloudflare hız sınırı listesine eklenir (`docs/canliya-cikis.md`). İstemci kaydı yalnızca Üstad eliyle (`audit_log`).

## Açık arayüz ve dış anahtarlar

İki ayrı yol:

1. **Kullanıcı verisi (kişisel):** anahtar değil, OAuth2 Authorization Code + kullanıcı izni. Dış sistem, kullanıcının verdiği kapsamla (`works:read_own`, `competition_record:read`) o kullanıcının verisini çeker. Doğru Soru aktarımı (K-16/F10) bu yola taşınır.
2. **Kişisel olmayan veri (kitap dizisi, yayımlanmış eser künyesi):** istemci kimlik bilgisiyle (client credentials) kapsamı sınırlı anahtar; yalnızca okur görünümlerinden (`ReaderView`), kişisel alan yok.

Anahtar kuralları: 256 bit rastgele, yalnızca özeti (SHA-256) saklanır, ilk 8 karakter önek olarak gösterilir; son kullanma ve iptal; anahtar başına hız sınırı ve kapsam listesi; her çağrı `audit_log`'a değil, ayrı `api_key_calls` sayacına (hacim) yazılır, kapsam ihlali denetim kaydına; döndürmede eski anahtar 7 gün çakışır.

## Göç taslağı (sonraki boş numara; ortak eser 0026'yı alırsa 0027)

```sql
CREATE TABLE oauth_clients (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  name          text NOT NULL,
  client_type   text NOT NULL CHECK (client_type IN ('web','native','service')),
  redirect_uris text[] NOT NULL DEFAULT '{}',
  allowed_scopes text[] NOT NULL,
  allows_minors boolean NOT NULL DEFAULT false,
  secret_hash   text,                 -- yalnızca gizli istemciler
  status        text NOT NULL DEFAULT 'active' CHECK (status IN ('active','suspended')),
  created_by    uuid NOT NULL REFERENCES accounts (id),
  created_at    timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE oauth_grants (            -- kullanıcı izni; consents kaydına bağlı
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id uuid NOT NULL REFERENCES accounts (id),
  client_id uuid NOT NULL REFERENCES oauth_clients (id),
  scopes text[] NOT NULL,
  consent_id uuid NOT NULL REFERENCES consents (id),
  pairwise_sub text NOT NULL,
  revoked_at timestamptz,
  UNIQUE (account_id, client_id)
);
CREATE TABLE api_keys (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  client_id uuid NOT NULL REFERENCES oauth_clients (id),
  prefix text NOT NULL, key_hash text NOT NULL UNIQUE,
  scopes text[] NOT NULL, expires_at timestamptz NOT NULL, revoked_at timestamptz
);
-- Jeton ve yenileme jetonu oturumu: oidc-provider için Redis ya da oauth_tokens tablosu (ayrı karar).
```

## Hocam'a sorular

1. Karşı uygulamalar kesin mi: Doğru Soru ve haritalı okuma; hangisi önce bağlansın? Teknolojileri (OIDC istemcisi yazılabilir mi)?
2. IdP Tefrika hesapları mı olsun (öneri), yoksa üç uygulama için bağımsız ortak servis mi?
3. 18 yaş altı için üçüncü taraf girişi pilotta kapalı mı olsun (öneri: **kapalı**, `allows_minors` varsayılan false)?
4. Hesap kapanışında 30 günlük askı süresi uygun mu?

## Sıra

Karar sonrası iki dilim: (a) IdP + Tefrika istemcisi + izin ekranı, (b) dış istemci kaydı, anahtarlar, aktarımın OAuth'a taşınması. Güvenlik gözden geçirmesi Opus ile.
