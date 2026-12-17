<?php
/**
 * Pagina no encontrada. Antes no existia esta plantilla y WordPress caia en
 * index.php, que pintaba la portada con el titulo "Page not found" (pedido de
 * WFS, Fase 2, punto 4.4). Devuelve 404 y no redirige a ningun lado.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
status_header( 404 );
nocache_headers();
get_template_part( 'parts/blog-head' );
?>

<section class="wfs-hero wfs-hero--slim">
  <img class="wfs-hero__img" src="<?php echo esc_url( wfs_asset_url( 'hero-warehouse.webp' ) ); ?>" alt="" aria-hidden="true" />
  <div class="wfs-hero__scrim" aria-hidden="true"></div>
  <div class="container wfs-hero__inner">
    <span class="wfs-hero__eyebrow"><i aria-hidden="true"></i>Error 404</span>
    <h1 class="wfs-hero__title">Page Not Found</h1>
    <p class="wfs-hero__sub">The page you are looking for may have been removed, relocated or is no longer available. Explore our fence materials or contact our team for assistance.</p>
  </div>
</section>

<section class="wfs-blog-list">
  <div class="container">
    <div class="wfs-empty wfs-404-links">
      <span class="wfs-kicker">Where to next</span>
      <p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Return to Homepage</a></p>
      <p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>">Explore Fence Materials</a></p>
      <p><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Contact Us</a></p>
    </div>
  </div>
</section>

<?php get_template_part( 'parts/blog-foot' );
