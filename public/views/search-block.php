<?php
/**
 * The search block: form, answer area and matching pages (0.19.0).
 *
 * Rendered by NPA_Search::block_html() for the search page and the
 * [newtide_search] shortcode. HTML only — the behaviour is in
 * assets/js/newtide-public-agent-search.js, the styles in the widget
 * stylesheet. The matching pages are listed here, server-side, so they are on
 * the page before the agent has said a word and stay there if it never does.
 *
 * @package NewTide\PublicAgent
 *
 * @var array $npa_search query, param, action, heading, placeholder, matches, show_matches, examples, theme, accent, id.
 */

defined( 'ABSPATH' ) || exit;

/*
 * No colour-scheme class from the widget's setting: the widget floats over
 * the page and may well be dark on a light site, but this block is part of
 * the page, and the page decides. A theme adds newtide-search--theme-dark
 * through the filter below when its own scheme is dark.
 */
$npa_classes = array( 'newtide-search' );
if ( '' !== $npa_search['query'] ) {
	$npa_classes[] = 'newtide-search--has-query';
}

/**
 * Filter the classes on the search block.
 *
 * @param string[] $classes Classes.
 */
$npa_classes = (array) apply_filters( 'npa_search_classes', $npa_classes );
$npa_input   = $npa_search['id'] . '-input';
?>
<div class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $npa_classes ) ) ); ?>"
	data-npa-search
	data-query="<?php echo esc_attr( $npa_search['query'] ); ?>"
	data-param="<?php echo esc_attr( $npa_search['param'] ); ?>"
	data-base="<?php echo esc_url( $npa_search['action'] ); ?>"
	style="--npa-accent:<?php echo esc_attr( $npa_search['accent'] ); ?>">

	<?php if ( '' !== trim( (string) $npa_search['heading'] ) ) : ?>
		<h1 class="newtide-search__heading"><?php echo esc_html( $npa_search['heading'] ); ?></h1>
	<?php endif; ?>

	<form class="newtide-search__form" role="search" method="get" action="<?php echo esc_url( $npa_search['action'] ); ?>">
		<label class="screen-reader-text" for="<?php echo esc_attr( $npa_input ); ?>"><?php esc_html_e( 'Search this site', 'newtide-public-agent' ); ?></label>
		<input type="search" id="<?php echo esc_attr( $npa_input ); ?>" class="newtide-search__input"
			name="<?php echo esc_attr( $npa_search['param'] ); ?>"
			value="<?php echo esc_attr( $npa_search['query'] ); ?>"
			placeholder="<?php echo esc_attr( $npa_search['placeholder'] ); ?>"
			autocomplete="off" required maxlength="<?php echo (int) NPA_Search::MAX_QUERY; ?>" />
		<button type="submit" class="newtide-search__submit"><?php esc_html_e( 'Search', 'newtide-public-agent' ); ?></button>
	</form>

	<?php if ( '' === $npa_search['query'] ) : ?>

		<?php if ( ! empty( $npa_search['examples'] ) ) : ?>
			<div class="newtide-search__examples">
				<p class="newtide-search__eyebrow"><?php esc_html_e( 'Try asking', 'newtide-public-agent' ); ?></p>
				<div class="newtide-search__chips">
					<?php foreach ( $npa_search['examples'] as $npa_example ) : ?>
						<a class="newtide-search__chip" rel="nofollow" href="<?php echo esc_url( add_query_arg( $npa_search['param'], rawurlencode( $npa_example ), $npa_search['action'] ) ); ?>"><?php echo esc_html( $npa_example ); ?></a>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

	<?php else : ?>

		<div class="newtide-search__layout<?php echo $npa_search['show_matches'] ? '' : ' newtide-search__layout--single'; ?>">

			<section class="newtide-search__answer" aria-busy="true" aria-labelledby="<?php echo esc_attr( $npa_search['id'] ); ?>-answer">
				<h2 class="newtide-search__eyebrow" id="<?php echo esc_attr( $npa_search['id'] ); ?>-answer"><?php esc_html_e( 'Answer', 'newtide-public-agent' ); ?></h2>
				<div class="newtide-search__card">
					<div class="newtide-search__status" data-npa-search-status role="status" aria-live="polite">
						<span class="newtide-search__skeleton" aria-hidden="true"></span>
						<span class="newtide-search__skeleton newtide-search__skeleton--short" aria-hidden="true"></span>
						<span class="newtide-search__skeleton" aria-hidden="true"></span>
						<span class="newtide-search__status-text"><?php esc_html_e( 'Searching…', 'newtide-public-agent' ); ?></span>
					</div>
					<div class="newtide-search__body newtide-public-agent__bubble--rich" data-npa-search-body></div>
					<div class="newtide-search__sources-wrap" data-npa-search-sources hidden></div>
					<div class="newtide-search__actions" data-npa-search-actions hidden></div>
				</div>
				<div class="newtide-search__followups" data-npa-search-followups hidden></div>
				<noscript>
					<p class="newtide-search__note"><?php esc_html_e( 'The answer needs JavaScript. The matching pages are listed below.', 'newtide-public-agent' ); ?></p>
				</noscript>
			</section>

			<?php if ( $npa_search['show_matches'] ) : ?>
				<aside class="newtide-search__matches" aria-labelledby="<?php echo esc_attr( $npa_search['id'] ); ?>-matches">
					<h2 class="newtide-search__eyebrow" id="<?php echo esc_attr( $npa_search['id'] ); ?>-matches"><?php esc_html_e( 'Matching pages', 'newtide-public-agent' ); ?></h2>
					<?php if ( empty( $npa_search['matches'] ) ) : ?>
						<p class="newtide-search__note"><?php esc_html_e( 'No pages match those words directly. The answer above draws on the whole site.', 'newtide-public-agent' ); ?></p>
					<?php else : ?>
						<ul class="newtide-search__match-list">
							<?php foreach ( $npa_search['matches'] as $npa_match ) : ?>
								<li class="newtide-search__match">
									<?php if ( '' !== $npa_match['type'] ) : ?>
										<span class="newtide-search__match-type"><?php echo esc_html( $npa_match['type'] ); ?></span>
									<?php endif; ?>
									<a class="newtide-search__match-title" href="<?php echo esc_url( $npa_match['url'] ); ?>"><?php echo esc_html( $npa_match['title'] ); ?></a>
									<?php if ( '' !== $npa_match['sub'] ) : ?>
										<p class="newtide-search__match-sub"><?php echo esc_html( $npa_match['sub'] ); ?></p>
									<?php endif; ?>
									<?php if ( '' !== $npa_match['date'] ) : ?>
										<span class="newtide-search__match-date"><?php echo esc_html( $npa_match['date'] ); ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</aside>
			<?php endif; ?>

		</div>

	<?php endif; ?>
</div>
