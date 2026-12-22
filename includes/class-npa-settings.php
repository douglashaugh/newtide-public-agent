<?php
/**
 * Configuration: the single options array, defaults, sanitization, and the
 * secret-handling rules.
 *
 * One serialized option (`npa_options`) holds all non-secret config. The
 * gateway credential is handled separately and preferentially: a wp-config.php
 * constant (NPA_GATEWAY_KEY) that never touches the database, with a filter and
 * a write-only option field as fallbacks. The key is never rendered back to the
 * browser.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class NPA_Settings
 */
class NPA_Settings {

	/**
	 * Option name holding the settings array.
	 *
	 * @var string
	 */
	const OPTION = 'npa_options';

	/**
	 * Settings group for the Settings API.
	 *
	 * @var string
	 */
	const GROUP = 'npa_settings_group';

	/**
	 * Allowed launcher positions.
	 *
	 * @var string[]
	 */
	const POSITIONS = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' );

	/**
	 * Allowed colour-scheme themes ('auto' follows the visitor's OS setting).
	 *
	 * @var string[]
	 */
	const THEMES = array( 'auto', 'light', 'dark' );

	/**
	 * Allowed launcher shapes.
	 *
	 * @var string[]
	 */
	const SHAPES = array( 'pill', 'bubble' );

	/**
	 * Allowed launcher-icon sources.
	 *
	 * @var string[]
	 */
	const LAUNCHER_ICON_TYPES = array( 'default', 'image', 'emoji', 'builtin' );

	/**
	 * Allowed launcher sizes.
	 *
	 * @var string[]
	 */
	const LAUNCHER_SIZES = array( 'small', 'medium', 'large' );

	/**
	 * Allowed audience gates for widget visibility.
	 *
	 * @var string[]
	 */
	const AUDIENCES = array( 'everyone', 'logged_in', 'anonymous' );

	/**
	 * What an additional agent may say about its own audience. Same list plus
	 * "inherit", which is the default and means "whatever the site-wide setting
	 * says" — so an existing row keeps behaving exactly as it did.
	 *
	 * @var string[]
	 */
	const AGENT_AUDIENCES = array( 'inherit', 'everyone', 'logged_in', 'anonymous' );

	/**
	 * Connection modes. 'proxy' = the plugin's own widget through the server-side
	 * gateway; 'embed' = inject RisingTide's official agent-embed.js widget with a
	 * publishable key (M11).
	 *
	 * @var string[]
	 */
	const MODES = array( 'api', 'proxy', 'embed' );

	/**
	 * Panel sizes a site can start the chat at. The default matches every
	 * release before 0.10.0; the larger two exist because a long answer in a
	 * narrow column is hard to read, which is the whole reason for this setting.
	 * Standard is 33rem wide since 0.16.0 (22rem before).
	 *
	 * @var string[]
	 */
	const PANEL_SIZES = array( 'standard', 'large', 'xlarge' );

	/**
	 * Most conversation starters shown. Six before 0.16.0.
	 *
	 * @var int
	 */
	const MAX_STARTERS = 3;

	/**
	 * Embed-mode placement: floating site-wide bubble, or inline via the
	 * shortcode/block.
	 *
	 * @var string[]
	 */
	const PLACEMENTS = array( 'floating', 'inline' );

	/**
	 * Page-targeting scope: 'all' pages, or only a 'selected' set.
	 *
	 * @var string[]
	 */
	const PAGE_SCOPES = array( 'all', 'selected' );

