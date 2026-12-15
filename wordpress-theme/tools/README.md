# Preview estático del blog

Genera `blog.html` y una página por entrada en la raíz del repo, para poder ver
el blog en el preview de GitHub Pages **antes** de instalarlo en WordPress.

```bash
cd wordpress-theme/tools
SRC=../theme-src OUT=../.. php build.php
```

Renderiza las plantillas reales (`home.php`, `single.php`) sustituyendo las
funciones de WordPress, así que **lo que se ve es exactamente lo que sirve el
tema**: si una plantilla se rompe, se rompe aquí también.

El contenido de muestra está en `posts.php` y sale del propio sitio (código de
piscinas, comparativa de materiales, fabricación de portones). Si a marketing le
sirve alguno, puede publicarlo tal cual.

# Prerender y banco de pruebas del tema

`build-exact.py` llama a `prerender.js`, que deja en `wfs-site/prerender/` el
HTML de cada página. `index.php` lo imprime dentro de `#root` y el navegador lo
hidrata en vez de dibujarlo desde cero. Para desactivarlo en producción sin
reinstalar: `define( 'WFS_NO_PRERENDER', true );` en `wp-config.php`.

`testbench/` sirve para revisar el tema compilado en un navegador **sin
WordPress**, antes de subir el zip:

```bash
cd wordpress-theme
python3 build-exact.py
python3 tools/testbench/gen.py /tmp/wfs-site-test
python3 -m http.server 8765 --directory /tmp/wfs-site-test
```

`gen.py` ejecuta `index.php` y `home.php` con las funciones de WordPress
simuladas (`harness.php`), sin Analytics y con CallRail simulado. Con el sitio
abierto, pegar `testbench/parity.js` en la consola y ejecutar:

```js
await wfsParity(null, 375)    // móvil, todas las páginas
await wfsParity(null, 1280)   // escritorio
```

`failed` debe salir vacío: cada página hidrata, tiene un solo `<h1>` y un
`<main>`, no desborda, no tiene campos sin etiqueta ni errores de consola, y se
ve igual que dibujada por React en el cliente. Esto último importa porque
`styles.css` tiene reglas que leen el texto del atributo `style`
(`[style*="grid-template-columns: 1fr 1fr"]`), y el prerender tiene que
escribirlo exactamente como lo escribe el navegador.

# Medir el tema en PageSpeed antes de instalarlo

PageSpeed solo mide URLs públicas. `testbench/publish.py` deja una copia del
tema compilado en `theme-test/` (raíz del repo), que GitHub Pages sirve en
`https://crpozo.github.io/wfs-design-preview/theme-test/`:

```bash
cd wordpress-theme
python3 build-exact.py
python3 tools/testbench/publish.py
git add -A ../theme-test . && git commit -m "..." && git push
```

La copia no lleva Analytics, Tag Manager ni CallRail (el script falla si queda
alguna referencia) y su `canonical` apunta a producción, así que no compite en
buscadores. Su nota es el **techo del tema**, no la de producción: allí se
suman las etiquetas de marketing, WordPress y Kinsta.

# Fotos grandes: variantes de 750 y 1100 px

`build-exact.py` genera `<foto>-750.webp` y `<foto>-1100.webp` (necesita
Pillow; sin él avisa y sigue) para las fotos de portada, y las anuncia con
`srcset` en el HTML prerenderizado:

- en la portada de cada página (`sizes="100vw"`, más el `preload` de
  `inc/performance.php`);
- en las tarjetas que repiten esas fotos más abajo (`sizes="auto, 100vw"`):
  imágenes `loading="lazy"` que van a caja completa, por `style` o por una de
  las clases de `CAJA_COMPLETA`. Si se añade otra clase de ese tipo en
  `styles.css`, hay que sumarla a esa lista.

React no conoce ese `srcset`; `apps/wfs-links.js` lo retira si alguna vez le
cambia el `src` a una de esas imágenes.
