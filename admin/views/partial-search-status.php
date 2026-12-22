<?php
/**
 * Service Status → Search: how searches were answered, and what was asked.
 *
 * Included by tab-status.php.
 *
 * @package NewTide\PublicAgent
 *
 * @var NPA_Admin    $npa_admin  Admin controller.
 * @var NPA_Settings $settings   Settings store.
 * @var NPA_Plugin   $npa_plugin Plugin instance.
 */

defined( 'ABSPATH' ) || exit;

$npa_search_obj = $npa_plugin->search;
$npa_s          = $npa_search_obj->summary( 7 );
$npa_s_cache    = $npa_search_obj->cache_count();
$npa_s_answers  = $npa_search_obj->answer_counts();
$npa_s_status   = $npa_search_obj->status();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
$npa_s_flushed = isset( $_GET['npa_search_flushed'] ) ? absint( $_GET['npa_search_flushed'] ) : null;

$npa_s_secs = static function ( $ms ) {
	return (int) $ms > 0
		/* translators: %s: seconds, e.g. 4.2. */
		? sprintf( __( '%ss', 'newtide-public-agent' ), number_format_i18n( (int) $ms / 1000, 1 ) )
		: '—';
};
?>
<div id="npa-search-status"></div>
<?php $npa_admin->card_open( __( 'Search', 'newtide-public-agent' ), __( 'How the site’s searches were answered over the last 7 days, and what visitors asked.', 'newtide-public-agent' ) ); ?>

<?php if ( null !== $npa_s_flushed ) : ?>
	<div class="notice notice-success inline"><p>
		<?php
		printf(
			/* translators: %d: number of cached answers removed. */
			esc_html( _n( 'Cleared %d kept answer.', 'Cleared %d kept answers.', $npa_s_flushed, 'newtide-public-agent' ) ),
			(int) $npa_s_flushed
		);
		?>
	</p></div>
<?php endif; ?>

<p class="npa-diag__verdict<?php echo $npa_s_status['ok'] ? '' : ' is-problem'; ?>"><?php echo esc_html( $npa_s_status['message'] ); ?></p>

<?php if ( 0 === $npa_s['total'] ) : ?>
	<p><?php esc_html_e( 'No searches recorded in this window yet.', 'newtide-public-agent' ); ?></p>
