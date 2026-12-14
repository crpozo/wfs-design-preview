#!/usr/bin/env python3
"""Copia publica del tema para medirla en PageSpeed antes de instalarlo.

PageSpeed solo mide URLs publicas y el tema no se puede medir hasta que esta en
produccion. Esto genera las paginas con gen.py (el mismo banco de pruebas) y las
deja en <repo>/theme-test/, que GitHub Pages sirve en

    https://crpozo.github.io/wfs-design-preview/theme-test/

Uso, despues de `python3 build-exact.py`:

    python3 tools/testbench/publish.py
    git add ../theme-test wfs-site && git commit && git push

Lo que la copia NO lleva, y por eso su nota es el techo del tema y no la nota
que saldra en produccion:
  - Google Analytics, los dos contenedores de GTM y CallRail (una pagina de
    prueba no debe mandar visitas a la analitica real);
  - WordPress, sus plugins y el servidor de Kinsta.
Cada pagina lleva canonical a la URL real, para que Google no la indexe como
contenido propio.
"""
import os, pathlib, shutil, subprocess, sys, tempfile

HERE = pathlib.Path(__file__).resolve().parent
REPO = HERE.parents[2]
OUT = REPO / 'theme-test'
PAGES = 'https://crpozo.github.io/wfs-design-preview'
TEST = PAGES + '/theme-test'
# gen.py escribe las URLs del tema como si fuera un WordPress; en Pages el tema
# compilado ya esta publicado en wordpress-theme/wfs-site/, asi que se apunta ahi
# en vez de duplicar 20 MB dentro de theme-test/.
OLD = TEST + '/wp-content/themes/wfs-site/'
NEW = PAGES + '/wordpress-theme/wfs-site/'
esc = lambda u: u.replace('/', '\\/')

with tempfile.TemporaryDirectory() as tmp:
    src = pathlib.Path(tmp)
    r = subprocess.run([sys.executable, str(HERE / 'gen.py'), str(src)],
                       env=dict(os.environ, ORIGIN=TEST), capture_output=True, text=True)
    if r.returncode:
        sys.exit(r.stdout + r.stderr)
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    n = 0
    for f in sorted(src.rglob('index.html')):
        rel = f.relative_to(src)
        if 'wp-content' in rel.parts:
            continue
        slug = rel.parent.as_posix()
        h = f.read_text()
        h = h.replace(OLD, NEW).replace(esc(OLD), esc(NEW))
        h = h.replace('"/wp-content/themes/wfs-site/', '"' + NEW).replace(' data-ssr="1"', '')
        assert 'wp-content/themes' not in h, f'{slug}: queda una ruta de WordPress sin traducir'
        assert 'googletagmanager' not in h and 'callrail.com' not in h, f'{slug}: lleva un rastreador real'
        canon = 'https://westernfencesupply.com/' + ('' if slug == '.' else slug + '/')
        assert h.count('<head>') == 1
        h = h.replace('<head>', '<head>\n<!-- Copia de prueba del tema para medir en PageSpeed. Sin Analytics, '
                      'sin CallRail y sin WordPress. El sitio real es el de la URL canonica. -->\n'
                      '<link rel="canonical" href="' + canon + '" />', 1)
        dst = OUT / rel
        dst.parent.mkdir(parents=True, exist_ok=True)
        dst.write_text(h)
        n += 1
    (OUT / 'stub-swap.js').write_text(
        '/* Copia de prueba: CallRail no se carga aqui, los telefonos quedan como estan. */\n'
        'window.CallTrk = { swap: function () {} };\n')
    shutil.copyfile(src / 'llms.txt', OUT / 'llms.txt')

print(f'{n} paginas en {OUT}')
print(f'medir en https://pagespeed.web.dev/ con {TEST}/ (y /aluminum/, /estimate/, /contact/ ...)')
