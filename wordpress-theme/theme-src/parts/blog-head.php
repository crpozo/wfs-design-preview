<?php
/**
 * Cabecera comun de las plantillas del blog.
 * Misma hoja de estilos y mismas fuentes que el resto del sitio, para que una
 * entrada no se vea como una pagina de otro sitio web.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$wfs_assets_origin = wp_parse_url( WFS_ASSETS, PHP_URL_SCHEME ) . '://' . wp_parse_url( WFS_ASSETS, PHP_URL_HOST );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( WFS_ASSETS . '/favicon.svg' ); ?>" />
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
<link rel="stylesheet" href="<?php echo esc_url( get_theme_file_uri( 'css/styles.css' ) . '?ver=' . WFS_VERSION ); ?>" />
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php $wfs_html = wfs_prerendered( '_header' ); ?>
<div id="wfs-header"<?php echo '' !== $wfs_html ? ' data-wfs-pre="1"' : ''; ?>><?php echo $wfs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML del build. ?></div>
<main id="main">