	/**
	 * Register the setting with WordPress (sanitize callback lives here).
	 *
	 * The admin page fields are added later (M5); registering the setting now
	 * means any save — via options.php or update_option — is sanitized.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Register the setting and its sanitize callback.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Default settings. Used on first run and as the sanitize baseline.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                   => true,
			// Site knowledge (MCP). Defaults ON: an agent that cannot read the
			// site it answers for is the failure the subsystem exists to prevent,
			// so shipping it off by default would ship the problem.
			'mcp_enabled'               => true,
			'agent_id'                  => NPA_Gateway_Client_Mock::DEFAULT_AGENT_ID,
			'gateway_base_url'          => '',
			'gateway_key'               => '', // Write-only fallback; prefer the NPA_GATEWAY_KEY constant.
			'launcher_label'            => __( 'Chat with us', 'newtide-public-agent' ),
			'greeting'                  => __( 'Hi! How can I help you today?', 'newtide-public-agent' ),
			'position'                  => 'bottom-right',
			'accent'                    => '#2563eb',
			// Connection (M11): transport + embed-mode config.
			'mode'                      => 'proxy',
			'public_key'                => '', // pk_ publishable key for embed / public-API modes (not secret).
			// Agent API (OpenAI-compatible). The wbk_ key is a secret: prefer the
			// NPA_AGENT_API_KEY constant so it never reaches the database.
			'api_base_url'              => NPA_Gateway_Client_Agent_Api::DEFAULT_BASE_URL,
			'api_origin'                => '',
			'api_key'                   => '',
			'platform_url'              => 'https://ai.newtide.ai', // PROD; override with NPA_PLATFORM_URL for internal UAT testing.
			'placement'                 => 'floating',
			// Appearance.
			'header_title'              => __( 'Chat with our agent', 'newtide-public-agent' ),
			'theme'                     => 'auto',
			'launcher_shape'            => 'pill',
			'launcher_size'             => 'medium',
			'launcher_icon_type'        => 'default', // default | image | emoji | builtin.
			'launcher_icon_id'          => 0,         // Attachment id when type = image.
			'launcher_icon_emoji'       => '',        // Emoji when type = emoji.
			'launcher_icon_builtin'     => 'chat',    // Built-in slug when type = builtin.
			'powered_by'                => true,
			'panel_size'                => 'standard',
			'allow_resize'              => true,
			'auto_grow'                 => true,  // Panel grows with the conversation (0.16.0).
			'copy_buttons'              => true,  // Copy a reply or the whole chat (0.16.0).
			'charts'                    => true,  // Draw ```chart blocks in replies (0.16.0).
			'chart_instructions'        => false, // Send the chart format as a system message.
			// Behaviour.
			'auto_open_delay'           => 0, // Seconds; 0 = do not auto-open.
			'hide_on_mobile'            => false,
			'remember_state'            => false,
			'audience'                  => 'everyone',
			'page_scope'                => 'all', // 'all' pages or only the 'selected' ones.
			'page_ids'                  => array(), // Selected page IDs when page_scope = 'selected'.
			// Additional page-targeted agents. Each entry is a map; see sanitize_agents().
			'agents'                    => array(),
			// Content / messaging.
			'input_placeholder'         => __( 'Type your message', 'newtide-public-agent' ),
			'suggested_prompts'         => '', // One prompt per line.
			'error_message'             => __( 'Sorry, something went wrong. Please try again.', 'newtide-public-agent' ),
			// Privacy / limits.
			'log_enabled'               => false,
			// Turn diagnostics (0.16.1): where a slow or failed turn was lost.
			'diagnostics'               => true,
			// Seconds to wait for the agent; while streaming, how long it may go silent.
			'agent_timeout'             => 60,
			// Streaming (0.17.0): the reply appears as it is written.
			'streaming'                 => true,
			// Page context (0.18.0): the agent is told which page the visitor is on.
			'page_context'              => true,
			// Answer feedback (0.18.0): thumbs up or down under each reply.
			'feedback'                  => true,
			'store_transcripts'         => false,
			// Agent-powered site search (0.19.0).
			'search_enabled'            => true,  // Answer searches with the agent.
			'search_replace'            => true,  // Serve the plugin's page for ?s= searches.
			'search_matches'            => true,  // List classic matching pages beside the answer.
			'search_saved_answers'      => true,  // The Answers post type and the "Save as a page" button.
			'search_log_queries'        => false, // Keep search terms in the search log. Opt-in: visitors typed them.
			'search_cache_hours'        => 6,     // Keep an answer this long; 0 = ask every time.
			'search_heading'            => __( 'Search', 'newtide-public-agent' ),
			'search_placeholder'        => __( 'Ask a question or search the site', 'newtide-public-agent' ),
			// Reconstructs multi-turn context because the agent API is single-turn.
			// On by default: a chat that cannot follow up is the worse failure.
			// Turn off once the platform supports conversation continuity.
			'conversation_memory'       => true,
			'transcript_retention_days' => 30,
			'transcript_max_conversations' => 0,
			'daily_message_cap'         => 0, // 0 = unlimited.
		);
	}

	/**
	 * All settings, merged over defaults.
	 *
	 * @return array
	 */
	/**
	 * In-memory settings override used by the test battery, or null.
	 *
	 * @var array|null
	 */
	private static $test_override = null;

	/**
	 * Make every reader of the options row see $values for the duration of one
	 * test suite.
	 *
	 * The battery used to do this with update_option() and restore the previous
	 * value afterwards. That is not safe on a live site: if the run is cut short
	 * — a PHP timeout, a memory limit, a fatal, the admin closing the tab — the
	 * restore never happens and the site is left running the fixture. It did
	 * exactly that on a production install, which then served the placeholder
	 * key pk_embed_test_123 to real visitors. Even a clean run left a window
	 * where a visitor could be served test configuration.
	 *
	 * Nothing is written now, so there is nothing to leave behind however the
	 * request ends.
	 *
	 * @param array $values Full settings array to present.
	 * @return void
	 */
	public static function begin_test_override( array $values ) {
		self::$test_override = $values;
	}

	/**
	 * Stop overriding the options row.
	 *
	 * @return void
	 */
	public static function end_test_override() {
		self::$test_override = null;
	}

	/**
	 * Filter callback on `option_npa_options`. Catches every reader — the
	 * settings object, the logger, the admin export — not just this class.
	 *
	 * @param mixed $value Stored option value.
	 * @return mixed
	 */
	public static function filter_test_override( $value ) {
		return ( null === self::$test_override ) ? $value : self::$test_override;
	}

	public function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value if the key is unknown.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Sanitize a settings array: whitelist known keys, neutralize each value,
	 * and apply the write-only rule for the credential. Unknown keys dropped.
	 *
	 * @param mixed $input Raw input (typically from options.php).
	 * @return array Clean settings.
	 */
	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$existing = $this->all();
		$clean    = self::defaults();

		/*
		 * Tabbed forms submit only some fields. An optional `_present` list names
		 * the keys the submitted form was responsible for; any key not listed
		 * keeps its stored value (so saving one tab never clears another's
		 * checkboxes). Absent the marker (programmatic saves/tests), fall back
		 * to "a key is present if it appears in the input array".
		 */
		$present = isset( $input['_present'] ) && is_array( $input['_present'] )
			? array_map( 'sanitize_key', $input['_present'] )
			: null;

		$has = static function ( $key ) use ( $input, $present ) {
			return ( null === $present ) ? array_key_exists( $key, $input ) : in_array( $key, $present, true );
		};

