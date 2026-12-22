<?php
/**
 * Agent-powered site search (0.19.0).
 *
 * A visitor types into the site's search box and gets an answer, not a list:
 * the agent reads the question, draws on the site's own pages, and writes a
 * short brief with figures, source cards and three follow-up questions. The
 * classic list of matching pages still appears beside it, and is what the
 * visitor gets if the agent is slow or down.
 *
 * What this class owns:
 *
 * - The page. With "Replace the site search" on, `?s=` and the theme's search
 *   form land on the plugin's template (public/views/search-page.php) instead
 *   of the theme's search.php. The [newtide_search] shortcode places the same
 *   block anywhere, using `?q=` so it never collides with WordPress's search.
 * - The question as the agent reads it (preface()), and the answer as the page
 *   shows it (extract()): the Sources and Related questions sections become
 *   cards and chips, and only links to this site count as sources.
 * - A cache of answers per normalised question, so a popular question costs
 *   one agent turn in each cache window, and a "published answer" post type a
 *   site owner can save a good answer into. A published answer is served
 *   without calling the agent at all.
 * - The search log (events of kind `search`), summarised on Service Status.
 *
 * The agent call itself goes through NPA_Rest::handle_message() in search
 * mode, so a search is a turn like any other: same throttle, budget,
 * diagnostics, transcripts and feedback.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class NPA_Search
 */
final class NPA_Search {

	/** Post type holding published answers. */
	const POST_TYPE = 'npa_answer';

	/** Post meta: the normalised question key a published answer answers. */
	const META_KEY = '_npa_search_key';

	/** Post meta: the question as typed. */
	const META_QUERY = '_npa_search_query';

	/** Post meta: the agent's answer, as Markdown. */
	const META_REPLY = '_npa_search_reply';

	/** Post meta: source cards, serialized. */
	const META_SOURCES = '_npa_search_sources';

	/** Post meta: follow-up questions, serialized. */
	const META_FOLLOWUPS = '_npa_search_followups';

	/** Transient prefix for cached answers. */
	const TRANSIENT = 'npa_search_';

	/**
	 * Option: how many times the kept answers have been cleared. Part of every
	 * cache key, so clearing works where transients live in an object cache
	 * and cannot be listed.
	 */
	const GENERATION_OPTION = 'npa_search_generation';

	/** Option: the kept answers' transient names and when each expires. */
	const INDEX_OPTION = 'npa_search_index';

	/** Most kept answers the index follows; the soonest to expire go first. */
	const MAX_INDEX = 1000;

	/** Option recording which version last flushed rewrite rules for the post type. */
	const REWRITE_OPTION = 'npa_search_rewrite';

	/** Longest question accepted, characters. */
	const MAX_QUERY = 300;

	/** Most source cards shown. */
	const MAX_SOURCES = 8;

	/** Follow-up questions asked for, and shown. */
	const MAX_FOLLOWUPS = 3;

	/** Most matching pages listed beside the answer. */
	const MAX_MATCHES = 8;

	/** Pages considered for each telling word. A word that fills this is a common one. */
	const CANDIDATES = 20;

	/** Pages scoring under this share of the best match are left out, past the first three. */
	const WEAK_SHARE = 0.2;

	/** The same for entries other plugins add, with no such exception: a wrong place is worse than none. */
	const WEAK_SHARE_ADDED = 0.4;

	/** A telling word weighing this much (few pages have it) is enough on its own to list another plugin's entry. */
	const DISTINCTIVE = 2;

	/** At most this many telling words are searched on their own. */
	const MAX_WORDS = 6;

	/**
	 * Words a question is built from, on top of WordPress's search stopwords.
	 * None of them picks out a page; all of them appear in most pages.
	 */
	const QUESTION_WORDS = array(
		'does', 'did', 'which', 'why', 'can', 'could', 'should', 'would', 'get', 'gets', 'its', 'have', 'has', 'had', 'been', 'before', 'after', 'while', 'during',
		'over', 'last', 'few', 'many', 'much', 'there', 'their', 'they', 'them', 'than', 'then', 'into', 'between', 'and', 'not',
		'but', 'all', 'any', 'our', 'your', 'you', 'one', 'out', 'off', 'per', 'most', 'more', 'less', 'like', 'just', 'now',
		'new', 'use', 'used', 'using', 'make', 'makes', 'versus', 'changed', 'change', 'changes', 'happen', 'happened', 'mean',
		'means', 'tell', 'show', 'explain', 'give', 'recent', 'recently', 'currently', 'current', 'today', 'year', 'years',
		'month', 'months', 'week', 'weeks', 'day', 'days', 'ago', 'long', 'often', 'far', 'well', 'still', 'also', 'some',
		'help', 'helps', 'work', 'works', 'worked', 'want', 'need', 'needs', 'find', 'look', 'looking', 'please', 'let', 'say',
	);

	/** Longest cache window, hours (a week). */
	const MAX_CACHE_HOURS = 168;

	/** Script handle. */
	const HANDLE = 'npa-search';

	/** Query variable the shortcode's form uses, so it never triggers WordPress search. */
	const SHORTCODE_PARAM = 'q';

	/** Event names written to the search log. */
	const EVENTS = array( 'answer', 'cached', 'published', 'error', 'crawler', 'waiting' );

	/**
	 * Plugin.
	 *
	 * @var NPA_Plugin
	 */
	private $plugin;

	/**
	 * Whether this request renders the search page or block.
	 *
	 * @var bool
	 */
	private $active = false;

	/**
	 * Constructor.
	 *
	 * @param NPA_Plugin $plugin Plugin.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_shortcode( 'newtide_search', array( $this, 'render_shortcode' ) );
		add_filter( 'template_include', array( $this, 'template_include' ), 99 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );
		// After NPA_Public::register_assets() (priority 10), which registers the stylesheet this reuses.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 20 );
	}

	// ── Gates ───────────────────────────────────────────────────────────────

	/**
	 * Whether agent search is available on this site.
	 *
	 * The feature switch, and a connection: a search page with no agent behind
	 * it would answer every visitor with an error, so the theme's own search
	 * keeps running until an agent is connected. An administrator sees the page
	 * regardless, answered by the mock, so it can be set up before going live.
	 *
	 * @return bool
	 */
	public function enabled() {
		$s = $this->plugin->settings;

		if ( ! $s->get( 'search_enabled', true ) || 'embed' === $s->get_mode() ) {
			return false;
		}

		return $s->is_connection_configured() || current_user_can( 'manage_options' );
	}

	/**
	 * Whether the plugin's page takes over `?s=` searches.
	 *
	 * @return bool
	 */
	public function replaces_search() {
		return $this->enabled() && (bool) $this->plugin->settings->get( 'search_replace', true );
	}

	/**
	 * Whether a request should get the plugin's template. A pure function of its
	 * inputs so the battery can exercise it without a real search request.
	 *
	 * @param bool $is_search Main query is a search.
	 * @param bool $is_feed   The request is a feed.
	 * @param bool $replaces  replaces_search().
	 * @return bool
	 */
	public static function wants_template( $is_search, $is_feed, $replaces ) {
		return (bool) $is_search && ! $is_feed && (bool) $replaces;
	}

	/**
	 * Whether the search page or block is rendering on this request.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->active;
	}

	// ── Hooks ───────────────────────────────────────────────────────────────

	/**
	 * Serve the plugin's search page for a search request.
	 *
	 * @param string $template Template WordPress chose.
	 * @return string
	 */
	public function template_include( $template ) {
		if ( ! self::wants_template( is_search(), is_feed(), $this->replaces_search() ) ) {
			return $template;
		}

		$this->active = true;

		return NPA_PLUGIN_DIR . 'public/views/search-page.php';
	}

	/**
	 * Keep search result pages out of search engines; the saved answers are
	 * what gets indexed.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function robots( $robots ) {
		if ( ! $this->active ) {
			return $robots;
		}

		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );

		return $robots;
	}

	/**
	 * Ask crawlers not to open search results: each one is a question for the
	 * agent (0.19.7). Only the site's own search address, so a page elsewhere
	 * that happens to take an "s" parameter is still crawled.
	 *
	 * @param string $output Robots.txt so far.
	 * @param bool   $public Whether the site allows search engines.
	 * @return string
	 */
	public function robots_txt( $output, $public ) {
		if ( ! $public || ! $this->replaces_search() ) {
			return $output;
		}

		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;

		return rtrim( (string) $output ) . "\n\nUser-agent: *\nDisallow: {$path}?s=\nDisallow: {$path}search/\n";
	}

