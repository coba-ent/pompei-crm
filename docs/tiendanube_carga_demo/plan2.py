import json, re, html, sys
sys.stdout.reconfigure(encoding='utf8')
prod = json.load(open('prod.json', encoding='utf8')); real = json.load(open('real_det.json', encoding='utf8')); demo = json.load(open('demo.json', encoding='utf8'))
P = {}
for q in prod['precios']: P.setdefault(q['producto_id'], {})[q['lista_precio_id']] = float(q['precio'])
ST = {s['producto_id']: float(s['cantidad']) for s in prod['stock'] if s['deposito_id'] == 5}
COD = {p['id']: p for p in prod['prod']}
VIN = {str(v['variant_id']): v['producto_id'] for v in prod['vin']}
R = {x['n']: x for x in real}; usados = set()

def rr(n):
    c = [k for k in R if k == n] or [k for k in R if n.lower() in k.lower()]
    assert len(c) == 1, (n, c); usados.add(c[0]); return R[c[0]]
def sku(k):
    n = COD[k]
    m = re.search(r'\b%d\b(?:\s+%d\b)?\s*(.*)$' % (k, k), n['codigo'] or '')
    return ('%d %s' % (k, m.group(1).strip() if m else '')).strip()
def desc(x):
    t = re.sub(r'</?(span|font|section|div)[^>]*>', '', x['desc'] or ''); t = re.sub(r'\s(style|class|id|data-[a-z-]+|dir|aria-[a-z]+|role)="[^"]*"', '', t)
    return re.sub(r'<p>(\s|&nbsp;|<br ?/?>)*</p>', '', t).strip()
def foto(n, i): return rr(n)['im'][i]
# variante: opciones, id del CRM, stock (None = sin control, como en la web real), foto, medidas
def var(op, k, foto=None, dim=None, libre=False, web=None):
    if web:   # precio publicado en la web real
        x = web['v'][0]; pr, ta, s = x['price_number'], x.get('compare_at_price_number'), x.get('stock'); cod = sku(k) if k else (x['sku'] or None)
        l, promo = (ta, pr) if ta and ta > pr else (pr, None)
    else:
        l, promo = P[k][6], P[k].get(5); promo = promo if promo and promo < l else None; cod = sku(k); s = max(0, int(ST.get(k, 0)))
    return dict(op=op, crm=k, sku=cod, precio='%.2f' % l, promo=('%.2f' % promo) if promo else None, stock=None if libre else s, foto=foto, dim=dim)

G = []
def grupo(nombre, cats, attrs, vs, d, meta=None, fotos=None, id=None):
    f = list(fotos or [])
    for v in vs:
        if v['foto'] and v['foto'] not in f: f.append(v['foto'])
    G.append(dict(id=id, nombre=nombre, cats=cats, attrs=attrs, vars=vs, desc=d, meta=meta or {}, fotos=f))

COL, PIE = ['Vanitorys', 'Colgantes'], ['Vanitorys', 'De pie']
MAC = ['Modelo', 'Ancho', 'Color']; AC = ['Ancho', 'Color']
BL, WE = 'Blanco', 'Wengue'
def van(op, k, f, dim): return var(op, k, f, dim, libre=True)
def todas(*ns): return [u for n in ns for u in rr(n)['im']]
def m(et, det=None):
    r = dict(etiqueta=et, precio_sub='el mueble, sin mesada', resumen='Mueble')
    if det: r['detalles'] = json.dumps(det, ensure_ascii=False)
    return r

# Regla del usuario (30/12/2026): las variantes son SÓLO color y medida. Modelo, tipo de puerta y con/sin cajón = otro producto.
# sp(): arma un producto por modelo. vs = [(modelo, ancho, color, crm, foto, dim)]
def sp(base, cats, vs, d, et, fotos_modelo, nombres, precio_sub=None):
    for mod in dict.fromkeys(v[0] for v in vs):
        meta = m(et)
        if precio_sub: meta['precio_sub'] = precio_sub
        grupo('%s, %s' % (base, nombres[mod]), cats, AC, [van([w, c], k, f, dim) for (mo, w, c, k, f, dim) in vs if mo == mod], d, meta, fotos_modelo[mod])

