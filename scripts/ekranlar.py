# Kullanım: python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .
# Ekranlar sekmesinden docs/ekranlar.json, docs/ekranlar/*.md ve packages/contracts/src/screens.ts üretir.
import re, json, sys
src = open(sys.argv[1]).read()
ROUTES = {
 'H-01':'/hos-geldiniz','H-02':'/kayit','H-03':'/kayit/dogrulama','H-04':'/kayit/yas','H-05':'/kayit/veli','H-06':'/kayit/veli-bekleniyor',
 'H-07':'/veli-onayi/[token]','H-08':'/kayit/profil','H-09':'/kayit/sozlesme','H-10':'/giris','H-11':'/sifre',
 'H-12':'/hesap','H-13':'/hesap/bildirimler','H-14':'/hesap/verilerim','H-15':'/hesap/askida',
 'H-16':'/oidc/etkilesim/[uid]','H-17':'/hesap/bagli-uygulamalar',
 'O-01':'/','O-02':'/tema','O-03':'/kose/[corner]','O-04':'/liste/[date]','O-05':'/eser/[workId]','O-06':'/eser/[workId]/[partNo]',
 'O-07':'/eser/[workId]/[partNo]#oy','O-08':'/eser/[workId]/[partNo]#yorumlar','O-09':'/sikayet','O-10':'/arama','O-11':'/kitapligim',
 'O-12':'/yazar/[penName]','O-13':'/bildirimler','O-14':'/rozetlerim','O-15':'/sonuclar','O-16':'/arsiv','O-17':'/atolyeler','O-18':'/kucuk-kalemler',
 'S-01':'/studyo','S-02':'/studyo/yeni','S-03':'/studyo/eser/[workId]','S-04':'/studyo/eser/[workId]/[partNo]','S-05':'/studyo/eser/[workId]/[partNo]/gonder',
 'S-06':'/studyo/eser/[workId]/[partNo]/denetim','S-07':'/studyo/eser/[workId]/[partNo]/duzeltme','S-08':'/studyo/eser/[workId]/takvim',
 'S-09':'/studyo/eser/[workId]/istatistik','S-10':'/studyo/yorumlar','S-11':'/studyo/itiraz/[decisionId]','S-12':'/studyo/basvuru',
 'S-13':'/studyo/eser/[workId]/sonuc','S-14':'/studyo/antoloji/[invitationId]','S-15':'/studyo/eser/[workId]/geri-cek','S-16':'/studyo/eser/[workId]/ceviri','S-17':'/studyo/medya','S-18':'/studyo/elestiri',
 'S-19':'/studyo/eser/[workId]/ortak-yazarlar','S-20':'/studyo/ortak-eserler',
 'V-01':'/veli','V-02':'/veli/[childId]','V-03':'/veli/onaylar','V-04':'/ogretmen/kurum','V-05':'/ogretmen/gonderim',
 'Y-01':'/yayin','Y-02':'/yayin/inceleme/[submissionId]','Y-03':'/yayin/inceleme/[submissionId]/karar','Y-04':'/yayin/kurul','Y-05':'/yayin/kurul/[caseId]',
 'Y-06':'/yayin/itirazlar/[appealId]','Y-07':'/yayin/yorumlar','Y-08':'/yayin/sikayetler','Y-09':'/yayin/ikinci-inceleme','Y-10':'/yayin/rehber',
 'Y-11':'/yayin/vardiya','Y-12':'/yayin/gostergeler','Y-13':'/yayin/basvurular','Y-14':'/yayin/elestiriler',
 'J-01':'/hakem/beyan','J-02':'/hakem','J-03':'/hakem/[blindCode]','J-04':'/hakem/[blindCode]/cekilme','J-05':'/hakem/final',
 'K-01':'/yonetim','K-02':'/yonetim/sezon','K-03':'/yonetim/tema','K-04':'/yonetim/kategoriler','K-05':'/yonetim/kurallar','K-06':'/yonetim/roller',
 'K-07':'/yonetim/dil-bolge','K-08':'/yonetim/liste-denetimi','K-09':'/yonetim/hakem-turu','K-10':'/yonetim/sonuclar','K-11':'/yonetim/oduller',
 'K-12':'/yonetim/koruma','K-13':'/yonetim/veri-talepleri','K-14':'/yonetim/yaptirimlar','K-15':'/yonetim/denetim-kaydi','K-16':'/yonetim/analiz',
 'K-17':'/yonetim/hukuki-metinler','K-18':'/yonetim/atolyeler','K-19':'/yonetim/kaynaklar','K-20':'/yonetim/uygulamalar',
}
GROUP = {'H':'hesap','O':'okuyucu','S':'studyo','V':'veli','Y':'yayin','J':'hakem','K':'yonetim'}
SPECIAL = {'O-01':'Main','O-06':'Bolum','S-04':'Editor'}
SLICES = {
 0:['O-01'],
 1:['O-02','O-03','O-04','O-05','O-06'],
 2:['H-01','H-02','H-03','H-08','H-09','H-10','H-11','H-12','H-13'],
 3:['O-07','O-08','O-09','O-10','O-11','O-12','O-13'],
 4:['S-01','S-02','S-03','S-04','S-05','S-08'],
 5:['Y-01','Y-02','Y-03','Y-12','S-06','S-07','Y-10'],
 6:['H-04','H-05','H-06','H-07','H-14','H-15','V-01','V-03'],
 7:['Y-04','Y-05','Y-06','Y-07','Y-08','S-09','S-10','S-11','S-15'],
 8:['K-01','K-02','K-03','K-04','K-05','K-06','K-08','K-17','K-19'],
 9:['K-12','K-13','K-14','K-15'],
 10:['J-01','J-02','J-03','J-04','J-05','K-09','K-10','K-11','S-13','O-15'],
 11:['O-14','O-16','O-17','O-18','S-12','S-14','V-02','V-04','V-05','Y-09','Y-11','Y-13','K-07','K-16','K-18'],
 12:['S-16','S-17','S-18','Y-14'],
 13:['H-16','H-17','S-19','S-20','K-20'],
}
slice_of = {c:s for s,cs in SLICES.items() for c in cs}
blocks = re.split(r'\n(?=[HOSVYJK]-\d\d .*\(Faz)', src)
screens=[]
for b in blocks[1:]:
    head, _, rest = b.partition('\n')
    m = re.match(r'([HOSVYJK]-\d\d) (.*?) \((Faz.*)\)$', head.strip())
    code,title,phase = m.groups()
    # stop at next group heading line like "O. Okuyucu ekranları"
    rest = re.split(r'\n[A-Z]\. [^\n]*ekranlar[^\n]*\n|\n[A-Z]\. [^\n]*panel[^\n]*\n|\n[A-Z]\. Veli[^\n]*\n|\n[A-Z]\. Yazar[^\n]*\n', rest)[0]
    fields = {}
    for key in ['Gösterilen','Sorulan','Eylemler','Durumlar']:
        mm = re.search(rf'^{key}: (.*?)(?=\n\n|\Z)', rest, re.S|re.M)
        fields[key] = mm.group(1).strip() if mm else ''
    extra = re.sub(r'^(Gösterilen|Sorulan|Eylemler|Durumlar): .*?(?=\n\n|\Z)', '', rest, flags=re.S|re.M).strip()
    fz = int(re.search(r'Faz (\d)', phase).group(1))
    screens.append(dict(code=code, title=title, phase=fz, phaseNote=phase, group=GROUP[code[0]],
        route=ROUTES[code], canvas=f"{SPECIAL.get(code, code.replace('-',''))}.dc.html", slice=slice_of[code], **{k.lower():v for k,v in fields.items()}, extra=extra))
