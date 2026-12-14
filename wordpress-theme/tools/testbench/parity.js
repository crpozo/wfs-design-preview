/* Paridad entre la pagina hidratada y la misma pagina dibujada en el cliente.

   Para pegar en la consola del navegador, estando en cualquier URL del sitio de
   prueba que genera gen.py (por ejemplo http://localhost:8765/llms.txt):

       r = await wfsParity(['/', '/aluminum/', '/blog/'], 375)
       r = await wfsParity(null, 1280)        // null = todas las paginas

   Por cada pagina abre dos iframes: uno con el HTML tal como lo sirve PHP (React
   lo hidrata) y otro con #root vacio (React lo dibuja desde cero, que es lo que
   hacia el tema antes del prerender). Luego compara, elemento por elemento:

     - que elementos cumple cada regla [style*="..."] de styles.css;
     - 19 propiedades calculadas (color, fondo, tamano de letra, rejilla, ...).

   Si todo coincide, el prerender no cambia nada de lo que ve el visitante. La
   causa tipica de una diferencia es que canonStyles() de tools/prerender.js no
   escribio un atributo style igual que el navegador.

   Tambien anota, de la pagina hidratada: si monto, si de verdad hidrato (nodo
   con data-ssr), cuantos <h1> y <main> hay, desborde horizontal, campos de
   formulario visibles sin etiqueta y errores de consola. */
