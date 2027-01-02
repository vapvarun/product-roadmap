<?php
/**
 * Product Roadmap Archive Template
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Support both URL patterns:
// 1. /roadmap/{product}/ - custom rewrite with query var
// 2. /roadmap-product/{product}/ - WordPress taxonomy archive
$roadmap_product_slug = get_query_var('roadmap_product');

if (!$roadmap_product_slug && is_tax('roadmap_product')) {
    $term = get_queried_object();
    if ($term && !is_wp_error($term)) {
        $roadmap_product_slug = $term->slug;
    }
}

$roadmap_product_term = get_term_by('slug', $roadmap_product_slug, 'roadmap_product');

if (!$roadmap_product_term) {
    wp_safe_redirect(home_url());
    exit;
}

Roadmap_Template::get_header();

// Enqueue archive styles
wp_enqueue_style('roadmap-archive', ROADMAP_PLUGIN_URL . 'assets/css/roadmap-archive.css', [ 'roadmap-tokens' ], ROADMAP_VERSION);

?>

<div class="roadmap-archive"<?php echo Roadmap_Template::width_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the method. ?>>
    <div class="roadmap-archive-header">
        <h1><?php
        /* translators: %s: product name. */
        echo esc_html( sprintf( __( '%s Roadmap', 'product-roadmap' ), $roadmap_product_term->name ) );
        ?></h1>
        <?php if ($roadmap_product_term->description) : ?>
            <p class="roadmap-product-description"><?php echo esc_html($roadmap_product_term->description); ?></p>
        <?php endif; ?>
    </div>

    <div class="roadmap-archive-content">
        <?php echo do_shortcode('[roadmap product="' . esc_attr( $roadmap_product_term->slug ) . '" template="' . esc_attr( Roadmap_Shortcode::get_default_template() ) . '" show_title="false"]'); ?>
    </div>
    
    <div class="roadmap-archive-footer">
        <p><a href="<?php echo esc_url(home_url()); ?>">&laquo; <?php esc_html_e( 'Back to Home', 'product-roadmap' ); ?></a></p>
    </div>
</div>

<?php
Roadmap_Template::get_footer();