		// Booleans.
		$clean['enabled']           = $has( 'enabled' ) ? ! empty( $input['enabled'] ) : (bool) $existing['enabled'];
		$clean['mcp_enabled']       = $has( 'mcp_enabled' ) ? ! empty( $input['mcp_enabled'] ) : (bool) $existing['mcp_enabled'];
		$clean['powered_by']        = $has( 'powered_by' ) ? ! empty( $input['powered_by'] ) : (bool) $existing['powered_by'];
		$clean['allow_resize']      = $has( 'allow_resize' ) ? ! empty( $input['allow_resize'] ) : (bool) $existing['allow_resize'];
		$clean['auto_grow']         = $has( 'auto_grow' ) ? ! empty( $input['auto_grow'] ) : (bool) $existing['auto_grow'];
		$clean['copy_buttons']      = $has( 'copy_buttons' ) ? ! empty( $input['copy_buttons'] ) : (bool) $existing['copy_buttons'];
		$clean['charts']            = $has( 'charts' ) ? ! empty( $input['charts'] ) : (bool) $existing['charts'];
		$clean['chart_instructions'] = $has( 'chart_instructions' ) ? ! empty( $input['chart_instructions'] ) : (bool) $existing['chart_instructions'];
		$clean['hide_on_mobile']    = $has( 'hide_on_mobile' ) ? ! empty( $input['hide_on_mobile'] ) : (bool) $existing['hide_on_mobile'];
		$clean['remember_state']    = $has( 'remember_state' ) ? ! empty( $input['remember_state'] ) : (bool) $existing['remember_state'];
		$clean['log_enabled']       = $has( 'log_enabled' ) ? ! empty( $input['log_enabled'] ) : (bool) $existing['log_enabled'];
		$clean['diagnostics']       = $has( 'diagnostics' ) ? ! empty( $input['diagnostics'] ) : (bool) $existing['diagnostics'];
		$clean['streaming']         = $has( 'streaming' ) ? ! empty( $input['streaming'] ) : (bool) $existing['streaming'];
		$clean['page_context']      = $has( 'page_context' ) ? ! empty( $input['page_context'] ) : (bool) $existing['page_context'];
		$clean['feedback']          = $has( 'feedback' ) ? ! empty( $input['feedback'] ) : (bool) $existing['feedback'];
		$clean['store_transcripts'] = $has( 'store_transcripts' ) ? ! empty( $input['store_transcripts'] ) : (bool) $existing['store_transcripts'];
		$clean['conversation_memory'] = $has( 'conversation_memory' ) ? ! empty( $input['conversation_memory'] ) : (bool) $existing['conversation_memory'];
		$clean['search_enabled']      = $has( 'search_enabled' ) ? ! empty( $input['search_enabled'] ) : (bool) $existing['search_enabled'];
		$clean['search_replace']      = $has( 'search_replace' ) ? ! empty( $input['search_replace'] ) : (bool) $existing['search_replace'];
		$clean['search_matches']      = $has( 'search_matches' ) ? ! empty( $input['search_matches'] ) : (bool) $existing['search_matches'];
		$clean['search_saved_answers'] = $has( 'search_saved_answers' ) ? ! empty( $input['search_saved_answers'] ) : (bool) $existing['search_saved_answers'];
		$clean['search_log_queries']  = $has( 'search_log_queries' ) ? ! empty( $input['search_log_queries'] ) : (bool) $existing['search_log_queries'];

		// Text / URL.
		$clean['agent_id']          = $has( 'agent_id' ) ? sanitize_text_field( $input['agent_id'] ) : $existing['agent_id'];
		$clean['gateway_base_url']  = $has( 'gateway_base_url' ) ? esc_url_raw( trim( (string) $input['gateway_base_url'] ) ) : $existing['gateway_base_url'];
		$clean['launcher_label']    = $has( 'launcher_label' ) ? sanitize_text_field( $input['launcher_label'] ) : $existing['launcher_label'];
		$clean['greeting']          = $has( 'greeting' ) ? sanitize_text_field( $input['greeting'] ) : $existing['greeting'];
		$clean['header_title']      = $has( 'header_title' ) ? sanitize_text_field( $input['header_title'] ) : $existing['header_title'];
		$clean['input_placeholder'] = $has( 'input_placeholder' ) ? sanitize_text_field( $input['input_placeholder'] ) : $existing['input_placeholder'];
		$clean['error_message']     = $has( 'error_message' ) ? sanitize_text_field( $input['error_message'] ) : $existing['error_message'];
		$clean['public_key']        = $has( 'public_key' ) ? sanitize_text_field( $input['public_key'] ) : $existing['public_key'];
		$clean['platform_url']      = $has( 'platform_url' ) ? esc_url_raw( trim( (string) $input['platform_url'] ) ) : $existing['platform_url'];
		$clean['search_heading']     = $has( 'search_heading' ) ? sanitize_text_field( $input['search_heading'] ) : $existing['search_heading'];
		$clean['search_placeholder'] = $has( 'search_placeholder' ) ? sanitize_text_field( $input['search_placeholder'] ) : $existing['search_placeholder'];

		// Search cache window: 0 (ask every time) to a week.
		$cache_hours                 = $has( 'search_cache_hours' ) ? absint( $input['search_cache_hours'] ) : (int) $existing['search_cache_hours'];
		$clean['search_cache_hours'] = min( NPA_Search::MAX_CACHE_HOURS, $cache_hours );

		/*
		 * Conversation starters (0.16.0; "suggested prompts" before). Stored as
		 * newline-separated text, as they always were, so an existing list
		 * carries over. The Appearance tab submits three fields; anything else
		 * (an import, the old textarea) may still send one string. Capped at
		 * three — a starter is a demonstration, and three is what fits the
		 * opening panel without pushing the greeting out of view.
		 */
		if ( $has( 'suggested_prompts' ) ) {
			$raw                        = $input['suggested_prompts'];
			$lines                      = is_array( $raw ) ? array_map( 'strval', $raw ) : preg_split( '/\r\n|\r|\n/', (string) $raw );
			$lines                      = array_filter( array_map( 'sanitize_text_field', $lines ), 'strlen' );
			$clean['suggested_prompts'] = implode( "\n", array_slice( array_values( $lines ), 0, self::MAX_STARTERS ) );
		} else {
			$clean['suggested_prompts'] = $existing['suggested_prompts'];
		}