window.wfsParity = async function (paths, width, opts) {
  opts = opts || {};
  const origin = location.origin;
  const THEME = '/wp-content/themes/wfs-site/';
  if (!paths) {
    const manifest = await (await fetch(THEME + 'apps/manifest.json', { cache: 'no-store' })).json();
    paths = Object.keys(manifest).map((s) => (s === 'homepage' ? '/' : '/' + s + '/')).concat(['/blog/']);
  }
  const css = await (await fetch(THEME + 'css/styles.css', { cache: 'no-store' })).text();
  const sels = [...new Set(css.match(/\[style[*^$~|]?="[^"]*"\]/g) || [])];
  const PROPS = ['color', 'backgroundColor', 'fontSize', 'display', 'gridTemplateColumns', 'borderTopWidth',
    'borderTopColor', 'borderBottomWidth', 'paddingTop', 'paddingBottom', 'paddingLeft', 'position', 'top',
    'textAlign', 'justifySelf', 'aspectRatio', 'rowGap', 'flexDirection', 'borderTopLeftRadius'];

  const frame = async (html, logs) => {
    window.__wfsCap = (kind, msg) => logs.push(kind + ': ' + msg.slice(0, 160));
    const f = document.createElement('iframe');
    /* max-width:none: styles.css limita los iframes al ancho de la pagina. */
    f.style.cssText = 'position:fixed;left:0;top:0;width:' + width + 'px;max-width:none;height:800px;border:0;z-index:99999;background:#fff';
    f.srcdoc = html;
    document.body.appendChild(f);
    await new Promise((r) => { f.onload = r; });
    const t0 = performance.now();
    while (!f.contentWindow.__wfsMounted && performance.now() - t0 < 6000) { await new Promise((r) => setTimeout(r, 50)); }
    await new Promise((r) => setTimeout(r, opts.wait || 800));
    return f;
  };
  /* Vacia un contenedor prerenderizado y le quita la marca: React dibuja. */
  const empty = (html, open, end) => {
    const a = html.indexOf(open);
    if (a === -1) { return html; }
    const e = html.indexOf(end, a + open.length);
    if (e === -1) { return html; }
    return html.slice(0, a) + open.replace(' data-wfs-pre="1"', '') + html.slice(e);
  };
  const spy = '<script>(function(){var P=parent.__wfsCap;["error","warn"].forEach(function(k){var o=console[k];'
    + 'console[k]=function(){try{P(k,[].slice.call(arguments).map(String).join(" "));}catch(e){}o.apply(console,arguments);};});'
    + 'window.addEventListener("error",function(e){P("exception",String(e.message));});'
    + 'window.addEventListener("unhandledrejection",function(e){P("rejection",String(e.reason));});})();<\/script>';

  const grab = (f, scope) => {
    const d = f.contentDocument, w = f.contentWindow;
    const els = [...d.querySelectorAll(scope)];
    const idx = new Map(els.map((e, i) => [e, i]));
    const scoped = (s) => scope.split(',').map((x) => x.trim().replace(' *', ' ' + s)).join(',');
    return {
      n: els.length,
      mounted: !!w.__wfsMounted,
      hydrated: d.querySelectorAll('[data-ssr]').length,
      h1: d.querySelectorAll('h1').length,
      main: d.querySelectorAll('main').length,
      overflow: d.documentElement.scrollWidth - w.innerWidth,
      unlabeled: [...d.querySelectorAll('input:not([type=hidden]):not([type=submit]),select,textarea')]
        .filter((e) => e.offsetWidth && !(e.labels && e.labels.length) && !e.getAttribute('aria-label') && !e.getAttribute('aria-labelledby')).length,
      tags: els.map((e) => e.tagName),
      cs: els.map((e) => { const c = w.getComputedStyle(e); return PROPS.map((k) => c[k]); }),
      style: els.map((e) => e.getAttribute('style') || ''),
      sel: sels.map((s) => { try { return [...d.querySelectorAll(scoped(s))].map((e) => idx.get(e)).join(','); } catch (err) { return 'ERR'; } }),
    };
  };

  const out = [];
  for (const p of paths) {
    const served = (await (await fetch(p, { cache: 'no-store' })).text())
      .replace('<head>', '<head><base href="' + origin + p + '">' + spy);
    let client = served;
    if (p === '/blog/') {
      client = empty(client, '<div id="wfs-header" data-wfs-pre="1">', '</div>\n<main id="main">');
      client = empty(client, '<div id="wfs-footer" data-wfs-pre="1">', '</div>\n<script>\nwindow.WFS_FORM_ENDPOINT');
    } else {
      client = empty(client, '<div id="root" data-wfs-pre="1">', '</div>\n\n<script>\n/* Los formularios');
    }
    const scope = p === '/blog/' ? '#wfs-header *, #wfs-footer *' : '#root *';
    const logs = [];
    const fh = await frame(served, logs); const H = grab(fh, scope); fh.remove();
    const fc = await frame(client, []); const C = grab(fc, scope); fc.remove();

    const r = {
      page: p, elements: [H.n, C.n], mounted: H.mounted, hydrated: H.hydrated > 0, clientWasEmpty: C.hydrated === 0,
      h1: H.h1, main: H.main, overflow: H.overflow, unlabeled: H.unlabeled, console: logs.slice(0, 5),
      selectorDiffs: [], styleDiffs: {}, examples: [],
    };
    sels.forEach((s, i) => { if (H.sel[i] !== C.sel[i]) { r.selectorDiffs.push(s); } });
    if (H.n === C.n) {
      for (let i = 0; i < H.n; i++) {
        if (H.tags[i] !== C.tags[i]) { r.examples.push({ i, tags: [H.tags[i], C.tags[i]] }); break; }
        PROPS.forEach((k, j) => {
          if (H.cs[i][j] === C.cs[i][j]) { return; }
          r.styleDiffs[k] = (r.styleDiffs[k] || 0) + 1;
          if (r.examples.length < 3) { r.examples.push({ i, tag: H.tags[i], prop: k, hydrated: H.cs[i][j], client: C.cs[i][j], styleHydrated: H.style[i].slice(0, 160), styleClient: C.style[i].slice(0, 160) }); }
        });
      }
    }
    r.ok = r.mounted && r.hydrated && r.clientWasEmpty && H.n === C.n && !r.selectorDiffs.length
      && !Object.keys(r.styleDiffs).length && !r.console.length && r.h1 === 1 && r.main === 1 && r.overflow <= 0 && !r.unlabeled;
    out.push(r);
  }
  console.table(out.map((r) => ({ page: r.page, ok: r.ok, elements: r.elements.join('/'), selectorDiffs: r.selectorDiffs.length, styleDiffs: Object.keys(r.styleDiffs).length, console: r.console.length })));
  return { width, selectors: sels.length, pages: out.length, failed: out.filter((r) => !r.ok) };
};
