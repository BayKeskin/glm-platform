// Ortak kimlik (G5) sınamaları: yetkilendirme kodu + PKCE akışı uçtan uca, istemciye özel kimlik, çocuk kuralları,
// bağlantı kaldırma, dış anahtarlar. Tohumlanmış geliştirme veritabanı ister; kendi kayıtlarını açar ve siler.
import assert from 'node:assert/strict';
import { createHash, randomBytes } from 'node:crypto';
import type { Server } from 'node:http';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import express from 'express';
import { createRemoteJWKSet, jwtVerify } from 'jose';
import { sql } from 'kysely';
import { config } from '../../../core/config';
import { NotifyService } from '../../notify/notify.service';
import { AdminBase } from '../../program/admin-base';
import { OidcService, pairwiseSub } from './oidc.service';
import { hashKey, OidcAdminService } from './oidc-admin.service';
import { OpenApiService } from './open-api.service';

const db = createDb(config.databaseUrl);
const oidc = new OidcService(db, new NotifyService(db));
const admin = new OidcAdminService(db, new AdminBase(db));
const open = new OpenApiService(db);

let server: Server;
let base = '';
const made: string[] = [];
const clients: string[] = [];
let n = 0;

async function account(pen: string, birth = '1985-01-01') {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: birth,
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
    })
    .returning(['id', 'email'])
    .executeTakeFirstOrThrow();
  const penName = `${pen}-${n}-${Date.now() % 100000}`;
  await db
    .insertInto('profiles')
    .values({
      account_id: a.id,
      pen_name: penName,
      content_languages: ['tr'],
      real_name: 'Gerçek Ad',
    })
    .execute();
  made.push(a.id);
  return { id: a.id, email: a.email as string, pen: penName };
}
async function client(o: { minors?: boolean; scopes?: string[] } = {}) {
  const creator = made[0] as string;
  const c = await db
    .insertInto('oauth_clients')
    .values({
      name: 'Sınama uygulaması',
      client_type: 'native',
      redirect_uris: ['http://localhost:9/cb'],
      allowed_scopes: o.scopes ?? [
        'openid',
        'nickname',
        'email',
        'age_band',
        'competition_record:read',
      ],
      allows_minors: o.minors ?? false,
      created_by: creator,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  clients.push(c.id);
  return c.id;
}

/** Tarayıcının çerez kavanozu: her yanıtın Set-Cookie değerleri sonraki isteklere eklenir. */
class Jar {
  private c = new Map<string, string>();
  add(r: Response) {
    for (const line of r.headers.getSetCookie()) {
      const [kv = ''] = line.split(';');
      const i = kv.indexOf('=');
      const name = kv.slice(0, i).trim();
      const val = kv.slice(i + 1).trim();
      if (val) this.c.set(name, val);
      else this.c.delete(name);
    }
  }
  get header() {
    return [...this.c].map(([k, v]) => `${k}=${v}`).join('; ');
  }
}

before(async () => {
  config.oidcIssuer = 'http://localhost:0/oidc';
  const app = express();
  app.use(express.json());
  // Web sayfasının yaptığı gibi: oturum açmış kullanıcının kimliği ve tarayıcı çerezleri bu uçlara gelir
  const acct = (req: express.Request) => String(req.headers['x-account']);
  app.get('/etkilesim', async (req, res) => {
    try {
      res.json(await oidc.interaction(acct(req), req, res));
    } catch (e) {
      res.status(500).json({ error: String(e) });
    }
  });
  app.post('/etkilesim/confirm', async (req, res) => {
    res.json(await oidc.confirm(acct(req), req, res));
  });
  server = await new Promise<Server>((resolve) => {
    const s = express()
      .use(app)
      .listen(0, () => resolve(s));
  });
  const port = (server.address() as { port: number }).port;
  base = `http://localhost:${port}`;
  config.oidcIssuer = `${base}/oidc`;
  // Sağlayıcıyı ana uygulamaya, üretimdeki gibi /oidc altına bağla
  server.removeAllListeners('request');
  const root = express();
  root.use('/oidc', await oidc.callback());
  root.use(app);
  server.on('request', root);
  made.push((await account('kurucu')).id);
});

after(async () => {
  if (made.length) {
    const ids = sql`(${sql.join(made)})`;
    await sql`DELETE FROM notifications WHERE account_id IN ${ids}`.execute(db);
    await sql`DELETE FROM staff_roles WHERE account_id IN ${ids}`.execute(db);
  }
  if (clients.length) {
    const cs = sql`(${sql.join(clients)})`;
    await sql`DELETE FROM oidc_store`.execute(db);
    await sql`DELETE FROM api_key_usage WHERE key_id IN (SELECT id FROM api_keys WHERE client_id IN ${cs})`.execute(
      db,
    );
    await sql`DELETE FROM api_keys WHERE client_id IN ${cs}`.execute(db);
    await sql`DELETE FROM oauth_grants WHERE client_id IN ${cs}`.execute(db);
    await sql`DELETE FROM oauth_clients WHERE id IN ${cs}`.execute(db);
  }
  if (made.length) {
    const ids = sql`(${sql.join(made)})`;
    await sql`DELETE FROM accounts WHERE id IN ${ids}`.execute(db);
  }
  await new Promise((r) => server.close(r));
  await db.destroy();
});

const code = async (p: Promise<unknown>) => {
  try {
    await p;
    return null;
  } catch (e) {
    if (e instanceof HttpException)
      return (e.getResponse() as { code?: string }).code ?? e.getStatus();
    throw e;
  }
};

/** Yetkilendirme kodu akışı: authorize → etkileşim → izin → kod. İzin sonrası yönlendirme adresini döner. */
async function authorize(accountId: string, clientId: string, scope: string) {
  const verifier = randomBytes(32).toString('base64url');
  const challenge = createHash('sha256').update(verifier).digest('base64url');
  const q = new URLSearchParams({
    client_id: clientId,
    response_type: 'code',
    redirect_uri: 'http://localhost:9/cb',
    scope,
    state: 'dur',
    code_challenge: challenge,
    code_challenge_method: 'S256',
  });
  const jar = new Jar();
  let r = await fetch(`${base}/oidc/auth?${q}`, { redirect: 'manual' });
  jar.add(r);
  assert.equal(r.status, 303, await r.clone().text());
  const view = await fetch(`${base}/etkilesim`, {
    headers: { 'x-account': accountId, cookie: jar.header },
  });
  jar.add(view);
  const v = (await view.json()) as {
    prompt: string;
    blocked: string | null;
    scopes: { scope: string }[];
    clientName: string;
  };
  const conf = await fetch(`${base}/etkilesim/confirm`, {
    method: 'POST',
    headers: { 'x-account': accountId, cookie: jar.header, 'content-type': 'application/json' },
    body: JSON.stringify({ consent: true }),
  });
  jar.add(conf);
  const { redirectTo } = (await conf.json()) as { redirectTo: string };
  let next = redirectTo;
  for (let i = 0; i < 6 && next && !next.startsWith('http://localhost:9/cb'); i++) {
    r = await fetch(next.startsWith('http') ? next : `${base}${next}`, {
      redirect: 'manual',
      headers: { cookie: jar.header },
    });
    jar.add(r);
    next = r.headers.get('location') ?? '';
  }
  assert.ok(next, `yönlendirme zinciri koptu: ${redirectTo}`);
  return { verifier, view: v, final: new URL(next) };
}
async function tokens(clientId: string, a: { verifier: string; final: URL }) {
  const r = await fetch(`${base}/oidc/token`, {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      grant_type: 'authorization_code',
      code: a.final.searchParams.get('code') ?? '',
      redirect_uri: 'http://localhost:9/cb',
      client_id: clientId,
      code_verifier: a.verifier,
    }),
  });
  return { status: r.status, body: (await r.json()) as Record<string, string> };
}

