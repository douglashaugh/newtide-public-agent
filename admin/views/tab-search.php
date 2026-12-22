<?php
/**
 * Search tab — agent-powered site search (0.19.0).
 *
 * @package NewTide\PublicAgent
 *
 * @var NPA_Admin    $npa_admin Admin controller.
 * @var NPA_Settings $settings  Settings store.
 */

defined( 'ABSPATH' ) || exit;

$npa_plugin   = NPA_Plugin::instance();
$npa_search   = $npa_plugin->search;
$npa_counts   = $npa_search->answer_counts();
$npa_opt      = NPA_Settings::OPTION;
$npa_live     = $npa_search->enabled();
$npa_replaces = $npa_search->replaces_search();
?>
<?php $npa_admin->tab_intro( 'dashicons-search', __( 'Search', 'newtide-public-agent' ), __( 'Turn the site’s search box into a question box: the agent answers, with sources, and the matching pages sit beside it.', 'newtide-public-agent' ) ); ?>

<?php if ( $settings->get( 'search_enabled', true ) && ! $npa_live ) : ?>
	<div class="notice notice-warning inline"><p>
		<?php esc_html_e( 'Agent search is switched on, but no agent is connected yet, so visitors still get the theme’s own search. Connect one on the Agent tab. As an administrator you can preview the search page now; it is answered by the built-in mock.', 'newtide-public-agent' ); ?>
	</p></div>
<?php elseif ( $npa_live && 'embed' === $settings->get_mode() ) : ?>
	<div class="notice notice-warning inline"><p>
		<?php esc_html_e( 'Agent search needs a server-side connection (Agent API or Proxy). In Embed mode the conversation never passes through this site, so there is nothing to answer a search with.', 'newtide-public-agent' ); ?>
	</p></div>
<?php endif; ?>