	/**
	 * Register the search script; enqueue it when the page is ours.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_script(
			self::HANDLE,
			NPA_PLUGIN_URL . 'assets/js/newtide-public-agent-search.js',
			array( NPA_Public::CHARTS_HANDLE ),
			NPA_VERSION,
			true
		);

		wp_localize_script( self::HANDLE, 'NPA_SEARCH', $this->script_config() );

		if ( $this->active ) {
			$this->enqueue();
		}
	}

	/**
	 * Everything the search script needs. Non-secret.
	 *
	 * @return array
	 */
	public function script_config() {
		$s = $this->plugin->settings;

		return array(
			'restUrl'       => esc_url_raw( rest_url( NPA_Rest::NS . '/search' ) ),
			'saveUrl'       => esc_url_raw( rest_url( NPA_Rest::NS . '/search/save' ) ),
			'feedbackUrl'   => esc_url_raw( rest_url( NPA_Rest::NS . '/feedback' ) ),
			'reportUrl'     => esc_url_raw( rest_url( NPA_Rest::NS . '/report' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'feedback'      => (bool) $s->get( 'feedback', true ),
			'diagnostics'   => (bool) $s->get( 'diagnostics', true ),
			'charts'        => (bool) $s->get( 'charts', true ),
			'stream'        => (bool) $s->get( 'streaming', true ),
			'clientTimeout' => ( $s->agent_timeout() + 45 ) * 1000,
			'streamTimeout' => ( NPA_Gateway_Client_Agent_Api::stream_limit( $s->agent_timeout() ) + 30 ) * 1000,
			'canSave'       => $this->can_save(),
			'i18n'          => array(
				'searching'    => __( 'Searching…', 'newtide-public-agent' ),
				'getAnswer'    => __( 'Get the answer', 'newtide-public-agent' ),
				'waitWorking'  => __( 'Reading the site…', 'newtide-public-agent' ),
				'waitLong'     => __( 'Still working. Questions that need data can take up to a minute.', 'newtide-public-agent' ),
				'answer'       => __( 'Answer', 'newtide-public-agent' ),
				'sources'      => __( 'Sources', 'newtide-public-agent' ),
				'related'      => __( 'Related questions', 'newtide-public-agent' ),
				'error'        => __( 'The search could not be answered right now. The matching pages are still listed.', 'newtide-public-agent' ),
				/* translators: %s: short reference code for a failed search. */
				'reference'    => __( 'Reference: %s', 'newtide-public-agent' ),
				'copy'         => __( 'Copy answer', 'newtide-public-agent' ),
				'copied'       => __( 'Copied', 'newtide-public-agent' ),
				'copyFailed'   => __( 'Could not copy. Try selecting the text instead.', 'newtide-public-agent' ),
				'chat'         => __( 'Continue in chat', 'newtide-public-agent' ),
				'save'         => __( 'Save as a page', 'newtide-public-agent' ),
				'saving'       => __( 'Saving…', 'newtide-public-agent' ),
				'saved'        => __( 'Saved as a draft.', 'newtide-public-agent' ),
				'saveEdit'     => __( 'Edit it', 'newtide-public-agent' ),
				'saveFailed'   => __( 'Could not save the answer.', 'newtide-public-agent' ),
				'cached'       => __( 'Answered %s.', 'newtide-public-agent' ),
				'refresh'      => __( 'Ask again', 'newtide-public-agent' ),
				'published'    => __( 'A published answer.', 'newtide-public-agent' ),
				'viewPage'     => __( 'Open the page', 'newtide-public-agent' ),
				'justNow'      => __( 'just now', 'newtide-public-agent' ),
				/* translators: %d: minutes. */
				'minutesAgo'   => __( '%d minutes ago', 'newtide-public-agent' ),
				/* translators: %d: hours. */
				'hoursAgo'     => __( '%d hours ago', 'newtide-public-agent' ),
				'rateLabel'    => __( 'Was this helpful?', 'newtide-public-agent' ),
				'rateUp'       => __( 'Helpful', 'newtide-public-agent' ),
				'rateDown'     => __( 'Not helpful', 'newtide-public-agent' ),
				'rateWhy'      => __( 'What was wrong? (optional)', 'newtide-public-agent' ),
				'rateSend'     => __( 'Send', 'newtide-public-agent' ),
				'rateThanks'   => __( 'Thanks for the feedback.', 'newtide-public-agent' ),
				'chartData'    => __( 'Show data', 'newtide-public-agent' ),
				'chartFailed'  => __( 'Chart data (could not be drawn)', 'newtide-public-agent' ),
				'chartLine'    => __( 'Line chart', 'newtide-public-agent' ),
				'chartBar'     => __( 'Bar chart', 'newtide-public-agent' ),
				'chartSeries'  => __( 'Series', 'newtide-public-agent' ),
				'chartKeys'    => __( 'Use the arrow keys to read each value, or open Show data for the table.', 'newtide-public-agent' ),
			),
		);
	}

	/**
	 * Enqueue the stylesheet (shared with the widget) and the search script.
	 *
	 * @return void
	 */
	private function enqueue() {
		wp_enqueue_style( NPA_Public::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Whether the current user may save an answer as a page.
	 *
	 * @return bool
	 */
	public function can_save() {
		return (bool) $this->plugin->settings->get( 'search_saved_answers', true ) && current_user_can( 'manage_options' );
	}

	// ── Rendering ───────────────────────────────────────────────────────────

	/**
	 * [newtide_search heading="" placeholder=""].
	 *
	 * The form submits to the page it is on with `q`, so a site that keeps
	 * WordPress search as it is can still offer agent search on one page.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		if ( ! $this->enabled() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'heading'     => '',
				'placeholder' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'newtide_search'
		);

		// Reading a search term for display; a nonce does not apply to a GET search.
		$query = isset( $_GET[ self::SHORTCODE_PARAM ] ) ? self::clean_query( wp_unslash( $_GET[ self::SHORTCODE_PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_query() sanitizes.

		$this->active = true;
		$this->enqueue();

		return $this->block_html(
			$query,
			array(
				'param'       => self::SHORTCODE_PARAM,
				'action'      => get_permalink() ? get_permalink() : home_url( '/' ),
				'heading'     => (string) $atts['heading'],
				'placeholder' => (string) $atts['placeholder'],
			)
		);
	}

	/**
	 * The search block: form, answer area and matching pages.
	 *
	 * @param string $query The question, cleaned.
	 * @param array  $args  param, action, heading, placeholder.
	 * @return string
	 */
	public function block_html( $query, array $args = array() ) {
		$s = $this->plugin->settings;

		$args = wp_parse_args(
			$args,
			array(
				'param'       => 's',
				'action'      => home_url( '/' ),
				'heading'     => '',
				'placeholder' => '',
			)
		);

		$npa_search = array(
			'query'       => (string) $query,
			'param'       => ( self::SHORTCODE_PARAM === $args['param'] ) ? self::SHORTCODE_PARAM : 's',
			'action'      => (string) $args['action'],
			'heading'     => '' !== trim( (string) $args['heading'] ) ? (string) $args['heading'] : (string) $s->get( 'search_heading' ),
			'placeholder' => '' !== trim( (string) $args['placeholder'] ) ? (string) $args['placeholder'] : (string) $s->get( 'search_placeholder' ),
			'matches'     => ( '' !== $query && $s->get( 'search_matches', true ) ) ? $this->matches( $query ) : array(),
			'show_matches' => (bool) $s->get( 'search_matches', true ),
			'examples'    => $this->examples(),
			'theme'       => (string) $s->get( 'theme', 'auto' ),
			'accent'      => sanitize_hex_color( (string) $s->get( 'accent' ) ) ? sanitize_hex_color( (string) $s->get( 'accent' ) ) : '#2563eb',
			'id'          => 'npa-search-' . wp_unique_id(),
		);

		ob_start();
		require NPA_PLUGIN_DIR . 'public/views/search-block.php';
		return (string) ob_get_clean();
	}

	/**
	 * Questions to offer on an empty search page: the widget's conversation
	 * starters, which a site owner has already written for this audience.
	 *
	 * @return string[]
	 */
	public function examples() {
		$raw   = (string) $this->plugin->settings->get( 'suggested_prompts', '' );
		$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ), 'strlen' );

		return array_slice( array_values( $lines ), 0, NPA_Settings::MAX_STARTERS );
	}

	/**
	 * The URL of the results page for a question.
	 *
	 * @param string $query Question.
	 * @return string
	 */
	public function results_url( $query ) {
		return add_query_arg( 's', rawurlencode( (string) $query ), home_url( '/' ) );
	}

	/**
	 * Pages matching the question the classic way: WordPress search over every
	 * public, searchable content type, then whatever other plugins add through
	 * `npa_search_matches` (the energy plugin adds its explorer entities and
	 * glossary terms there).
	 *
	 * WordPress search wants every word of the query in one page, which a
	 * question rarely satisfies: "Where does Phoenix get its gasoline" found
	 * nothing, while "Phoenix" and "gasoline" each find pages. So the
	 * question's telling words are searched one by one, and every page found is
	 * scored (0.19.4): a word few pages use counts for more than one they all
	 * use, a title for more than the text, and more of the question for more
	 * than one word of it.
	 *
	 * @param string $query Question.
	 * @return array<int,array{title:string,url:string,type:string,sub:string,date:string}>
	 */
	public function matches( $query ) {
		$query = self::clean_query( $query );
		$words = self::significant_words( $query );
		$out   = array();
		$rows  = array();

		// How much each telling word says, and how well each page scored, by address.
		$weights = array();
		$scores  = array();

		if ( mb_strlen( $query ) >= 2 ) {
			$types = get_post_types(
				array(
					'public'              => true,
					'exclude_from_search' => false,
				),
				'names'
			);
			$args  = array(
				'post_type'              => array_values( $types ),
				'post_status'            => 'publish',
				'posts_per_page'         => self::CANDIDATES,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			);

			// Every word, as WordPress search always worked, then each telling word.
			$posts = array();
			foreach ( ( new WP_Query( array( 's' => $query ) + $args ) )->posts as $post ) {
				$posts[ $post->ID ] = $post;
			}
			foreach ( $words as $word ) {
				$found = ( new WP_Query( array( 's' => self::stem( $word ) ) + $args ) )->posts;
				foreach ( $found as $post ) {
					$posts[ $post->ID ] = $post;
				}
				$weights[ $word ] = $this->word_weight( $word, count( $found ) );
			}

			// Best first, so a directory plugin that only tries a few words tries the telling ones.
			arsort( $weights );
			$words = array_map( 'strval', array_keys( $weights ) );

			foreach ( $posts as $post ) {
				$text  = trim( $post->post_excerpt . ' ' . NPA_Plain_Text::from_content( (string) $post->post_content ) );
				$score = self::score( (string) $post->post_title, $text, $weights, $query ) * ( 'page' === $post->post_type ? 1.25 : 1 );
				if ( $score > 0 || ! $weights ) {
					$rows[] = array( 'post' => $post, 'score' => $score );
				}
			}
			usort( $rows, static fn( $a, $b ) => $b['score'] <=> $a['score'] );

			foreach ( array_slice( $rows, 0, self::MAX_MATCHES ) as $row ) {
				$match                    = $this->match_row( $row['post'] );
				$scores[ $match['url'] ] = $row['score'];
				$out[]                    = $match;
			}
		}

		/**
		 * Filter the pages listed beside a search answer.
		 *
		 * Another plugin can add its own entries (an entity directory, a
		 * glossary). Each entry: title, url, type, sub. The list is then put in
		 * order by how well each entry's title and sub match the question, and
		 * an entry that shares no word with a question is left out (0.19.4);
		 * `'keep' => true` on an entry puts it first and keeps it.
		 *
		 * @param array    $out   Matches so far.
		 * @param string   $query The question.
		 * @param string[] $words The question's telling words, rarest on this
		 *                        site first, for a directory that matches names a
		 *                        word at a time.
		 */
		$out = (array) apply_filters( 'npa_search_matches', $out, $query, $words );

		/*
		 * A directory can know more than it shows: that a pipeline serves
		 * Phoenix, or used to be called Magellan. Asked for the most telling
		 * word alone, what it returns is a match for that word.
		 */
		$known = array();
		if ( count( $words ) > 1 && has_filter( 'npa_search_matches' ) ) {
			/** This filter is documented above. */
			foreach ( (array) apply_filters( 'npa_search_matches', array(), $words[0], array( $words[0] ) ) as $row ) {
				if ( is_array( $row ) && ! empty( $row['url'] ) ) {
					$known[ $row['url'] ] = true;
					$out[]                = $row;
				}
			}
		}

		$out = self::rank( $out, $scores, $weights, $query, $known );

		$clean = array();
		$seen  = array();
		foreach ( (array) $out as $row ) {
			if ( ! is_array( $row ) || empty( $row['url'] ) || empty( $row['title'] ) ) {
				continue;
			}
			$url = esc_url_raw( (string) $row['url'] );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$clean[]      = array(
				'title' => sanitize_text_field( (string) $row['title'] ),
				'url'   => $url,
				'type'  => isset( $row['type'] ) ? sanitize_text_field( (string) $row['type'] ) : '',
				'sub'   => isset( $row['sub'] ) ? sanitize_text_field( (string) $row['sub'] ) : '',
				'date'  => isset( $row['date'] ) ? sanitize_text_field( (string) $row['date'] ) : '',
			);
		}

		return array_slice( $clean, 0, self::MAX_MATCHES + 4 );
	}

	/**
	 * How much a telling word says about which page is meant: 3 when one page
	 * has it, 1 when many do. The site's own name says nothing: every page has it.
	 *
	 * @param string $word  Word.
	 * @param int    $found Pages found with it, at most CANDIDATES.
	 * @return float
	 */
	private function word_weight( $word, $found ) {
		if ( mb_strtolower( get_bloginfo( 'name' ) ) === $word || 0 === strpos( $this->host(), $word . '.' ) ) {
			return 0.1;
		}

		return 1 + 2 * log( self::CANDIDATES / min( self::CANDIDATES, max( 1, (int) $found ) ) ) / log( self::CANDIDATES );
	}

	/**
	 * A word cut back to what its forms share, so "offices" finds "office" and
	 * "pricing" finds "prices". English endings only; other words are untouched.
	 *
	 * @param string $word Lower-case word.
	 * @return string
	 */
	public static function stem( $word ) {
		$word = (string) $word;
		if ( preg_match( '/^(.{4,})(?:ies|ing)$/u', $word, $m ) ) {
			return $m[1];
		}
		return preg_match( '/^(.{3,}[^sui])s$/u', $word, $m ) ? $m[1] : $word;
	}

	/**
	 * The pattern a telling word is looked for with: the word and its common
	 * English forms, so "offices" is not found in "officer". On a site in
	 * another language, anything that starts with it.
	 *
	 * @param string $word Lower-case word.
	 * @return string
	 */
	public static function word_pattern( $word ) {
		$word = (string) $word;
		$stem = self::stem( $word );

		if ( 0 !== strpos( get_locale(), 'en' ) || preg_match( '/(?:ies|ing)$/', $word ) ) {
			$form = preg_quote( $stem, '/' );
		} elseif ( preg_match( '/^(.{3,})y$/u', $stem, $m ) ) {
			$form = preg_quote( $m[1], '/' ) . '(?:y|ies)(?![\p{L}\p{N}])';
		} else {
			$form = preg_quote( $stem, '/' ) . '(?:e?s|e?d|ing)?(?![\p{L}\p{N}])';
		}

		return '/(?<![\p{L}\p{N}])' . $form . '/iu';
	}

	/**
	 * How well a title and a text match a question's telling words.
	 *
	 * @param string              $title   Title.
	 * @param string              $text    Plain text.
	 * @param array<string,float> $weights word_weight() by word.
	 * @param string              $query   The question.
	 * @return float 0 when no word is in either.
	 */
	public static function score( $title, $text, array $weights, $query ) {
		$title = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );
		$sum   = 0.0;
		$total = 0.0;
		$had   = 0.0;

		foreach ( $weights as $word => $weight ) {
			$find   = self::word_pattern( (string) $word );
			$times  = (int) preg_match_all( $find, (string) $text );
			$total += $weight;
			if ( preg_match( $find, $title ) ) {
				$sum += 4 * $weight;
				$had += $weight;
			} elseif ( $times > 0 ) {
				// Said often, or just as asked, it is more likely what is meant.
				$exact = preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( (string) $word, '/' ) . '(?![\p{L}\p{N}])/iu', (string) $text );
				$sum  += $weight * ( min( 1.5, 0.9 + 0.1 * $times ) + ( $exact ? 0.5 : 0 ) );
				$had  += $weight;
			}
		}

		$score = $total > 0 ? $sum * ( 0.7 + 0.3 * $had / $total ) : 0.0;

		// The search is the page's name.
		if ( $score > 0 && self::normalize( $title ) === self::normalize( $query ) ) {
			$score *= 2;
		}

		return $score;
	}

