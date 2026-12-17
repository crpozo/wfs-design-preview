<?php
/**
 * Categoria, etiqueta o archivo por fecha. Mismo listado que el indice, con la
 * cabecera cambiada, para que un enlace de categoria no lleve a una pagina rota.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Los archivos del catalogo (/gates/, materiales) no son del blog. Antes
   mostraban "Blog · Archive" y el titulo con el HTML a la vista
   ("Archives: <span>Gates</span>"), porque get_the_archive_title() trae un
   <span> y se escapaba (Fase 2, punto 7). */
$wfs_catalog = is_post_type_archive( array( 'products', 'access_entry' ) ) || is_tax( array( 'material_type', 'access_entry_material' ) );
$wfs_term    = single_term_title( '', false );
if ( $wfs_term ) {
	$wfs_title = $wfs_term;
} elseif ( is_post_type_archive() ) {
	$wfs_title = post_type_archive_title( '', false );
} else {
	$wfs_title = wp_strip_all_tags( get_the_archive_title() );
}
$wfs_eyebrow = $wfs_catalog ? 'Products' : 'Blog · ' . ( $wfs_term ?: 'Archive' );

get_template_part( 'parts/blog-head' );
?>

<section class="wfs-hero wfs-hero--slim">
  <img class="wfs-hero__img" src="<?php echo esc_url( wfs_asset_url( 'hero-warehouse.webp' ) ); ?>" alt="" aria-hidden="true" />
  <div class="wfs-hero__scrim" aria-hidden="true"></div>
  <div class="container wfs-hero__inner">
    <span class="wfs-hero__eyebrow"><i aria-hidden="true"></i><?php echo esc_html( $wfs_eyebrow ); ?></span>
    <h1 class="wfs-hero__title"><?php echo esc_html( $wfs_title ); ?></h1>
    <?php $wfs_d = get_the_archive_description(); if ( $wfs_d ) : ?>
      <p class="wfs-hero__sub"><?php echo wp_kses_post( $wfs_d ); ?></p>
    <?php endif; ?>
  </div>
</section>

<section class="wfs-blog-list">
  <div class="container">
    <?php get_template_part( 'parts/blog-toolbar' ); ?>
    <?php get_template_part( 'parts/blog-list' ); ?>
  </div>
</section>

<?php get_template_part( 'parts/blog-foot' ); ?>