test('kimlik: kod + PKCE ile giriş; kimlik jetonu imzalı, sub istemciye özel, gerçek ad hiç yok', async () => {
  const me = await account('okur');
  const c1 = await client();
  const c2 = await client();
  const a = await authorize(me.id, c1, 'openid nickname email age_band');
  assert.equal(a.view.prompt, 'login');
  assert.equal(a.view.blocked, null);
  assert.deepEqual(a.view.scopes.map((s) => s.scope).sort(), [
    'age_band',
    'email',
    'nickname',
    'openid',
  ]);
  assert.equal(a.final.searchParams.get('state'), 'dur');
  const t = await tokens(c1, a);
  assert.equal(t.status, 200, JSON.stringify(t.body));
  // İmza JWKS ile doğrulanır
  const jwks = createRemoteJWKSet(new URL(`${base}/oidc/jwks`));
  const { payload, protectedHeader } = await jwtVerify(t.body.id_token as string, jwks, {
    issuer: config.oidcIssuer,
    audience: c1,
  });
  assert.equal(protectedHeader.alg, 'ES256');
  assert.equal(payload.sub, pairwiseSub(c1, me.id));
  assert.notEqual(payload.sub, me.id);
  assert.equal(JSON.stringify(payload).includes('Gerçek Ad'), false);
  // Talepler userinfo'dan gelir (kimlik jetonu yalnızca kimliği taşır)
  const ui = (await (
    await fetch(`${base}/oidc/me`, { headers: { authorization: `Bearer ${t.body.access_token}` } })
  ).json()) as Record<string, unknown>;
  assert.equal(ui.sub, pairwiseSub(c1, me.id));
  assert.equal(ui.nickname, me.pen);
  assert.equal(ui.age_band, '18+');
  assert.equal(ui.email, me.email);
  assert.equal(ui.real_name, undefined);
  assert.equal(JSON.stringify(ui).includes('Gerçek Ad'), false);
  // İkinci istemcide aynı kişi başka kimlikle görünür: uygulamalar arası eşleştirme yok
  assert.notEqual(pairwiseSub(c1, me.id), pairwiseSub(c2, me.id));
  // Bağlı uygulamalar: listelenir, kaldırılınca jeton düşer
  const list = await oidc.connections(me.id);
  assert.equal(list.connections.length, 1);
  assert.equal((await oidc.bearer(`Bearer ${t.body.access_token}`)).accountId, me.id);
  await oidc.revoke(me.id, c1);
  assert.equal(await code(oidc.bearer(`Bearer ${t.body.access_token}`)), 'invalid_token');
  assert.equal((await oidc.connections(me.id)).connections.length, 0);
  // Aynı kod ikinci kez kullanılamaz (yeniden kullanım jetonları da düşürür)
  const again = await authorize(me.id, c1, 'openid');
  const first = await tokens(c1, again);
  assert.equal(first.status, 200);
  assert.equal((await tokens(c1, again)).status, 400);
  assert.equal(await code(oidc.bearer(`Bearer ${first.body.access_token}`)), 'invalid_token');
});

