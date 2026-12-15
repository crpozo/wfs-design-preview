#!/usr/bin/env python3
"""Genera el tema de WordPress 'wfs-site' a partir del sitio real.

No reinterpreta el diseño: copia los componentes y el CSS tal cual, y hace que
WordPress los sirva. Por construccion el resultado es identico al preview.
"""
import re, shutil, pathlib, json, subprocess, html

SRC   = pathlib.Path(__file__).resolve().parent.parent
OUT   = SRC / "wordpress-theme" / "wfs-site"
ASSET_BASE = "https://crpozo.github.io/wfs-design-preview/assets"

SKIP = {"index.html"}
# El blog no es una pagina React: lo sirven home.php y single.php desde el tema.
# blog.html y blog-*.html son solo el preview estatico, generado por
# wordpress-theme/tools/build.php. Si entraran aqui, el tema crearia paginas de
# WordPress para ellas y chocarian con el blog de verdad.
# pay tampoco: es una pagina autonoma sin React (la del mostrador, NFC/QR) y
# viaja al tema como plantilla page-pay.php, no como app.
# font-arvo es la pagina de prueba tipografica: vive solo en el preview.
SKIP_PREFIX = ("blog", "fence-builder", "pay", "font-")

# ---------------------------------------------------------------- limpiar
if OUT.exists():
    shutil.rmtree(OUT)
(OUT / "apps").mkdir(parents=True)
(OUT / "components").mkdir()
(OUT / "css").mkdir()

# ---------------------------------------------------------------- archivos PHP del tema
for item in sorted((SRC / "wordpress-theme" / "theme-src").iterdir()):
    dst = OUT / item.name
    # dirs_exist_ok: theme-src ya trae carpetas que el build crea antes
    # (apps/, con el arranque del blog), y sin esto copytree revienta.
    shutil.copytree(item, dst, dirs_exist_ok=True) if item.is_dir() else shutil.copy2(item, dst)

# --------------------------------------------------- assets propios del tema
LOCAL = sorted(
    str(f.relative_to(OUT / "assets")).replace("\\", "/")
    for f in (OUT / "assets").rglob("*") if f.is_file()
) if (OUT / "assets").exists() else []
(OUT / "apps").mkdir(exist_ok=True)
(OUT / "assets-local.json").write_text(json.dumps(LOCAL, indent=2))

# ---------------------------------------------------------------- componentes
# Tambien los .js planos de components/ (flow-data.js, los datos del
# cuestionario de cotizacion): no son JSX pero las paginas los cargan igual.
# Sin copiarlos, /estimate/ quedaba EN BLANCO en produccion (FLOW_DATA
# indefinido y el componente reventaba al montar).
for jsx in sorted(list((SRC / "components").glob("*.jsx")) + list((SRC / "components").glob("*.js"))):
    txt = jsx.read_text()
    # 'assets/foo.png'  ->  'https://.../assets/foo.png'
    txt = re.sub(r"(['\"])assets/", r"\1" + ASSET_BASE + "/", txt)
    (OUT / "components" / jsx.name).write_text(txt)

# ------------------------------------------------------- configurador
# fence-builder.js no es JSX ni una pagina: es el modulo window.WFSBuilder que
# las paginas de material y de porton montan dentro de si mismas. Va a apps/ y
# se le reescriben las rutas de assets igual que a los componentes.
bld = (SRC / "fence-builder.js").read_text()
bld = re.sub(r"(['\"])assets/", r"\1" + ASSET_BASE + "/", bld)
(OUT / "apps" / "fence-builder.js").write_text(bld)

# ------------------------------------------------------- visualizador 3D
# fence-3d.js va tal cual: es un paquete cerrado que no referencia ningun
# asset (casa, jardin y texturas se generan en el navegador), asi que no hay
# rutas que reescribir. Solo se descarga cuando alguien pulsa el boton.
b3d = SRC / "fence-3d.js"
if b3d.exists():
    shutil.copy2(b3d, OUT / "apps" / "fence-3d.js")