<form method="post" action="options.php" class="npa-form">
	<?php settings_fields( NPA_Settings::GROUP ); ?>
	<?php $npa_admin->present_fields( array( 'search_enabled', 'search_replace', 'search_matches', 'search_saved_answers', 'search_heading', 'search_placeholder', 'search_cache_hours', 'search_log_queries' ) ); ?>

	<div class="npa-columns">
		<?php $npa_admin->card_open( __( 'Agent-powered search', 'newtide-public-agent' ), __( 'What a visitor gets when they search.', 'newtide-public-agent' ) ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Agent search', 'newtide-public-agent' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $npa_opt ); ?>[search_enabled]" value="1" <?php checked( (bool) $settings->get( 'search_enabled', true ) ); ?> />
						<?php esc_html_e( 'Answer searches with the agent.', 'newtide-public-agent' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The visitor’s question goes to the agent as a search, not a chat: a direct answer first, then the findings with figures and dates, source cards linking to the pages it drew on, and three related questions. Each search is one agent turn, with the same throttle, daily cap and diagnostics as the chat.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Site search', 'newtide-public-agent' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $npa_opt ); ?>[search_replace]" value="1" <?php checked( (bool) $settings->get( 'search_replace', true ) ); ?> />
						<?php esc_html_e( 'Replace the theme’s search results page.', 'newtide-public-agent' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Every search box on the site already sends visitors to the results page (the address ending in ?s=). With this on, that page is the agent’s. Nothing in the theme changes, and switching it off puts the theme’s page back.', 'newtide-public-agent' ); ?>
						<?php esc_html_e( 'Off, agent search is still available wherever you place the [newtide_search] shortcode.', 'newtide-public-agent' ); ?>
					</p>
					<?php if ( $npa_replaces ) : ?>
						<p class="description">
							<a href="<?php echo esc_url( $npa_search->results_url( 'What does this site cover?' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the search page ↗', 'newtide-public-agent' ); ?></a>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Matching pages', 'newtide-public-agent' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $npa_opt ); ?>[search_matches]" value="1" <?php checked( (bool) $settings->get( 'search_matches', true ) ); ?> />
						<?php esc_html_e( 'List the pages that match the words, beside the answer.', 'newtide-public-agent' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The classic results: posts, pages and any other public content type, found by WordPress search. They appear at once, before the agent answers, and stay if it cannot. Other plugins can add their own entries through the npa_search_matches filter.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="npa-search-heading"><?php esc_html_e( 'Heading', 'newtide-public-agent' ); ?></label></th>
				<td>
					<input type="text" id="npa-search-heading" class="regular-text" name="<?php echo esc_attr( $npa_opt ); ?>[search_heading]" value="<?php echo esc_attr( (string) $settings->get( 'search_heading' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Shown above the search box. Leave empty for none.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="npa-search-placeholder"><?php esc_html_e( 'Placeholder', 'newtide-public-agent' ); ?></label></th>
				<td>
					<input type="text" id="npa-search-placeholder" class="regular-text" name="<?php echo esc_attr( $npa_opt ); ?>[search_placeholder]" value="<?php echo esc_attr( (string) $settings->get( 'search_placeholder' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'The hint inside the empty search box. The conversation starters from the Appearance tab are offered as example questions under it.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
		</table>
		<?php $npa_admin->card_close(); ?>

		<?php $npa_admin->card_open( __( 'Cost and freshness', 'newtide-public-agent' ), __( 'How often the agent is asked, and what is kept.', 'newtide-public-agent' ) ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="npa-search-cache"><?php esc_html_e( 'Keep answers for', 'newtide-public-agent' ); ?></label></th>
				<td>
					<input type="number" id="npa-search-cache" class="small-text" min="0" max="<?php echo (int) NPA_Search::MAX_CACHE_HOURS; ?>" step="1" name="<?php echo esc_attr( $npa_opt ); ?>[search_cache_hours]" value="<?php echo esc_attr( (string) $settings->get( 'search_cache_hours', 6 ) ); ?>" />
					<?php esc_html_e( 'hours', 'newtide-public-agent' ); ?>
					<p class="description"><?php esc_html_e( 'The same question, asked again within this window, gets the kept answer at once and costs nothing. Spelling, capitals and punctuation do not matter. 0 asks the agent every time. Administrators see an “Ask again” link on a kept answer; Service Status has a button to clear them all.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Search terms', 'newtide-public-agent' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $npa_opt ); ?>[search_log_queries]" value="1" <?php checked( (bool) $settings->get( 'search_log_queries', false ) ); ?> />
						<?php esc_html_e( 'Keep a log of what visitors search for.', 'newtide-public-agent' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The most-asked questions appear under Service Status → Search, which is how you find what the site should cover next. Off by default, because visitors typed them: mention it in your privacy notice if you turn it on. Search terms only, kept 30 days with the other diagnostic events, never tied to a visitor. Off, searches are still counted, without their words.', 'newtide-public-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Published answers', 'newtide-public-agent' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $npa_opt ); ?>[search_saved_answers]" value="1" <?php checked( (bool) $settings->get( 'search_saved_answers', true ) ); ?> />
						<?php esc_html_e( 'Let administrators save a good answer as a page.', 'newtide-public-agent' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'A “Save as a page” button under each answer creates a draft in the Answers content type, with the question as its title and the sources attached. Once published, that question is answered from the page without calling the agent, and the page itself can be found by search engines — the results page is never indexed.', 'newtide-public-agent' ); ?>
					</p>
					<?php if ( $settings->get( 'search_saved_answers', true ) ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: 1: published count, 2: draft count. */
								esc_html__( '%1$d published, %2$d in draft.', 'newtide-public-agent' ),
								(int) $npa_counts['published'],
								(int) $npa_counts['draft']
							);
							?>
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . NPA_Search::POST_TYPE ) ); ?>"><?php esc_html_e( 'Open Answers', 'newtide-public-agent' ); ?></a>
						</p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php $npa_admin->card_close(); ?>
	</div>

	<?php submit_button(); ?>
</form>

<?php $npa_admin->card_open( __( 'How the agent is briefed', 'newtide-public-agent' ), __( 'What a search looks like from the agent’s side.', 'newtide-public-agent' ) ); ?>
<p class="description"><?php esc_html_e( 'Each search reaches the agent as a message that begins with this instruction, then the visitor’s words. Nothing needs changing on the agent; if its own instructions restrict how it answers, add a line saying that messages beginning “[Site search” are answered as described.', 'newtide-public-agent' ); ?></p>
<pre class="npa-guide__pre" style="white-space:pre-wrap"><?php echo esc_html( NPA_Search::preface( '…', $npa_search->host() ) ); ?></pre>
<p class="description"><?php esc_html_e( 'Links to this site in the answer become source cards; the “Related questions” list becomes the follow-up chips. Both are lifted out of the text, so the answer reads cleanly even if the agent skips them.', 'newtide-public-agent' ); ?></p>
<?php $npa_admin->card_close(); ?>

<?php $npa_admin->card_open( __( 'Shortcode', 'newtide-public-agent' ), __( 'Agent search on any page.', 'newtide-public-agent' ) ); ?>
<p><code>[newtide_search]</code> <code>[newtide_search heading="Ask about energy" placeholder="e.g. Where does Phoenix get its gasoline?"]</code></p>
<p class="description"><?php esc_html_e( 'The block’s own form submits back to the page it is on, so it works whether or not the site search is replaced. Developers: the npa_search_matches filter adds entries to the matching pages, npa_search_source_hosts names other hosts whose links count as sources, and npa_search_wrapper_class and npa_search_classes add theme classes to the page.', 'newtide-public-agent' ); ?></p>
<?php $npa_admin->card_close(); ?>
