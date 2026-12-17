<?php
/**
 * Rendimiento y lectura sin JavaScript (4.49.0, dic 2026).
 *
 * Responde al informe de PageSpeed del cliente (movil 54, escritorio 40,
 * accesibilidad 89, "agentic browsing" 0 de 2). Las causas que se atacan aqui:
 *
 *   1. #root llegaba vacio y todo se dibujaba con JavaScript. El pie legal de
 *      WordPress se pintaba arriba y saltaba al llegar el contenido (CLS 1,0),
 *      y un lector sin JavaScript veia 7 palabras. Ahora index.php imprime el
 *      HTML que el build genero de antemano (tools/prerender.js) y React lo
 *      hidrata.
 *   2. Las paginas del tema cargaban CSS y JS de plugins que no usan
 *      (Elementor, jQuery, estilos de bloques). Ver wfs_app_page_dead_assets().
 *   3. No habia /llms.txt para los asistentes de IA.
 *
 * Apagar el prerender sin reinstalar: define( 'WFS_NO_PRERENDER', true ) en
 * wp-config.php. El sitio vuelve a dibujarse entero en el navegador.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** True cuando la peticion la pinta index.php como una pagina React del tema. */
function wfs_is_app_page() {
	if ( is_admin() ) { return false; }
	return is_front_page() || ( is_page() && ! is_page( 'pay' ) );
}

/**
 * Si el asset viaja dentro del tema, devuelve su URL en este dominio.
 * Asi la imagen principal no espera a abrir una conexion con otro servidor.
 */
function wfs_localize_asset( $url ) {
	$base = rtrim( WFS_ASSETS, '/' ) . '/';
	if ( 0 !== strpos( (string) $url, $base ) ) { return $url; }
	$parts = explode( '?', substr( $url, strlen( $base ) ), 2 );
	$local = wfs_local_assets();
	if ( ! isset( $local[ $parts[0] ] ) ) { return $url; }
	return $local[ $parts[0] ] . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
}

/**
 * HTML prerenderizado de una pagina, o '' si no existe.
 *
 * Lo genera el build en el estado por defecto (ingles, modo Homeowner). Aqui
 * solo se le hacen dos ajustes que dependen del sitio donde esta instalado:
 *   - los enlaces "products.html" pasan a la URL real de WordPress, para que
 *     funcionen sin JavaScript y un rastreador no siga rutas que dan 404;
 *   - los assets que viajan en el tema se sirven desde este dominio.
 */
function wfs_prerendered( $name ) {
	if ( defined( 'WFS_NO_PRERENDER' ) && WFS_NO_PRERENDER ) { return ''; }
	if ( ! preg_match( '/^[a-z0-9_-]+$/', (string) $name ) ) { return ''; }
	$file = get_theme_file_path( 'prerender/' . $name . '.html' );
	if ( ! is_readable( $file ) ) { return ''; }
	$html = (string) file_get_contents( $file );
	if ( '' === $html ) { return ''; }

	$links = wfs_link_map();
	$out   = preg_replace_callback(
		'/\shref="([A-Za-z0-9._-]+\.html)(#[^"]*)?"/',
		function ( $m ) use ( $links ) {
			if ( empty( $links[ $m[1] ] ) ) { return $m[0]; }
			return ' href="' . esc_url( $links[ $m[1] ] . ( isset( $m[2] ) ? $m[2] : '' ) ) . '"';
		},
		$html
	);
	if ( is_string( $out ) ) { $html = $out; }

	return wfs_localize_html( $html );
}

/**
 * Cambia, dentro de un HTML, la URL de cada asset que viaja en el tema por su
 * URL en este dominio. El build escribe el HTML con la direccion del preview
 * porque no sabe en que dominio se instalara; aqui se resuelve al servir.
 *
 * Una sola pasada con el mapa a mano: hasta la 4.49 era un str_replace por
 * asset, que con 300 archivos son 300 recorridos de un HTML de 200 KB.
 * Tambien sirve de filtro de salida (ob_start) para la pagina de pago.
 */
