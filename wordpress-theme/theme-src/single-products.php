<?php
/**
 * Ficha de producto o porton del sitio anterior. 4.47.1, 12 nov 2026.
 *
 * Los 16 productos ("products") y los 8 portones ("access_entry", ver
 * single-access_entry.php) guardan su contenido en campos propios
 * (product_* o gate_*: name, featured, summary, overview, description, table,
 * resources) y no en el editor. Sin esta plantilla se pintaban con la de una
 * entrada de blog: "← Blog", fecha, autor y el cuerpo vacio. Se usa el mismo
 * marco y estilos del blog para que se vea coherente.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_template_part( 'parts/blog-head' );

/* Pagina del sitio nuevo a la que pertenece la ficha, para el enlace de regreso. */
function wfs_legacy_item_parent() {
	$path = trim( (string) wp_parse_url( get_permalink(), PHP_URL_PATH ), '/' );
	$slug = '';
	if ( 'access_entry' === get_post_type() ) {
		$slug = ( false !== strpos( get_post_field( 'post_name' ), 'double' ) ) ? 'gate-double' : 'gate-single';
	} elseif ( function_exists( 'wfs_redirect_target' ) ) {
		$slug = (string) wfs_redirect_target( $path );
	}
	$labels = array(
		'vinyl'       => 'Vinyl / PVC Fence',
		'aluminum'    => 'Aluminum Fence',
		'chain-link'  => 'Chain Link Fence',
		'metal'       => 'Metal / DuraFence',
		'gate-single' => 'Single Swing Gates',
		'gate-double' => 'Double Swing Gates',
	);
	$page = $slug ? get_page_by_path( $slug ) : null;
	if ( $page ) {
		return array( get_permalink( $page ), isset( $labels[ $slug ] ) ? $labels[ $slug ] : get_the_title( $page ) );
	}
	return array( home_url( '/products/' ), 'Products' );
}

while ( have_posts() ) : the_post();
	$wfs_id  = get_the_ID();
	$wfs_pre = ( 'access_entry' === get_post_type() ) ? 'gate_' : 'product_';
	$wfs_f   = function ( $key ) use ( $wfs_id, $wfs_pre ) { return get_post_meta( $wfs_id, $wfs_pre . $key, true ); };

	$wfs_name     = $wfs_f( 'name' ) ? $wfs_f( 'name' ) : get_the_title();
	$wfs_summary  = $wfs_f( 'summary' );
	$wfs_image    = (int) $wfs_f( 'featured' );
	$wfs_overview = $wfs_f( 'overview' );
	$wfs_desc     = $wfs_f( 'description' );
	$wfs_table    = $wfs_f( 'table' );
	$wfs_res      = $wfs_f( 'resources' );
	list( $wfs_back_url, $wfs_back_label ) = wfs_legacy_item_parent();
?>

<article class="wfs-post wfs-product">
  <div class="container container--article">

    <header class="wfs-post__head">
      <a class="wfs-post__back" href="<?php echo esc_url( $wfs_back_url ); ?>">← <?php echo esc_html( $wfs_back_label ); ?></a>
      <h1 class="wfs-post__title"><?php echo esc_html( $wfs_name ); ?></h1>
      <?php if ( $wfs_summary ) : ?>
        <p class="wfs-post__lead"><?php echo wp_kses( $wfs_summary, array( 'a' => array( 'href' => true ), 'em' => array(), 'strong' => array() ) ); ?></p>
      <?php endif; ?>
    </header>

    <?php if ( $wfs_image ) : ?>
      <figure class="wfs-post__cover">
        <?php echo wp_get_attachment_image( $wfs_image, 'full', false, array( 'decoding' => 'async', 'alt' => esc_attr( $wfs_name ) ) ); ?>
      </figure>
    <?php elseif ( has_post_thumbnail() ) : ?>
      <figure class="wfs-post__cover">
        <?php the_post_thumbnail( 'full', array( 'decoding' => 'async', 'alt' => esc_attr( $wfs_name ) ) ); ?>
      </figure>
    <?php endif; ?>

    <div class="wfs-post__main">
      <div class="wfs-prose">
        <?php if ( $wfs_overview ) : ?>
          <h2>Overview</h2>
          <?php echo wp_kses_post( wpautop( $wfs_overview ) ); ?>
        <?php endif; ?>

        <?php if ( $wfs_desc ) : ?>
          <?php echo wp_kses_post( wpautop( do_shortcode( $wfs_desc ) ) ); ?>
        <?php endif; ?>

        <?php if ( $wfs_table ) : ?>
          <h2>Specifications</h2>
          <div class="wfs-product__table"><?php echo do_shortcode( $wfs_table ); ?></div>
        <?php endif; ?>

        <?php if ( $wfs_res ) : ?>
          <h2>Resources</h2>
          <?php echo wp_kses_post( wpautop( $wfs_res ) ); ?>
        <?php endif; ?>

        <?php
        /* Por si alguna ficha si tiene texto en el editor. */
        if ( trim( wp_strip_all_tags( get_the_content() ) ) ) { the_content(); }
        ?>
      </div>
    </div>
  </div>

  <div class="container container--article">
    <aside class="wfs-post__cta">
      <span class="wfs-kicker">Need material for this?</span>
      <p class="wfs-post__cta-title display">Get a quote in 24 hours.</p>
      <div class="wfs-post__cta-actions">
        <a class="btn btn-primary" href="<?php echo esc_url( function_exists( 'wfs_redirect_url' ) ? wfs_redirect_url( 'contact' ) . '#get-a-quote' : home_url( '/contact/#get-a-quote' ) ); ?>">Request a Quote</a>
        <a class="btn btn-ghost on-dark" href="tel:2394652482">Call (239) 465-2482</a>
      </div>
    </aside>
  </div>
</article>

<style>
  .wfs-product .wfs-post__main{max-width:820px}
  .wfs-product__table{overflow-x:auto;margin:0 0 24px}
  .wfs-product__table table{width:100%;border-collapse:collapse;font-size:15px}
  .wfs-product__table th,.wfs-product__table td{border:1px solid #d5dbe2;padding:10px 12px;text-align:left;vertical-align:top}
  .wfs-product__table thead th,.wfs-product__table tr:first-child th{background:#16324f;color:#fff}
  .wfs-product__table tbody tr:nth-child(even) td{background:#f5f7fa}
  .wfs-product__table .tablepress-table-description,.wfs-product__table .tablepress-table-name{display:none}
</style>

<?php
endwhile;
get_template_part( 'parts/blog-foot' );