# --- Colgantes
pu, ca, o8 = 'Vanitory Colgante Maral C/ Puertas', 'Vanitory Colgante Maral C/ Cajon', 'Vanitory Colgante Maral 80'
PV, PVC, DC = 'pv', 'pvc', 'dc'
fpu, fca, fo8 = foto(pu, 0), foto(ca, 0), foto(o8, 0)
d48, d58, d79 = lambda h: (48, 36, h), lambda h: (58, 44, h), lambda h: (79, 44, h)
sp('Vanitory colgante Maral', COL, [
    (PV, '50 cm', BL, 27221, fpu, d48(45)), (PV, '50 cm', WE, 27309, fpu, d48(45)), (PV, '60 cm', BL, 27222, fpu, d58(45)), (PV, '60 cm', WE, 27310, fpu, d58(45)),
    (PVC, '50 cm', BL, 42360, fca, d48(55)), (PVC, '50 cm', WE, 42361, fca, d48(55)), (PVC, '60 cm', BL, 42362, fca, d58(55)), (PVC, '60 cm', WE, 42363, fca, d58(55)),
    (PVC, '80 cm', BL, 42364, fo8, d79(55)), (PVC, '80 cm', WE, 42365, fo8, d79(55)),
    (DC, '50 cm', BL, 42382, fca, d48(55)), (DC, '60 cm', BL, 42510, fca, d58(55))],
   desc(rr(pu)), 'Colgante · Línea Maral', {PV: todas(pu), PVC: todas(ca, o8), DC: todas(ca)},
   {PV: 'puerta volcada', PVC: 'puerta volcada y cajón', DC: 'doble cajón'}, precio_sub='el mueble')
L, Vd = 'l', 'v'; NP = {L: 'puerta lisa', Vd: 'puerta de vidrio'}
n = 'Vanitory Colgante Lanin'; f0, f2 = foto(n, 0), foto(n, 2)
sp('Vanitory colgante Lanin', COL, [(mo, '%d cm' % w, c, k, f0 if c == BL else f2, (w + 1, 37, 45)) for mo, ks in ((L, (41836, 41840, 41837, 41841)), (Vd, (41838, 41842, 41839, 41843)))
    for (w, c), k in zip(((50, BL), (50, WE), (60, BL), (60, WE)), ks)], desc(rr(n)), 'Colgante · Línea Lanin', {L: todas(n), Vd: todas(n)}, NP)
n = 'Vanitory Colgante Linea Venecia'; f0, f2 = foto(n, 0), foto(n, 2)
sp('Vanitory colgante Venecia', COL, [(mo, '%d cm' % w, c, k, f0 if mo == L else f2, (w, 38, 45)) for mo, ks in ((L, (35716, 35697, 30360, 30403)), (Vd, (30359, 30404, 35718, 35698)))
    for (w, c), k in zip(((50, BL), (50, WE), (60, BL), (60, WE)), ks)], desc(rr(n)), 'Colgante · Línea Venecia', {L: todas(n), Vd: todas(n)}, NP)
n = 'Vanitory Colgante Mini 40'
grupo('Vanitory colgante Mini', COL, AC, [van(['40 cm', BL], 30342, foto(n, 0), (40, 34, 45)), van(['40 cm', WE], 30410, foto(n, 0), (40, 34, 45))],
      desc(rr(n)), m('Colgante · Línea Mini'), todas(n))

# --- De pie
a, b, c = 'Vanitory Maral C/ Puertas Lisas', 'Vanitory Maral C/ Puertas Lisas Y Cajon', 'Vanitory Maral C/ Puertas Vidrio Y Cajon'
M1, M2, M3, M4 = 'Puertas lisas', 'Puertas lisas y cajón', 'Puertas vidrio', 'Puertas vidrio y cajón'
NM = {M1: 'puertas lisas', M2: 'puertas lisas y cajón', M3: 'puertas de vidrio', M4: 'puertas de vidrio y cajón'}
D = {50: (51, 38, 79), 60: (63, 47, 79), 80: (83, 47, 79)}
T = {M1: {50: (41117, 30338), 60: (30293, 30339), 80: (35713, 30337)}, M2: {50: (30294, 41121), 60: (41123, 41125), 80: (42385, 42383)},
     M4: {50: (41119, 41120), 60: (30330, 41122), 80: (42384, 42386)}, M3: {50: (30282, 30305), 60: (41124, 30281), 80: (30409, 40364)}}
F = {M1: (foto(a, 0),) * 2, M2: (foto(b, 0),) * 2, M4: (foto(c, 0), foto(c, 1)), M3: (foto(c, 0), foto(c, 1))}
sp('Vanitory Maral de pie', PIE, [(M_, '%d cm' % w, BL if i == 0 else WE, T[M_][w][i], F[M_][i], D[w]) for M_ in (M1, M2, M4, M3) for w in (50, 60, 80) for i in (0, 1)],
   desc(rr(a)), 'De pie · Línea Maral', {M1: todas(a), M2: todas(b), M3: todas(c), M4: todas(c)}, NM)
