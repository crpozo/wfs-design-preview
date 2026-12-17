/* Traduce los enlaces "products.html" de los componentes a las URLs reales de
   WordPress. Compartido por index.php y por las plantillas del blog: si esto
   se duplicara, una de las dos copias acabaria quedandose atras.

   Hasta la 4.49 tambien cambiaba aqui la URL de los assets que viajaban en el
   tema, nodo por nodo y en cada cambio del DOM. Desde la 4.50 los componentes
   ya nacen con la URL de este dominio (window.WFS_A, ver build-exact.py) y
   ese repaso sobra: la imagen se pedia primero al preview y luego otra vez
   aqui, y recorrer todas las imagenes en cada mutacion costaba hilo principal. */
(function () {
  var map = window.WFS_LINKS || {};
  function resolve(href) {
    if (!href) { return null; }
    var m = href.match(/([A-Za-z0-9._-]+\.html)(#.*)?$/);
    if (!m || !map[m[1]]) { return null; }
    return map[m[1]] + (m[2] || '');
  }
  function patch(root) {
    var scope = root || document;
    var links = scope.querySelectorAll('a[href*=".html"]');
    for (var i = 0; i < links.length; i++) {
      var to = resolve(links[i].getAttribute('href'));
      if (to) { links[i].setAttribute('href', to); }
    }
  }
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href*=".html"]') : null;
    if (!a) { return; }
    var to = resolve(a.getAttribute('href'));
    if (to) { a.setAttribute('href', to); }
  }, true);
  /* Se observa el body, no solo #root: el blog monta la cabecera y el pie en
     sus propios contenedores y tambien necesitan que se les traduzcan los
     enlaces. */
  if (window.MutationObserver && document.body) {
    new MutationObserver(function () { patch(document.body); })
      .observe(document.body, { childList: true, subtree: true });
    /* El build le pone srcset (variantes ligeras) a algunas fotos del HTML
       prerenderizado. React no sabe que existe: si mas tarde le cambia el src
       a una de ellas (una pestana, un selector), el navegador seguiria
       mostrando la del srcset. En cuanto el src cambia, se le quita. */
    new MutationObserver(function (cambios) {
      for (var i = 0; i < cambios.length; i++) {
        var el = cambios[i].target;
        if (el.tagName === 'IMG' && el.hasAttribute('srcset') && el.getAttribute('src') !== cambios[i].oldValue) {
          el.removeAttribute('srcset');
          el.removeAttribute('sizes');
        }
      }
    }).observe(document.body, { attributes: true, attributeFilter: ['src'], attributeOldValue: true, subtree: true });
  }
  document.addEventListener('DOMContentLoaded', function () { patch(document); });
})();