function wfs_localize_html( $html ) {
	if ( ! is_string( $html ) || '' === $html ) { return $html; }
	$local = wfs_local_assets();
	$base  = rtrim( WFS_ASSETS, '/' ) . '/';
	if ( ! $local || false === strpos( $html, $base ) ) { return $html; }
	$out = preg_replace_callback(
		'~' . preg_quote( $base, '~' ) . '([A-Za-z0-9_./%-]+)~',
		function ( $m ) use ( $local ) {
			return isset( $local[ $m[1] ] ) ? $local[ $m[1] ] : $m[0];
		},
		$html
	);
	return is_string( $out ) ? $out : $html;
}

/**
 * Precarga de la imagen principal de la pagina, con la URL exacta que usa el
 * componente. Antes la URL del <head> no llevaba el "?v=" y el navegador
 * descargaba el poster dos veces.
 */
function wfs_hero_preload( $slug ) {
	$pages = wfs_pages();
	if ( empty( $pages[ $slug ]['hero'] ) ) { return; }

	/* Si el build genero copias mas estrechas de la portada, el <img> del HTML
	   prerenderizado lleva srcset y el preload tiene que anunciar lo mismo,
	   candidato por candidato: si no, el movil precarga la grande y luego pide
	   la pequena. Sin prerender el <img> lo crea React sin srcset, asi que
	   tampoco se anuncia aqui. */
	$extra = '';
	$off   = defined( 'WFS_NO_PRERENDER' ) && WFS_NO_PRERENDER;
	if ( ! $off && ! empty( $pages[ $slug ]['hero_srcset'] ) && ! empty( $pages[ $slug ]['hero_sizes'] ) ) {
		$set = array();
		foreach ( explode( ',', (string) $pages[ $slug ]['hero_srcset'] ) as $cand ) {
			$bits = preg_split( '/\s+/', trim( $cand ) );
			if ( 2 !== count( $bits ) || ! preg_match( '/^\d+w$/', $bits[1] ) ) { $set = array(); break; }
			$set[] = esc_url( wfs_localize_asset( $bits[0] ) ) . ' ' . $bits[1];
		}
		if ( $set ) {
			$extra = ' imagesrcset="' . esc_attr( implode( ', ', $set ) ) . '" imagesizes="' . esc_attr( $pages[ $slug ]['hero_sizes'] ) . '"';
		}
	}
	echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url( wfs_localize_asset( $pages[ $slug ]['hero'] ) ) . '"' . $extra . ' />' . "\n";
}

/**
 * wfsMount(): unico punto por el que las paginas montan React.
 *
 * Si el contenedor trae HTML prerenderizado y el visitante esta en el estado
 * por defecto (ingles, modo Homeowner), se HIDRATA: React adopta los nodos que
 * ya estan en pantalla y nada se mueve. Si eligio espanol o modo Contractor,
 * el HTML servido no coincide con lo que le toca ver, asi que se dibuja de
 * nuevo como hacia el tema hasta la 4.48.
 *
 * Va dentro de startTransition: React reparte el trabajo en trozos de 5 ms en
 * vez de bloquear el hilo principal de una vez (era parte del "Total Blocking
 * Time"). Si la hidratacion encontrara una diferencia de texto, por ejemplo
 * un telefono ya cambiado por un rastreador de llamadas, React descarta el
 * HTML y redibuja solo; onRecoverableError evita que eso ensucie la consola.
 *
 * Al terminar el primer pintado se emite "wfs:mounted", que es la senal que
 * espera CallRail para cargar (ver wfs_callrail_script()).
 */