n = 'Vanitory Lanin'
grupo('Vanitory Lanin de pie', PIE, AC, [van(['50 cm', BL], 36256, foto(n, 0), (51, 37, 79)), van(['50 cm', WE], 36252, foto(n, 1), (51, 37, 79)),
      van(['60 cm', BL], 36255, foto(n, 0), (63, 37, 79)), van(['60 cm', WE], 36251, foto(n, 1), (63, 37, 79))], desc(rr(n)), m('De pie · Línea Lanin'), todas(n))
n = 'Vanitory Linea Venecia'; l, v = foto(n, 0), foto(n, 1); d4, d6 = (45, 38, 79), (60, 38, 79)
sp('Vanitory Venecia de pie', PIE, [
    (M1, '48 cm', BL, 30297, l, d4), (M1, '48 cm', WE, 35708, l, d4), (M1, '60 cm', BL, 30298, l, d6), (M1, '60 cm', WE, 30394, l, d6),
    (M4, '48 cm', BL, 40383, v, d4), (M4, '48 cm', WE, 40384, v, d4), (M4, '60 cm', BL, 42344, v, d6), (M4, '60 cm', WE, 42388, v, d6),
    (M2, '48 cm', BL, 41114, l, d4), (M2, '60 cm', BL, 40385, l, d6), (M2, '60 cm', WE, 40386, l, d6),
    (M3, '48 cm', BL, 41334, v, d4), (M3, '60 cm', BL, 42389, v, d6), (M3, '60 cm', WE, 42390, v, d6)],
   desc(rr(n)), 'De pie · Línea Venecia', {k: todas(n) for k in NM}, NM)
n = 'Vanitory Genesis Deck'; f = foto(n, 0)
T = {50: (36088, 36094), 60: (36089, 36095), 80: (36090, 36096)}
grupo('Vanitory Genesis Deck', PIE, AC, [van(['%d cm' % w, BL if i == 0 else WE], T[w][i], f, (w + 1, 37, 79)) for w in T for i in (0, 1)], desc(rr(n)), m('De pie · Línea Genesis'), todas(n))
n = 'Vanitory Avignon 60 C/ Cajones'; f = foto(n, 0)
sp('Vanitory Avignon', PIE, [(M1, '50 cm', BL, 30363, f, (50, 51, 79)), (M1, '60 cm', BL, 35719, f, (64, 51, 79)), (M1, '60 cm', WE, 30327, f, (64, 51, 79)),
    (M3, '60 cm', BL, 35683, f, (64, 51, 79)), (M3, '60 cm', WE, 30308, f, (64, 51, 79))], desc(rr(n)), 'De pie · Línea Avignon', {M1: todas(n), M3: todas(n)}, NM)
n = 'Vanitory Mini 40'; f = foto(n, 0)
grupo('Vanitory Mini de pie', PIE, AC, [van(['40 cm', BL], 35700, f, (40, 34, 79)), van(['40 cm', WE], 30301, f, (40, 34, 79))], desc(rr(n)), m('De pie · Línea Mini'), todas(n))
n = 'Vanitory Linea F.50'; f = foto(n, 0)
grupo('Vanitory Tronador', PIE, AC, [van(['50 cm', BL], 44413, f, (51, 38, 79)), van(['50 cm', WE], 44414, f, (51, 38, 79)), van(['60 cm', BL], 44415, f, (63, 47, 79)), van(['60 cm', WE], 44416, f, (63, 47, 79))],
      desc(rr(n)), m('De pie · Puerta volcada y doble cajón'), todas(n))

# --- Espejos de aumento: el aumento no es color ni medida → un producto cada uno
def solo(nombre, real, k, cats):
    x = rr(real); grupo(nombre, cats, [], [var([], k, x['im'][0], web=x)], desc(x), {}, x['im'])
E = ['Espejos']
solo('Espejo extensible de brazo, cromado, aumento x5', 'Espejo Extensible Aumento X5 Cromo', 26391, E)
solo('Espejo extensible de brazo plegable, cromado, aumento x8', 'Espejo Extensible Aumento X8 Brazo Plegable Cromo', 43292, E)
solo('Espejo extensible de tijera, cromado, aumento x5', 'Espejo Extensible Tijera Aumento X5 Cromado', 26394, E)
solo('Espejo extensible de tijera, cromado, aumento x8', 'Espejo Extensible Tijera Aumento X8 Cromado', 26395, E)
solo('Espejo con ventosas, cromado, aumento x5', 'Espejo Para Pegar Con Ventosas Aumento X5 Cromado', 26401, E)
solo('Espejo con ventosas, cromado, aumento x10', 'Espejo Pegar Ventosas Aumento X10 Cromo', 26400, E)
solo('Espejo de pie con luz LED, cromado, aumento x5', 'Espejo de Pie Con Luz Led Aumento X5 Cromado', 26388, E)
solo('Espejo de pie con luz LED, cromado, aumento x7', 'Espejo Maquillaje Pie con Luz Led Aumento X7 Cromado', 26388, E)
# --- Placar tolva: 1,60 y 1,80 con puerta de vidrio son modelos distintos
solo('Placar tolva 1,60 m', 'Placar Tolva 1.60', 30431, ['Tolvas'])
solo('Placar tolva 1,80 m, puerta de vidrio', 'Placar Tolva 1.80 Puerta Vidrio', 30436, ['Tolvas'])
for g in G[-2:]:
    for v in g['vars']: v['sku'] = sku(v['crm']); v['precio'], v['promo'] = '%.2f' % P[v['crm']][6], ('%.2f' % P[v['crm']][5]) if P[v['crm']].get(5, 1e12) < P[v['crm']][6] else None; v['stock'] = max(0, int(ST.get(v['crm'], 0)))

