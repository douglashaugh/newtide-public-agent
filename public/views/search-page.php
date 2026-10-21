<?php
/**
 * The search results page (0.19.0).
 *
 * Served by NPA_Search::template_include() in place of the theme's search.php
 * when "Replace the site search" is on. On a classic theme it sits between the
 * theme's own header and footer; on a block theme it renders the theme's
 * header and footer template parts around it, since there is no header.php to
 * call.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

$npa_search_plugin = NPA_Plugin::instance()->search;
$npa_search_query  = NPA_Search::clean_query( wp_unslash( (string) get_query_var( 's' ) ) );
$npa_search_block  = $npa_search_plugin->block_html( $npa_search_query, array( 'param' => 's' ) );

/**
 * Filter the classes on the wrapper around the search block.
 *
 * A theme's content container class goes here, so the page lines up with the
 * rest of the site (the energy plugin adds its theme's container).
 *
 * @param string[] $classes Classes.
 */
$npa_search_wrap = implode( ' ', array_map( 'sanitize_html_class', (array) apply_filters( 'npa_search_wrapper_class', array( 'newtide-search-page' ) ) ) );

if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) :
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php block_template_part( 'header' ); ?>
	<main class="<?php echo esc_attr( $npa_search_wrap ); ?>">
		<?php
		// block_html() escapes every value it prints.
		echo $npa_search_block; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</main>
	<?php block_template_part( 'footer' ); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
	<?php
else :
	get_header();
	?>
<div class="<?php echo esc_attr( $npa_search_wrap ); ?>">
	<?php
	// block_html() escapes every value it prints.
	echo $npa_search_block; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
	<?php
	get_footer();
endif;