function wfs_boot_script() {
	static $done = false;
	if ( $done ) { return; }
	$done = true;
	?>
<script>
(function () {
  function isDefault() {
    try {
      return (localStorage.getItem('wfs:lang') || 'EN') === 'EN' &&
             (localStorage.getItem('wfs:mode') || 'HOMEOWNER') === 'HOMEOWNER';
    } catch (e) { return true; }
  }
  function Mounted(p) {
    React.useEffect(function () {
      if (window.__wfsMounted) { return; }
      window.__wfsMounted = true;
      try { document.dispatchEvent(new Event('wfs:mounted')); } catch (e) {}
    }, []);
    return p.children;
  }
  window.wfsMount = function (el, id) {
    var node = document.getElementById(id || 'root');
    if (!node || !window.React || !window.ReactDOM) { return; }
    var tree = React.createElement(Mounted, null, el);
    var pre  = node.getAttribute('data-wfs-pre') === '1' && !!node.firstChild;
    var go   = React.startTransition || function (f) { f(); };
    go(function () {
      if (pre && isDefault()) {
        ReactDOM.hydrateRoot(node, tree, { onRecoverableError: function () {} });
      } else {
        ReactDOM.createRoot(node).render(tree);
      }
    });
  };
})();
</script>
	<?php
}

/**
 * Lo que las paginas React del tema no usan y aun asi se cargaba en cada
 * visita. index.php no imprime the_content(), asi que ni el CSS de Elementor
 * (incluidas sus dos familias de Google Fonts), ni los estilos de bloques, ni
 * jQuery tienen nada que pintar ahi. Se comprobo que los contenedores de Tag
 * Manager no dependen del jQuery de la pagina.
 *
 * No se aplica al blog (sus entradas si pueden traer bloques o Elementor) ni a
 * quien tiene sesion iniciada, para no romper la barra de edicion.
 */
function wfs_app_page_dead_assets() {
	return apply_filters( 'wfs_app_page_dead_assets', array(
		'elementor',
		'jquery',
		'global-styles',
		'classic-theme-styles',
		'wp-block-library',
		'wp-emoji-styles',
		'safe-svg',
	) );
}

/**
 * /llms.txt: indice del sitio en texto plano para asistentes de IA
 * (llmstxt.org). Sale de los mismos titulos y descripciones que el SEO, asi
 * que no hay una segunda lista que mantener. Si existe un llms.txt fisico en
 * la raiz (por ejemplo, generado por Yoast), el servidor entrega ese y este
 * codigo no llega a ejecutarse.
 */
