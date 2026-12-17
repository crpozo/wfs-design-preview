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

# Fotos: variantes ligeras (480 a 1100 px)

`build-exact.py` genera `<foto>-640.webp`, `<foto>-750.webp` y
`<foto>-1100.webp` (necesita Pillow; sin él avisa y sigue) para las fotos de
portada, y las anuncia con `srcset` en el HTML prerenderizado:

- en la portada de cada página, más el `preload` de `inc/performance.php`.
  Con la de 640 el `sizes` pasa a ser `(max-width: 480px) 85vw, 100vw`: sin
  ese 85vw ningún móvil la elegiría (ver el comentario en el build). Es la
  imagen del LCP y va más comprimida (`PESO_640`, calidad mínima 30): encima
  lleva el velo del titular;
- en las tarjetas que repiten esas fotos más abajo (`sizes="auto, 100vw"`):
  imágenes `loading="lazy"` que van a caja completa, por `style` o por una de
  las clases de `CAJA_COMPLETA`. Si se añade otra clase de ese tipo en
  `styles.css`, hay que sumarla a esa lista.

Desde la 4.50 también las tienen las imágenes de tarjeta que no son portada de
ninguna página: a partir de 20 KB (`PESO_480`) una de 480 px y, si no llevan
la de 750, otra de 600; a partir de 90 KB (`PESO_MINIMO`) la de 750, y por
encima de 250 KB la de 1100. Chrome elige el primer candidato que llega a
ancho de la tarjeta × densidad de la pantalla (medido; no redondea al más
cercano), así que los anchos salen de esa cuenta: 480 cubre al móvil con que
mide PageSpeed (262 px × 1,75) y 600 al móvil corriente de densidad 2.

`fence-builder.js` viaja compactado (esbuild, mismas opciones que los
componentes): si esbuild falla, el build avisa y deja el original.

React no conoce ese `srcset`; `apps/wfs-links.js` lo retira si alguna vez le
cambia el `src` a una de esas imágenes.

# Assets dentro del tema (4.50)

Hasta la 4.49 solo viajaba en el tema la foto de portada de cada página; el
resto salía de GitHub Pages (caché de 10 minutos, fuera del dominio del
cliente). Desde la 4.50 `build-exact.py` copia a `wfs-site/assets/` **todo lo
que el sitio referencia** y lo lista en `assets-local.json`:

- cada archivo citado en los componentes compilados, el HTML prerenderizado,
  `page-pay.php` y el manifiesto;
- las carpetas cuyo nombre de archivo se completa en el navegador
  (`specs/`, `profiles/`, `gates/tinted/`): se copian enteras;
- lo que piden las plantillas PHP (`ASSETS_PHP`: favicon y foto del blog).

Cómo llega cada URL al dominio del sitio:

| Dónde | Quién la resuelve |
|---|---|
| HTML prerenderizado y página de pago | `wfs_localize_html()` (PHP, al servir) |
| Componentes compilados (`components/*.js`, `apps/*.js`) | el build cambia cada URL por `__wfsA + "ruta"`; `__wfsA` es `window.WFS_A`, que escriben `index.php` y `parts/blog-foot.php` |
| Plantillas PHP | `wfs_asset_url( 'ruta' )` |

El build avisa de cuántas rutas quedaron apuntando al preview
(`siguen en el preview: 1`). Esa única excepción es deliberada
(`ASSETS_FUERA`): el vídeo del curso interno pesa 38 MB y no cabe en un zip de
tema; sigue saliendo de `WFS_ASSETS`, que se puede apuntar a otro alojamiento
desde `wp-config.php`. Si el número sube, un componente está armando una ruta
de una forma que el build no reconoce: mirar el aviso que imprime.

Para un asset nuevo no hay que hacer nada: basta con referenciarlo como
`assets/...` en el componente y reconstruir. El zip ronda los 49 MB; si
WordPress rechazara la subida por tamaño, se sube la carpeta por SFTP a
`wp-content/themes/wfs-site/`.

# Vídeos de fondo de la home

`useBgVideo` (en `components/shared.jsx`) es el único sitio que arranca los
dos vídeos de la home:

- no descarga nada hasta que la página termina de cargar (portada) o hasta que
  el bloque está cerca de verse ("About");
- con `prefers-reduced-motion: reduce` o "ahorro de datos" no arranca: queda el
  póster y el botón pasa a "Play";
- `data-src-m` + `data-m` eligen la copia ligera (`*-m.mp4`): `portrait` =
  caja vertical, o un ancho máximo en px;
- `WfsVideoToggle` es el botón de pausa (WCAG 2.2.2).

La cinta de productos y la de logos tampoco se mueven solas con "reducir
movimiento" (`styles.css` y `ProductMarquee`).