		// Exclude IDs: comma-separated positive integers, normalized.

		// Page-targeting scope + the selected page ids (checkbox list).
		$scope               = $has( 'page_scope' ) ? sanitize_key( $input['page_scope'] ) : $existing['page_scope'];
		$clean['page_scope'] = in_array( $scope, self::PAGE_SCOPES, true ) ? $scope : 'all';

		if ( $has( 'page_ids' ) ) {
			$raw_pages         = ( isset( $input['page_ids'] ) && is_array( $input['page_ids'] ) ) ? $input['page_ids'] : array();
			$clean['page_ids'] = array_values( array_unique( array_filter( array_map( 'absint', $raw_pages ) ) ) );
		} else {
			$clean['page_ids'] = is_array( $existing['page_ids'] ) ? array_values( array_filter( array_map( 'absint', $existing['page_ids'] ) ) ) : array();
		}

		// Additional page-targeted agents (the Additional Agents tab).
		if ( $has( 'agents' ) ) {
			$raw_agents      = ( isset( $input['agents'] ) && is_array( $input['agents'] ) ) ? $input['agents'] : array();
			$clean['agents'] = self::sanitize_agents( $raw_agents );
		} else {
			$clean['agents'] = is_array( $existing['agents'] ) ? self::sanitize_agents( $existing['agents'] ) : array();
		}

		// Position whitelist.
		$position          = $has( 'position' ) ? sanitize_key( $input['position'] ) : $existing['position'];
		$clean['position'] = in_array( $position, self::POSITIONS, true ) ? $position : 'bottom-right';

		// Theme whitelist.
		$theme          = $has( 'theme' ) ? sanitize_key( $input['theme'] ) : $existing['theme'];
		$clean['theme'] = in_array( $theme, self::THEMES, true ) ? $theme : 'auto';

		// Launcher-shape whitelist.
		$shape                   = $has( 'launcher_shape' ) ? sanitize_key( $input['launcher_shape'] ) : $existing['launcher_shape'];
		$clean['launcher_shape'] = in_array( $shape, self::SHAPES, true ) ? $shape : 'pill';

		// Launcher-size whitelist.
		$size                   = $has( 'launcher_size' ) ? sanitize_key( $input['launcher_size'] ) : $existing['launcher_size'];
		$clean['launcher_size'] = in_array( $size, self::LAUNCHER_SIZES, true ) ? $size : 'medium';

		// Custom launcher icon: source type + the value for that source.
		$icon_type                   = $has( 'launcher_icon_type' ) ? sanitize_key( $input['launcher_icon_type'] ) : $existing['launcher_icon_type'];
		$clean['launcher_icon_type'] = in_array( $icon_type, self::LAUNCHER_ICON_TYPES, true ) ? $icon_type : 'default';

		$clean['launcher_icon_id'] = $has( 'launcher_icon_id' ) ? absint( $input['launcher_icon_id'] ) : (int) $existing['launcher_icon_id'];

		// Emoji is free text; keep tags out and cap at a few code points so it
		// stays a glyph, not a paragraph. sanitize_key() would strip the emoji.
		if ( $has( 'launcher_icon_emoji' ) ) {
			$emoji                        = trim( wp_strip_all_tags( (string) $input['launcher_icon_emoji'] ) );
			$clean['launcher_icon_emoji'] = function_exists( 'mb_substr' ) ? mb_substr( $emoji, 0, 8 ) : substr( $emoji, 0, 16 );
		} else {
			$clean['launcher_icon_emoji'] = $existing['launcher_icon_emoji'];
		}

		$builtin                        = $has( 'launcher_icon_builtin' ) ? sanitize_key( $input['launcher_icon_builtin'] ) : $existing['launcher_icon_builtin'];
		$clean['launcher_icon_builtin'] = NPA_Icons::is_valid( $builtin ) ? $builtin : 'chat';

		// Audience whitelist.
		$audience          = $has( 'audience' ) ? sanitize_key( $input['audience'] ) : $existing['audience'];
		$clean['audience'] = in_array( $audience, self::AUDIENCES, true ) ? $audience : 'everyone';

		// Connection mode whitelist.
		$mode          = $has( 'mode' ) ? sanitize_key( $input['mode'] ) : $existing['mode'];
		$clean['mode'] = in_array( $mode, self::MODES, true ) ? $mode : 'proxy';

		// Panel size whitelist.
		$panel_size          = $has( 'panel_size' ) ? sanitize_key( $input['panel_size'] ) : $existing['panel_size'];
		$clean['panel_size'] = in_array( $panel_size, self::PANEL_SIZES, true ) ? $panel_size : 'standard';

		// Embed placement whitelist.
		$placement          = $has( 'placement' ) ? sanitize_key( $input['placement'] ) : $existing['placement'];
		$clean['placement'] = in_array( $placement, self::PLACEMENTS, true ) ? $placement : 'floating';

		// Accent hex.
		$accent          = $has( 'accent' ) ? sanitize_hex_color( (string) $input['accent'] ) : $existing['accent'];
		$clean['accent'] = $accent ? $accent : self::defaults()['accent'];

		// Integers.
		$retention                          = $has( 'transcript_retention_days' ) ? absint( $input['transcript_retention_days'] ) : (int) $existing['transcript_retention_days'];
		$clean['transcript_retention_days'] = min( 3650, max( 1, $retention ) );