	/**
	 * Every match in one order, whichever plugin it came from.
	 *
	 * @param array               $list    Rows after the filter.
	 * @param array<string,float> $scores  Scores of this plugin's own rows, by address.
	 * @param array<string,float> $weights word_weight() by word.
	 * @param string              $query   The question.
	 * @param array<string,bool>  $known   Addresses a directory gave for the most telling word alone.
	 * @return array
	 */
	private static function rank( array $list, array $scores, array $weights, $query, array $known = array() ) {
		if ( ! $weights ) {
			return $list;
		}

		$top    = (float) reset( $weights );
		$total  = array_sum( $weights );
		$ranked = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) || empty( $row['url'] ) || empty( $row['title'] ) ) {
				continue;
			}
			if ( ! empty( $row['keep'] ) ) {
				$score = PHP_INT_MAX;
			} elseif ( isset( $scores[ $row['url'] ] ) ) {
				$score = $scores[ $row['url'] ];
			} else {
				$score = self::score( (string) $row['title'], isset( $row['sub'] ) ? (string) $row['sub'] : '', $weights, $query );
				$shown = $row['title'] . ' ' . ( isset( $row['sub'] ) ? $row['sub'] : '' );
				$had   = 0;
				$hits  = 0;
				$most  = isset( $known[ $row['url'] ] ) ? $top : 0;
				foreach ( $weights as $word => $weight ) {
					if ( preg_match( self::word_pattern( (string) $word ), $shown ) ) {
						$had += $weight;
						$most = max( $most, $weight );
						++$hits;
					}
				}
				// One ordinary word in common ("distributor") is a coincidence.
				if ( count( $weights ) > 1 && $most < self::DISTINCTIVE && $hits < 2 && $had < $total / 2 ) {
					continue;
				}
				if ( 1 === count( $weights ) || isset( $known[ $row['url'] ] ) ) {
					$score = max( $score, 3 * $top * ( 0.7 + 0.3 * $top / $total ) );
				}
			}
			if ( $score > 0 ) {
				$ranked[] = array( 'row' => $row, 'score' => $score );
			}
		}
		usort( $ranked, static fn( $a, $b ) => $b['score'] <=> $a['score'] );

		// The best real score: a kept row says nothing about the others.
		$best = 0;
		foreach ( $ranked as $r ) {
			if ( PHP_INT_MAX !== $r['score'] ) {
				$best = $r['score'];
				break;
			}
		}

		$out = array();
		foreach ( $ranked as $r ) {
			$url = $r['row']['url'];
			if ( isset( $scores[ $url ] ) ) {
				$fits = count( $out ) < 3 || $r['score'] >= $best * self::WEAK_SHARE;
			} else {
				$fits = $r['score'] >= $best * self::WEAK_SHARE_ADDED || ( isset( $known[ $url ] ) && $top >= self::DISTINCTIVE );
			}
			if ( $fits ) {
				$out[] = $r['row'];
			}
		}

		return $out;
	}

	/**
	 * One matching page as the block lists it.
	 *
	 * @param WP_Post $post Post.
	 * @return array{title:string,url:string,type:string,sub:string,date:string}
	 */
	private function match_row( $post ) {
		$type = get_post_type_object( $post->post_type );
		$text = '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;

		return array(
			'title' => get_the_title( $post ),
			'url'   => (string) get_permalink( $post ),
			'type'  => $type ? (string) $type->labels->singular_name : (string) $post->post_type,
			'sub'   => wp_trim_words( NPA_Plain_Text::from_content( (string) $text ), 22, '…' ),
			'date'  => get_the_date( '', $post ),
		);
	}

	/**
	 * The words of a question that carry it: lower case, three characters or
	 * more, with WordPress's search stopwords and the words a question is
	 * built from taken out. Longest first, at most MAX_WORDS, so a long
	 * question costs few queries. "Where does Phoenix get its gasoline?"
	 * gives [gasoline, phoenix].
	 *
	 * @param string $query Question.
	 * @return string[]
	 */
	public static function significant_words( $query ) {
		// WordPress's own list, in the site's language, through the same filter WP_Query uses.
		$stop = array_map( 'trim', explode( ',', _x( 'about,an,are,as,at,be,by,com,for,from,how,in,is,it,of,on,or,that,the,this,to,was,what,when,where,who,will,with,www', 'Comma-separated list of search stopwords in your language' ) ) );
		$stop = array_merge( (array) apply_filters( 'wp_search_stopwords', $stop ), self::QUESTION_WORDS );
		$keep = array();
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $query ) ) ?: array() as $word ) {
			if ( mb_strlen( $word ) >= 3 && ! in_array( $word, $stop, true ) && ! in_array( $word, $keep, true ) ) {
				$keep[] = $word;
			}
		}
		usort( $keep, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );

		return array_slice( $keep, 0, self::MAX_WORDS );
	}

	// ── The question and the answer ─────────────────────────────────────────

	/**
	 * A question as typed, made safe and bounded.
	 *
	 * @param string $query Raw input.
	 * @return string
	 */
	public static function clean_query( $query ) {
		$query = sanitize_text_field( (string) $query );
		$query = preg_replace( '/\s+/u', ' ', $query );

		return mb_substr( trim( (string) $query ), 0, self::MAX_QUERY );
	}

	/**
	 * The question reduced to what it asks: lower case, letters and digits,
	 * single spaces. "What's the WTI price?" and "whats the wti price" are the
	 * same question and share one cache entry and one published answer.
	 *
	 * @param string $query Question.
	 * @return string
	 */
	public static function normalize( $query ) {
		$q = mb_strtolower( self::clean_query( $query ) );
		$q = preg_replace( '/[^\p{L}\p{N}\s]+/u', '', $q );
		$q = preg_replace( '/\s+/u', ' ', (string) $q );

		return trim( (string) $q );
	}

	/**
	 * Cache / lookup key for a question.
	 *
	 * @param string $query Question.
	 * @return string
	 */
	public static function key( $query ) {
		return md5( self::normalize( $query ) );
	}

	/**
	 * This site's host, without a leading www.
	 *
	 * @return string
	 */
	public function host() {
		return self::bare_host( home_url( '/' ) );
	}

	/**
	 * A URL's host without a leading www., lower case; '' when it has none.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function bare_host( $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );

		return is_string( $host ) ? preg_replace( '/^www\./i', '', strtolower( $host ) ) : '';
	}

	/**
	 * The question as the agent reads it.
	 *
	 * Folded into the message rather than sent as a system message, for the
	 * same reason page context is: the Agent API only accepts caller
	 * instructions when the agent opts in, and the message always arrives.
	 * English on purpose and not translated — it is read by the agent.
	 *
	 * @param string $query Question.
	 * @param string $host  This site's host.
	 * @return string
	 */
	public static function preface( $query, $host ) {
		$host = '' !== (string) $host ? (string) $host : 'this site';

		return '[Site search on ' . $host . ': the visitor typed the text below into the site\'s search box, not a chat. '
			. 'Answer like a search results page. Write only the answer: do not say that you are searching or which pages you are checking. '
			. 'Start with a direct answer in one or two sentences. '
			. 'Then give the key findings, with figures and their dates. Add a chart only when a series of values is involved. '
			. 'Link each page of this site you draw on as a Markdown link to its full address (https://' . $host . '/...); '
			. 'these become source cards, so link the specific page rather than the home page. '
			. 'Do not link other sites unless they are the original source of a figure. '
			. 'Finish with the heading "Related questions" followed by exactly ' . self::MAX_FOLLOWUPS . ' short follow-up questions as a bulleted list, and nothing after them. '
			. 'Keep the whole answer under 300 words. '
			. 'If this site has nothing on the subject, say so in one sentence and name the closest thing it does cover.]'
			. "\n\n" . (string) $query;
	}

	/**
	 * Take the answer apart: the body to show, the source cards, the chips.
	 *
	 * Trailing "Sources" and "Related questions" sections, in either order,
	 * are lifted out of the body. Every link to this site anywhere in the
	 * answer becomes a source card; links elsewhere stay in the text.
	 *
	 * @param string   $reply Agent's reply, Markdown.
	 * @param string   $host  This site's host.
	 * @param string[] $hosts Further hosts that count as this site (filterable).
	 * @return array{body:string,sources:array<int,array{title:string,url:string}>,followups:string[]}
	 */
	public static function extract( $reply, $host, array $hosts = array() ) {
		$body      = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $reply ) );
		$followups = array();
		$sources   = array();
		$allowed   = array_filter( array_unique( array_merge( array( (string) $host ), $hosts ) ), 'strlen' );

		$kept = '';

		// Up to two trailing sections, either order, and a one-line "Source: …".
		for ( $i = 0; $i < 3; $i++ ) {
			/*
			 * Some models close with the source on one line, after the related
			 * questions, which hid them (0.19.3). Links to this site become
			 * cards; a line naming anything else goes back under the answer.
			 */
			if ( '' === $kept && preg_match( '/^(.*\S)\s*\n\s*(\[?[*_]{0,2}(?:sources?|references?)[*_]{0,2}\s*:[^\n]*\S)$/isu', $body, $m ) ) {
				$m[2]  = self::source_line( $m[2] );
				$links = self::links_in( $m[2] );
				$ours  = array_filter(
					$links,
					static function ( $link ) use ( $allowed ) {
						return in_array( self::bare_host( $link['url'] ), $allowed, true );
					}
				);
				$body  = $m[1];
				if ( $links && count( $ours ) === count( $links ) ) {
					$sources = array_merge( $sources, $links );
				} else {
					$kept = $m[2];
				}
				continue;
			}

			$cut = self::strip_tail_section( $body, 'related questions?|follow[- ]?up questions?|you might also ask|people also ask' );
			if ( null !== $cut ) {
				$body = $cut['body'];
				foreach ( $cut['items'] as $item ) {
					$text = trim( preg_replace( '/\[([^\]]+)\]\((?:[^)]+)\)/', '$1', $item ) );
					$text = trim( $text, " \t*_\"'“”" );
					if ( '' !== $text && count( $followups ) < self::MAX_FOLLOWUPS ) {
						$followups[] = mb_substr( $text, 0, self::MAX_QUERY );
					}
				}
				continue;
			}

			$cut = self::strip_tail_section( $body, 'sources?|references?|further reading|read more|see also' );
			if ( null !== $cut ) {
				$body = $cut['body'];
				foreach ( $cut['items'] as $item ) {
					foreach ( self::links_in( $item ) as $link ) {
						$sources[] = $link;
					}
				}
				continue;
			}

			break;
		}

		if ( '' !== $kept ) {
			$body = rtrim( $body ) . "\n\n" . $kept;
		}

		// Links in the body come first: they are the ones the answer leans on.
		$sources = array_merge( self::links_in( $body ), $sources );

		$seen = array();
		$out  = array();
		foreach ( $sources as $link ) {
			$url_host = self::bare_host( $link['url'] );
			if ( '' === $url_host || ! in_array( $url_host, $allowed, true ) ) {
				continue;
			}
			$id = self::url_id( $link['url'] );
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = array(
				'title' => self::source_title( $link['title'], $link['url'] ),
				'url'   => esc_url_raw( $link['url'] ),
			);
			if ( count( $out ) >= self::MAX_SOURCES ) {
				break;
			}
		}

		return array(
			'body'      => trim( $body ),
			'sources'   => $out,
			'followups' => $followups,
		);
	}

	/**
	 * A closing source line as Markdown. Some models put the whole line in
	 * brackets and the address in parentheses, which is no link at all:
	 * "[Source: Who We Are (https://…), published May 2025]" (0.19.5).
	 *
	 * @param string $line The line.
	 * @return string
	 */
	private static function source_line( $line ) {
		$line = trim( (string) $line );

		if ( preg_match( '/^\[(.*)\]$/su', $line, $m ) ) {
			$line = trim( $m[1] );
		}

		return (string) preg_replace( '/([^\s()\[\]:;,][^()\[\]:;,]*?)\s*\((https?:\/\/[^\s)]+)\)/iu', '[$1]($2)', $line );
	}

	/**
	 * The reply without the working notes some models write before it: "I'll
	 * search the site for…", "Let me check the About page" (0.19.3). On a
	 * results page the first line is the headline.
	 *
	 * Sentence by sentence, because the notes can run straight into the answer.
	 * A remark between two notes ("Nothing came back for that name. I'll try
	 * related terms.") goes with them (0.19.5). Only at the very start, never a
	 * sentence with a link or formatting, and never the last of the text.
	 *
	 * @param string $reply Agent's reply, Markdown.
	 * @return string
	 */
	public static function without_narration( $reply ) {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $reply ) );
		$notes = '/^(?:(?:okay|ok|sure|great|now|first|next)[,.!]?\s+)?(?:I[\'’]ll|I will|I[\'’]m going to|I am going to|I need to|Let me|Let[\'’]s)\s+(?:(?:also|now|first|just|quickly|try|do|take|run|a|an|the|different|another|quick|broader|wider|more|specific|related)\s+)*(?:search|look|check|find|pull|fetch|read|query|gather|browse|open|try)\b[^\n]{0,200}$/iu';

		// Sentences are looked at in order; each note found drops all before it.
		$rest = $text;
		$skip = 0;

		while ( $skip < 3 && preg_match( '/^((?:[^\n]*?(?<!\b\p{Lu})[.!?…]["”\'’)]*(?=\s+["“\'‘*_\[#\p{Lu}\p{N}-]))|[^\n]+(?=\n))\s+(\S.*)$/su', $rest, $m ) ) {
			$sentence = trim( $m[1] );

			if ( strlen( $sentence ) > 300 || preg_match( '/\]\(|https?:|\*\*|__|^(?:[#>|*+-]|\d+[.)]\s|(?:yes|no)\b)/iu', $sentence ) ) {
				break;
			}

			$rest = $m[2];

			if ( preg_match( $notes, $sentence ) ) {
				$text = $rest;
				$skip = 0;
			} else {
				++$skip;
			}
		}

		return $text;
	}

	/**
	 * Lift a trailing section — a heading line matching $names, then list
	 * items to the end — out of a Markdown body.
	 *
	 * @param string $body  Markdown.
	 * @param string $names Regex alternatives for the heading text.
	 * @return array{body:string,items:string[]}|null Null when there is no such section at the end.
	 */
	private static function strip_tail_section( $body, $names ) {
		$lines = explode( "\n", rtrim( (string) $body ) );
		$items = array();
		$n     = count( $lines );

		// Walk up from the end over list items (and blank lines) to a heading.
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			$line = trim( $lines[ $i ] );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(?:[-*+•]|\d+[.)])\s+(.+)$/u', $line, $m ) ) {
				array_unshift( $items, $m[1] );
				continue;
			}
			if ( preg_match( '/^(?:#{1,6}\s*|\*\*|__)?\s*(?:' . $names . ')\s*:?\s*(?:\*\*|__)?\s*:?\s*$/iu', $line ) ) {
				if ( empty( $items ) ) {
					return null;
				}
				return array(
					'body'  => rtrim( implode( "\n", array_slice( $lines, 0, $i ) ) ),
					'items' => $items,
				);
			}
			return null;
		}

		return null;
	}

	/**
	 * Every link in a piece of Markdown: [text](url) and bare URLs.
	 *
	 * @param string $text Markdown.
	 * @return array<int,array{title:string,url:string}>
	 */
	private static function links_in( $text ) {
		$out = array();

		if ( preg_match_all( '/\[([^\]]*)\]\((https?:\/\/[^\s)]+)\)/i', (string) $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $link ) {
				$out[] = array(
					'title' => trim( $link[1] ),
					'url'   => rtrim( $link[2], '.,;:' ),
				);
			}
		}

		// Bare URLs: not preceded by "(" or "]("; trailing punctuation dropped.
		$stripped = preg_replace( '/\[([^\]]*)\]\((https?:\/\/[^\s)]+)\)/i', '', (string) $text );
		if ( preg_match_all( '/(?<![(\w"\'>])(https?:\/\/[^\s<>()\[\]"\']+)/i', (string) $stripped, $m2 ) ) {
			foreach ( $m2[1] as $url ) {
				$out[] = array(
					'title' => '',
					'url'   => rtrim( $url, '.,;:' ),
				);
			}
		}

		return $out;
	}

	/**
	 * One id per page: scheme, www., fragment and trailing slash ignored.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url_id( $url ) {
		$parts = wp_parse_url( (string) $url );
		$path  = isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
		$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';

		return self::bare_host( $url ) . strtolower( $path ) . $query;
	}

	/**
	 * A title for a source card: the link text, else the page's own title,
	 * else its path made readable.
	 *
	 * @param string $text Link text.
	 * @param string $url  URL.
	 * @return string
	 */
	private static function source_title( $text, $url ) {
		$text = trim( wp_strip_all_tags( preg_replace( '/[*_`]+/', '', (string) $text ) ) );

		// Link text that is just the address says nothing.
		if ( '' !== $text && ! preg_match( '#^https?://#i', $text ) ) {
			return mb_substr( $text, 0, 120 );
		}

		$post_id = function_exists( 'url_to_postid' ) ? (int) url_to_postid( $url ) : 0;
		if ( $post_id > 0 ) {
			$title = get_the_title( $post_id );
			if ( '' !== trim( (string) $title ) ) {
				return mb_substr( (string) $title, 0, 120 );
			}
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = trim( $path, '/' );
		if ( '' === $path ) {
			return self::bare_host( $url );
		}
		$parts = explode( '/', $path );
		$last  = end( $parts );

		return mb_substr( ucfirst( str_replace( array( '-', '_' ), ' ', urldecode( $last ) ) ), 0, 120 );
	}

	/**
	 * Hosts whose links count as this site's own pages.
	 *
	 * @return string[]
	 */
	public function source_hosts() {
		/**
		 * Filter the hosts whose links become source cards.
		 *
		 * A site served from more than one host, or whose data lives on a
		 * subdomain, can add those here.
		 *
		 * @param string[] $hosts Hosts, without www.
		 */
		return (array) apply_filters( 'npa_search_source_hosts', array( $this->host() ) );
	}

	/**
	 * Complete a search payload from an agent reply: body, sources, follow-ups;
	 * cache it; log it. Called by NPA_Rest in search mode.
	 *
	 * @param array  $payload    The /message payload (reply, reply_html, …).
	 * @param string $reply      The agent's reply text.
	 * @param string $query      The question.
	 * @param int    $latency_ms Agent latency.
	 * @return array
	 */
	public function finish( array $payload, $reply, $query, $latency_ms ) {
		$clean = self::without_narration( $reply );
		if ( trim( (string) $reply ) !== $clean ) {
			$reply = $clean;
			if ( isset( $payload['reply'] ) ) {
				$payload['reply'] = $clean;
			}
			if ( isset( $payload['reply_html'] ) ) {
				$payload['reply_html'] = NPA_Markdown::to_html( $clean );
			}
		}

		$parts = self::extract( $reply, $this->host(), $this->source_hosts() );

		$payload['answer_html'] = NPA_Markdown::to_html( $parts['body'] );
		$payload['sources']     = $parts['sources'];
		$payload['followups']   = $parts['followups'];
		$payload['source']      = 'agent';
		$payload['cached']      = false;
		$payload['cached_at']   = 0;
		$payload['query']       = (string) $query;

		$this->cache_set( $query, $payload );
		$this->record( isset( $payload['turn_id'] ) ? (string) $payload['turn_id'] : '', 'answer', (int) $latency_ms, $query );

		return $payload;
	}

	// ── Cache ───────────────────────────────────────────────────────────────

	/**
	 * Cache window, seconds. 0 means no cache.
	 *
	 * @return int
	 */
	public function cache_ttl() {
		$hours = (int) $this->plugin->settings->get( 'search_cache_hours', 6 );

		return max( 0, min( self::MAX_CACHE_HOURS, $hours ) ) * HOUR_IN_SECONDS;
	}

	/**
	 * A cached answer for a question, or null.
	 *
	 * @param string $query Question.
	 * @return array|null
	 */
	public function cache_get( $query ) {
		if ( 0 === $this->cache_ttl() ) {
			return null;
		}

		$stored = get_transient( self::cache_name( $query ) );
		if ( ! is_array( $stored ) || empty( $stored['reply'] ) ) {
			return null;
		}

		$stored['source']    = 'cache';
		$stored['cached']    = true;
		$stored['cached_at'] = isset( $stored['time'] ) ? (int) $stored['time'] : 0;

		// Never an earlier visitor's conversation; see own_conversation().
		$stored['conversation_id'] = '';

		return $stored;
	}

	/**
	 * Give this visitor a conversation of their own for an answer that was not
	 * written for them.
	 *
	 * A kept answer used to carry the first asker's conversation id, so
	 * "Continue in chat" put everyone who got that answer into one
	 * conversation, where the agent could answer one visitor from what another
	 * had said. Now each gets a new id, whose history starts with the exchange
	 * on their screen.
	 *
	 * @param array  $payload Kept or published payload.
	 * @param string $query   The question.
	 * @return array
	 */
	public function own_conversation( array $payload, $query ) {
		$id = NPA_Conversation::new_id();

		if ( $this->plugin->settings->get( 'conversation_memory' ) ) {
			NPA_Conversation::append( $id, (string) $query, isset( $payload['reply'] ) ? (string) $payload['reply'] : '' );
		}

		$payload['conversation_id'] = $id;

		return $payload;
	}

	/**
	 * Transient name of the kept answer to a question.
	 *
	 * @param string $query Question.
	 * @return string
	 */
	private static function cache_name( $query ) {
		return self::TRANSIENT . (int) get_option( self::GENERATION_OPTION, 0 ) . '_' . self::key( $query );
	}

	/**
	 * The index of kept answers, without the expired ones.
	 *
	 * @return array<string,int> Transient name => expiry timestamp.
	 */
	private static function cache_index() {
		$index = get_option( self::INDEX_OPTION, array() );
		$now   = time();

		return array_filter(
			is_array( $index ) ? $index : array(),
			static function ( $expires ) use ( $now ) {
				return (int) $expires > $now;
			}
		);
	}

	/**
	 * Keep an answer for the cache window.
	 *
	 * @param string $query   Question.
	 * @param array  $payload Payload to serve later.
	 * @return bool Whether it was stored.
	 */
	public function cache_set( $query, array $payload ) {
		$ttl = $this->cache_ttl();
		if ( 0 === $ttl ) {
			return false;
		}

		$keep = array(
			'reply'           => isset( $payload['reply'] ) ? (string) $payload['reply'] : '',
			'reply_html'      => isset( $payload['reply_html'] ) ? (string) $payload['reply_html'] : '',
			'answer_html'     => isset( $payload['answer_html'] ) ? (string) $payload['answer_html'] : '',
			'sources'         => isset( $payload['sources'] ) ? (array) $payload['sources'] : array(),
			'followups'       => isset( $payload['followups'] ) ? (array) $payload['followups'] : array(),
			// No conversation_id: it belongs to the visitor who asked.
			'turn_id'         => isset( $payload['turn_id'] ) ? (string) $payload['turn_id'] : '',
			'query'           => (string) $query,
			'time'            => time(),
		);

		$name = self::cache_name( $query );
		if ( ! set_transient( $name, $keep, $ttl ) ) {
			return false;
		}

		$index          = self::cache_index();
		$index[ $name ] = time() + $ttl;
		if ( count( $index ) > self::MAX_INDEX ) {
			arsort( $index );
			$index = array_slice( $index, 0, self::MAX_INDEX, true );
		}
		update_option( self::INDEX_OPTION, $index, false );

		return true;
	}

	/**
	 * Drop every kept answer.
	 *
	 * Moving to a new generation is what clears them: no key made before it is
	 * ever read again, listed in the index or not. Deleting the ones the index
	 * knows only frees their space early.
	 *
	 * @return int Answers removed.
	 */
	public function flush_cache() {
		$index = self::cache_index();

		update_option( self::GENERATION_OPTION, (int) get_option( self::GENERATION_OPTION, 0 ) + 1, false );
		foreach ( array_keys( $index ) as $name ) {
			delete_transient( $name );
		}
		delete_option( self::INDEX_OPTION );

		return count( $index );
	}

	/**
	 * How many answers are kept right now.
	 *
	 * @return int
	 */
	public function cache_count() {
		return count( self::cache_index() );
	}

	// ── Published answers ───────────────────────────────────────────────────

	/**
	 * The post type a saved answer becomes.
	 *
	 * Public and searchable, so a published answer turns up among the matching
	 * pages for related questions too, and is what search engines index — the
	 * results page itself is noindex.
	 *
	 * @return void
	 */
	public function register_post_type() {
		if ( ! $this->plugin->settings->get( 'search_saved_answers', true ) ) {
			return;
		}

		/**
		 * Filter the URL slug of published answers.
		 *
		 * @param string $slug Slug, default "answers".
		 */
		$slug = sanitize_title( (string) apply_filters( 'npa_search_answers_slug', 'answers' ) );

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Answers', 'newtide-public-agent' ),
					'singular_name'      => __( 'Answer', 'newtide-public-agent' ),
					'add_new_item'       => __( 'Add answer', 'newtide-public-agent' ),
					'edit_item'          => __( 'Edit answer', 'newtide-public-agent' ),
					'new_item'           => __( 'New answer', 'newtide-public-agent' ),
					'view_item'          => __( 'View answer', 'newtide-public-agent' ),
					'search_items'       => __( 'Search answers', 'newtide-public-agent' ),
					'not_found'          => __( 'No answers saved yet. Save one from a search result.', 'newtide-public-agent' ),
					'not_found_in_trash' => __( 'No answers in the bin.', 'newtide-public-agent' ),
					'menu_name'          => __( 'Answers', 'newtide-public-agent' ),
				),
				'description'         => __( 'Search answers saved as pages by the site owner.', 'newtide-public-agent' ),
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_position'       => 81,
				'menu_icon'           => 'dashicons-search',
				'show_in_rest'        => true,
				'has_archive'         => $slug,
				'rewrite'             => array(
					'slug'       => $slug,
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
				'exclude_from_search' => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
			)
		);

		// Pretty permalinks for a type registered after install: once per version.
		if ( get_option( self::REWRITE_OPTION ) !== NPA_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OPTION, NPA_VERSION, false );
		}
	}

	/**
	 * A published answer to this question, as a search payload; null when none.
	 *
	 * @param string $query Question.
	 * @return array|null
	 */
	public function published_answer( $query ) {
		if ( ! $this->plugin->settings->get( 'search_saved_answers', true ) || ! post_type_exists( self::POST_TYPE ) ) {
			return null;
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => self::key( $query ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => false,
			)
		);

		if ( empty( $posts ) ) {
			return null;
		}

		$post      = $posts[0];
		$reply     = (string) get_post_meta( $post->ID, self::META_REPLY, true );
		$sources   = get_post_meta( $post->ID, self::META_SOURCES, true );
		$sources   = is_array( $sources ) ? array_values( $sources ) : array();
		$followups = get_post_meta( $post->ID, self::META_FOLLOWUPS, true );
		$parts     = self::extract( $reply, $this->host(), $this->source_hosts() );
		$as_saved  = self::page_content( $parts['body'], $sources ? $sources : $parts['sources'] );

		/*
		 * The page is the answer. While nobody has changed it, the agent's
		 * Markdown it was made from says the same thing. Once someone has, what
		 * they wrote is served (0.19.2); before, search went on giving the
		 * agent's original words however the page was corrected.
		 */
		if ( '' !== trim( $reply ) && self::fingerprint( $as_saved ) === self::fingerprint( $post->post_content ) ) {
			$reply_html  = NPA_Markdown::to_html( $reply );
			$answer_html = NPA_Markdown::to_html( $parts['body'] );
			$sources     = $sources ? $sources : $parts['sources'];
		} else {
			$page        = self::split_page( $post->post_content );
			$reply       = NPA_Plain_Text::from_content( $page['body'] );
			$reply_html  = $page['body'];
			$answer_html = $page['body'];
			$sources     = $page['sources'];
		}

		return array(
			'reply'           => $reply,
			'reply_html'      => $reply_html,
			'answer_html'     => $answer_html,
			'sources'         => $sources,
			'followups'       => is_array( $followups ) && $followups ? array_values( $followups ) : $parts['followups'],
			'conversation_id' => '',
			'turn_id'         => '',
			'finish_reason'   => 'stop',
			'source'          => 'published',
			'cached'          => false,
			'cached_at'       => (int) get_post_time( 'U', true, $post ),
			'query'           => (string) $query,
			'url'             => (string) get_permalink( $post ),
			'title'           => get_the_title( $post ),
		);
	}

	/**
	 * The page an answer is saved as.
	 *
	 * @param string $body    Answer body, Markdown.
	 * @param array  $sources Source cards.
	 * @return string HTML.
	 */
	private static function page_content( $body, array $sources ) {
		$content = NPA_Markdown::to_html( $body );
		if ( ! $sources ) {
			return $content;
		}

		$content .= "\n<h3>" . esc_html__( 'Sources', 'newtide-public-agent' ) . "</h3>\n<ul>";
		foreach ( $sources as $source ) {
			if ( empty( $source['url'] ) ) {
				continue;
			}
			$content .= '<li><a href="' . esc_url( $source['url'] ) . '">' . esc_html( ! empty( $source['title'] ) ? $source['title'] : $source['url'] ) . '</a></li>';
		}

		return $content . '</ul>';
	}

	/**
	 * Post content as HTML that is safe to hand to the search page. Shortcodes
	 * are dropped, not run.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function page_html( $content ) {
		$content = (string) $content;
		$html    = has_blocks( $content ) ? do_blocks( $content ) : wpautop( $content );

		return trim( wp_kses_post( strip_shortcodes( NPA_Plain_Text::unwrap_builder( $html ) ) ) );
	}

	/**
	 * What a page says, apart from how the editor stores it: its words, links
	 * and structure. Opening a saved answer in the block editor and pressing
	 * Update rewrites the markup without changing any of these.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function fingerprint( $content ) {
		$html = strip_tags( self::page_html( $content ), '<a><strong><b><em><i><h1><h2><h3><h4><h5><h6><ul><ol><li><blockquote><table><tr><th><td><pre><code><img><hr>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- an allow-list is needed; the result is only compared.
		$html = preg_replace_callback(
			'/<(\/?)([a-z0-9]+)([^>]*)>/i',
			static function ( $m ) {
				$link = preg_match( '/\b(?:href|src)=(["\'])(.*?)\1/i', $m[3], $at ) ? ' ' . $at[2] : '';
				return '<' . $m[1] . strtolower( $m[2] ) . $link . '>';
			},
			$html
		);

		return md5( (string) preg_replace( '/\s+/u', '', html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * An edited page taken apart: its closing Sources list becomes the source
	 * cards, the rest is the answer. A page whose list was removed has none.
	 *
	 * @param string $content Post content.
	 * @return array{body:string,sources:array<int,array{title:string,url:string}>}
	 */
	private static function split_page( $content ) {
		$html    = self::page_html( $content );
		$sources = array();
		$names   = array_unique( array( 'Sources', __( 'Sources', 'newtide-public-agent' ) ) );
		$names   = implode( '|', array_map( static fn( $name ) => preg_quote( $name, '/' ), $names ) );

		if ( preg_match( '/<h([2-6])[^>]*>\s*(?:' . $names . ')\s*<\/h\1>\s*<ul[^>]*>((?:(?!<ul\b).)*)<\/ul>\s*$/isu', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			preg_match_all( '/<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $m[2][0], $links, PREG_SET_ORDER );
			foreach ( $links as $link ) {
				$url   = html_entity_decode( $link[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$title = trim( html_entity_decode( wp_strip_all_tags( $link[3] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( preg_match( '/^https?:\/\//i', $url ) ) {
					$sources[] = array(
						'title' => '' !== $title ? $title : $url,
						'url'   => esc_url_raw( $url ),
					);
				}
			}
			$html = trim( substr( $html, 0, $m[0][1] ) );
		}

		return array(
			'body'    => $html,
			'sources' => array_slice( $sources, 0, self::MAX_SOURCES ),
		);
	}

	/**
	 * Save an answer as a draft page of the answers type.
	 *
	 * @param string $query     Question; becomes the title.
	 * @param string $reply     The agent's reply, Markdown.
	 * @param array  $sources   Source cards.
	 * @param array  $followups Follow-up questions.
	 * @return int Post id, or 0.
	 */
	public function save_answer( $query, $reply, array $sources = array(), array $followups = array() ) {
		$query = self::clean_query( $query );
		$reply = trim( (string) $reply );

		if ( '' === $query || '' === $reply || ! post_type_exists( self::POST_TYPE ) ) {
			return 0;
		}

		$parts = self::extract( $reply, $this->host(), $this->source_hosts() );
		if ( empty( $sources ) ) {
			$sources = $parts['sources'];
		}
		if ( empty( $followups ) ) {
			$followups = $parts['followups'];
		}

		// Kept as shown: page and meta have to describe the same sources.
		$sources = array_values( array_slice( $sources, 0, self::MAX_SOURCES ) );
		$content = self::page_content( $parts['body'], $sources );
		$title = mb_substr( ucfirst( $query ), 0, 200 );

		$id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'draft',
				// Slashed, because WordPress unslashes: a chart's JSON needs its backslashes.
				'post_title'   => wp_slash( $title ),
				'post_content' => wp_slash( $content ),
				'post_excerpt' => wp_slash( wp_trim_words( wp_strip_all_tags( $content ), 30, '…' ) ),
			),
			true
		);

		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		update_post_meta( $id, self::META_KEY, self::key( $query ) );
		update_post_meta( $id, self::META_QUERY, wp_slash( $query ) );
		update_post_meta( $id, self::META_REPLY, wp_slash( $reply ) );
		update_post_meta( $id, self::META_SOURCES, wp_slash( $sources ) );
		update_post_meta( $id, self::META_FOLLOWUPS, wp_slash( array_values( array_slice( $followups, 0, self::MAX_FOLLOWUPS ) ) ) );

		return (int) $id;
	}

	/**
	 * How many answers are published, and how many drafts wait.
	 *
	 * @return array{published:int,draft:int}
	 */
	public function answer_counts() {
		if ( ! post_type_exists( self::POST_TYPE ) ) {
			return array(
				'published' => 0,
				'draft'     => 0,
			);
		}

		$counts = wp_count_posts( self::POST_TYPE );

		return array(
			'published' => isset( $counts->publish ) ? (int) $counts->publish : 0,
			'draft'     => isset( $counts->draft ) ? (int) $counts->draft : 0,
		);
	}

	// ── The search log ──────────────────────────────────────────────────────

	/**
	 * Write one search to the log.
	 *
	 * The question itself is kept only with "Keep a log of search terms" on.
	 * It is what a site owner wants most from a search feature — what people
	 * came looking for — and it is a search term, not a conversation; but it is
	 * visitor-typed text, so it is a switch, off until the site owner turns it
	 * on (0.19.2).
	 *
	 * @param string $turn_id    Turn id, when the search was a turn.
	 * @param string $name       answer | cached | published | error | crawler.
	 * @param int    $latency_ms Agent latency, when the agent answered.
	 * @param string $query      The question.
	 * @return void
	 */
	public function record( $turn_id, $name, $latency_ms, $query ) {
		if ( ! in_array( $name, self::EVENTS, true ) ) {
			return;
		}

		$this->plugin->store->record_event(
			array(
				'turn_id'    => (string) $turn_id,
				'kind'       => 'search',
				'name'       => $name,
				'latency_ms' => (int) $latency_ms,
				'detail'     => $this->plugin->settings->get( 'search_log_queries', false ) ? mb_substr( self::clean_query( $query ), 0, 190 ) : '',
			)
		);
	}

	/**
	 * The log summarised: how many searches, how they were answered, how long
	 * the agent took, and what was asked most.
	 *
	 * @param int $days Window.
	 * @return array{days:int,total:int,by:array<string,int>,latency:array,queries:array<int,array{query:string,count:int}>,logged:bool}
	 */
	public function summary( $days = 7 ) {
		$since  = date( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - max( 1, (int) $days ) * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested,WordPress.DateTime.RestrictedFunctions.date_date -- local time, like the store.
		$events = $this->plugin->store->events_since( 'search', $since );

		$by      = array_fill_keys( self::EVENTS, 0 );
		$latency = array();
		$queries = array();

		// A page that waited, then found its person, is that person's search.
		$answered = array();
		foreach ( $events as $event ) {
			if ( 'waiting' !== (string) $event['name'] ) {
				$answered[ (string) $event['turn_id'] ] = true;
			}
		}
		$events = array_filter(
			$events,
			static function ( $event ) use ( $answered ) {
				return 'waiting' !== (string) $event['name'] || ! isset( $answered[ (string) $event['turn_id'] ] );
			}
		);

		foreach ( $events as $event ) {
			$name = (string) $event['name'];
			if ( isset( $by[ $name ] ) ) {
				++$by[ $name ];
			}
			if ( 'answer' === $name && (int) $event['latency_ms'] > 0 ) {
				$latency[] = (int) $event['latency_ms'];
			}
			$q = trim( (string) $event['detail'] );
			if ( '' !== $q ) {
				$k = self::normalize( $q );
				if ( ! isset( $queries[ $k ] ) ) {
					$queries[ $k ] = array(
						'query' => $q,
						'count' => 0,
					);
				}
				++$queries[ $k ]['count'];
			}
		}

		uasort(
			$queries,
			static function ( $a, $b ) {
				return $b['count'] <=> $a['count'];
			}
		);

		return array(
			'days'    => (int) $days,
			// Searches by people: a crawler turned away, or a page nobody was on, is not one of them.
			'total'   => count( $events ) - $by['crawler'] - $by['waiting'],
			'by'      => $by,
			'latency' => NPA_Diagnostics::percentiles( $latency ),
			'queries' => array_slice( array_values( $queries ), 0, 12 ),
			'logged'  => (bool) $this->plugin->settings->get( 'search_log_queries', false ),
		);
	}

	/**
	 * Health line for Service Status.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public function status() {
		if ( ! $this->plugin->settings->get( 'search_enabled', true ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'Agent search is switched off; the theme’s search is in use.', 'newtide-public-agent' ),
			);
		}

		if ( ! $this->enabled() ) {
			return array(
				'ok'      => false,
				'message' => __( 'Agent search is on but no agent is connected, so visitors get the theme’s search.', 'newtide-public-agent' ),
			);
		}

		$summary = $this->summary( 7 );
		if ( $summary['total'] > 0 && $summary['by']['error'] * 2 > $summary['total'] ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: 1: failed searches, 2: searches. */
					__( '%1$d of %2$d searches this week could not be answered.', 'newtide-public-agent' ),
					(int) $summary['by']['error'],
					(int) $summary['total']
				),
			);
		}

		return array(
			'ok'      => true,
			'message' => $this->replaces_search()
				? __( 'Answering the site’s search.', 'newtide-public-agent' )
				: __( 'Available through the [newtide_search] shortcode.', 'newtide-public-agent' ),
		);
	}
}
