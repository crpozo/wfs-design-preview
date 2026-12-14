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