		/*
		 * A ceiling on how many conversations are kept, applied alongside the
		 * age limit rather than instead of it. Zero means no ceiling, which is
		 * the behaviour every release before 0.11.0 had.
		 */
		$max_conversations                     = $has( 'transcript_max_conversations' ) ? absint( $input['transcript_max_conversations'] ) : (int) $existing['transcript_max_conversations'];
		$clean['transcript_max_conversations'] = min( 100000, $max_conversations );
		$clean['daily_message_cap']         = $has( 'daily_message_cap' ) ? absint( $input['daily_message_cap'] ) : (int) $existing['daily_message_cap'];
		$clean['agent_timeout']             = self::clamp_timeout( $has( 'agent_timeout' ) ? absint( $input['agent_timeout'] ) : (int) $existing['agent_timeout'] );

		// Agent API base URL — same scheme whitelist as any other stored URL.
		if ( $has( 'api_origin' ) ) {
			/*
			 * Scheme and host only — an origin is not a URL. Anything with a
			 * path is very likely a pasted page address, and sending one would
			 * fail the allowed-origins check in a way that is hard to read from
			 * the outside. Empty means "use this site's own address".
			 */
			$raw = trim( (string) $input['api_origin'] );

			if ( '' === $raw ) {
				$clean['api_origin'] = '';
			} else {
				/*
				 * Typing the bare host is the natural thing to do, and
				 * esc_url_raw() reads a schemeless string as http:// — a
				 * different origin from https:// to the exact-match check on the
				 * far side, and rejected for a reason nothing on screen would
				 * explain. Assume https, which is what a key's allow-list holds
				 * in practice. The field shows the stored result either way, so
				 * a wrong assumption is visible and correctable rather than
				 * silent.
				 */
				if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $raw ) ) {
					$raw = 'https://' . ltrim( $raw, '/' );
				}

				$parts = wp_parse_url( esc_url_raw( $raw, array( 'http', 'https' ) ) );

				if ( ! empty( $parts['host'] ) ) {
					$origin = ( ! empty( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'];
					if ( ! empty( $parts['port'] ) ) {
						$origin .= ':' . (int) $parts['port'];
					}
					$clean['api_origin'] = $origin;
				} else {
					$clean['api_origin'] = '';
				}
			}
		} else {
			$clean['api_origin'] = $existing['api_origin'];
		}

		if ( $has( 'api_base_url' ) ) {
			$url                      = esc_url_raw( trim( (string) $input['api_base_url'] ), array( 'http', 'https' ) );
			$clean['api_base_url']    = '' !== $url ? $url : NPA_Gateway_Client_Agent_Api::DEFAULT_BASE_URL;
		} else {
			$clean['api_base_url'] = $existing['api_base_url'];
		}

		// Agent API key — write-only and constant-aware, exactly as the gateway
		// credential is. It is a secret: origin scoping does not protect it from
		// anyone who holds it.
		if ( defined( 'NPA_AGENT_API_KEY' ) ) {
			$clean['api_key'] = '';
		} elseif ( ! $has( 'api_key' ) ) {
			$clean['api_key'] = $existing['api_key'];
		} else {
			$submitted        = trim( (string) $input['api_key'] );
			$clean['api_key'] = ( '' === $submitted ) ? $existing['api_key'] : sanitize_text_field( $submitted );
		}

		// Auto-open delay: 0–600 seconds.
		$delay                    = $has( 'auto_open_delay' ) ? absint( $input['auto_open_delay'] ) : (int) $existing['auto_open_delay'];
		$clean['auto_open_delay'] = min( 600, $delay );

		// Credential — write-only and constant-aware.
		if ( defined( 'NPA_GATEWAY_KEY' ) ) {
			// Constant is authoritative; never persist a key to the database.
			$clean['gateway_key'] = '';
		} elseif ( ! $has( 'gateway_key' ) ) {
			$clean['gateway_key'] = $existing['gateway_key'];
		} else {
			$submitted            = trim( (string) $input['gateway_key'] );
			$clean['gateway_key'] = ( '' === $submitted ) ? $existing['gateway_key'] : sanitize_text_field( $submitted );
		}

