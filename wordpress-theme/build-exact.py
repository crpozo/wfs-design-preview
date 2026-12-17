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
# Desde la 4.50 viaja sin espacios ni comentarios, con las mismas opciones que
# los componentes (no se renombra nada: solo se compacta). Son 69 KB de fuente
# comentado que cargan las once paginas de material y de porton antes de
# pintar. Si esbuild falla o el resultado no pasa node --check, se queda el
# original, que funciona igual.
try:
    _bld = OUT / "apps" / "fence-builder.js"
    _min = OUT / "apps" / "fence-builder.min.tmp.js"
    subprocess.run(
        ["npx", "--yes", "esbuild@0.24.0", str(_bld), "--outfile=" + str(_min),
         "--minify-whitespace", "--minify-syntax", "--target=es2017",
         "--allow-overwrite", "--log-level=error"],
        check=True)
    subprocess.run(["node", "--check", str(_min)], check=True)
    if "WFSBuilder" in _min.read_text() and _min.stat().st_size < _bld.stat().st_size:
        _bld.write_text(_min.read_text())
    _min.unlink(missing_ok=True)
except Exception as _e:  # el tema sigue saliendo, con el configurador sin compactar
    print("  ! fence-builder.js va sin compactar:", _e)
    (OUT / "apps" / "fence-builder.min.tmp.js").unlink(missing_ok=True)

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
    " al instante en un movil.\n * Los assets que viajan en el tema se sirven desde"
    " este dominio (wfs_localize_html).\n */\n"
    "if ( function_exists( 'wfs_localize_html' ) ) { ob_start( 'wfs_localize_html' ); }\n?>" + pagohtml)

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

# ------------------------------------------------- literales de texto de un JS
# Para cambiar la URL de un asset dentro de un JS ya compilado hay que saber
# en que literal vive: no es lo mismo "https://.../x.png" a secas que esa URL
# metida en un trozo de HTML ('<img src="https://.../x.png">'), donde las
# comillas que la rodean no son de JavaScript. Este recorrido devuelve cada
# literal con su comilla. No es un parser completo: distingue textos,
# plantillas, comentarios y expresiones regulares, que es lo que hace falta.
# Lo que salga de aqui se valida despues con `node --check`.
_ANTES_DE_REGEX = set("(,=:[!&|?{};+-*%<>~^")
_PALABRA_ANTES_DE_REGEX = {"return", "typeof", "case", "in", "of", "delete", "void", "throw",
                           "new", "do", "else", "instanceof", "yield", "await"}

