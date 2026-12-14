#!/usr/bin/env node
/* Prerender del tema: deja en disco el HTML que React pintaria en cada pagina.

   Por que existe. El tema servia <div id="root"></div> vacio y el navegador
   dibujaba todo con JavaScript. Eso tiene tres costos medidos en PageSpeed
   (dic 2026): el pie legal de WordPress se pintaba primero y saltaba al llegar
   el contenido (CLS 1,0 en escritorio), el contenido tardaba en aparecer (LCP)
   y cualquier lector sin JavaScript, incluidos varios rastreadores de IA, veia
   una pagina de 7 palabras sin <h1>.

   Que hace. Ejecuta EXACTAMENTE los mismos archivos que carga el navegador
   (React, los componentes ya compilados y la app de la pagina) dentro de un
   contexto aislado, captura el arbol que la app le pasa a wfsMount() y lo
   convierte a HTML con el renderizador de servidor de React. index.php lo
   imprime dentro de #root y el navegador lo "hidrata" en vez de redibujarlo.

   Sin dependencias de npm: React sale de vendor/ del tema y el renderizador de
   servidor de tools/vendor/, asi que corre sin red.

   Uso: node prerender.js <carpeta-del-tema-generado> [--raw <carpeta>]
   --raw guarda ademas la salida de React sin retocar (sin el loading="lazy"
   anadido), para comparar contra el navegador al revisar la hidratacion. */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const OUT = path.resolve(process.argv[2] || '');
const rawAt = process.argv.indexOf('--raw');
const RAW = rawAt > -1 && process.argv[rawAt + 1] ? path.resolve(process.argv[rawAt + 1]) : '';
if (RAW) { fs.mkdirSync(RAW, { recursive: true }); }
const manifestPath = path.join(OUT, 'apps', 'manifest.json');
if (!fs.existsSync(manifestPath)) {
  console.error('prerender: no encuentro ' + manifestPath);
  process.exit(2);
}
const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
const read = (p) => fs.readFileSync(p, 'utf8');
const REACT = read(path.join(OUT, 'vendor', 'react.production.min.js'));
const SERVER = read(path.join(__dirname, 'vendor', 'react-dom-server-legacy.browser.production.min.js'));

/* Un "navegador" minimo. Los componentes solo tocan window/document dentro de
   efectos y manejadores, que en el servidor no corren; esto cubre lo que se
   evalua al cargar cada archivo (escuchas globales, lecturas de hash, etc.).
   localStorage devuelve null: el HTML sale en el estado por defecto (ingles,
   modo Homeowner), que es el mismo que usa el navegador al hidratar. */
function makeContext() {
  const noop = () => {};
  const node = () => ({
    style: {}, dataset: {},
    classList: { add: noop, remove: noop, toggle: noop, contains: () => false },
    setAttribute: noop, getAttribute: () => null, removeAttribute: noop,
    appendChild: noop, insertBefore: noop, removeChild: noop,
    addEventListener: noop, removeEventListener: noop,
    querySelector: () => null, querySelectorAll: () => [],
    getBoundingClientRect: () => ({ top: 0, left: 0, right: 0, bottom: 0, width: 0, height: 0 }),
  });
  const storage = { getItem: () => null, setItem: noop, removeItem: noop };
  const document = Object.assign(node(), {
    documentElement: Object.assign(node(), { lang: 'en-US' }),
    body: node(), head: node(),
    getElementById: () => null, createElement: () => node(),
    readyState: 'loading', hidden: false, cookie: '',
  });
  const win = {
    document, console,
    localStorage: storage, sessionStorage: storage,
    location: { hash: '', search: '', pathname: '/', href: 'https://westernfencesupply.com/', origin: 'https://westernfencesupply.com', hostname: 'westernfencesupply.com' },
    navigator: { userAgent: 'wfs-prerender', language: 'en-US' },
    history: {}, performance: { now: () => 0 },
    addEventListener: noop, removeEventListener: noop, dispatchEvent: noop,
    matchMedia: () => ({ matches: false, addEventListener: noop, removeEventListener: noop, addListener: noop, removeListener: noop }),
    setTimeout: () => 0, clearTimeout: noop, setInterval: () => 0, clearInterval: noop,
    requestAnimationFrame: () => 0, cancelAnimationFrame: noop,
    getComputedStyle: () => ({}), scrollTo: noop,
    pageYOffset: 0, scrollY: 0, innerWidth: 1280, innerHeight: 800,
    CustomEvent: function CustomEvent() {}, Event: function Event() {},
  };
  win.window = win; win.self = win; win.globalThis = win;
  return vm.createContext(win);
}

