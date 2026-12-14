<?php
/* Banco de pruebas: ejecuta las plantillas del tema con funciones de WordPress
   simuladas y guarda el HTML. No es WordPress: sirve para comprobar que el PHP
   del tema corre sin errores y que el HTML que imprime es el esperado.
   Uso: php harness.php <tema> <slug|blog|llms> <origen> [callrail=1] */
error_reporting( E_ALL );
set_error_handler( function ( $no, $str, $file, $line ) { fwrite( STDERR, "PHP[$no] $str @ " . basename( $file ) . ":$line\n" ); return true; } );
define( 'ABSPATH', '/fake/' );
$THEME = rtrim( $argv[1], '/' ); $SLUG = $argv[2]; $ORIGIN = rtrim( $argv[3], '/' );
$OPTS = array( 'wfs_pages_v2' => '4.49.0', 'wfs_callrail_swap_src' => in_array( 'callrail=1', $argv, true ) ? 'https://cdn.callrail.com/companies/352554209/a0eb987310e153a67544/12/swap.js' : '' );
$HOOKS = array();
function add_action( $h, $cb, $p = 10, $n = 1 ) { global $HOOKS; $HOOKS[ $h ][ $p ][] = array( $cb, $n ); return true; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { return add_action( $h, $cb, $p, $n ); }
function remove_action() { return true; } function remove_filter() { return true; }
function do_action( $h, ...$args ) { global $HOOKS; if ( empty( $HOOKS[ $h ] ) ) { return; } ksort( $HOOKS[ $h ] ); foreach ( $HOOKS[ $h ] as $list ) { foreach ( $list as $c ) { call_user_func_array( $c[0], array_slice( $args, 0, $c[1] ) ); } } }
function apply_filters( $h, $v, ...$args ) { global $HOOKS; if ( empty( $HOOKS[ $h ] ) ) { return $v; } ksort( $HOOKS[ $h ] ); foreach ( $HOOKS[ $h ] as $list ) { foreach ( $list as $c ) { $v = call_user_func_array( $c[0], array_slice( array_merge( array( $v ), $args ), 0, $c[1] ) ); } } return $v; }
function get_theme_file_path( $f = '' ) { global $THEME; return $THEME . '/' . ltrim( $f, '/' ); }
function get_theme_file_uri( $f = '' ) { global $ORIGIN; return $ORIGIN . '/wp-content/themes/wfs-site/' . ltrim( $f, '/' ); }
function get_template_part( $slug ) { require get_theme_file_path( $slug . '.php' ); }
function is_admin() { return false; } function is_user_logged_in() { return false; } function current_user_can() { return false; }
function is_front_page() { global $SLUG; return 'homepage' === $SLUG; } function is_home() { global $SLUG; return 'blog' === $SLUG; }
function is_page( $p = '' ) { global $SLUG; if ( in_array( $SLUG, array( 'blog', 'llms' ), true ) ) { return false; } if ( '' === $p ) { return true; } return in_array( $SLUG, (array) $p, true ); }
function is_search() { return false; } function is_category() { return false; } function is_singular() { return false; } function is_single() { return false; } function is_404() { return false; } function is_tag() { return false; } function is_archive() { return false; }
function get_queried_object_id() { global $SLUG; return 'homepage' === $SLUG ? 0 : 7; }
function get_post_field( $f, $id ) { global $SLUG; return $SLUG; }
function get_option( $k, $d = false ) { global $OPTS; return isset( $OPTS[ $k ] ) ? $OPTS[ $k ] : $d; }
function update_option( $k, $v ) { global $OPTS; $OPTS[ $k ] = $v; return true; }
function home_url( $p = '' ) { global $ORIGIN; return $ORIGIN . '/' . ltrim( $p, '/' ); }
function get_page_by_path( $slug ) { $o = new stdClass(); $o->ID = abs( crc32( $slug ) ) % 9000 + 10; $o->post_name = $slug; $o->post_status = 'publish'; return $o; }
function get_permalink( $p = null ) { return is_object( $p ) ? home_url( $p->post_name . '/' ) : home_url( '/' ); }
function esc_url( $u ) { return str_replace( array( '&amp;', '&', '"', "'" ), array( '&', '&#038;', '%22', '&#039;' ), (string) $u ); }
function esc_url_raw( $u ) { return (string) $u; } function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_json_encode( $v ) { return json_encode( $v ); } function wp_unslash( $v ) { return $v; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function rest_url( $p = '' ) { return home_url( 'wp-json/' . $p ); } function wp_create_nonce() { return 'nonce'; }
function language_attributes() { echo 'lang="en-US"'; } function bloginfo( $k ) { echo 'charset' === $k ? 'UTF-8' : 'Western Fence Supply'; }
function body_class() { global $SLUG; echo 'class="' . ( 'homepage' === $SLUG ? 'home ' : '' ) . 'page"'; }
function wp_head() { echo "<title>Western Fence Supply</title>\n"; do_action( 'wp_enqueue_scripts' ); do_action( 'wp_head' ); }
function wp_footer() { do_action( 'wp_footer' ); echo '<div class="wpautoterms-footer"><p><a href="#">Terms and Conditions</a> - <a href="#">Privacy Policy</a></p></div>'; }
function wp_scripts() { $o = new stdClass(); $o->queue = array(); $o->registered = array(); return $o; } function wp_styles() { return wp_scripts(); }
function wp_dequeue_script() {} function wp_dequeue_style() {}
function add_theme_support() {} function status_header( $c ) { fwrite( STDERR, "status $c\n" ); } function nocache_headers() {}
function have_posts() { return false; } function wfs_stub_noop() {}
function get_categories() { return array(); } function get_search_query() { return ''; } function get_bloginfo() { return 'Western Fence Supply'; }
function get_post_type_archive_link() { return home_url( 'blog/' ); } function get_category_link() { return home_url( 'blog/' ); }
function is_post_type_archive() { return false; } function single_cat_title() { return ''; } function get_the_archive_title() { return 'Articles'; } function get_the_archive_description() { return ''; }
function wp_kses_post( $s ) { return $s; } function paginate_links() { return array(); } function __( $s ) { return $s; }
function register_setting() {} function add_settings_field() {} function register_rest_route() {} function is_wp_error() { return false; }

require $THEME . '/functions.php';
do_action( 'after_setup_theme' );
ob_start();
/* Si el sitio vive en una subcarpeta (ORIGIN con ruta), REQUEST_URI la lleva,
   igual que en un WordPress instalado en subdirectorio. */
$BASE = rtrim( (string) parse_url( $ORIGIN, PHP_URL_PATH ), '/' );
if ( 'llms' === $SLUG ) {
	$_SERVER['REQUEST_URI'] = $BASE . '/llms.txt';
	/* wfs_llms_txt termina con exit: se recoge lo que haya impreso. */
	register_shutdown_function( function () { $o = ob_get_clean(); file_put_contents( 'php://stdout', $o ); } );
	do_action( 'template_redirect' );
	echo "(llms.txt no respondio)\n";
} elseif ( 'blog' === $SLUG ) {
	$_SERVER['REQUEST_URI'] = $BASE . '/blog/';
	require $THEME . '/home.php';
} else {
	$_SERVER['REQUEST_URI'] = $BASE . ( 'homepage' === $SLUG ? '/' : '/' . $SLUG . '/' );
	require $THEME . '/index.php';
}
echo ob_get_clean();