assert len(screens)==99, len(screens)
assert set(slice_of)==set(s['code'] for s in screens)
out=sys.argv[2]
json.dump([{k:s[k] for k in ('code','title','phase','group','route','canvas','slice')} for s in screens], open(out+'/docs/ekranlar.json','w'), ensure_ascii=False, indent=1)
names={'hesap':'Hesap (H)','okuyucu':'Okuyucu (O)','studyo':'Yazar Stüdyosu (S)','veli':'Veli ve öğretmen (V)','yayin':'Yayın paneli (Y)','hakem':'Hakem paneli (J)','yonetim':'Yönetim paneli (K)'}
for g,n in names.items():
    L=[f'# {n} ekranları\n', 'Kaynak: Mimari Plan > Ekranlar sekmesi. Bu dosya `python3 scripts/ekranlar.py docs/kaynak/ekranlar-sekmesi.md .` ile üretilmiştir; elle düzenlenmez, belge değişince yeniden üretilir.\n',
       f'Tasarım: tuvalde `{g}` sayfası (https://claude.ai/artifact/RKG3zr1WvzSQs4b3j3P69y).\n']
    for s in [x for x in screens if x['group']==g]:
        L.append(f"\n## {s['code']} {s['title']}\n")
        L.append(f"- Faz: {s['phaseNote']} · Dilim: {s['slice']} · Yol: `{s['route']}` · Tuval: `{s['canvas']}`\n")
        for k,lab in [('gösterilen','Gösterilen'),('sorulan','Sorulan'),('eylemler','Eylemler'),('durumlar','Durumlar')]:
            if s[k]: L.append(f"- **{lab}:** {s[k]}\n")
        if s['extra']: L.append('\n'+s['extra']+'\n')
    open(f"{out}/docs/ekranlar/{g}.md",'w').write(''.join(L))
# screens.ts
ts=['/** Üretilmiş dosya (scripts/ekranlar.py). Ekran kodu → web yolu. Bağlantılarda yol yazılmaz, `href()` kullanılır. */\n',
    'export const screens = {\n']
for s in screens:
    ts.append(f"  '{s['code']}': {{ title: {json.dumps(s['title'],ensure_ascii=False)}, route: '{s['route']}', phase: {s['phase']}, slice: {s['slice']} }},\n")
ts.append('} as const;\n\nexport type ScreenCode = keyof typeof screens;\n\n')
ts.append('''/** Ekran koduna bağlantı üretir: href('O-05', { workId }) → /eser/abc */
export function href(code: ScreenCode, params: Record<string, string | number> = {}): string {
  return screens[code].route.replace(/\\[(\\w+)\\]/g, (_, k: string) => {
    const v = params[k];
    if (v === undefined) throw new Error(`${code} için eksik parametre: ${k}`);
    return encodeURIComponent(String(v));
  });
}
''')
open(out+'/packages/contracts/src/screens.ts','w').write(''.join(ts))
print('ok', len(screens))