test('kimlik: PKCE olmadan ve kayıtsız yönlendirme adresiyle yetkilendirme reddedilir', async () => {
  const c = await client();
  const noPkce = await fetch(
    `${base}/oidc/auth?${new URLSearchParams({ client_id: c, response_type: 'code', redirect_uri: 'http://localhost:9/cb', scope: 'openid' })}`,
    { redirect: 'manual' },
  );
  // Hata yönlendirme adresine (kayıtlı) error=invalid_request olarak döner
  assert.match(noPkce.headers.get('location') ?? '', /error=invalid_request/);
  const badUri = await fetch(
    `${base}/oidc/auth?${new URLSearchParams({ client_id: c, response_type: 'code', redirect_uri: 'http://evil.example/cb', scope: 'openid', code_challenge: 'x'.repeat(43), code_challenge_method: 'S256' })}`,
    { redirect: 'manual' },
  );
  assert.equal(badUri.status, 400);
  assert.equal(badUri.headers.get('location'), null);
});

test('kimlik: çocuk hesabı varsayılan kapalı; izinli istemcide yalnızca onaylı veliyle ve en az kapsamla', async () => {
  const kid = await account('cocuk', '2014-03-03');
  const closed = await client();
  const a = await authorize(kid.id, closed, 'openid nickname email age_band');
  assert.equal(a.view.blocked, 'minors_closed');
  assert.equal(a.final.searchParams.get('error'), 'access_denied');
  // İzinli istemci ama onaylı veli yok
  const allowed = await client({ minors: true });
  const b = await authorize(kid.id, allowed, 'openid nickname email age_band');
  assert.equal(b.view.blocked, 'guardian_needed');
  // Onaylı veli bağıyla: e-posta ve kayıt kapsamı verilmez
  const parent = await account('veli');
  await db
    .insertInto('guardian_links')
    .values({
      child_account_id: kid.id,
      guardian_account_id: parent.id,
      guardian_contact: parent.email,
      status: 'approved',
      token_hash: 'x'.repeat(8),
      expires_at: new Date(Date.now() + 86_400_000),
    })
    .execute();
  const ok = await authorize(
    kid.id,
    allowed,
    'openid nickname email age_band competition_record:read',
  );
  assert.equal(ok.view.blocked, null);
  assert.deepEqual(ok.view.scopes.map((s) => s.scope).sort(), ['age_band', 'nickname', 'openid']);
  const t = await tokens(allowed, ok);
  assert.equal(t.status, 200, JSON.stringify(t.body));
  const ui = (await (
    await fetch(`${base}/oidc/me`, { headers: { authorization: `Bearer ${t.body.access_token}` } })
  ).json()) as Record<string, unknown>;
  assert.equal(ui.age_band, '10-12');
  assert.equal(ui.email, undefined);
  assert.equal(ui.nickname, kid.pen);
  // Kaynak ucu: çocuğun yarışma kaydı hiçbir koşulda verilmez
  assert.equal(await code(open.competitionRecord(kid.id)), 'minor');
});

