import json,sys,collections
sys.stdout.reconfigure(encoding='utf8')
D=json.load(open('demo.json',encoding='utf8')); J=json.load(open('carga2.json',encoding='utf8')); P={p['id']:p for p in D['p']}
N=collections.Counter(p['name']['es'] for p in D['p'])
print('productos',len(P),'variantes',sum(len(p['variants']) for p in P.values()),'duplicados',[n for n,c in N.items() if c>1])
byn={p['name']['es']:p for p in D['p']}; err=0; nv=0
f=lambda a:None if a in(None,'') else round(float(a),2)
def cmp(t,v,x):
    global err,nv; nv+=1
    a=(f(v['price']),f(v['promotional_price']),v['stock'],v['sku']); b=(f(x['precio']),f(x['promo']),x['stock'],x['sku'])
    if a!=b: err+=1; print('DIF',t,a,b)
for g in J['G']:
    p=byn[g['nombre']]
    if len(p['images'])!=len(g['fotos']) or not p['published'] or len(p['variants'])!=len(g['vars']): print('!!',g['nombre'],len(p['images']),len(g['fotos']),p['published'])
    if [a['es'] for a in p['attributes']]!=g['attrs']: print('ATTR',g['nombre'])
    if {c['name']['es'] for c in p['categories']}!=set(g['cats']): print('CAT',g['nombre'],[c['name']['es'] for c in p['categories']])
    for x in g['vars']:
        v=[v for v in p['variants'] if [o['es'] for o in v['values']]==x['op']][0]; cmp(g['nombre'],v,x)
        if x['op'] and not v['image_id']: print('sin foto',g['nombre'],x['op'])
for x in J['ex']: cmp(x['sku'],[v for v in P[x['producto']]['variants'] if v['id']==x['variante']][0],x)
print('variantes comparadas',nv,'diferencias',err)
mal=[(p['name']['es'],[a['es'] for a in p['attributes']]) for p in D['p'] if any(a['es'] not in ('Ancho','Color','Medida') for a in p['attributes'])]
print('productos con variantes que no son color/medida:',mal)
print('sobrantes fuera del plan:',[p['name']['es'] for p in D['p'] if p['name']['es'] not in {g['nombre'] for g in J['G']} and p['id'] not in {x['producto'] for x in J['ex']}])