# --- Ya existentes en la demo que cumplen la regla (color / medida): precios y stock al día
DP = {p['id']: p for p in demo['p']}
BORRAR = [386812643, 386862790, 388540042, 388540077, 388540106, 388540137, 386863832, 388540166, 388540181, 388540192, 388540199]
MANTENER = [386862113, 386862188, 386862328, 386862410, 386862474, 386862632]
ex = []
for pid in MANTENER:
    for vv in DP[pid]['variants']:
        k = int(vv['sku'].split()[0]); ex.append(dict(var(None, k), variante=vv['id'], producto=pid))
for nn in ['Alacena Moderna 40', 'Alacena Moderna 50', 'Alacena Moderna 60', 'Botiquin De Baño Con Espejo Una Puerta 40x60', 'Botiquin De Baño Con Espejo Una Puerta 50x70', 'Botiquin Para Baño Mdf Laqueado 70x70 Con Espejo', 'Botiquin Para Baño Mdf Laqueado 70x70 Con Espejo wengue',
           '60 X 60 Cm Wengue', '70 X 80 Cm Wengue Negro', 'Botiquín Pompei Con Espejo 50x70', 'Espejos 80x70 Cm Blanco', 'Botiquin Triptico Para Baño Puertas De Espejos 60 X 60 Cm', 'Cajonera 20x30x80', 'Cajonera 30x30x60', 'Cajonera 30x30x60 - Wengue',
           'Espejo Peinador Con Luz Led 50x70', 'Espejo Peinador Con Luz Led 60x70', 'Led wengue 50x70', 'Botiquin Espejo Peinador De Baño Organizador 40x60 Wengue']: rr(nn)
# --- Sueltos
def cat(x):
    n_ = x['n'].lower()
    if 'botiq' in n_: return ['Botiquines']
    if 'Cocina' in x['cat']: return ['Cocina', 'Bachas' if 'Bachas' in x['cat'] else 'Accesorios de cocina']
    if re.match(r'(tapa|tabla)(?! de dep)', n_): return ['Baño', 'Tapas de inodoro']
    if re.search(r'repuesto|cartucho|dep[oó]sito|inodoro|palanca|bot[oó]n', n_): return ['Repuestos y accesorios', 'Grifería' if re.search(r'fv|cartucho', n_) and 'ferrum' not in n_ else 'Inodoros y depósitos']
    if re.search(r'duch|flexible|mixer', n_): return ['Baño', 'Duchas y grifería']
    return ['Baño', 'Accesorios de baño']
for x in real:
    if x['n'] in usados: continue
    assert len(x['v']) == 1, x['n']; usados.add(x['n']); nombre = re.sub(r'\s+', ' ', x['n']).strip()
    k = VIN.get(str(x['v'][0]['id']))
    grupo(nombre, cat(x), [], [var([], k, x['im'][0] if x['im'] else None, web=x, libre=x['v'][0]['stock'] is None)], desc(x), {}, x['im'])

assert usados == set(R), set(R) - usados
ks = [v['crm'] for g in G for v in g['vars'] if v['crm']] + [x['crm'] for x in ex]; print('CRM repetidos', {k for k in ks if ks.count(k) > 1})
assert len({g['nombre'] for g in G}) == len(G)
json.dump(dict(G=G, ex=ex, borrar=BORRAR), open('carga2.json', 'w', encoding='utf8'), ensure_ascii=False, indent=1)
for g in G: print(len(g['vars']), '|', g['nombre'], '|', '/'.join(g['cats']), '|', g['attrs'], '| fotos', len(g['fotos']), '|', g['vars'][0]['sku'], g['vars'][0]['precio'], g['vars'][0]['promo'], g['vars'][0]['stock'])
print('productos nuevos/actualizados', len(G), '+ mantenidos', len(MANTENER), '| variantes', sum(len(g['vars']) for g in G) + len(ex), '| reales cubiertas', len(usados), 'de', len(R))