def js_literales(src):
    """[(inicio, fin, comilla)] del CONTENIDO de cada literal, sin sus comillas.
    comilla es ' o " y, para cada tramo de texto de una plantilla, `."""
    out, n, i = [], len(src), 0
    prev, word, pila = "", "", []

    def plantilla(i):
        ini = i
        while i < n:
            c = src[i]
            if c == "\\":
                i += 2; continue
            if c == "`":
                out.append((ini, i, "`")); return i + 1, False
            if c == "$" and src[i + 1:i + 2] == "{":
                out.append((ini, i, "`")); return i + 2, True
            i += 1
        return n, False

    while i < n:
        c = src[i]
        if c in " \t\r\n":
            i += 1; continue
        if c == "/" and src[i + 1:i + 2] == "/":
            j = src.find("\n", i); i = n if j < 0 else j; continue
        if c == "/" and src[i + 1:i + 2] == "*":
            j = src.find("*/", i + 2); i = n if j < 0 else j + 2; continue
        if c in "\"'":
            j = i + 1
            while j < n and src[j] != c:
                j += 2 if src[j] == "\\" else 1
            out.append((i + 1, j, c)); i = j + 1; prev, word = "a", ""; continue
        if c == "`" or (c == "}" and pila and pila[-1] == 0):
            if c == "}":
                pila.pop()
            i, abre = plantilla(i + 1)
            if abre:
                pila.append(0); prev, word = "(", ""
            else:
                prev, word = "a", ""
            continue
        if c in "{}" and pila:
            pila[-1] += 1 if c == "{" else -1
        if c == "/" and (prev == "" or prev in _ANTES_DE_REGEX or word in _PALABRA_ANTES_DE_REGEX):
            j, clase = i + 1, False
            while j < n and src[j] != "\n":
                d = src[j]
                if d == "\\":
                    j += 2; continue
                if d == "[":
                    clase = True
                elif d == "]":
                    clase = False
                elif d == "/" and not clase:
                    break
                j += 1
            i = j + 1
            while i < n and src[i].isalpha():
                i += 1
            prev, word = "a", ""; continue
        if c.isalnum() or c in "_$":
            j = i
            while j < n and (src[j].isalnum() or src[j] in "_$"):
                j += 1
            word, prev, i = src[i:j], "a", j; continue
        prev, word, i = c, "", i + 1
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
    # ------------------------------------------------- todos los assets en el tema
    # Hasta la 4.49 solo viajaba en el tema la imagen del primer pantallazo y
    # el resto salia de GitHub Pages (el preview), con cache de 10 minutos y
    # fuera del control de WFS. Desde la 4.50 viaja todo lo que el sitio
    # referencia: sale del mismo dominio que el HTML y con la cache de un ano
    # que el hosting da a los archivos del tema. Se copia:
    #   - cada archivo citado en los componentes compilados, el HTML
    #     prerenderizado, la pagina de pago y el manifiesto;
    #   - las carpetas que el codigo completa con un nombre calculado
    #     ("assets/profiles/" + color + ".jpg"): se detectan porque lo citado
    #     no es un archivo sino el principio de varios;
    #   - lo que piden las plantillas PHP (ASSETS_PHP).
    # Queda fuera ASSETS_FUERA: el video del curso interno pesa 38 MB y no cabe
    # en un zip de tema; sigue saliendo de WFS_ASSETS (ver functions.php).
    ASSETS_PHP   = ("favicon.svg", "hero-warehouse.webp")
    ASSETS_FUERA = ("training/wfs-training-tutorial.mp4",)
    RE_ASSET = re.compile(re.escape(ASSET_BASE) + r"/([A-Za-z0-9_./%-]*)")
    JS_DEL_TEMA = sorted(list((OUT / "components").glob("*.js")) + list((OUT / "apps").glob("*.js")))
    EN_ORIGEN = sorted(
        str(f.relative_to(SRC / "assets")).replace("\\", "/")
        for f in (SRC / "assets").rglob("*") if f.is_file() and not f.name.startswith("."))
    citados = set(ASSETS_PHP)
    for f in JS_DEL_TEMA + sorted((OUT / "prerender").glob("*.html")) + [OUT / "page-pay.php", OUT / "apps" / "manifest.json"]:
        if f.is_file():
            citados.update(RE_ASSET.findall(f.read_text(errors="ignore")))
    copiadas = 0
    for cita in sorted(citados):
        if not cita:
            print("  ! un componente arma la ruta de un asset desde la raiz de assets/: ese no viaja en el tema")
            continue
        for rel in ([cita] if cita in EN_ORIGEN else [r for r in EN_ORIGEN if r.startswith(cita)]):
            if rel in ASSETS_FUERA:
                continue
            destino = OUT / "assets" / rel
            if not destino.exists():
                destino.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(SRC / "assets" / rel, destino); copiadas += 1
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
                #
                # Desde la 4.50 hay ademas una de 640. Con sizes="100vw" nadie
                # la elegiria (ver arriba), asi que la portada declara que en
                # un movil ocupa el 85 % del ancho (HERO_SIZES): es pedirle al
                # navegador un 15 % menos de densidad en una foto que va bajo
                # el velo del titular. Con eso el movil de densidad 2 de hasta
                # 375 px (375 x 0,85 x 2 = 638) y el de PageSpeed
                # (412 x 0,85 x 1,75 = 613) bajan la de 640, y un
                # iPhone (390 x 0,85 x 3 = 995) la de 1100 en vez de la
                # completa. Es la imagen del LCP: cada 50 KB son 0,25 s en la
                # medicion movil, y las portadas de 750 pesaban hasta 150 KB.
                # Si aun asi pasa de PESO_640, se baja la calidad hasta 30.
                PESO_640 = 70 * 1024
                for w, calidad in ((640, 42), (750, 64), (1100, 70)):
                    if w > ancho * 0.8:
                        continue
                    vrel = f"{rel.rsplit('.', 1)[0]}-{w}.webp"
                    destino = OUT / "assets" / vrel
                    reducida = im.convert("RGB").resize((w, round(alto * w / ancho)), Image.LANCZOS)
                    reducida.save(destino, "WEBP", quality=calidad, method=6)
                    while w == 640 and destino.stat().st_size > PESO_640 and calidad > 30:
                        calidad -= 4
                        reducida.save(destino, "WEBP", quality=calidad, method=6)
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
        HERO_SIZES = "(max-width: 480px) 85vw, 100vw" if any(w == 640 for _v, w in variantes) else "100vw"
        extra = f' srcset="{html.escape(srcset, quote=True)}" sizes="{HERO_SIZES}" fetchpriority="high"'
        doc, n = re.subn(
            r'(<img\b[^>]*?\ssrc="' + re.escape(html.escape(hero, quote=True)) + r'")',
            lambda m: m.group(1) + extra, pre.read_text(), count=1)
        if n:
            pre.write_text(doc)
            page["hero_srcset"] = srcset
            page["hero_sizes"] = HERO_SIZES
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
    def _de_tarjeta(tag):
        """(fuente, src) si el <img> es lazy, va a caja completa, sale de los
        assets y todavia no lleva srcset; si no, None."""
        estilo = re.search(r'\sstyle="([^"]*)"', tag)
        clase = re.search(r'\sclass="([^"]*)"', tag)
        fuente = re.search(r'\ssrc="([^"]+)"', tag)
        a_caja = (estilo and "width: 100%" in estilo.group(1) and "height: 100%" in estilo.group(1)) or (
            clase and any(c in CAJA_COMPLETA for c in clase.group(1).split()))
        if " srcset=" in tag or 'loading="lazy"' not in tag or not fuente or not a_caja:
            return None
        src = html.unescape(fuente.group(1))
        return (fuente, src) if src.startswith(ASSET_BASE + "/") else None
    # Las fotos de obra (1600 x 1200, de 200 a 490 KB) no son portada de nada,
    # pero salen en galerias y tarjetas de 170 a 400 px en media docena de
    # paginas: en un movil se bajaban enteras. Desde la 4.50 tambien tienen
    # variante de 750 y, las de mas de 250 KB, de 1100. Se limita a las que
    # pesan (PESO_MINIMO): por debajo el ahorro no paga el archivo extra.
    PESO_MINIMO, PESO_1100 = 90 * 1024, 250 * 1024
    # Las miniaturas de perfil (800 x 500) y de producto (640 x 640) pesan de
    # 20 a 110 KB y se pintan en tarjetas de 160 a 300 px. Son lazy, pero las
    # de la primera fila caen dentro del margen en que el navegador ya las
    # pide, y en /aluminum/ cuatro de ellas (160 KB) le disputaban la linea a
    # la portada: 2,0 s de LCP en movil con la portada ya en 72 KB. A partir
    # de PESO_480 tienen una variante de 480 px, que cubre una tarjeta de
    # hasta 270 px en un movil de densidad 1,75 (el de PageSpeed) y de 480 en
    # un escritorio corriente, y otra de 600 para el movil de densidad 2, que
    # con una tarjeta de 262 px pide 524 (Chrome se queda con el primer
    # candidato que LLEGA a la densidad de la pantalla, medido: con 480 y 800
    # ese movil bajaba la de 800). La de 600 no se genera si ya hay una de
    # 750, que queda cerca. Una pantalla mas densa sigue pidiendo la completa.
    PESO_480 = 20 * 1024
    if Image is not None:
        pedidas = set()
        for slug in pages:
            pre = OUT / "prerender" / f"{slug}.html"
            if pre.is_file():
                for tag in re.findall(r"<img\b[^>]*>", pre.read_text()):
                    dato = _de_tarjeta(tag)
                    if dato:
                        pedidas.add(dato[1][len(ASSET_BASE) + 1:].split("?")[0])
        for rel in sorted(pedidas - set(hechas)):
            completa = OUT / "assets" / rel
            if not completa.is_file() or completa.suffix.lower() not in (".webp", ".jpg", ".jpeg", ".png"):
                continue
            peso = completa.stat().st_size
            if peso < PESO_480:
                continue
            variantes = []
            with Image.open(completa) as im:
                ancho, alto = im.size
                # Un PNG con transparencia conserva su canal alfa: pasado a
                # RGB el fondo saldria negro.
                modo = "RGBA" if (im.mode in ("RGBA", "LA") or "transparency" in im.info) else "RGB"
                con_750 = peso >= PESO_MINIMO and 750 <= ancho * 0.8
                for w, calidad in ((480, 78), (600, 76), (750, 72), (1100, 72)):
                    if w > ancho * 0.8 or (w == 600 and con_750) or (w == 750 and not con_750) or (
                            w == 1100 and peso < PESO_1100):
                        continue
                    vrel = f"{rel.rsplit('.', 1)[0]}-{w}.webp"
                    destino = OUT / "assets" / vrel
                    im.convert(modo).resize((w, round(alto * w / ancho)), Image.LANCZOS).save(
                        destino, "WEBP", quality=calidad, method=6)
                    if destino.stat().st_size < peso * 0.85:
                        variantes.append((vrel, w)); ligeras += 1
                    else:
                        destino.unlink()
            hechas[rel] = (variantes, ancho)
    def _tarjeta(m):
        tag = m.group(0)
        dato = _de_tarjeta(tag)
        if not dato:
            return tag
        fuente, src = dato
        variantes, ancho = hechas.get(src[len(ASSET_BASE) + 1:].split("?")[0], ((), 0))
        if not variantes:
            return tag
        cands = [f"{ASSET_BASE}/{v} {w}w" for v, w in variantes]
        en_tarjetas.update(c.split(" ")[0] for c in cands)
        srcset = html.escape(", ".join(cands + [f"{src} {ancho}w"]), quote=True)
        # Si el componente ya declara el ancho de su tarjeta (sizes="..."), ese
        # es el valor de reserva en vez de 100vw: lo usan los navegadores que
        # no entienden "auto" y Chrome cuando elige antes de tener la caja.
        propio = re.search(r'\ssizes="([^"]*)"', tag)
        if propio:
            if propio.group(1).strip().lower().startswith("auto"):
                return tag[:fuente.end()] + f' srcset="{srcset}"' + tag[fuente.end():]
            tag = tag[:propio.start()] + f' sizes="auto, {propio.group(1)}"' + tag[propio.end():]
            fuente = re.search(r'\ssrc="([^"]+)"', tag)
            return tag[:fuente.end()] + f' srcset="{srcset}"' + tag[fuente.end():]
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
    # --------------------------------------------- las rutas, dentro del JS
    # Los componentes compilados llevan escrita la URL del preview en cada
    # ruta de asset. Si se dejara asi, cada imagen que React crea en el
    # navegador (un carrusel, una pestana, la pagina en espanol) se pediria a
    # GitHub Pages. Cada URL de un asset que viaja en el tema pasa a ser
    # __wfsA + "ruta", donde __wfsA es la carpeta assets/ del tema en el
    # dominio que sea (window.WFS_A, que escribe index.php). Va con la URL del
    # preview de reserva, por si una pagina guardada en cache por una version
    # anterior del tema carga este JS sin haber definido WFS_A.
    # El HTML prerenderizado y el manifiesto conservan la URL del preview: la
    # cambia PHP al servir (wfs_localize_html), que es quien sabe el dominio.
    locales = set(LOCAL)
    def _viaja(rel, hasta_el_final):
        if rel in locales:
            return True
        # El principio de un nombre que se completa en el navegador
        # ("profiles/" + color + ".jpg"): vale si todo lo que empieza asi viaja.
        return bool(hasta_el_final and rel and any(l.startswith(rel) for l in locales)
                    and not any(x.startswith(rel) for x in ASSETS_FUERA))
    def _rutas_al_tema(src):
        """Devuelve (nuevo, cambiadas, pendientes)."""
        tramos, cambiadas, cubierto = [], 0, 0
        for ini, fin, q in js_literales(src):
            texto = src[ini:fin]
            # Un texto entre comillas no puede ocupar dos lineas. Si sale uno,
            # el recorrido ha perdido el paso y nada de lo que diga es fiable.
            if q != "`" and "\n" in texto:
                return src, 0, -1
            if ASSET_BASE not in texto:
                continue
            cubierto += texto.count(ASSET_BASE)
            hechas_aqui = 0
            def _una(m):
                nonlocal hechas_aqui
                if not _viaja(m.group(1), m.end() == len(texto)):
                    return m.group(0)
                hechas_aqui += 1
                return ("${__wfsA}" if q == "`" else q + "+__wfsA+" + q) + m.group(1)
            nuevo = RE_ASSET.sub(_una, texto)
            if not hechas_aqui:
                continue
            if q == "`":
                tramos.append((ini, fin, nuevo))
            else:
                # Clave de objeto ({"https://...": 1}): ahi no cabe una expresion.
                antes, despues = src[:ini - 1].rstrip()[-1:], src[fin + 1:].lstrip()[:1]
                if despues == ":" and antes in ("{", ","):
                    continue
                entero = q + nuevo + q
                if entero.startswith(q + q + "+"):
                    entero = entero[3:]
                tramos.append((ini - 1, fin + 1, "(" + entero + ")"))
            cambiadas += hechas_aqui
        for ini, fin, nuevo in reversed(tramos):
            src = src[:ini] + nuevo + src[fin:]
        return src, cambiadas, cubierto
    DECL = 'var __wfsA=window.WFS_A||"' + ASSET_BASE + '/";'
    rutas = quedan = 0
    for f in JS_DEL_TEMA:
        original = f.read_text()
        if ASSET_BASE not in original:
            continue
        nuevo, n, cubierto = _rutas_al_tema(original)
        if cubierto != original.count(ASSET_BASE):
            print(f"  ! {f.name}: hay rutas de assets fuera de un literal de texto; se deja como estaba")
            quedan += original.count(ASSET_BASE); continue
        if not n:
            quedan += original.count(ASSET_BASE); continue
        nuevo = ("(function(){" + DECL + nuevo[len("(function(){"):]) if nuevo.startswith("(function(){") else DECL + "\n" + nuevo
        f.write_text(nuevo)
        try:
            subprocess.run(["node", "--check", str(f)], check=True, capture_output=True)
        except (subprocess.CalledProcessError, FileNotFoundError) as err:
            f.write_text(original)
            print(f"  ! {f.name}: el JS reescrito no pasa `node --check` ({err}); se deja como estaba")
            quedan += original.count(ASSET_BASE); continue
        rutas += n
        quedan += nuevo.count(ASSET_BASE) - 1          # la de reserva no cuenta
    print(f"  assets copiados al tema: {copiadas}   variantes ligeras: {ligeras}   total: {len(LOCAL)}")
    print(f"  rutas de assets en el JS apuntando al tema: {rutas}   siguen en el preview: {quedan}")
except (subprocess.CalledProcessError, FileNotFoundError) as err:
    print(f"  ! sin esbuild ({err}), el tema cargara Babel en el navegador")
print(f"  paginas: {len(pages)}   componentes: {len(list((OUT/'components').glob('*.jsx')))}")