test('kimlik: yarışma kaydı yalnızca kapsamlı jetonla ve yalnızca yetişkine; eser içeriği yok', async () => {
  const me = await account('yazar');
  await db
    .insertInto('works')
    .values({
      author_account_id: me.id,
      genre_code: 'story',
      level_code: 'adult',
      section: 'everyone',
      language_code: 'tr',
      is_serial: false,
      title: 'Kayıtlı eser',
      status: 'active',
      is_noncompeting: true,
    })
    .execute();
  const c = await client();
  const a = await authorize(me.id, c, 'openid competition_record:read');
  const t = await tokens(c, a);
  const rec = await open.competitionRecord(
    (await oidc.bearer(`Bearer ${t.body.access_token}`)).accountId,
  );
  assert.deepEqual(
    rec.works.map((w) => w.title),
    ['Kayıtlı eser'],
  );
  assert.deepEqual(Object.keys(rec.works[0] ?? {}).sort(), [
    'genre',
    'seasonYear',
    'status',
    'title',
    'workId',
  ]);
  const narrow = await authorize(me.id, c, 'openid');
  const t2 = await tokens(c, narrow);
  assert.equal(
    (await oidc.bearer(`Bearer ${t2.body.access_token}`)).scopes.includes(
      'competition_record:read',
    ),
    false,
  );
  await db.deleteFrom('works').where('author_account_id', '=', me.id).execute();
});

