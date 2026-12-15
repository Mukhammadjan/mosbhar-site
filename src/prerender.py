import http.server, threading, os, re, json, shutil, sys
from playwright.sync_api import sync_playwright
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
LS=['ru','en','uz','hi']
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
            u=upath(r,l);pg.goto('http://127.0.0.1:8765'+u);pg.wait_for_timeout(500)
            cur='p-soha' if r.startswith('soha-') else 'p-'+r
            # strip other pages
            pg.evaluate("""cur=>{document.querySelectorAll('main .pg').forEach(e=>{if(e.id!==cur){e.querySelectorAll('style').forEach(st=>document.head.appendChild(st));e.remove()}});
              document.querySelectorAll('.sd').forEach((e,i)=>{e.classList.toggle('on',i===0)});}""",cur)
            html='<!DOCTYPE html>\n'+pg.evaluate("document.documentElement.outerHTML")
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
        x.append(f'<url><loc>https://mosbhar.com{upath(r,l)}</loc>'+''.join(f'<xhtml:link rel="alternate" hreflang="{a}" href="https://mosbhar.com{upath(r,a)}"/>' for a in LS)+f'<xhtml:link rel="alternate" hreflang="x-default" href="https://mosbhar.com{upath(r,"ru")}"/><changefreq>monthly</changefreq><priority>{"1.0" if r=="bosh" else "0.8"}</priority></url>')
x.append('</urlset>');open(OUT+'/sitemap.xml','w').write('\n'.join(x))
open(OUT+'/robots.txt','w').write('User-agent: *\nAllow: /\nDisallow: /send.php\n\nSitemap: https://mosbhar.com/sitemap.xml\n')
for row in report: print(row)
print('ERR',errs)
import glob
for f in glob.glob('/home/claude/build/static/*')+glob.glob('/home/claude/build/static/.*'): shutil.copy(f,OUT)
# prune i18n dictionaries: keep ru (for emails) + page language
for f in glob.glob(OUT+'/**/*.html',recursive=True):
    h=open(f).read();a=h.find('const I18N=')+len('const I18N=');b=h.find(';\nconst PAT=',a)
    if a<len('const I18N=') or b<0: continue
    d=json.loads(h[a:b]);lang=re.search(r'<html[^>]*lang="([a-z]+)',h).group(1)
    keep={k:v for k,v in d.items() if k in ('ru',lang)}
    for k in d:
        if k not in keep: keep[k]={}
    h=h[:a]+json.dumps(keep,ensure_ascii=False)+h[b:];open(f,'w').write(h)