		return $clean;
	}

	/**
	 * Whether the current visitor falls inside one audience value.
	 *
	 * One implementation, used by the site-wide gate and by every additional
	 * agent, so the two can never disagree about what "logged-in only" means.
	 *
	 * @param string $audience One of self::AUDIENCES.
	 * @return bool
	 */
	public static function audience_allows( $audience ) {
		$audience = (string) $audience;

		if ( 'logged_in' === $audience ) {
			return is_user_logged_in();
		}

		if ( 'anonymous' === $audience ) {
			return ! is_user_logged_in();
		}

		// Anything unrecognised is treated as "everyone" rather than as a
		// closed door: a typo in a filter should not silently hide the widget.
		return true;
	}

	/**
	 * The audience actually in force for one additional agent.
	 *
	 * @param array $row An agent row.
	 * @return string One of self::AUDIENCES.
	 */
	public function agent_audience( array $row ) {
		$audience = isset( $row['audience'] ) ? (string) $row['audience'] : 'inherit';

		if ( 'inherit' === $audience || ! in_array( $audience, self::AUDIENCES, true ) ) {
			$global = (string) $this->get( 'audience', 'everyone' );

			return in_array( $global, self::AUDIENCES, true ) ? $global : 'everyone';
		}

		return $audience;
	}

	/**
	 * Sanitize the additional-agents repeater: a list of maps. Each is normalized
	 * to a fixed shape; entirely-empty rows are dropped and the list is capped.
	 * Overrides left blank mean "inherit the global setting" at render time.
	 *
	 * @param array $rows Raw rows from the form (or stored).
	 * @return array<int,array>
	 */
	public static function sanitize_agents( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$icon_types = array( 'inherit', 'default', 'image', 'emoji', 'builtin' );
		$out        = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}


			$page_ids = ( isset( $row['page_ids'] ) && is_array( $row['page_ids'] ) )
				? array_values( array_unique( array_filter( array_map( 'absint', $row['page_ids'] ) ) ) )
				: array();

			$name       = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$public_key = isset( $row['public_key'] ) ? sanitize_text_field( $row['public_key'] ) : '';
			$greeting   = isset( $row['greeting'] ) ? sanitize_text_field( $row['greeting'] ) : '';
			$label      = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';

			$accent = isset( $row['accent'] ) ? sanitize_hex_color( (string) $row['accent'] ) : '';
			$accent = $accent ? $accent : '';

			$icon_type = isset( $row['icon_type'] ) ? sanitize_key( $row['icon_type'] ) : 'inherit';
			$icon_type = in_array( $icon_type, $icon_types, true ) ? $icon_type : 'inherit';
			$icon_id   = isset( $row['icon_id'] ) ? absint( $row['icon_id'] ) : 0;

			$icon_emoji = '';
			if ( isset( $row['icon_emoji'] ) ) {
				$icon_emoji = trim( wp_strip_all_tags( (string) $row['icon_emoji'] ) );
				$icon_emoji = function_exists( 'mb_substr' ) ? mb_substr( $icon_emoji, 0, 8 ) : substr( $icon_emoji, 0, 16 );
			}

			$icon_builtin = ( isset( $row['icon_builtin'] ) && NPA_Icons::is_valid( $row['icon_builtin'] ) ) ? $row['icon_builtin'] : 'chat';

			$audience = isset( $row['audience'] ) ? sanitize_key( $row['audience'] ) : 'inherit';
			$audience = in_array( $audience, self::AGENT_AUDIENCES, true ) ? $audience : 'inherit';

			// Drop rows with no name, no key and no pages — an empty add.
			if ( '' === $name && '' === $public_key && empty( $page_ids ) ) {
				continue;
			}

			$out[] = array(
				'name'         => $name,
				'public_key'   => $public_key,
				'page_ids'     => $page_ids,
				'accent'       => $accent,
				'greeting'     => $greeting,
				'label'        => $label,
				'icon_type'    => $icon_type,
				'icon_id'      => $icon_id,
				'icon_emoji'   => $icon_emoji,
				'icon_builtin' => $icon_builtin,
				'audience'     => $audience,
			);

			if ( count( $out ) >= 20 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The configured additional agents (normalized list).
	 *
	 * @return array<int,array>
	 */
	/**
	 * Find a configured agent by the fingerprint of its publishable key.
	 *
	 * The widget has to tell the proxy which agent it is, and the proxy has to
	 * resolve that to a key without the browser ever choosing one. A fingerprint
	 * is a one-way reference: it names a row, and only a row this site has stored
	 * can be named. Returns the global agent for the site's own key.
	 *
	 * @param string $fingerprint Value from key_fingerprint().
	 * @return array|null { key:string, label:string } or null when unknown.
	 */
	public function agent_by_fingerprint( $fingerprint ) {
		$fingerprint = (string) $fingerprint;

		if ( '' === $fingerprint ) {
			return null;
		}

		$global = (string) $this->get_public_key();

		if ( '' !== $global && self::key_fingerprint( $global ) === $fingerprint ) {
			return array(
				'key'   => $global,
				'label' => (string) $this->get_agent_id(),
			);
		}

		foreach ( $this->get_agents() as $agent ) {
			$key = isset( $agent['public_key'] ) ? trim( (string) $agent['public_key'] ) : '';

			if ( '' !== $key && self::key_fingerprint( $key ) === $fingerprint ) {
				return array(
					'key'   => $key,
					'label' => '' !== $agent['name'] ? $agent['name'] : $fingerprint,
				);
			}
		}

		return null;
	}

	/**
	 * How this site names its own agent in page markup.
	 *
	 * The publishable key selects the agent upstream, so a page names the key by
	 * fingerprint; only a site with no key falls back to a stored agent id. This
	 * is the single definition — the renderer, the proxy and the test battery all
	 * call it. They each used to work it out themselves, and drifted the moment
	 * the rule changed: the mount carried a fingerprint while the test still
	 * expected an agent id, so it passed wherever no key was set and failed on
	 * every site that had one.
	 *
	 * @return string
	 */
	public function agent_reference() {
		$key = trim( (string) $this->get_public_key() );

		return '' !== $key ? self::key_fingerprint( $key ) : (string) $this->get_agent_id();
	}

	/**
	 * A short, stable reference to a publishable key.
	 *
	 * Used in page markup instead of the key itself. The key is publishable, so
	 * this is not secrecy — it is so the browser names a configured agent rather
	 * than supplying credentials of its own choosing.
	 *
	 * @param string $key Publishable key.
	 * @return string
	 */
	public static function key_fingerprint( $key ) {
		$key = trim( (string) $key );

		return '' === $key ? '' : substr( md5( $key ), 0, 16 );
	}

	public function get_agents() {
		$rows = $this->get( 'agents', array() );
		return is_array( $rows ) ? self::sanitize_agents( $rows ) : array();
	}

	// Secret handling.

	/**
	 * Resolve the gateway credential: constant first, then filter, then the
	 * write-only option fallback. Never echoed to the browser.
	 *
	 * @return string
	 */
	public function get_gateway_key() {
		if ( defined( 'NPA_GATEWAY_KEY' ) && '' !== (string) NPA_GATEWAY_KEY ) {
			return (string) NPA_GATEWAY_KEY;
		}

		/**
		 * Filter the gateway credential (for hosting/enterprise injection).
		 *
		 * @param string $key The stored option value (may be empty).
		 */
		$key = apply_filters( 'npa_gateway_key', (string) $this->get( 'gateway_key', '' ) );

		return (string) $key;
	}

	/**
	 * Where the resolved key comes from: constant | filter | option | none.
	 *
	 * @return string
	 */
	public function key_source() {
		if ( defined( 'NPA_GATEWAY_KEY' ) && '' !== (string) NPA_GATEWAY_KEY ) {
			return 'constant';
		}
		$option = (string) $this->get( 'gateway_key', '' );
		$key    = $this->get_gateway_key();
		if ( '' === $key ) {
			return 'none';
		}
		return ( $key === $option ) ? 'option' : 'filter';
	}

	/**
	 * Whether a credential is configured (from any source).
	 *
	 * @return bool
	 */
	public function gateway_key_is_set() {
		return '' !== $this->get_gateway_key();
	}

	/**
	 * Resolve the gateway base URL: NPA_GATEWAY_BASE_URL constant overrides the
	 * stored option when defined.
	 *
	 * @return string
	 */
	public function get_gateway_base_url() {
		if ( defined( 'NPA_GATEWAY_BASE_URL' ) && '' !== (string) NPA_GATEWAY_BASE_URL ) {
			return (string) NPA_GATEWAY_BASE_URL;
		}
		return (string) $this->get( 'gateway_base_url', '' );
	}

	/**
	 * The configured agent id.
	 *
	 * @return string
	 */
	public function get_agent_id() {
		return (string) $this->get( 'agent_id', '' );
	}

	/**
	 * The connection mode ('proxy' | 'embed').
	 *
	 * @return string
	 */
	public function get_mode() {
		$mode = (string) $this->get( 'mode', 'proxy' );
		return in_array( $mode, self::MODES, true ) ? $mode : 'proxy';
	}

	/**
	 * The publishable embed key (pk_…). Not a secret: a constant override is
	 * offered only for parity/convenience, and the value may appear in page HTML.
	 *
	 * @return string
	 */
	public function get_public_key() {
		if ( defined( 'NPA_PUBLIC_KEY' ) && '' !== (string) NPA_PUBLIC_KEY ) {
			return (string) NPA_PUBLIC_KEY;
		}
		return (string) $this->get( 'public_key', '' );
	}

	/**
	 * The RisingTide platform URL that serves agent-embed.js. A
	 * NPA_PLATFORM_URL constant overrides the stored option.
	 *
	 * @return string
	 */
	public function get_platform_url() {
		if ( defined( 'NPA_PLATFORM_URL' ) && '' !== (string) NPA_PLATFORM_URL ) {
			return (string) NPA_PLATFORM_URL;
		}
		return (string) $this->get( 'platform_url', '' );
	}

	/**
	 * Whether embed mode has what it needs to render (mode + key + platform URL).
	 *
	 * @return bool
	 */
	public function is_embed_configured() {
		return 'embed' === $this->get_mode()
			&& '' !== $this->get_public_key()
			&& '' !== $this->get_platform_url();
	}

	/**
	 * Whether the plugin has the minimum config to talk to the gateway.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->get_gateway_base_url()
			&& '' !== $this->get_agent_id()
			&& $this->gateway_key_is_set();
	}

	/**
	 * Whether the ACTIVE connection mode has what it needs — the only
	 * "configured?" question any admin surface should ask.
	 *
	 * is_configured() answers for Proxy alone. Asking it while the site runs in
	 * Embed mode reports "not configured" against fields Embed never uses, which
	 * is how the Service Status tab came to contradict the Home checklist.
	 * Route every consumer through here so the two can't diverge again.
	 *
	 * @return bool
	 */
	public function is_connection_configured() {
		switch ( $this->get_mode() ) {
			case 'embed':
				return $this->is_embed_configured();
			case 'api':
				return $this->is_agent_api_configured();
			default:
				return $this->is_proxy_configured();
		}
	}

	/**
	 * Whether the Agent API can be called: a key and a base URL.
	 *
	 * No agent id: the key selects the agent, as on every other transport.
	 *
	 * @return bool
	 */
	public function is_agent_api_configured() {
		return '' !== trim( (string) $this->get_agent_api_key() )
			&& '' !== trim( (string) $this->get_agent_api_base_url() );
	}

	/**
	 * The Agent API key: constant first, then filter, then the write-only option.
	 * Never rendered back to the browser.
	 *
	 * @return string
	 */
	public function get_agent_api_key() {
		if ( defined( 'NPA_AGENT_API_KEY' ) && '' !== (string) NPA_AGENT_API_KEY ) {
			return (string) NPA_AGENT_API_KEY;
		}

		/**
		 * Filter the Agent API key (for hosting/enterprise injection).
		 *
		 * @param string $key The stored option value (may be empty).
		 */
		return (string) apply_filters( 'npa_agent_api_key', (string) $this->get( 'api_key', '' ) );
	}

	/**
	 * Whether an Agent API key is set from any source.
	 *
	 * @return bool
	 */
	public function agent_api_key_is_set() {
		return '' !== trim( (string) $this->get_agent_api_key() );
	}

	/**
	 * Shortest and longest wait for an agent's reply, seconds.
	 *
	 * @var int[]
	 */
	const TIMEOUT_RANGE = array( 10, 120 );

	/**
	 * Hold a timeout inside TIMEOUT_RANGE.
	 *
	 * @param int $seconds Requested seconds.
	 * @return int
	 */
	public static function clamp_timeout( $seconds ) {
		return max( self::TIMEOUT_RANGE[0], min( self::TIMEOUT_RANGE[1], (int) $seconds ) );
	}

	/**
	 * How long to wait for the agent, seconds.
	 *
	 * NPA_HTTP_TIMEOUT in wp-config.php still wins, as it always has; the
	 * setting exists so that raising it no longer needs file access. A reply
	 * that has to search the site through MCP can outlast the old fixed 30.
	 *
	 * @return int
	 */
	public function agent_timeout() {
		if ( defined( 'NPA_HTTP_TIMEOUT' ) ) {
			return max( 1, (int) NPA_HTTP_TIMEOUT );
		}

		return self::clamp_timeout( (int) $this->get( 'agent_timeout', 60 ) );
	}

	/**
	 * Stored-settings migrations, run once each.
	 *
	 * @var string
	 */
	const MIGRATION_OPTION = 'npa_settings_migration';

	/**
	 * Bring stored settings forward. Runs at boot, before the sanitize
	 * callback is registered, so the stored array is written as-is.
	 *
	 * 1 (0.17.0): an agent timeout still at the old default of 30 becomes 60.
	 * Turn diagnostics showed real agents answering in 16–28 seconds and being
	 * cut off at 30. A value an administrator chose is left alone.
	 *
	 * 2 (0.19.2): the log of search terms goes off. It was on by default from
	 * 0.19.0, and saving any tab stored that default, so a stored "on" does not
	 * show that anyone chose it. Text visitors type is kept only when a site
	 * owner asks for it.
	 *
	 * @return void
	 */
	public function maybe_migrate() {
		$done = (int) get_option( self::MIGRATION_OPTION, 0 );

		if ( $done >= 2 ) {
			return;
		}

		$stored   = get_option( self::OPTION, null );
		$migrated = self::migrated( $stored, $done );

		if ( $migrated !== $stored ) {
			update_option( self::OPTION, $migrated );
		}

		update_option( self::MIGRATION_OPTION, 2, false );
	}

	/**
	 * Stored settings with the migrations applied. Pure, so the battery can
	 * check it without touching the site's real settings.
	 *
	 * @param mixed $stored The stored option.
	 * @param int   $done   The last migration this site has run.
	 * @return mixed
	 */
	public static function migrated( $stored, $done = 0 ) {
		if ( ! is_array( $stored ) ) {
			return $stored;
		}

		if ( $done < 1 && isset( $stored['agent_timeout'] ) && 30 === (int) $stored['agent_timeout'] ) {
			$stored['agent_timeout'] = 60;
		}

		if ( $done < 2 && ! empty( $stored['search_log_queries'] ) ) {
			$stored['search_log_queries'] = false;
		}

		return $stored;
	}

	/**
	 * The Agent API base URL, constant-overridable.
	 *
	 * @return string
	 */
	public function get_agent_api_base_url() {
		if ( defined( 'NPA_AGENT_API_BASE_URL' ) && '' !== (string) NPA_AGENT_API_BASE_URL ) {
			return (string) NPA_AGENT_API_BASE_URL;
		}

		$stored = trim( (string) $this->get( 'api_base_url', '' ) );

		return '' !== $stored ? $stored : NPA_Gateway_Client_Agent_Api::DEFAULT_BASE_URL;
	}

	/**
	 * The origin announced to the Agent API.
	 *
	 * Defaults to this site's own address, which is right whenever the key was
	 * issued for the site it is installed on. It is overridable because the match
	 * is exact: a key allowing www.example.com rejects example.com, and a
	 * WordPress home_url of one form cannot be changed to suit the other without
	 * moving the whole site. Origin is not the credential here — the key is, and
	 * a server sets this header itself — so letting the owner state which of
	 * their own origins is registered gives away nothing.
	 *
	 * @return string
	 */
	public function get_agent_api_origin() {
		if ( defined( 'NPA_AGENT_API_ORIGIN' ) && '' !== (string) NPA_AGENT_API_ORIGIN ) {
			return (string) NPA_AGENT_API_ORIGIN;
		}

		$stored = trim( (string) $this->get( 'api_origin', '' ) );

		return '' !== $stored ? $stored : NPA_Gateway_Client_Public::site_origin();
	}

	/**
	 * Whether Proxy mode can reach an agent.
	 *
	 * Two routes now. The original assumed a dedicated gateway with its own base
	 * URL and secret credential — still honoured if a site has one. The route
	 * that actually exists is the public agent API, which needs only the
	 * publishable key and the platform URL the API host is derived from.
	 *
	 * @return bool
	 */
	public function is_proxy_configured() {
		return $this->is_configured() || $this->public_api_available();
	}

	/**
	 * Whether the public agent API can be called: a publishable key, and a
	 * platform URL an API host can be derived from.
	 *
	 * @return bool
	 */
	public function public_api_available() {
		return '' !== trim( (string) $this->get_public_key() )
			&& '' !== NPA_Gateway_Client_Public::api_base_from_platform( $this->get_platform_url() );
	}

	/**
	 * The public agent API base URL: an explicit gateway base URL when one is
	 * set, otherwise derived from the platform URL.
	 *
	 * @return string
	 */
	public function get_public_api_base_url() {
		$explicit = trim( (string) $this->get_gateway_base_url() );
		if ( '' !== $explicit ) {
			return untrailingslashit( $explicit );
		}

		return NPA_Gateway_Client_Public::api_base_from_platform( $this->get_platform_url() );
	}

	/**
	 * What to tell the admin when is_connection_configured() is false, named in
	 * terms of the fields the ACTIVE mode actually reads.
	 *
	 * @return string
	 */
	public function configuration_hint() {
		return ( 'embed' === $this->get_mode() )
			? __( 'No — set the publishable key and platform URL', 'newtide-public-agent' )
			: __( 'No — set the gateway URL, credential, and agent', 'newtide-public-agent' );
	}
}