function wfs_llms_txt() {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$want = (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
	if ( '' === $path || $path !== $want ) { return; }

	$seo    = function_exists( 'wfs_seo_map' ) ? wfs_seo_map() : array();
	$oculto = array_merge( array( 'training-companion', 'homepage' ), function_exists( 'wfs_noindex_pages' ) ? wfs_noindex_pages() : array() );
	$grupos = array(
		'Fence materials' => array( 'products', 'vinyl', 'aluminum', 'chain-link', 'metal', 'ecfence', 'materials-comparison' ),
		'Gates'           => array( 'gate-single', 'gate-double', 'gate-sliding', 'gate-cantilever', 'gate-rolling' ),
		'Quotes and contact' => array( 'estimate', 'contact', 'locations', 'areas-we-serve' ),
		'Who we serve'    => array( 'contractors', 'homeowners', 'solutions', 'projects' ),
		'Guides and documents' => array( 'articles', 'resources', 'pool-code', 'specs', 'faq', 'warranty', 'warranty-claims' ),
		'Company'         => array( 'about' ),
	);

	$out  = "# Western Fence Supply\n\n";
	$out .= '> ' . ( isset( $seo['homepage']['d'] ) ? $seo['homepage']['d'] : 'Wholesale fence and gate supply in Southwest Florida.' ) . "\n\n";
	$out .= "Western Fence Supply sells fence and gate materials (supply only, no installation) to contractors and homeowners. ";
	$out .= "Two yards: 2621 Fowler St, Fort Myers, FL 33901, phone (239) 465-2482, and 1145 Enterprise Dr, Port Charlotte, FL 33953, phone (941) 467-5821. ";
	$out .= "Email: sales@westernfencesupply.com. Quotes are answered within 24 hours.\n\n";
	$out .= '- [Home](' . home_url( '/' ) . ")\n\n";

	foreach ( $grupos as $titulo => $slugs ) {
		$lineas = '';
		foreach ( $slugs as $slug ) {
			if ( in_array( $slug, $oculto, true ) || empty( $seo[ $slug ] ) ) { continue; }
			$page = get_page_by_path( $slug );
			if ( ! $page || 'publish' !== $page->post_status ) { continue; }
			$lineas .= '- [' . $seo[ $slug ]['t'] . '](' . get_permalink( $page ) . '): ' . $seo[ $slug ]['d'] . "\n";
		}
		if ( '' !== $lineas ) { $out .= '## ' . $titulo . "\n\n" . $lineas . "\n"; }
	}
	if ( function_exists( 'wfs_blog_url' ) ) {
		$out .= "## Blog\n\n- [Fence Education Hub](" . wfs_blog_url() . "): Guides, news and job stories for contractors and homeowners in Southwest Florida.\n";
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- texto plano.
	exit;
}
add_action( 'template_redirect', 'wfs_llms_txt', 0 );

/**
 * Etiquetas de marketing en la primera interaccion. APAGADO por defecto.
 *
 * Google Tag Manager (dos contenedores), gtag, el pixel de Meta y el de TikTok
 * suman mas de 1,4 MB de JavaScript y son casi todo el "Total Blocking Time"
 * que mide PageSpeed en movil. No bloquean el pintado, pero si el hilo
 * principal justo despues.
 *
 * Con esta opcion encendida esos scripts no se ejecutan al abrir la pagina:
 * arrancan en la primera interaccion del visitante (toque, clic, tecla, rueda
 * o movimiento del raton) o, si no interactua, WFS_DELAY_TAGS_MS milisegundos
 * despues de terminar la carga (5000 por defecto). Es lo mismo que hacen los
 * plugins de "Delay JavaScript". Lo que se pierde: la visita de quien se va
 * antes de esos 5 segundos sin tocar nada. CallRail y la cookie de atribucion
 * del tema no se retrasan.
 *
 * Es una decision de marketing, por eso viene apagada. Se enciende en
 * Ajustes -> Generales, o con define( 'WFS_DELAY_TAGS', true ) en wp-config.php.
 */
function wfs_delay_tags_on() {
	if ( defined( 'WFS_DELAY_TAGS' ) ) { return (bool) WFS_DELAY_TAGS; }
	return '1' === (string) get_option( 'wfs_delay_tags', '' );
}

/** Fragmentos que identifican un script de marketing, en su src o en su codigo. */
function wfs_delay_tags_patterns() {
	return apply_filters( 'wfs_delay_tags_patterns', array(
		'googletagmanager.com/gtag/js',
		'googletagmanager.com/gtm.js',
		'connect.facebook.net',
		'analytics.tiktok.com',
	) );
}

function wfs_delay_tags_loader() {
	$wait = defined( 'WFS_DELAY_TAGS_MS' ) ? max( 0, (int) WFS_DELAY_TAGS_MS ) : 5000;
	return '<script>(function(){var done=false,evs=["pointerdown","keydown","touchstart","wheel","mousemove"];'
		. 'function run(){if(done){return;}done=true;'
		. 'var list=[].slice.call(document.querySelectorAll(\'script[type="text/wfs-delayed"]\'));'
		. 'list.forEach(function(old){var s=document.createElement("script"),ext=old.hasAttribute("data-wfs-src");'
		. 'for(var i=0;i<old.attributes.length;i++){var a=old.attributes[i];if(a.name==="type"){continue;}'
		. 's.setAttribute(a.name==="data-wfs-src"?"src":a.name,a.value);}'
		. 'if(ext){s.async=old.hasAttribute("async");}else{s.text=old.text;}'
		. 'old.parentNode.replaceChild(s,old);});}'
		. 'function kick(){if(window.requestIdleCallback){requestIdleCallback(run,{timeout:1500});}else{setTimeout(run,200);}}'
		. 'evs.forEach(function(e){window.addEventListener(e,kick,{capture:true,passive:true,once:true});});'
		. 'window.addEventListener("load",function(){setTimeout(run,' . $wait . ');});})();</script>' . "\n";
}

/** Recibe el HTML completo de la pagina y aparca los scripts de marketing. */
function wfs_delay_tags_buffer( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '</head>' ) ) { return $html; }
	$patterns = wfs_delay_tags_patterns();
	$count    = 0;
	$out      = preg_replace_callback(
		'#<script\b([^>]*)>(.*?)</script>#is',
		function ( $m ) use ( $patterns, &$count ) {
			$attrs = $m[1];
			/* JSON-LD, reglas de precarga y demas bloques que no son codigo. */
			if ( preg_match( '/\btype\s*=\s*["\']?(?!text\/javascript|module)[^"\'\s>]+/i', $attrs ) ) { return $m[0]; }
			if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $s ) ) {
				$hay = $s[2];
			} elseif ( strlen( $m[2] ) < 4000 ) {
				$hay = $m[2];
			} else {
				return $m[0];
			}
			$hit = false;
			foreach ( $patterns as $p ) {
				if ( false !== stripos( $hay, $p ) ) { $hit = true; break; }
			}
			if ( ! $hit ) { return $m[0]; }
			$count++;
			$attrs = preg_replace( '/\btype\s*=\s*(["\']).*?\1/i', '', $attrs );
			$attrs = trim( preg_replace( '/\bsrc\s*=/i', 'data-wfs-src=', $attrs ) );
			return '<script type="text/wfs-delayed"' . ( '' !== $attrs ? ' ' . $attrs : '' ) . '>' . $m[2] . '</script>';
		},
		$html
	);
	if ( ! is_string( $out ) || 0 === $count ) { return $html; }
	$final = preg_replace( '#</head>#i', wfs_delay_tags_loader() . '</head>', $out, 1 );
	return is_string( $final ) ? $final : $html;
}

