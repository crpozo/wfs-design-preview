"""Banco de pruebas del tema: genera un sitio estatico con las plantillas reales.

Ejecuta index.php / home.php del tema ya compilado (../../wfs-site) con las
funciones de WordPress simuladas en harness.php y guarda una pagina por slug.
No es WordPress: sirve para comprobar que el PHP corre sin avisos y para abrir
el resultado en un navegador (hidratacion, CLS, contraste) antes de subir el zip.

    python3 gen.py <carpeta-de-salida> [slug ...]
    python3 -m http.server 8765 --directory <carpeta-de-salida>

La salida no lleva Analytics y CallRail se sustituye por un script simulado,
para no enviar visitas falsas. parity.js (consola del navegador) compara la
pagina hidratada contra la misma pagina dibujada por React en el cliente.
"""
import subprocess, pathlib, re, sys, os
HERE = pathlib.Path(__file__).resolve().parent
T = HERE.parent.parent / 'wfs-site'
if len(sys.argv) < 2:
    sys.exit(__doc__)
SITE = pathlib.Path(sys.argv[1]).resolve(); ORIGIN = os.environ.get('ORIGIN', 'http://localhost:8765')
SITE.mkdir(parents=True, exist_ok=True)
link = SITE / 'wp-content/themes'
link.mkdir(parents=True, exist_ok=True)
if not (link / 'wfs-site').exists(): os.symlink(T, link / 'wfs-site')
import json
slugs = sys.argv[2:] or (list(json.load(open(T / 'apps/manifest.json'))) + ['blog'])
for slug in slugs:
    r = subprocess.run(['php', str(HERE / 'harness.php'), str(T), slug, ORIGIN, 'callrail=1'], capture_output=True, text=True)
    html = r.stdout
    # sin Analytics real ni CallRail real en la prueba local
    html, ga = re.subn(r'<!-- Google tag \(gtag\.js\) -->.*?</script>\s*<script>.*?</script>', '<!-- GA omitido en la prueba local -->', html, flags=re.S)
    real = 'https://cdn.callrail.com/companies/352554209/a0eb987310e153a67544/12/swap.js'
    html = html.replace(real, ORIGIN + '/stub-swap.js').replace(real.replace('/', '\\/'), ORIGIN + '/stub-swap.js')
    assert 'cdn.callrail.com' not in html, 'CallRail real en la prueba local'
    # marca solo de prueba: si React hidrata, el nodo servido sobrevive con ella
    html = re.sub(r'(<div id="(?:root|wfs-header|wfs-footer)"[^>]*>)<(\w+)', r'\1<\2 data-ssr="1"', html)
    out = SITE / ('index.html' if slug == 'homepage' else slug + '/index.html')
    out.parent.mkdir(parents=True, exist_ok=True); out.write_text(html)
    print('%-16s %7d B  ga_removed=%d  stderr=%r' % (slug, len(html), ga, r.stderr.strip()[:300]))
# CallRail simulado: cambia los telefonos como haria el real y lo anota
(SITE / 'stub-swap.js').write_text("""window.__swapLoadedAt = performance.now();
window.CallTrk = { swap: function () { var n = 0; document.querySelectorAll('a[href^="tel:"]').forEach(function (a) {
  a.childNodes.forEach(function (c) { if (c.nodeType === 3 && c.nodeValue.indexOf('(239) 465-2482') !== -1) { c.nodeValue = c.nodeValue.replace('(239) 465-2482', '(239) 360-6524'); n++; } }); });
  window.__swapped = (window.__swapped || 0) + n; } };
window.CallTrk.swap();
""")
r = subprocess.run(['php', str(HERE / 'harness.php'), str(T), 'llms', ORIGIN], capture_output=True, text=True)
(SITE / 'llms.txt').write_text(r.stdout); print('llms.txt', len(r.stdout), 'B', repr(r.stderr.strip()[:200]))