test('kimlik: dış anahtarlar yalnızca Üstad üretir; özet saklanır, kapsam ve iptal denetlenir', async () => {
  const boss = (await account('ustad')).id;
  const plain = (await account('sade')).id;
  await db.insertInto('staff_roles').values({ account_id: boss, role: 'ustad' }).execute();
  assert.equal(
    await code(
      admin.create(plain, {
        name: 'X',
        type: 'service',
        redirectUris: [],
        scopes: ['openid'],
        allowsMinors: false,
      }),
    ),
    403,
  );
  assert.equal(
    await code(
      admin.create(boss, {
        name: 'Kötü',
        type: 'web',
        redirectUris: ['http://evil.example/cb'],
        scopes: ['openid'],
        allowsMinors: false,
      }),
    ),
    'redirect_uris',
  );
  const created = await admin.create(boss, {
    name: 'Doğru Soru (sınama)',
    type: 'service',
    redirectUris: [],
    scopes: ['openid'],
    allowsMinors: false,
  });
  clients.push(created.id);
  const k = await admin.createKey(boss, created.id, { scopes: ['catalog:read'], days: 30 });
  assert.match(k.key, /^qlk_/);
  const stored = await db
    .selectFrom('api_keys')
    .selectAll()
    .where('id', '=', k.id)
    .executeTakeFirstOrThrow();
  assert.equal(stored.key_hash, hashKey(k.key));
  assert.equal(JSON.stringify(stored).includes(k.key), false);
  // Geçerli anahtar: katalog (kişisel veri yok)
  await admin.authKey(`Bearer ${k.key}`, 'catalog:read');
  const cat = await open.catalog({ limit: 5 });
  for (const w of cat.works)
    assert.deepEqual(Object.keys(w).sort(), [
      'genre',
      'language',
      'parts',
      'penName',
      'status',
      'title',
      'workId',
    ]);
  // Kapsam dışı ve geçersiz
  assert.equal(await code(admin.authKey(`Bearer ${k.key}`, 'connections:close')), 'scope');
  assert.equal(
    await code(admin.authKey('Bearer qlk_yanlis_yanlis_yanlis_yanlis', 'catalog:read')),
    'invalid_key',
  );
  assert.equal(await code(admin.authKey(undefined, 'catalog:read')), 'invalid_key');
  const viol = await db
    .selectFrom('audit_log')
    .select('id')
    .where('action', '=', 'api_key.scope_violation')
    .where('subject_id', '=', k.id)
    .execute();
  assert.equal(viol.length, 1);
  // Askıya alma jetonları ve anahtarı düşürür; iptal anında geçersiz
  await admin.setStatus(boss, created.id, { status: 'suspended', reason: 'Sınama askıya alma' });
  assert.equal(await code(admin.authKey(`Bearer ${k.key}`, 'catalog:read')), 'invalid_key');
  await admin.setStatus(boss, created.id, { status: 'active', reason: 'Sınama etkinleştirme' });
  await admin.authKey(`Bearer ${k.key}`, 'catalog:read');
  await admin.revokeKey(boss, k.id);
  assert.equal(await code(admin.authKey(`Bearer ${k.key}`, 'catalog:read')), 'invalid_key');
  const logged = await db
    .selectFrom('audit_log')
    .select('action')
    .where('actor_account_id', '=', boss)
    .execute();
  assert.ok(
    ['oauth_client.create', 'api_key.create', 'api_key.revoke'].every((a) =>
      logged.some((l) => l.action === a),
    ),
  );
});

test('kimlik: karşı uygulamada hesap kapanınca bağlantı kalkar, qLm hesabı sürer, kullanıcı bilgilendirilir', async () => {
  const me = await account('kapanan');
  const boss = (await account('ustad2')).id;
  await db.insertInto('staff_roles').values({ account_id: boss, role: 'ustad' }).execute();
  const svc = await admin.create(boss, {
    name: 'Haritalı okuma',
    type: 'service',
    redirectUris: [],
    scopes: ['openid'],
    allowsMinors: false,
  });
  clients.push(svc.id);
  // Aynı istemciye (native) bağlanmış kullanıcı: bağ için native istemci kullan
  const c = await client();
  await authorize(me.id, c, 'openid nickname');
  const sub = pairwiseSub(c, me.id);
  await oidc.connectionClosed(c, sub);
  assert.equal((await oidc.connections(me.id)).connections.length, 0);
  const acc = await db
    .selectFrom('accounts')
    .select('status')
    .where('id', '=', me.id)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'active');
  const note = await db
    .selectFrom('notifications')
    .select('kind')
    .where('account_id', '=', me.id)
    .execute();
  assert.ok(note.some((x) => x.kind === 'connection'));
  // Bilinmeyen kimlik sessizce yok sayılır (kimlik sızdırmaz)
  await oidc.connectionClosed(c, 'yok'.repeat(5));
});