# ------------------------------------------------------- pagina de pago
# pay.html es autonoma (sin React): se convierte en la plantilla page-pay.php,
# que WordPress aplica solo a la pagina con slug "pay". Mismo origen de verdad
# que el preview; solo se reescriben las rutas de assets.
pagohtml = (SRC / "pay.html").read_text()
pagohtml = re.sub(r"(['\"])assets/", r"\1" + ASSET_BASE + "/", pagohtml)
(OUT / "page-pay.php").write_text(
    "<?php\n/**\n * Template Name: WFS Pay\n * La pagina /pay del mostrador (NFC/QR)."
    " Documento completo a proposito:\n * sin cabecera ni pie del tema, tiene que abrir"
    " al instante en un movil.\n */\n?>" + pagohtml)

# ---------------------------------------------------------------- css
css = (SRC / "styles.css").read_text()
css = re.sub(r"url\((['\"]?)assets/", r"url(\1" + ASSET_BASE + "/", css)
# Arvo auto-hospedada: styles.css la pide como fonts/*.woff2, relativo a la raiz
# del preview. En el tema el CSS vive en css/, asi que la ruta sube un nivel.
css = re.sub(r"url\((['\"]?)fonts/", r"url(\1../fonts/", css)
(OUT / "css" / "styles.css").write_text(css)

# ---------------------------------------------------------------- fuentes
# Los ficheros de Arvo (y su licencia OFL) viven en fonts/ de la raiz, que es
# la unica fuente de verdad; aqui se copian al fonts/ del tema, junto al
# LEEME.txt que ya trae theme-src.
(OUT / "fonts").mkdir(exist_ok=True)
for f in sorted((SRC / "fonts").glob("*")):
    if f.suffix in (".woff2", ".txt"):
        shutil.copy2(f, OUT / "fonts" / f.name)
try:
    subprocess.run(["npx", "--yes", "esbuild@0.24.0", str(OUT / "css" / "styles.css"),
                    "--minify", "--allow-overwrite",
                    "--outfile=" + str(OUT / "css" / "styles.css"),
                    "--log-level=error"], check=True)
    print("  CSS minificado")
except Exception as err:
    print(f"  ! CSS sin minificar: {err}")

# ---------------------------------------------------------------- paginas
RE_TITLE = re.compile(r"<title>(.*?)</title>", re.S)
# Con o sin type="text/babel": los .js planos (flow-data.js) van en el mismo
# orden del documento, que importa (los datos antes del componente que los usa).
RE_COMP  = re.compile(r'<script(?: type="text/babel")? src="components/([^"?]+)')
RE_APP   = re.compile(r'<script type="text/babel">(.*?)</script>', re.S)
RE_MOUNT = re.compile(r"ReactDOM\.createRoot\(\s*document\.getElementById\(\s*['\"]root['\"]\s*\)\s*\)\.render\(")

pages = {}
for f in sorted(SRC.glob("*.html")):
    if f.name.lower().startswith(SKIP_PREFIX): continue
    if f.name in SKIP:
        continue
    raw   = f.read_text()
    slug  = "homepage" if f.name == "Homepage.html" else f.stem.lower()
    title = RE_TITLE.search(raw).group(1).split(" · ")[0].strip()
    comps = RE_COMP.findall(raw)
    app   = RE_APP.search(raw)
    if not app:
        print(f"  ! sin App inline: {f.name}");  continue
    # En el tema la app no crea la raiz ella misma: se la entrega a wfsMount(),
    # que hidrata el HTML prerenderizado si lo hay (ver tools/prerender.js y
    # wfs_boot_script() en functions.php). El preview sigue con createRoot.
    code, hechos = RE_MOUNT.subn("window.wfsMount(", app.group(1).strip())
    if hechos != 1:
        print(f"  ! {f.name}: no encontre el createRoot de #root, la pagina ira sin prerender")
    (OUT / "apps" / f"{slug}.js").write_text(code + "\n")
    pages[slug] = {"title": title, "file": f.name, "components": comps}

