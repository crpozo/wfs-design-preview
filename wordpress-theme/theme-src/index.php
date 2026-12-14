<?php
/**
 * Plantilla unica: renderiza el sitio real de Western Fence Supply.
 * La pagina que se muestra depende del slug que pide WordPress.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$wfs_slug = wfs_current_slug();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( WFS_ASSETS . '/favicon.svg' ); ?>" />
<?php
/* Preconectar al origen de los assets ahorra un RTT+TLS. */
$wfs_assets_origin = wp_parse_url( WFS_ASSETS, PHP_URL_SCHEME ) . '://' . wp_parse_url( WFS_ASSETS, PHP_URL_HOST );
?>
<?php /* Sin crossorigin: de ese origen salen imagenes y video, que se piden sin
         CORS; con el atributo el navegador abria una conexion que no usaba. */ ?>
<link rel="preconnect" href="<?php echo esc_url( $wfs_assets_origin ); ?>" />
<?php /* Montserrat va dentro del tema (fonts/, licencia OFL) y la declara
         styles.css. Antes eran una hoja de Google que bloqueaba el pintado y
         una conexion mas a otro servidor. */ ?>
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?php echo esc_url( get_theme_file_uri( 'fonts/Montserrat-latin.woff2' ) ); ?>" />
<?php /* Alfa Slab One: es la del titular del hero, que es el LCP. Precargarla evita
         que se pinte primero la de respaldo. Misma URL que pide styles.css. */ ?>
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?php echo esc_url( get_theme_file_uri( 'fonts/AlfaSlabOne-Regular.woff2' ) ); ?>" />
<?php /* La imagen principal de cada pagina (el LCP), con su URL exacta. */
wfs_hero_preload( $wfs_slug ); ?>
<link rel="stylesheet" href="<?php echo esc_url( get_theme_file_uri( 'css/styles.css' ) . '?ver=' . WFS_VERSION ); ?>" />
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
/* El contenido llega ya escrito en el HTML (lo genera el build) y React lo
   hidrata. Ver inc/performance.php. */
$wfs_html = wfs_prerendered( $wfs_slug );
?>
<div id="root"<?php echo '' !== $wfs_html ? ' data-wfs-pre="1"' : ''; ?>><?php echo $wfs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML del build. ?></div>

<script>
/* Los formularios postean aqui; sin esto quedarian sin destino. */
window.WFS_FORM_ENDPOINT = <?php echo wp_json_encode( esc_url_raw( rest_url( 'wfs/v1/lead' ) ) ); ?>;
window.WFS_NONCE = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;

/* Los componentes enlazan a "products.html". Aqui se traduce a la URL real de
   WordPress, conservando el ancla (#contact) cuando la hay. */
window.WFS_LINKS = <?php echo wp_json_encode( wfs_link_map() ); ?>;
window.WFS_ASSET_BASE = <?php echo wp_json_encode( WFS_ASSETS ); ?>;
window.WFS_LOCAL_ASSETS = <?php echo wp_json_encode( wfs_local_assets() ); ?>;
/* El resolvedor vive en apps/wfs-links.js, compartido con el blog. */
</script>
<script defer src="<?php echo esc_url( get_theme_file_uri( 'apps/wfs-links.js' ) . '?ver=' . WFS_VERSION ); ?>"></script>

<?php wfs_print_app( $wfs_slug ); ?>
<?php wp_footer(); ?>
</body>
</html>
