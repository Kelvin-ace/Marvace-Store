"""Compare captured live internal links against local public GET routes."""
import json
import urllib.parse
import urllib.request
import urllib.error
import sys

with open('storage/audit/live/audit.json',encoding='utf-8') as handle:
    captures=json.load(handle)
paths=set()
for capture in captures:
    for link in capture.get('links',[]):
        parsed=urllib.parse.urlparse(link.get('href',''))
        if parsed.hostname in ('edaps.store','www.edaps.store') and parsed.path:
            paths.add(parsed.path)
results=[]
base='https://edaps.store' if '--live' in sys.argv else 'http://127.0.0.1:8086'
if '--live' in sys.argv:
    paths={p for p in paths if p.startswith(('/blog/page/','/category/','/author/','/tag/','/product-tag/','/brand/','/2021/'))}
for path in sorted(paths):
    try:
        with urllib.request.urlopen(base+path,timeout=8) as response:
            status=response.status
    except urllib.error.HTTPError as error:
        status=error.code
    except Exception:
        status=0
    results.append((status,path))
for status,path in results:
    if status!=200 or '--live' in sys.argv: print(status,path)
print(f'{sum(status==200 for status,_ in results)}/{len(results)} live-linked paths return HTTP 200 locally')
