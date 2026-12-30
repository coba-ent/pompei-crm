import re,html,json,urllib.request,concurrent.futures as c,os
d=os.path.dirname(os.path.abspath(__file__))
from html.parser import HTMLParser
def desc(t):
    m=re.search(r'data-store="product-description-\d+"',t)
    i=t.find('class="user-content',m.end() if m else 0)
    if i<0: return ''
    i=t.rfind('<div',0,i); dep=0
    for x in re.finditer(r'<div\b|</div>',t[i:]):
        dep+=1 if x.group()=='<div' else -1
        if dep==0: b=t[i:i+x.start()]; return b[b.index('>')+1:].strip()
def g(u):
    t=urllib.request.urlopen(urllib.request.Request(u,headers={'User-Agent':'Mozilla/5.0'}),timeout=60).read().decode('utf8','replace')
    n=re.sub('<[^>]+>','',html.unescape(re.search(r'<h1[^>]*>(.*?)</h1>',t,re.S).group(1))).strip()
    v=json.loads(html.unescape(re.search(r'data-variants="([^"]*)"',t).group(1)))
    im=[]
    for x in re.findall(r'href="([^"]+)"\s+data-fancybox="product-gallery"',t):
        x='https:'+x if x.startswith('//') else x
        if x not in im: im.append(x)
    if not im:
        x=re.search(r'property="og:image" content="([^"]+)"',t); im=[x.group(1)] if x else []
    bc=re.search(r'<div class="breadcrumbs.*?</div>',t,re.S); crumbs=[re.sub('<[^>]+>','',x).strip() for x in re.findall(r'<a[^>]*>(.*?)</a>',bc.group(0),re.S)] if bc else []
    return dict(u=u,id=re.search(r'product-description-(\d+)',t).group(1) if 'product-description-' in t else None,n=n,v=v,im=im,desc=desc(t),cat=crumbs)
us=open(d+'/urls_real.txt').read().split()
with c.ThreadPoolExecutor(4) as ex: r=list(ex.map(g,us))
json.dump(r,open(d+'/real_det.json','w',encoding='utf8'),ensure_ascii=False,indent=1)
for x in sorted(r,key=lambda x:(x['cat'],x['n'])): print(x['cat'],x['n'],'| im',len(x['im']),'| desc',len(x['desc'] or ''))
print('total fotos',sum(len(x['im']) for x in r))