(OUT / "apps" / "manifest.json").write_text(json.dumps(pages, indent=2))

# ------------------------------------------------- precompilar el JSX
# Sin esto el navegador tiene que descargar Babel (3 MB) y compilar 740 KB
# de JSX en cada carga, bloqueando el pintado. Precompilar deja el mismo
# resultado (React.createElement) hecho de antemano.
TOPDECL = re.compile(r"^(?:const|let|var|function|class|async function)\s+([A-Za-z_$][\w$]*)", re.M)

def transpile(path):
    out = path.with_suffix(".js")
    # Nombres declarados a nivel superior en el FUENTE: dentro del envoltorio
    # se reexportan todos a window, replicando el ambito global que estos
    # scripts siempre asumieron entre si (SystemTabs, MAT_LABELS y compania
    # se consumen entre archivos sin export explicito).
    names = sorted(set(TOPDECL.findall(path.read_text())))
    subprocess.run(
        ["npx", "--yes", "esbuild@0.24.0", str(path),
         "--loader:" + path.suffix + "=jsx", "--outfile=" + str(out),
         "--minify-whitespace", "--minify-syntax", "--target=es2017",
         "--allow-overwrite", "--log-level=error"],
        check=True)
    # Cada archivo va envuelto en una funcion, replicando el aislamiento que
    # Babel les daba en el preview (cada script en su propio ambito). Sin esto,
    # dos componentes que declaran la misma const de nivel superior (MAT_LABELS
    # en sections y page-projects) chocan como scripts planos: el segundo muere
    # con SyntaxError al parsearse. Los exports cruzados ya van por
    # Object.assign(window, ...), asi que el envoltorio no cambia nada mas.
    exports = ""
    if names:
        pairs = ",".join(f"{n}:typeof {n}!==\"undefined\"?{n}:window.{n}" for n in names)
        exports = ";Object.assign(window,{" + pairs + "});"
    wrapped = "(function(){" + out.read_text() + "\n" + exports + "\n})();"
    out.write_text(wrapped)
    if out != path:
        path.unlink()
    return out