add_action( 'template_redirect', function () {
	if ( is_admin() || is_user_logged_in() || is_feed() || is_page( 'pay' ) ) { return; }
	if ( ! wfs_delay_tags_on() ) { return; }
	ob_start( 'wfs_delay_tags_buffer' );
}, 1 );

/** Casilla en Ajustes -> Generales. Al cambiarla se vuelve a purgar la cache. */
add_action( 'admin_init', function () {
	register_setting( 'general', 'wfs_delay_tags', array(
		'type'              => 'string',
		'sanitize_callback' => function ( $v ) { return $v ? '1' : ''; },
	) );
	add_settings_field( 'wfs_delay_tags', 'Marketing tags', function () {
		$fixed = defined( 'WFS_DELAY_TAGS' );
		echo '<label><input type="checkbox" name="wfs_delay_tags" value="1"' . ( wfs_delay_tags_on() ? ' checked' : '' ) . ( $fixed ? ' disabled' : '' ) . ' /> ';
		echo 'Load Google Tag Manager, gtag, Meta Pixel and TikTok Pixel on the first visitor interaction (or 5 seconds after the page loads)</label>';
		echo '<p class="description">Raises the PageSpeed performance score. Visits that leave in under 5 seconds without touching the page are not tracked. CallRail is not affected.' . ( $fixed ? ' Set in wp-config.php (WFS_DELAY_TAGS).' : '' ) . '</p>';
	}, 'general' );
} );
add_action( 'update_option_wfs_delay_tags', function () { delete_option( 'wfs_purged_version' ); } );
add_action( 'add_option_wfs_delay_tags', function () { delete_option( 'wfs_purged_version' ); } );