<?php else : ?>
	<ul class="npa-stat-grid">
		<li class="npa-stat">
			<span class="npa-stat__value"><?php echo esc_html( number_format_i18n( $npa_s['total'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'Searches', 'newtide-public-agent' ); ?></span>
		</li>
		<li class="npa-stat">
			<span class="npa-stat__value"><?php echo esc_html( number_format_i18n( $npa_s['by']['answer'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'Answered by the agent', 'newtide-public-agent' ); ?></span>
		</li>
		<li class="npa-stat">
			<span class="npa-stat__value"><?php echo esc_html( number_format_i18n( $npa_s['by']['cached'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'From a kept answer', 'newtide-public-agent' ); ?></span>
		</li>
		<li class="npa-stat">
			<span class="npa-stat__value"><?php echo esc_html( number_format_i18n( $npa_s['by']['published'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'From a published page', 'newtide-public-agent' ); ?></span>
		</li>
		<li class="npa-stat<?php echo $npa_s['by']['error'] > 0 ? ' npa-stat--warn' : ''; ?>">
			<span class="npa-stat__value"><?php echo esc_html( number_format_i18n( $npa_s['by']['error'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'Could not be answered', 'newtide-public-agent' ); ?></span>
		</li>
		<li class="npa-stat">
			<span class="npa-stat__value"><?php echo esc_html( $npa_s_secs( $npa_s['latency']['p50'] ) ); ?></span>
			<span class="npa-stat__label"><?php esc_html_e( 'Typical answer time', 'newtide-public-agent' ); ?></span>
		</li>
	</ul>
	<p class="description">
		<?php
		printf(
			/* translators: %s: 95th percentile seconds. */
			esc_html__( 'Nineteen in twenty agent answers arrived within %s. Kept and published answers are instant.', 'newtide-public-agent' ),
			esc_html( $npa_s_secs( $npa_s['latency']['p95'] ) )
		);
		?>
	</p>
<?php endif; ?>

<?php if ( $npa_s['by']['crawler'] > 0 ) : ?>
	<p class="description">
		<?php
		printf(
			/* translators: %d: searches by crawlers. */
			esc_html( _n( '%d search by a crawler was not sent to the agent, and is not counted above.', '%d searches by crawlers were not sent to the agent, and are not counted above.', (int) $npa_s['by']['crawler'], 'newtide-public-agent' ) ),
			(int) $npa_s['by']['crawler']
		);
		?>
	</p>
<?php endif; ?>

<?php if ( $npa_s['by']['waiting'] > 0 ) : ?>
	<p class="description">
		<?php
		printf(
			/* translators: %d: searches opened with nobody there. */
			esc_html( _n( '%d search page was opened with no sign of a person, so the agent was not asked. Not counted above.', '%d search pages were opened with no sign of a person, so the agent was not asked. Not counted above.', (int) $npa_s['by']['waiting'], 'newtide-public-agent' ) ),
			(int) $npa_s['by']['waiting']
		);
		?>
	</p>
<?php endif; ?>

<?php if ( ! empty( $npa_s['queries'] ) ) : ?>
	<h4><?php esc_html_e( 'What visitors searched for', 'newtide-public-agent' ); ?></h4>
	<table class="widefat striped npa-status">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Question', 'newtide-public-agent' ); ?></th>
				<th scope="col" class="npa-diag__n"><?php esc_html_e( 'Times', 'newtide-public-agent' ); ?></th>
				<th scope="col"></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $npa_s['queries'] as $npa_q ) : ?>
				<tr>
					<td><?php echo esc_html( $npa_q['query'] ); ?></td>
					<td class="npa-diag__n"><?php echo esc_html( number_format_i18n( $npa_q['count'] ) ); ?></td>
					<td><a href="<?php echo esc_url( $npa_search_obj->results_url( $npa_q['query'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the answer ↗', 'newtide-public-agent' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description"><?php esc_html_e( 'A question asked often is a page worth publishing: open its answer and use “Save as a page”.', 'newtide-public-agent' ); ?></p>
<?php elseif ( ! $npa_s['logged'] ) : ?>
	<p class="description"><?php esc_html_e( 'Search terms are not being kept (Search → Search terms), so only the counts are shown.', 'newtide-public-agent' ); ?></p>
<?php endif; ?>

<table class="npa-status widefat striped" style="margin-top:1em">
	<tbody>
		<tr>
			<th scope="row"><?php esc_html_e( 'Kept answers', 'newtide-public-agent' ); ?></th>
			<td>
				<?php
				printf(
					/* translators: 1: count, 2: hours. */
					esc_html( _n( '%1$d answer kept, for %2$d hours after it was given.', '%1$d answers kept, each for %2$d hours after it was given.', $npa_s_cache, 'newtide-public-agent' ) ),
					(int) $npa_s_cache,
					(int) $settings->get( 'search_cache_hours', 6 )
				);
				?>
				<?php if ( $npa_s_cache > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="npa-inline">
						<input type="hidden" name="action" value="npa_flush_search_cache" />
						<?php wp_nonce_field( 'npa_flush_search_cache' ); ?>
						<?php submit_button( __( 'Clear kept answers', 'newtide-public-agent' ), 'secondary small', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Published answers', 'newtide-public-agent' ); ?></th>
			<td>
				<?php
				printf(
					/* translators: 1: published count, 2: draft count. */
					esc_html__( '%1$d published, %2$d in draft.', 'newtide-public-agent' ),
					(int) $npa_s_answers['published'],
					(int) $npa_s_answers['draft']
				);
				?>
				<?php if ( $settings->get( 'search_saved_answers', true ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . NPA_Search::POST_TYPE ) ); ?>"><?php esc_html_e( 'Open Answers', 'newtide-public-agent' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
	</tbody>
</table>
<?php $npa_admin->card_close(); ?>