try:
    for f in sorted((OUT / "components").glob("*.jsx")):
        transpile(f)
    for slug in pages:
        transpile(OUT / "apps" / f"{slug}.js")
    for page in pages.values():
        page["components"] = [c.replace(".jsx", ".js") for c in page["components"]]
    (OUT / "apps" / "manifest.json").write_text(json.dumps(pages, indent=2))
    (OUT / "precompiled").write_text("1")
    print("  JSX precompilado: se elimina Babel del navegador")
    # ------------------------------------------------- prerender
    # Con el JSX ya compilado, se genera el HTML de cada pagina para que
    # index.php lo sirva dentro de #root. Si node no esta o algo falla, el
    # tema sigue funcionando como antes (root vacio, dibujado en el navegador).
    try:
        subprocess.run(["node", str(SRC / "wordpress-theme" / "tools" / "prerender.js"), str(OUT)], check=True)
        pages = json.loads((OUT / "apps" / "manifest.json").read_text())
    except (subprocess.CalledProcessError, FileNotFoundError) as err:
        print(f"  ! sin prerender ({err}), las paginas se dibujaran en el navegador")
    # ------------------------------------------------- imagen principal en el tema
    # La imagen del primer pantallazo de cada pagina (el LCP) viaja dentro del
    # tema: asi sale del mismo dominio que el HTML, por la conexion que ya
    # esta abierta, en vez de esperar a conectar con el servidor del preview.
    # El resto de imagenes sigue saliendo de alli. wfs_local_assets() lee esta
    # lista y tanto PHP (HTML prerenderizado) como wfs-links.js cambian la URL.
    copiadas = 0
    for page in pages.values():
        hero = page.get("hero", "")
        if not hero.startswith(ASSET_BASE + "/"):
            continue
        rel = hero[len(ASSET_BASE) + 1:].split("?")[0]
        origen = SRC / "assets" / rel
        if origen.is_file():
            destino = OUT / "assets" / rel
            destino.parent.mkdir(parents=True, exist_ok=True)
            if not destino.exists():
                shutil.copy2(origen, destino); copiadas += 1
    # ---------------------------------------------- portada ligera para movil
    # La foto de portada mide entre 1100 y 1600 px de ancho, que es lo que
    # necesita un escritorio o un movil de pantalla muy densa. A un movil
    # corriente le basta la mitad, y bajarse la grande le costaba cerca de un
    # segundo de LCP en PageSpeed (2,9 s en /aluminum/). Aqui se generan copias
    # mas estrechas dentro del tema y se anuncian con srcset en el <img> de
    # portada del HTML prerenderizado y en su preload: el navegador elige.
    # Solo se toca el HTML servido. React no cambia atributos al hidratar, y
    # si la pagina se redibuja en el navegador (espanol o modo Contractor)
    # queda como antes, con la imagen completa.
    ligeras = 0
    try:
        from PIL import Image
    except ImportError:
        Image = None
        print("  ! sin Pillow (pip install pillow): la portada no tendra variantes ligeras")
    hechas = {}
    for slug, page in pages.items():
        page.pop("hero_srcset", None); page.pop("hero_sizes", None)
        hero = page.get("hero", "")
        if Image is None or not hero.startswith(ASSET_BASE + "/"):
            continue
        rel = hero[len(ASSET_BASE) + 1:].split("?")[0]
        completa = OUT / "assets" / rel
        if not completa.is_file() or completa.suffix.lower() not in (".webp", ".jpg", ".jpeg", ".png"):
            continue
        if rel not in hechas:
            variantes = []
            with Image.open(completa) as im:
                ancho, alto = im.size
                # Los anchos salen de lo que pide cada pantalla (ancho CSS x
                # densidad), porque el navegador elige el primer candidato que
                # LLEGA a ese numero, no el mas cercano: 750 cubre los moviles
                # de densidad 2 (360 y 375 px) y el movil con que mide
                # PageSpeed (412 x 1,75 = 721); 1100 cubre los de densidad
                # ~2,6 a 3 (360 a 412 px). Con 640 y 960, que fue el primer
                # intento, esos moviles se saltaban la variante y bajaban la
                # grande. La de 750 va mas comprimida: encima lleva el velo
                # oscuro del titular y la diferencia no se ve.
                for w, calidad in ((750, 64), (1100, 70)):
                    if w > ancho * 0.8:
                        continue
                    vrel = f"{rel.rsplit('.', 1)[0]}-{w}.webp"
                    destino = OUT / "assets" / vrel
                    im.convert("RGB").resize((w, round(alto * w / ancho)), Image.LANCZOS).save(
                        destino, "WEBP", quality=calidad, method=6)
                    if destino.stat().st_size < completa.stat().st_size * 0.85:
                        variantes.append((vrel, w)); ligeras += 1
                    else:
                        destino.unlink()
            hechas[rel] = (variantes, ancho)
        variantes, ancho = hechas[rel]
        pre = OUT / "prerender" / f"{slug}.html"
        if not variantes or not pre.is_file():
            continue
        srcset = ", ".join([f"{ASSET_BASE}/{v} {w}w" for v, w in variantes] + [f"{hero} {ancho}w"])
        extra = f' srcset="{html.escape(srcset, quote=True)}" sizes="100vw" fetchpriority="high"'
        doc, n = re.subn(
            r'(<img\b[^>]*?\ssrc="' + re.escape(html.escape(hero, quote=True)) + r'")',
            lambda m: m.group(1) + extra, pre.read_text(), count=1)
        if n:
            pre.write_text(doc)
            page["hero_srcset"] = srcset
            page["hero_sizes"] = "100vw"
    # ------------------------------------------- las mismas fotos, en tarjetas
    # Esas fotos se repiten mas abajo como tarjetas de 200 a 400 px (la
    # comparativa de materiales, los articulos). Bajarlas enteras, a 300 KB
    # cada una, le quitaba ancho de banda a la portada: /materials-comparison/
    # marcaba 4,7 s de LCP en movil. Se les anuncia el mismo srcset. Solo a las
    # que son lazy y van a caja completa (width y height al 100 %), para que el
    # tamano en pantalla lo siga mandando el CSS; "sizes=auto" hace que el
    # navegador elija segun el ancho real de la tarjeta y, donde no lo
    # entiende, vale el 100vw de reserva. Si React cambia luego el src de una
    # de estas imagenes, wfs-links.js le quita el srcset (ver alli).
    en_tarjetas = set()
    # Clases de styles.css que tambien dan a la imagen la caja completa de su
    # contenedor (position absolute, inset 0, width y height al 100 %).
    CAJA_COMPLETA = ("wfs-msys__img", "wfs-areas-cta__bg")
    def _tarjeta(m):
        tag = m.group(0)
        estilo = re.search(r'\sstyle="([^"]*)"', tag)
        clase = re.search(r'\sclass="([^"]*)"', tag)
        fuente = re.search(r'\ssrc="([^"]+)"', tag)
        a_caja = (estilo and "width: 100%" in estilo.group(1) and "height: 100%" in estilo.group(1)) or (
            clase and any(c in CAJA_COMPLETA for c in clase.group(1).split()))
        if " srcset=" in tag or 'loading="lazy"' not in tag or not fuente or not a_caja:
            return tag
        src = html.unescape(fuente.group(1))
        if not src.startswith(ASSET_BASE + "/"):
            return tag
        variantes, ancho = hechas.get(src[len(ASSET_BASE) + 1:].split("?")[0], ((), 0))
        if not variantes:
            return tag
        cands = [f"{ASSET_BASE}/{v} {w}w" for v, w in variantes]
        en_tarjetas.update(c.split(" ")[0] for c in cands)
        srcset = html.escape(", ".join(cands + [f"{src} {ancho}w"]), quote=True)
        return tag[:fuente.end()] + f' srcset="{srcset}" sizes="auto, 100vw"' + tag[fuente.end():]
    for slug in pages:
        pre = OUT / "prerender" / f"{slug}.html"
        if pre.is_file():
            antes = pre.read_text()
            despues = re.sub(r"<img\b[^>]*>", _tarjeta, antes)
            if despues != antes:
                pre.write_text(despues)
    # Una variante que ninguna pagina anuncia no viaja en el tema (la portada
    # de la home es el poster de un video, no un <img>, y no admite srcset).
    usadas = en_tarjetas | {c.split(" ")[0] for p in pages.values() for c in p.get("hero_srcset", "").split(", ") if c}
    for variantes, _ in hechas.values():
        for vrel, _w in variantes:
            if f"{ASSET_BASE}/{vrel}" not in usadas:
                (OUT / "assets" / vrel).unlink(missing_ok=True); ligeras -= 1
    (OUT / "apps" / "manifest.json").write_text(json.dumps(pages, indent=2))
    LOCAL = sorted(
        str(f.relative_to(OUT / "assets")).replace("\\", "/")
        for f in (OUT / "assets").rglob("*") if f.is_file()
    )
    (OUT / "assets-local.json").write_text(json.dumps(LOCAL, indent=2))
    print(f"  imagenes principales dentro del tema: {copiadas}   variantes ligeras: {ligeras}")
except (subprocess.CalledProcessError, FileNotFoundError) as err:
    print(f"  ! sin esbuild ({err}), el tema cargara Babel en el navegador")
print(f"  paginas: {len(pages)}   componentes: {len(list((OUT/'components').glob('*.jsx')))}")