function load(ctx, file) {
  vm.runInContext(read(file), ctx, { filename: path.relative(OUT, file) });
}

/* Devuelve el HTML de lo que `mount` le pase a wfsMount(). */
function render(components, mount) {
  const ctx = makeContext();
  vm.runInContext(REACT, ctx, { filename: 'react.js' });
  vm.runInContext(SERVER, ctx, { filename: 'react-dom-server.js' });
  let captured = null;
  ctx.wfsMount = (el) => { captured = el; };
  /* Por si algun archivo aun llamara a ReactDOM directamente. */
  ctx.ReactDOM = { createRoot: () => ({ render: (el) => { captured = el; } }) };
  for (const c of components) { load(ctx, path.join(OUT, 'components', c)); }
  mount(ctx);
  if (!captured) { throw new Error('la app no llamo a wfsMount()'); }
  return ctx.ReactDOMServer.renderToString(captured);
}

/* Atributos style en el formato del navegador.

   React en el servidor escribe  style="background:var(--ink);font-size:14px"
   y el navegador, cuando React dibuja en el cliente, deja
   style="background: var(--ink); font-size: 14px;". styles.css tiene decenas
   de reglas que leen ese texto ([style*="grid-template-columns: 1fr 1fr"],
   [style*="background: var(--ink)"], ...): con el formato del servidor no
   coincidian y la pagina hidratada perdia el apilado en movil y los colores de
   acento sobre fondos oscuros. Aqui se reescribe cada atributo como lo haria
   el navegador: "nombre: valor;" y colores en rgb()/rgba() con espacios. Los
   valores con var() se dejan tal cual, igual que hace el navegador.
   tools/testbench/parity.js (en la consola del navegador) compara el resultado
   contra el render de cliente. */
const decodeAttr = (s) => s.replace(/&quot;/g, '"').replace(/&#x27;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
const encodeAttr = (s) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#x27;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

function splitDeclarations(css) {
  const out = [];
  let depth = 0, quote = '', cur = '';
  for (const ch of css) {
    if (quote) { cur += ch; if (ch === quote) { quote = ''; } continue; }
    if (ch === '"' || ch === "'") { quote = ch; cur += ch; continue; }
    if (ch === '(') { depth++; } else if (ch === ')') { depth = Math.max(0, depth - 1); }
    if (ch === ';' && depth === 0) { out.push(cur); cur = ''; continue; }
    cur += ch;
  }
  if (cur.trim()) { out.push(cur); }
  return out;
}

/* Dos decimales si con eso se recupera el mismo valor de 8 bits; si no, tres. */
function alphaText(a) {
  a = Math.max(0, Math.min(1, a));
  const two = Math.round(a * 100) / 100;
  return String(Math.round(two * 255) === Math.round(a * 255) ? two : Math.round(a * 1000) / 1000);
}

function canonColors(value) {
  value = value.replace(/#([0-9a-fA-F]{3,8})(?![0-9a-zA-Z_-])/g, (m, h) => {
    if (![3, 4, 6, 8].includes(h.length)) { return m; }
    if (h.length < 6) { h = h.split('').map((c) => c + c).join(''); }
    const n = (i) => parseInt(h.slice(i, i + 2), 16);
    const a = h.length === 8 ? n(6) / 255 : 1;
    return a >= 1 ? `rgb(${n(0)}, ${n(2)}, ${n(4)})` : `rgba(${n(0)}, ${n(2)}, ${n(4)}, ${alphaText(a)})`;
  });
  return value.replace(/rgba?\(([^()]+)\)/gi, (m, body) => {
    const p = body.split(/[\s,\/]+/).filter(Boolean);
    if (p.length < 3 || p.length > 4 || p.some((x) => !/^-?\d*\.?\d+%?$/.test(x))) { return m; }
    if (p.slice(0, 3).some((x) => x.endsWith('%'))) { return m; }
    const [r, g, b] = p.slice(0, 3).map((x) => Math.round(Number(x)));
    const a = p.length === 4 ? (p[3].endsWith('%') ? parseFloat(p[3]) / 100 : Number(p[3])) : 1;
    return a >= 1 ? `rgb(${r}, ${g}, ${b})` : `rgba(${r}, ${g}, ${b}, ${alphaText(a)})`;
  });
}

