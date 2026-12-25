import http.server, threading, os, re, json, shutil, sys
from playwright.sync_api import sync_playwright
import html as H_
from seo_ru import SEO
SRC='/home/claude/deploy/site.html'; OUT='/home/claude/dist'
class H(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        p=self.path.split('?')[0]
        if p.startswith('/img/') or p.endswith('.php'):
            self.send_response(404);self.end_headers();return
        b=open(SRC,'rb').read()
        self.send_response(200);self.send_header('Content-Type','text/html; charset=utf-8');self.end_headers();self.wfile.write(b)
    def do_POST(self):
        self.send_response(200);self.send_header('Content-Type','application/json');self.end_headers();self.wfile.write(b'{"success":true}')
    def log_message(self,*a):pass
srv=http.server.ThreadingHTTPServer(('127.0.0.1',8765),H);threading.Thread(target=srv.serve_forever,daemon=True).start()
PG={'bosh':'','xizmatlar':'uslugi','yonalishlar':'napravleniya','biz-haqimizda':'o-kompanii','aloqa':'kontakty'}
SS={'neftgaz':'neft-i-gaz','mep':'mep','qurilish':'stroitelstvo','zavod':'proizvodstvo','logistika':'logistika','texnik':'tehnicheskie-specialnosti','qishloq':'selskoe-hozyaystvo','metall':'metallokonstrukcii','xizmat':'gostinicy-i-servis'}
routes=[(r,s) for r,s in PG.items()]+[('soha-'+k,v) for k,v in SS.items()]
LS=['ru','en','hi','ar']
def upath(r,l):
    s=PG.get(r) if not r.startswith('soha-') else SS[r[5:]]
    return ('/' if l=='ru' else f'/{l}/')+(s+'/' if s else '')
if os.path.exists(OUT): shutil.rmtree(OUT)
os.makedirs(OUT)
errs=[];report=[]
with sync_playwright() as p:
    b=p.chromium.launch()
    for l in LS:
        for r,s in routes:
            pg=b.new_page();pg.on('pageerror',lambda e:errs.append(str(e)))
            pg.route('**/img/**',lambda rt:rt.abort())
            ps=SEO.get(r) if l=='ru' else None
            if ps: pg.add_init_script('window.MB_PAGE_SEO='+json.dumps({'h1':ps['h1'],'d':ps['d']},ensure_ascii=False))
            u=upath(r,l);pg.goto('http://127.0.0.1:8765'+u);pg.wait_for_timeout(500)
            cur='p-soha' if r.startswith('soha-') else 'p-'+r
            # strip other pages
            pg.evaluate("""cur=>{document.querySelectorAll('main .pg').forEach(e=>{if(e.id!==cur){e.querySelectorAll('style').forEach(st=>document.head.appendChild(st));e.remove()}});
              document.querySelectorAll('.sd').forEach((e,i)=>{e.classList.toggle('on',i===0)});}""",cur)
            html='<!DOCTYPE html>\n'+pg.evaluate("document.documentElement.outerHTML")
            # breadcrumb + FAQ schema
            title=pg.title().split(' — ')[0].split(' | ')[0].strip()
            HOME={'ru':'Главная','en':'Home','hi':'होम','ar':'الرئيسية'}[l]
            crumbs=[(HOME,'https://mosbhar.com'+upath('bosh',l))]
            if r.startswith('soha-'): crumbs.append(({'ru':'Направления','en':'Industries','hi':'क्षेत्र','ar':'المجالات'}[l],'https://mosbhar.com'+upath('yonalishlar',l)))
            if r!='bosh': crumbs.append((pg.evaluate("r=>r.startsWith('soha-')?mbTx(MBSEC[r.slice(5)].t):(document.querySelector('#nav a[data-r=\"'+r+'\"]')?.textContent||'')",r) or title,'https://mosbhar.com'+u))
            ld=[{"@context":"https://schema.org","@type":"BreadcrumbList","itemListElement":[{"@type":"ListItem","position":i+1,"name":n,"item":it} for i,(n,it) in enumerate(crumbs)]}]
            faq=pg.evaluate("[...document.querySelectorAll('.fq details')].map(d=>[d.querySelector('summary').textContent.trim(),d.querySelector('p').textContent.trim()])")
            if ps and ps['faq']: faq=faq+[list(x) for x in ps['faq']]
            if faq: ld.append({"@context":"https://schema.org","@type":"FAQPage","mainEntity":[{"@type":"Question","name":q,"acceptedAnswer":{"@type":"Answer","text":a}} for q,a in faq]})
            inj=''.join('<script type="application/ld+json">'+json.dumps(x,ensure_ascii=False)+'</script>' for x in ld)
            if ps: inj='<script>window.MB_PAGE_SEO='+json.dumps({'h1':ps['h1'],'d':ps['d']},ensure_ascii=False)+'</script>'+inj
            html=html.replace('<head>','<head>'+inj,1)
            if ps and ps.get('h2'):
                blk='<section class="seo"><div class="w"><h2>'+H_.escape(ps['h2'])+'</h2>'+''.join('<p>'+H_.escape(t)+'</p>' for t in ps['text'])
                if ps['faq']: blk+='<div class="fq">'+''.join('<details><summary>'+H_.escape(q)+'</summary><p>'+H_.escape(a)+'</p></details>' for q,a in ps['faq'])+'</div>'
                blk+='</div></section>'
                assert '<footer' in html; html=html.replace('<footer',blk+'<footer',1)
            report.append((u,pg.title(),pg.evaluate("document.querySelector('h1')?.textContent||''")))
            d=OUT+u;os.makedirs(d,exist_ok=True);open(d+'index.html','w').write(html)
            pg.close()
    b.close()
srv.shutdown()
# 404
h=open(OUT+'/index.html').read().replace('<meta name="robots" content="index,follow">','<meta name="robots" content="noindex,follow">')
open(OUT+'/404.html','w').write(h)
# sitemap
x=['<?xml version="1.0" encoding="UTF-8"?>','<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">']
for l in LS:
    for r,s in routes:
        x.append(f'<url><loc>https://mosbhar.com{upath(r,l)}</loc>'+''.join(f'<xhtml:link rel="alternate" hreflang="{a}" href="https://mosbhar.com{upath(r,a)}"/>' for a in LS)+f'<xhtml:link rel="alternate" hreflang="x-default" href="https://mosbhar.com{upath(r,"ru")}"/><lastmod>{__import__('datetime').date.today().isoformat()}</lastmod><changefreq>monthly</changefreq><priority>{"1.0" if r=="bosh" else "0.8"}</priority></url>')
x.append('</urlset>');open(OUT+'/sitemap.xml','w').write('\n'.join(x))
open(OUT+'/robots.txt','w').write('User-agent: *\nAllow: /\nDisallow: /send.php\nDisallow: /app/\nDisallow: /tg-\nSitemap: https://mosbhar.com/sitemap.xml\n')
for row in report: print(row)
print('ERR',errs)
import glob
for f in glob.glob('/home/claude/build/static/*')+glob.glob('/home/claude/build/static/.*'):
    (shutil.copytree(f,OUT+'/'+os.path.basename(f),dirs_exist_ok=True) if os.path.isdir(f) else shutil.copy(f,OUT))
# prune i18n dictionaries: keep ru (for emails) + page language
for f in glob.glob(OUT+'/**/*.html',recursive=True):
    h=open(f).read();a=h.find('const I18N=')+len('const I18N=');b=h.find(';\nconst PAT=',a)
    if a<len('const I18N=') or b<0: continue
    d=json.loads(h[a:b]);lang=re.search(r'<html[^>]*lang="([a-z]+)',h).group(1)
    keep={k:v for k,v in d.items() if k in ('ru',lang)}
    for k in d:
        if k not in keep: keep[k]={}
    h=h[:a]+json.dumps(keep,ensure_ascii=False)+h[b:];open(f,'w').write(h)