function canonStyle(css) {
  const out = [];
  for (const decl of splitDeclarations(css)) {
    const at = decl.indexOf(':');
    if (at === -1) { continue; }
    const name = decl.slice(0, at).trim();
    let value = decl.slice(at + 1).trim();
    if (!name || !value) { continue; }
    if (!/var\(|url\(/.test(value)) {
      value = canonColors(value);
      if (name === 'aspect-ratio') { value = value.replace(/\s*\/\s*/, ' / '); }
      if (/^grid-template/.test(name)) { value = value.replace(/\s*,\s*/g, ', '); }
    }
    out.push(name + ': ' + value + ';');
  }
  return out.join(' ');
}

function canonStyles(html) {
  return html.replace(/ style="([^"]*)"/g, (m, v) => ' style="' + encodeAttr(canonStyle(decodeAttr(v))) + '"');
}

/* Imagenes: en el HTML servido todas las <img> existen desde el primer byte,
   asi que sin loading="lazy" el navegador las pediria todas a la vez y le
   quitarian ancho de banda a la imagen principal. Las que van antes del final
   de la primera seccion (logo, hero) se dejan como estan. */
function lazyImages(html) {
  const firstSection = html.indexOf('</section>');
  const cut = firstSection === -1 ? 0 : firstSection;
  return html.replace(/<img\b[^>]*>/g, (tag, offset) => {
    if (offset < cut || /\sloading=/.test(tag)) { return tag; }
    return tag.replace(/^<img\b/, '<img loading="lazy" decoding="async"');
  });
}

/* La imagen mas importante del primer pantallazo, para precargarla desde el
   <head> con la URL exacta que usa el componente (si difiere en un solo
   caracter el navegador la descarga dos veces, que es lo que pasaba). */
function heroImage(html) {
  const end = html.indexOf('</section>');
  const head = end === -1 ? html : html.slice(0, end);
  const unescape = (s) => s.replace(/&amp;/g, '&');
  const poster = head.match(/<video\b[^>]*\sposter="([^"]+)"/);
  if (poster) { return unescape(poster[1]); }
  const imgs = [...head.matchAll(/<img\b[^>]*>/g)].map((m) => m[0])
    .filter((t) => !/logo|favicon|\.svg/i.test(t));
  if (imgs.length) {
    const src = imgs[0].match(/\ssrc="([^"]+)"/);
    if (src) { return unescape(src[1]); }
  }
  return '';
}

const dir = path.join(OUT, 'prerender');
fs.mkdirSync(dir, { recursive: true });
let ok = 0, bytes = 0;
const fallos = [];

for (const slug of Object.keys(manifest)) {
  try {
    let html = render(manifest[slug].components, (ctx) => load(ctx, path.join(OUT, 'apps', slug + '.js')));
    const hero = heroImage(html);
    if (RAW) { fs.writeFileSync(path.join(RAW, slug + '.html'), html); }
    html = lazyImages(canonStyles(html));
    fs.writeFileSync(path.join(dir, slug + '.html'), html);
    manifest[slug].prerender = true;
    if (hero) { manifest[slug].hero = hero; }
    ok++; bytes += Buffer.byteLength(html);
  } catch (err) {
    /* Una pagina que no se pueda prerenderizar sigue funcionando: index.php
       deja #root vacio y el navegador la dibuja como antes. */
    manifest[slug].prerender = false;
    fallos.push(slug + ': ' + (err && err.message));
  }
}

/* Cabecera y pie sueltos, para las plantillas del blog: ahi el contenido lo
   pinta PHP y React solo pone el marco. Mismos componentes que carga
   wfs_blog_shell_scripts() en inc/blog.php. */
const SHELL = ['shared.js', 'site-header.js', 'page-blocks.js', 'sections.js', 'extras.js'];
const shell = {
  _header: (ctx) => ctx.wfsMount(ctx.React.createElement(ctx.SiteHeader, { active: 'Fence Education Hub' })),
  _footer: (ctx) => ctx.wfsMount(ctx.React.createElement(ctx.Footer)),
};
for (const name of Object.keys(shell)) {
  try {
    const html = render(SHELL, shell[name]);
    fs.writeFileSync(path.join(dir, name + '.html'), canonStyles(html));
    if (RAW) { fs.writeFileSync(path.join(RAW, name + '.html'), html); }
  } catch (err) {
    fallos.push(name + ': ' + (err && err.message));
  }
}

fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2));
console.log('  prerender: ' + ok + ' de ' + Object.keys(manifest).length + ' paginas, ' + Math.round(bytes / 1024) + ' KB de HTML');
fallos.forEach((f) => console.log('  ! prerender ' + f));
