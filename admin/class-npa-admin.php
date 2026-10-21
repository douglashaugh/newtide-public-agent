<?php
/**
 * Admin settings page: a capability-gated, tabbed surface
 * (General / Agent / Service Status / Tests) plus the nonce-protected
 * "Test connection" and "Run tests" actions.
 *
 * Templates in views/ are HTML only; all data is escaped at output.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class NPA_Admin
 */
class NPA_Admin {

	/**
	 * Menu / page slug.
	 *
	 * @var string
	 */
	const SLUG = 'newtide-public-agent';

	/**
	 * Nonce action shared by the admin AJAX endpoints.
	 *
	 * @var string
	 */
	const NONCE = 'npa_admin';

	/**
	 * The plugin instance.
	 *
	 * @var NPA_Plugin
	 */
	private $plugin;

	/**
	 * Our admin page hook suffix (for the enqueue guard).
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 *
	 * @param NPA_Plugin $plugin Plugin instance.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_npa_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_npa_run_tests', array( $this, 'ajax_run_tests' ) );
		add_action( 'wp_ajax_npa_probe_conversation', array( $this, 'ajax_probe_conversation' ) );
		add_action( 'wp_ajax_npa_agent_info', array( $this, 'ajax_agent_info' ) );
		add_action( 'admin_post_npa_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_npa_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_npa_purge_transcripts', array( $this, 'handle_purge_transcripts' ) );
		add_action( 'admin_post_npa_delete_conversation', array( $this, 'handle_delete_conversation' ) );
		add_action( 'admin_post_npa_export_conversations', array( $this, 'handle_export_conversations' ) );
		add_action( 'admin_post_npa_rotate_mcp_key', array( $this, 'handle_rotate_mcp_key' ) );
		add_action( 'admin_post_npa_download_mcp_guide', array( $this, 'handle_download_mcp_guide' ) );
		add_action( 'admin_post_npa_print_mcp_guide', array( $this, 'handle_print_mcp_guide' ) );
		add_action( 'admin_post_npa_dismiss_whats_new', array( $this, 'handle_dismiss_whats_new' ) );
		add_action( 'admin_post_npa_clear_diagnostics', array( $this, 'handle_clear_diagnostics' ) );
		add_action( 'admin_post_npa_flush_search_cache', array( $this, 'handle_flush_search_cache' ) );
		add_action( 'admin_notices', array( $this, 'whats_new_notice' ) );
	}

	/**
	 * After an update, point each administrator to the release notes once.
	 *
	 * Only where someone managing the plugin would look — the Dashboard, the
	 * Plugins screen and the plugin's own pages — never on every admin screen.
	 * Gone once they open What's new or dismiss it, until the next version.
	 *
	 * @return void
	 */
	public function whats_new_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! NPA_Release_Notes::is_unseen( get_current_user_id() ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$here   = $screen ? (string) $screen->id : '';
		$ours   = false !== strpos( $here, self::SLUG );

		if ( ! $ours && ! in_array( $here, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}

		// The tab marks the notes seen itself; no notice on the page showing them.
		if ( $ours && 'whatsnew' === $this->current_tab() ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=npa_dismiss_whats_new' ), 'npa_dismiss_whats_new' );

		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a> &middot; <a href="%4$s">%5$s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: plugin version, e.g. 0.16.0. */
					__( 'NewTide Public Agent has been updated to %s.', 'newtide-public-agent' ),
					NPA_VERSION
				)
			),
			esc_url( $this->tab_url( 'whatsnew' ) ),
			esc_html__( 'See what’s new', 'newtide-public-agent' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'newtide-public-agent' )
		);
	}

	/**
	 * Dismiss the "updated" notice for this person, for this version.
	 *
	 * @return void
	 */
	public function handle_dismiss_whats_new() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_dismiss_whats_new' );

		NPA_Release_Notes::mark_seen( get_current_user_id() );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Add the top-level menu page.
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->hook = add_menu_page(
			__( 'NewTide Public Agent', 'newtide-public-agent' ),
			__( 'NewTide Agent', 'newtide-public-agent' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-format-chat',
			80
		);
	}

	/**
	 * Enqueue admin assets on our page only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style(
			'npa-admin',
			NPA_PLUGIN_URL . 'assets/css/newtide-public-agent-admin.css',
			array(),
			$this->asset_version( 'assets/css/newtide-public-agent-admin.css' )
		);

		wp_enqueue_script(
			'npa-admin',
			NPA_PLUGIN_URL . 'assets/js/newtide-public-agent-admin.js',
			array(),
			$this->asset_version( 'assets/js/newtide-public-agent-admin.js' ),
			true
		);

		wp_localize_script(
			'npa-admin',
			'NPA_ADMIN',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( self::NONCE ),
				'restUrl'     => esc_url_raw( rest_url( 'npa/v1/message' ) ),
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'testingText' => __( 'Testing…', 'newtide-public-agent' ),
				'runningText' => __( 'Running…', 'newtide-public-agent' ),
				'errorText'   => __( 'Request failed. Please try again.', 'newtide-public-agent' ),
				// The probe runs one shape per request; the order lives server-side.
				'probeShapes' => array_keys( $this->conversation_probe_shapes() ),
				'copiedText'  => __( 'Copied', 'newtide-public-agent' ),
				'copyFailText' => __( 'Select and copy manually', 'newtide-public-agent' ),
				'showText'    => __( 'Show', 'newtide-public-agent' ),
				'hideText'    => __( 'Hide', 'newtide-public-agent' ),
			)
		);

		// The Appearance tab is asset-heavy: the media picker for a custom icon,
		// the real front-end stylesheet for the live preview, and the theme palette
		// + built-in icons handed to JS.
		if ( 'appearance' === $this->current_tab() ) {
			wp_enqueue_media();

			wp_enqueue_style(
				'npa-widget-preview',
				NPA_PLUGIN_URL . 'assets/css/newtide-public-agent-public.css',
				array( 'npa-admin' ),
				$this->asset_version( 'assets/css/newtide-public-agent-public.css' )
			);

			wp_localize_script(
				'npa-admin',
				'NPA_APPEARANCE',
				array(
					'palette'       => $this->theme_palette(),
					'icons'         => NPA_Icons::localized(),
					'defaultAccent' => NPA_Settings::defaults()['accent'],
					'frameTitle'    => __( 'Choose a launcher icon', 'newtide-public-agent' ),
					'frameButton'   => __( 'Use this image', 'newtide-public-agent' ),
				)
			);
		}

		// The Additional Agents tab is a repeater with per-row icon images.
		if ( 'additional' === $this->current_tab() ) {
			wp_enqueue_media();
			wp_localize_script(
				'npa-admin',
				'NPA_AGENTS',
				array(
					'frameTitle'  => __( 'Choose an agent icon', 'newtide-public-agent' ),
					'frameButton' => __( 'Use this image', 'newtide-public-agent' ),
				)
			);
		}
	}

	/**
	 * Recommended colours pulled from the active theme: the editor colour palette
	 * declared in theme.json / global styles. Deduped by hex, theme colours first.
	 * Non-hex entries (rgba/gradients) are skipped since the accent is a hex value.
	 *
	 * @return array<int,array{color:string,name:string}>
	 */
	public function theme_palette() {
		$out  = array();
		$seen = array();

		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return $out;
		}

		$palette = wp_get_global_settings( array( 'color', 'palette' ) );

		// The setting is either origin-bucketed (theme/custom/default) or a flat
		// list, depending on WordPress version and whether a theme.json is present.
		$entries = array();
		if ( is_array( $palette ) ) {
			if ( isset( $palette['theme'] ) || isset( $palette['custom'] ) || isset( $palette['default'] ) ) {
				foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
					if ( ! empty( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ) {
						$entries = array_merge( $entries, $palette[ $origin ] );
					}
				}
			} else {
				$entries = $palette;
			}
		}

		foreach ( $entries as $entry ) {
			if ( empty( $entry['color'] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( $entry['color'] );
			if ( ! $hex ) {
				continue;
			}
			$key = strtolower( $hex );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'color' => $hex,
				'name'  => isset( $entry['name'] ) ? (string) $entry['name'] : $hex,
			);
		}

		return $out;
	}

	/**
	 * Cache-busting version for a bundled asset: the file's modification time
	 * when it can be read, else the plugin version. Keeps the browser from
	 * serving a stale stylesheet after an in-place update.
	 *
	 * @param string $relative_path Path relative to the plugin directory.
	 * @return string
	 */
	private function asset_version( $relative_path ) {
		$path  = NPA_PLUGIN_DIR . $relative_path;
		$mtime = is_readable( $path ) ? filemtime( $path ) : false;
		return false !== $mtime ? (string) $mtime : NPA_VERSION;
	}

	/**
	 * Build the first-run setup checklist: computable, meaningful steps, each
	 * linking to the tab that completes it. Drives the Home tab's progress meter.
	 *
	 * @return array<int,array{label:string,done:bool,tab:string,hint:string}>
	 */
	public function get_setup_checklist() {
		$s     = $this->plugin->settings;
		$mode  = $s->get_mode();
		$embed = ( 'embed' === $mode );

		$items = array();

		$api = ( 'api' === $mode );

		$items[] = array(
			'label' => $api
				? __( 'Connect: Agent API key', 'newtide-public-agent' )
				: ( $embed ? __( 'Connect: publishable key & platform URL', 'newtide-public-agent' ) : __( 'Connect: gateway URL, credential & agent', 'newtide-public-agent' ) ),
			'done'  => $s->is_connection_configured(),
			'tab'   => 'agent',
			'hint'  => __( 'Set your connection on the Agent tab.', 'newtide-public-agent' ),
		);

		/*
		 * Both modes now identify the agent by the publishable key — Embed puts it
		 * in the loader tag, Proxy sends it as X-Api-Key — so there is nothing to
		 * "choose". Only a dedicated gateway still needs an agent id typed in.
		 */
		$by_key = $api || $embed || $s->public_api_available();

		$items[] = array(
			'label' => $by_key ? __( 'Connect an agent with a publishable key', 'newtide-public-agent' ) : __( 'Choose an agent', 'newtide-public-agent' ),
			'done'  => $api
				? $s->agent_api_key_is_set()
				: ( $by_key ? ( '' !== trim( (string) $s->get_public_key() ) ) : ( '' !== $s->get_agent_id() ) ),
			'tab'   => 'agent',
			'hint'  => $by_key
				? __( 'The key decides which published agent answers visitors.', 'newtide-public-agent' )
				: __( 'Pick which published agent answers visitors.', 'newtide-public-agent' ),
		);

		$items[] = array(
			'label' => __( 'Turn the widget on', 'newtide-public-agent' ),
			'done'  => (bool) $s->get( 'enabled' ),
			'tab'   => 'agent',
			'hint'  => __( 'Enable the front-end widget on the Agent tab.', 'newtide-public-agent' ),
		);

		/*
		 * Site knowledge is on by default, but it only helps once someone on the
		 * agent platform side connects to it — and nothing on this site can do
		 * that for them. Done means an agent has actually called in, not that the
		 * switch is on: a switched-on server nobody calls is the silent failure
		 * this step exists to surface.
		 */
		$knowledge_on = (bool) $s->get( 'mcp_enabled', true );

		$items[] = array(
			'label' => __( 'Let the agent read this site', 'newtide-public-agent' ),
			'done'  => $knowledge_on && NPA_MCP_Server::today()['last'] > 0,
			'tab'   => 'knowledge',
			'hint'  => $knowledge_on
				? __( 'Send the connection details and guide to whoever sets up your agent. This completes when the agent first reads a page.', 'newtide-public-agent' )
				: __( 'Site knowledge is switched off, so the agent cannot read your pages.', 'newtide-public-agent' ),
		);

		$items[] = array(
			'label' => __( 'Write a greeting', 'newtide-public-agent' ),
			'done'  => '' !== trim( (string) $s->get( 'greeting' ) ),
			'tab'   => 'appearance',
			'hint'  => __( 'The first line visitors read when the chat opens.', 'newtide-public-agent' ),
		);

		$items[] = array(
			'label' => __( 'Style the launcher', 'newtide-public-agent' ),
			'done'  => '' !== trim( (string) $s->get( 'accent' ) ),
			'tab'   => 'appearance',
			'hint'  => __( 'Match colours and pick an icon on the Appearance tab.', 'newtide-public-agent' ),
		);

		return $items;
	}

	/**
	 * Stream the current settings as a JSON download (secret excluded).
	 *
	 * @return void
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_export' );

		$opts = get_option( NPA_Settings::OPTION, array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		unset( $opts['gateway_key'] ); // Never export the stored credential.

		$payload = array(
			'plugin'   => 'newtide-public-agent',
			'version'  => defined( 'NPA_VERSION' ) ? NPA_VERSION : '',
			'exported' => current_time( 'mysql' ),
			'settings' => $opts,
		);

		$json     = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$filename = 'newtide-agent-settings-' . gmdate( 'Ymd-His' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( (string) $json ) );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}

	/**
	 * Import settings from an uploaded JSON export. The credential is never
	 * imported (the existing one is kept), and everything runs through sanitize().
	 *
	 * @return void
	 */
	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_import' );

		$redirect = add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => 'home',
			),
			admin_url( 'admin.php' )
		);

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- server-provided upload path, guarded by is_uploaded_file().
		if ( empty( $_FILES['npa_import_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['npa_import_file']['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'npa_import', 'nofile', $redirect ) );
			exit;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- server-provided upload path, guarded above by is_uploaded_file().
		$raw  = file_get_contents( $_FILES['npa_import_file']['tmp_name'] );
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			wp_safe_redirect( add_query_arg( 'npa_import', 'badfile', $redirect ) );
			exit;
		}

		$incoming = $data['settings'];
		unset( $incoming['gateway_key'] ); // Keep the existing credential; never import one.

		$clean = $this->plugin->settings->sanitize( $incoming );
		update_option( NPA_Settings::OPTION, $clean );

		wp_safe_redirect( add_query_arg( 'npa_import', 'ok', $redirect ) );
		exit;
	}

	/**
	 * A standing notice for tabs whose settings the active connection mode does
	 * not read. Echoes nothing in Proxy mode.
	 *
	 * The July build review called this out as the most likely source of support
	 * confusion: in Embed mode the widget is RisingTide's, so the Appearance and
	 * Behavior tabs quietly stop mattering, and the only mention of that was a
	 * line of body text on a different tab.
	 *
	 * @param string $scope 'appearance' or 'behavior'.
	 * @return void
	 */
	public function mode_scope_notice( $scope ) {
		// Only Embed hands rendering to RisingTide. Agent API and Proxy both
		// draw the plugin's own widget, so these settings apply in full.
		if ( 'embed' !== $this->plugin->settings->get_mode() ) {
			return;
		}

		$detail = ( 'behavior' === $scope )
			? __( 'Timing, device and memory options below do not apply — the embedded widget manages its own. <strong>Who sees it</strong> still works: the audience and page rules decide whether the widget is put on a page at all.', 'newtide-public-agent' )
			: __( 'These options do not affect the embedded widget. Its colours, shape and wording are configured in RisingTide, on the agent itself.', 'newtide-public-agent' );

		printf(
			'<div class="notice notice-info inline"><p><strong>%s</strong> %s %s</p></div>',
			esc_html__( 'Embed mode.', 'newtide-public-agent' ),
			wp_kses_post( $detail ),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $this->tab_url( 'agent' ) ),
				esc_html__( 'Switch to Proxy mode', 'newtide-public-agent' )
			)
		);
	}

	/**
	 * Delete one stored conversation.
	 *
	 * Separate from the bulk purge because the reason is different: a purge is
	 * retention housekeeping, this is someone reading a transcript and deciding
	 * it should not be kept — a visitor asking for their message to be removed,
	 * most obviously.
	 *
	 * @return void
	 */
	public function handle_delete_conversation() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_delete_conversation' );

		$conversation = isset( $_GET['npa_c'] ) ? sanitize_text_field( wp_unslash( $_GET['npa_c'] ) ) : '';
		$deleted      = '' !== $conversation ? $this->plugin->store->delete_conversation( $conversation ) : 0;

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => self::SLUG,
					'tab'         => 'conversations',
					'npa_deleted' => (int) $deleted,
				),
				// The plugin is a top-level menu, so this is admin.php — not the
				// options-general.php the settings API would imply.
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Send the current selection of conversations as a CSV.
	 *
	 * The people who asked for this read spreadsheets, not admin tables. It
	 * honours the filters on screen, so "download what I am looking at" does
	 * that rather than dumping everything.
	 *
	 * Note this writes visitor messages to a file that then lives on somebody's
	 * laptop, outside the retention window the plugin enforces. That is a
	 * legitimate thing to want and worth being deliberate about, which is why it
	 * is a capability-checked, nonce-checked action rather than a link.
	 *
	 * @return void
	 */
	public function handle_export_conversations() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_export_conversations' );

		$args = array(
			'search'   => isset( $_GET['npa_s'] ) ? sanitize_text_field( wp_unslash( $_GET['npa_s'] ) ) : '',
			'agent'    => isset( $_GET['npa_agent'] ) ? sanitize_text_field( wp_unslash( $_GET['npa_agent'] ) ) : '',
			'page'     => 1,
			'per_page' => 200,
		);

		$filename = 'newtide-conversations-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		$out = fopen( 'php://output', 'w' );

		// Excel reads a bare UTF-8 CSV as the system codepage and mangles any
		// accent or curly quote; the BOM is what stops that.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		fputcsv(
			$out,
			array(
				__( 'Conversation', 'newtide-public-agent' ),
				__( 'Time', 'newtide-public-agent' ),
				__( 'Agent', 'newtide-public-agent' ),
				__( 'Who', 'newtide-public-agent' ),
				__( 'Message', 'newtide-public-agent' ),
			)
		);

		/*
		 * Paged rather than one query: an export is the one place the whole
		 * table would otherwise be pulled into memory at once, and a busy site
		 * with a long retention window is exactly where that falls over.
		 */
		$page = 1;
		do {
			$args['page'] = $page;
			$rows         = $this->plugin->store->conversations( $args );

			foreach ( $rows as $row ) {
				foreach ( $this->plugin->store->conversation( $row['conversation_id'] ) as $turn ) {
					fputcsv(
						$out,
						array(
							$row['conversation_id'],
							$turn['created_at'],
							$turn['agent_id'],
							'visitor' === $turn['role'] ? __( 'Visitor', 'newtide-public-agent' ) : __( 'Agent', 'newtide-public-agent' ),
							$turn['content'],
						)
					);
				}
			}

			++$page;
		} while ( count( $rows ) === $args['per_page'] );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Replace the MCP service key.
	 *
	 * The old key stops working at once — that is the point of rotating after a
	 * key has been shared too widely — so the agent loses access until whoever
	 * runs it is sent the new one. The tab says so beside the button.
	 *
	 * @return void
	 */
	public function handle_rotate_mcp_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_rotate_mcp_key' );

		// A key defined in wp-config.php overrides the stored one, so rotating
		// the stored copy would change nothing and report success.
		$result = $this->plugin->mcp_key->is_constant() ? 'constant' : 'ok';

		if ( 'ok' === $result ) {
			$this->plugin->mcp_key->rotate();
		}

		wp_safe_redirect( add_query_arg( 'npa_rotated', $result, $this->tab_url( 'knowledge' ) ) );
		exit;
	}

	/**
	 * Send the agent-builder guide as a Markdown file.
	 *
	 * Behind a capability check and a nonce even though it holds no secret: it
	 * does describe the site's endpoint and tools, and there is no reason for it
	 * to be fetchable by anyone who guesses the URL.
	 *
	 * @return void
	 */
	public function handle_download_mcp_guide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_download_mcp_guide' );

		$markdown = $this->plugin->mcp_guide->to_markdown();
		$host     = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$filename = 'agent-connection-guide-' . ( '' !== $host ? $host : 'site' ) . '.md';

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $markdown ) );
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown file download.
		exit;
	}

	/**
	 * Show the agent-builder guide as a print-ready page, for saving as PDF.
	 *
	 * See NPA_MCP_Guide::to_document() for why this is a page and not a file.
	 *
	 * @return void
	 */
	public function handle_print_mcp_guide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_print_mcp_guide' );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $this->plugin->mcp_guide->to_document(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped block by block in NPA_MCP_Guide.
		exit;
	}

	/**
	 * Clear the diagnostic events (browser reports and MCP timings). The usage
	 * rows stay — they are the site's history, not diagnostics.
	 *
	 * @return void
	 */
	public function handle_clear_diagnostics() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_clear_diagnostics' );

		$deleted = $this->plugin->store->clear_events();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::SLUG,
					'tab'           => 'status',
					'npa_diag_cleared' => (int) $deleted,
				),
				admin_url( 'admin.php' )
			) . '#npa-diagnostics'
		);
		exit;
	}

	/**
	 * Drop every kept search answer (0.19.0), so the next search of each
	 * question goes back to the agent.
	 *
	 * @return void
	 */
	public function handle_flush_search_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_flush_search_cache' );

		$flushed = $this->plugin->search->flush_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'               => self::SLUG,
					'tab'                => 'status',
					'npa_search_flushed' => (int) $flushed,
				),
				admin_url( 'admin.php' )
			) . '#npa-search-status'
		);
		exit;
	}

	/**
	 * Delete stored transcripts — either everything, or only what has aged past
	 * the retention window. Destructive and irreversible, so it is a POST behind
	 * a capability check and a nonce, never a link.
	 *
	 * @return void
	 */
	public function handle_purge_transcripts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'newtide-public-agent' ) );
		}
		check_admin_referer( 'npa_purge_transcripts' );

		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'expired';

		if ( 'all' === $scope ) {
			$deleted = $this->plugin->store->purge_all_transcripts();
		} else {
			$deleted = $this->plugin->purge_transcripts();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => self::SLUG,
					'tab'        => 'status',
					'npa_purged' => (int) $deleted,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Usage analytics markup: headline stat tiles + a single-series
	 * messages-per-day bar chart (one hue; the title names the series, so no
	 * legend) + a top-agents ranking. Fully escaped at construction.
	 *
	 * @return string
	 */
	public function analytics_html() {
		$store  = $this->plugin->store;
		$series = $store->daily_series( 14 );
		$agg    = $store->aggregates( 50 );

		$total = 0;
		$max   = 0;
		$busy  = '';
		foreach ( $series as $d ) {
			$total += $d['count'];
			if ( $d['count'] > $max ) {
				$max  = $d['count'];
				$busy = $d['date'];
			}
		}

		if ( 0 === $total && 0 === (int) $agg['count'] ) {
			return '<p class="description">' . esc_html__( 'No activity yet. Once your agent starts answering visitors, usage charts appear here.', 'newtide-public-agent' ) . '</p>';
		}

		// --- Stat tiles ------------------------------------------------------
		$err_pct = number_format_i18n( $agg['error_rate'] * 100, 1 );
		$err_ok  = $agg['error_rate'] <= 0.1;
		$tiles   = '<div class="npa-stats">';
		$tiles  .= $this->stat_tile( esc_html__( 'Messages (14 days)', 'newtide-public-agent' ), esc_html( number_format_i18n( $total ) ), '' );
		$tiles  .= $this->stat_tile( esc_html__( 'Error rate (last 50)', 'newtide-public-agent' ), esc_html( $err_pct . '%' ), $err_ok ? 'ok' : 'warn' );
		// A mock-only site has no meaningful latency to report; say so rather than
		// showing a confident "0 ms" that describes the in-process mock.
		$latency_value = $agg['live_count'] > 0
			? esc_html( number_format_i18n( $agg['avg_latency_ms'] ) . ' ms' )
			: esc_html__( 'mock only', 'newtide-public-agent' );
		$tiles        .= $this->stat_tile( esc_html__( 'Avg latency', 'newtide-public-agent' ), $latency_value, '' );
		$tiles  .= '</div>';

		// --- Bar chart (single series → one hue, no legend) ------------------
		$slot    = 34;
		$bar_w   = 18;
		$plot_h  = 120;
		$top     = 12;
		$label_h = 24;
		$days    = count( $series );
		$w       = max( 1, $days ) * $slot;
		$h       = $top + $plot_h + $label_h;
		$scale   = max( 1, $max );
		$base_y  = $top + $plot_h;

		$bars = '';
		foreach ( $series as $i => $d ) {
			$c  = (int) $d['count'];
			$bh = $c > 0 ? max( 3, (int) round( $c / $scale * $plot_h ) ) : 0;
			$x  = $i * $slot + (int) ( ( $slot - $bar_w ) / 2 );
			$y  = $base_y - $bh;
			$dm = gmdate( 'M j', strtotime( $d['date'] ) );
			/* translators: 1: date, 2: message count. */
			$tip = sprintf( _n( '%2$s message on %1$s', '%2$s messages on %1$s', $c, 'newtide-public-agent' ), $dm, number_format_i18n( $c ) );

			if ( $bh > 0 ) {
				$bars .= sprintf(
					'<rect x="%d" y="%d" width="%d" height="%d" rx="4" fill="#0090fc"><title>%s</title></rect>',
					$x,
					$y,
					$bar_w,
					$bh,
					esc_html( $tip )
				);
			} else {
				// Zero day: a faint baseline stub so the day is still legible.
				$bars .= sprintf(
					'<rect x="%d" y="%d" width="%d" height="2" rx="1" fill="#c6dbf3"><title>%s</title></rect>',
					$x,
					$base_y - 2,
					$bar_w,
					esc_html( $tip )
				);
			}

			// Sparse x labels: first, middle, last.
			$mid_i = (int) floor( $days / 2 );
			if ( 0 === $i || $i === $days - 1 || $mid_i === $i ) {
				$bars .= sprintf(
					'<text x="%d" y="%d" text-anchor="middle" font-size="11" fill="#646970">%s</text>',
					$x + (int) ( $bar_w / 2 ),
					$base_y + 16,
					esc_html( $dm )
				);
			}
		}

		$chart  = '<figure class="npa-chart">';
		$chart .= '<figcaption class="npa-chart__title">' . esc_html__( 'Messages per day', 'newtide-public-agent' );
		$chart .= ' <span class="npa-chart__peak">' . esc_html( sprintf( /* translators: %s: number. */ __( 'peak %s', 'newtide-public-agent' ), number_format_i18n( $max ) ) ) . '</span></figcaption>';
		$chart .= sprintf(
			'<svg viewBox="0 0 %d %d" role="img" preserveAspectRatio="xMinYMid meet" class="npa-chart__svg" aria-label="%s">',
			$w,
			$h,
			esc_attr__( 'Messages per day, last 14 days', 'newtide-public-agent' )
		);
		$chart .= sprintf( '<line x1="0" y1="%d" x2="%d" y2="%d" stroke="#e2e4e7" stroke-width="1" />', $base_y, $w, $base_y );
		$chart .= $bars;
		$chart .= '</svg></figure>';

		// --- Top agents ------------------------------------------------------
		$top_html = $this->top_agents_html();

		return $tiles . $chart . $top_html;
	}

	/**
	 * A single stat tile. Status ('ok'|'warn'|'') tints only the value.
	 *
	 * @param string $label Pre-escaped label.
	 * @param string $value Pre-escaped value.
	 * @param string $state '', 'ok', or 'warn'.
	 * @return string
	 */
	private function stat_tile( $label, $value, $state ) {
		$cls = 'npa-stat';
		if ( 'ok' === $state ) {
			$cls .= ' npa-stat--ok';
		} elseif ( 'warn' === $state ) {
			$cls .= ' npa-stat--warn';
		}
		return '<div class="' . esc_attr( $cls ) . '"><div class="npa-stat__value">' . $value . '</div><div class="npa-stat__label">' . $label . '</div></div>';
	}

	/**
	 * A compact "busiest agents" ranking from recent rows (magnitude per agent,
	 * one hue; identity carried by the label beside each bar).
	 *
	 * @return string
	 */
	private function top_agents_html() {
		$rows   = $this->plugin->store->recent( 200 );
		$counts = array();
		foreach ( $rows as $r ) {
			$id = (string) $r['agent_id'];
			if ( '' === $id ) {
				continue;
			}
			$counts[ $id ] = isset( $counts[ $id ] ) ? $counts[ $id ] + 1 : 1;
		}
		if ( empty( $counts ) ) {
			return '';
		}
		arsort( $counts );
		$counts = array_slice( $counts, 0, 5, true );
		$max    = max( $counts );

		$out = '<div class="npa-topagents"><h4 class="npa-topagents__title">' . esc_html__( 'Busiest agents (recent)', 'newtide-public-agent' ) . '</h4>';
		foreach ( $counts as $id => $n ) {
			$pct  = (int) round( $n / max( 1, $max ) * 100 );
			$out .= '<div class="npa-topagents__row">';
			$out .= '<span class="npa-topagents__name" title="' . esc_attr( $id ) . '">' . esc_html( $id ) . '</span>';
			$out .= '<span class="npa-topagents__track"><span class="npa-topagents__bar" style="width:' . esc_attr( (string) $pct ) . '%"></span></span>';
			$out .= '<span class="npa-topagents__count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
			$out .= '</div>';
		}
		$out .= '</div>';
		return $out;
	}

	// Page rendering.

	/**
	 * The active tab slug.
	 *
	 * @return string
	 */
	public function current_tab() {
		// Reading a tab name for display only; nonce not applicable to tab nav.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'home'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_key_exists( $tab, $this->tabs() ) ? $tab : 'home';
	}

	/**
	 * Tab slug => label map.
	 *
	 * @return array<string,string>
	 */
	public function tabs() {
		return array(
			'home'       => __( 'Home', 'newtide-public-agent' ),
			// Agent takes the slot General held: connect it before styling it.
			'agent'      => __( 'Agent', 'newtide-public-agent' ),
			'appearance' => __( 'Appearance', 'newtide-public-agent' ),
			'behavior'   => __( 'Behavior', 'newtide-public-agent' ),
			'search'     => __( 'Search', 'newtide-public-agent' ),
			'knowledge'  => __( 'Site knowledge', 'newtide-public-agent' ),
			'additional' => __( 'Additional Agents', 'newtide-public-agent' ),
			'conversations' => __( 'Conversations', 'newtide-public-agent' ),
			'publishing' => __( 'Publishing', 'newtide-public-agent' ),
			'status'     => __( 'Service Status', 'newtide-public-agent' ),
			'tests'      => __( 'Tests', 'newtide-public-agent' ),
			'whatsnew'   => __( 'What’s new', 'newtide-public-agent' ),
		);
	}

	/**
	 * URL of a given tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public function tab_url( $tab ) {
		return add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Render the settings page shell + active tab.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'newtide-public-agent' ) );
		}

		$tab       = $this->current_tab();
		$npa_admin = $this;
		$settings  = $this->plugin->settings;

		echo '<div class="wrap npa-wrap">';

		// Branded header — the NewTide wordmark (inline, recolorable) + product name.
		echo '<div class="npa-brand-header">';
		echo '<span class="npa-brand-logo-wrap">';
		require NPA_PLUGIN_DIR . 'admin/views/brand-logo.php';
		echo '</span>';
		echo '<span class="npa-brand-sep" aria-hidden="true"></span>';
		echo '<h1 class="npa-brand-title">' . esc_html__( 'Public Agent', 'newtide-public-agent' ) . '</h1>';
		echo '<span class="npa-brand-tagline">' . esc_html__( 'The Tide that Lifts All Boats', 'newtide-public-agent' ) . '</span>';
		echo '</div>';

		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $this->tabs() as $slug => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( $this->tab_url( $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</h2>';

		$view = NPA_PLUGIN_DIR . 'admin/views/tab-' . $tab . '.php';
		if ( is_readable( $view ) ) {
			require $view;
		}

		echo '</div>';
	}

	/**
	 * Render a tab's intro "hero" — a brand-tinted icon, the page title, and a
	 * one-line description of what the tab is for. Gives each page an identity
	 * beyond the stock WordPress form.
	 *
	 * @param string $icon  Dashicon slug (e.g. "dashicons-format-chat").
	 * @param string $title Tab title.
	 * @param string $desc  One-line description.
	 * @return void
	 */
	public function tab_intro( $icon, $title, $desc ) {
		printf(
			'<div class="npa-tab-intro"><span class="npa-tab-intro__icon dashicons %s" aria-hidden="true"></span><div><h2 class="npa-tab-intro__title">%s</h2><p class="npa-tab-intro__desc">%s</p></div></div>',
			esc_attr( $icon ),
			esc_html( $title ),
			esc_html( $desc )
		);
	}

	/**
	 * Open a settings "card" — a white panel with a brand-accent header. Pair
	 * with card_close(). Keeps related fields visually grouped.
	 *
	 * @param string $title Card title.
	 * @param string $desc  Optional sub-line.
	 * @return void
	 */
	public function card_open( $title, $desc = '' ) {
		echo '<div class="npa-card"><div class="npa-card__head">';
		echo '<h3 class="npa-card__title">' . esc_html( $title ) . '</h3>';
		if ( '' !== $desc ) {
			echo '<p class="npa-card__desc">' . esc_html( $desc ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Close a card opened with card_open().
	 *
	 * @return void
	 */
	public function card_close() {
		echo '</div>';
	}

	/**
	 * A hidden field marking which keys the current form is responsible for
	 * (see NPA_Settings::sanitize()).
	 *
	 * @param string[] $keys Setting keys on this form.
	 * @return void
	 */
	public function present_fields( array $keys ) {
		foreach ( $keys as $key ) {
			printf(
				'<input type="hidden" name="%s[_present][]" value="%s" />',
				esc_attr( NPA_Settings::OPTION ),
				esc_attr( $key )
			);
		}
	}

	/**
	 * Published agents for the picker; empty array if the gateway can't list
	 * them (no endpoint, bad credential) so the UI degrades to manual entry.
	 *
	 * @return NPA_Gateway_Agent[]
	 */
	public function available_agents() {
		try {
			return $this->plugin->gateway_client()->list_agents();
		} catch ( NPA_Gateway_Exception $e ) {
			return array();
		}
	}

	/**
	 * HTML for the Service Status roll-up (reused by the tab and, later, notices).
	 *
	 * @return string
	 */
	public function status_html() {
		$rows = $this->plugin->service_status->collect();
		$out  = '<table class="npa-status widefat striped"><tbody>';
		foreach ( $rows as $row ) {
			$ok    = ! empty( $row['ok'] );
			$pill  = $ok ? 'npa-pill--ok' : 'npa-pill--warn';
			$label = $ok ? __( 'OK', 'newtide-public-agent' ) : __( 'Attention', 'newtide-public-agent' );
			$out  .= '<tr>';
			$out  .= '<th scope="row">' . esc_html( $row['label'] ) . '</th>';
			$out  .= '<td><span class="npa-pill ' . esc_attr( $pill ) . '">' . esc_html( $label ) . '</span></td>';
			$out  .= '<td>' . esc_html( isset( $row['message'] ) ? $row['message'] : '' ) . '</td>';
			$out  .= '</tr>';
		}
		$out .= '</tbody></table>';
		return $out;
	}

	/**
	 * HTML for a test-battery snapshot (reused by the tab and the AJAX action).
	 *
	 * @param array|null $snapshot Snapshot from NPA_Test_Runner.
	 * @return string
	 */
	public function results_html( $snapshot ) {
		if ( empty( $snapshot ) || empty( $snapshot['suites'] ) ) {
			return '<p>' . esc_html__( 'No test results yet. Click “Run tests”.', 'newtide-public-agent' ) . '</p>';
		}

		/*
		 * Everything runs and everything counts, but the two halves answer
		 * different questions. A site owner debugging a chat wants the suites
		 * that describe THEIR setup — can this site reach the agent, does the
		 * widget render, is the key kept out of the page. The rest is the plugin
		 * proving its own internals, which is worth having and worth not leading
		 * with: twenty-one sanitiser assertions bury the one line that says the
		 * agent is unreachable.
		 */
		$mine  = array();
		$inner = array();

		foreach ( $snapshot['suites'] as $suite ) {
			if ( isset( $suite['audience'] ) && 'user' === $suite['audience'] ) {
				$mine[] = $suite;
			} else {
				$inner[] = $suite;
			}
		}

		// A snapshot taken before suites declared an audience has none at all.
		if ( empty( $mine ) ) {
			$mine  = $inner;
			$inner = array();
		}

		$failed = (int) $snapshot['total'] - (int) $snapshot['passed'];

		$out = sprintf(
			'<p class="npa-tests-summary">%s</p>',
			esc_html(
				$failed > 0
					? sprintf(
						/* translators: 1: failed checks, 2: total checks. */
						_n( '%1$d of %2$d checks failed.', '%1$d of %2$d checks failed.', $failed, 'newtide-public-agent' ),
						$failed,
						(int) $snapshot['total']
					)
					: sprintf(
						/* translators: %d: total checks. */
						__( 'All %d checks passed.', 'newtide-public-agent' ),
						(int) $snapshot['total']
					)
			)
		);

		foreach ( $mine as $suite ) {
			$out .= $this->suite_html( $suite );
		}

		if ( ! empty( $inner ) ) {
			$inner_pass  = 0;
			$inner_total = 0;
			foreach ( $inner as $suite ) {
				$inner_pass  += (int) $suite['passed'];
				$inner_total += (int) $suite['total'];
			}

			$out .= '<details class="npa-suite-group">';
			$out .= '<summary>' . esc_html(
				sprintf(
					/* translators: 1: passed checks, 2: total checks. */
					__( 'Internal checks — the plugin testing itself (%1$d/%2$d)', 'newtide-public-agent' ),
					$inner_pass,
					$inner_total
				)
			) . '</summary>';
			$out .= '<p class="description">' . esc_html__( 'These prove the plugin’s own logic against fixtures. They say nothing about your agent or your site, and are here for completeness.', 'newtide-public-agent' ) . '</p>';

			foreach ( $inner as $suite ) {
				$out .= $this->suite_html( $suite );
			}

			$out .= '</details>';
		}

		return $out;
	}

	/**
	 * One suite's results block.
	 *
	 * @param array $suite Suite results from the snapshot.
	 * @return string
	 */
	private function suite_html( $suite ) {
		$all_pass = (int) $suite['passed'] === (int) $suite['total'];
		$pill     = $all_pass ? 'npa-pill--ok' : 'npa-pill--warn';

		$out  = '<div class="npa-suite">';
		$out .= '<h3>' . esc_html( $suite['label'] );
		$out .= ' <span class="npa-pill ' . esc_attr( $pill ) . '">' . esc_html( $suite['passed'] . '/' . $suite['total'] ) . '</span></h3>';
		$out .= '<p class="description">' . esc_html( $suite['why'] ) . '</p>';
		$out .= '<ul class="npa-checks">';

		foreach ( $suite['checks'] as $check ) {
			$pass  = ! empty( $check['pass'] );
			$mark  = $pass ? '✓' : '✕';
			$class = $pass ? 'npa-check--pass' : 'npa-check--fail';
			$out  .= '<li class="' . esc_attr( $class ) . '"><span class="npa-check-mark">' . esc_html( $mark ) . '</span> ' . esc_html( $check['label'] ) . '</li>';
		}

		$out .= '</ul></div>';

		return $out;
	}

	// AJAX actions (capability + nonce on both).

	/**
	 * Run a gateway health check and report the result.
	 *
	 * @return void
	 */
	/**
	 * What can actually be checked from the server in Embed mode: that a
	 * publishable key is set, and that this site can fetch the loader script
	 * from the configured platform.
	 *
	 * Deliberately does NOT claim the widget is working. The key is validated in
	 * the visitor's browser against the request Origin, which a server-side call
	 * cannot reproduce — so a pass here means "the plumbing is right", and the
	 * message says so rather than implying a live agent.
	 *
	 * @return array { ok:bool, message:string, latency:int }
	 */
	private function check_embed_loader() {
		$s        = $this->plugin->settings;
		$platform = $s->get_platform_url();

		if ( '' === trim( (string) $s->get_public_key() ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'No publishable key set. Paste the pk_ key from RisingTide above.', 'newtide-public-agent' ),
				'latency' => 0,
			);
		}

		if ( '' === trim( (string) $platform ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'No platform URL set.', 'newtide-public-agent' ),
				'latency' => 0,
			);
		}

		$url   = trailingslashit( $platform ) . 'agent-embed.js';
		$start = microtime( true );

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => defined( 'NPA_HTTP_TIMEOUT' ) ? (int) NPA_HTTP_TIMEOUT : 15,
			)
		);

		$latency = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				/* translators: %s: the loader URL that could not be reached. */
				'message' => sprintf( __( 'Could not reach %s from this server. Check the platform URL.', 'newtide-public-agent' ), $url ),
				'latency' => $latency,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 200 || $code >= 300 ) {
			return array(
				'ok'      => false,
				/* translators: 1: HTTP status code, 2: the loader URL. */
				'message' => sprintf( __( 'The platform returned HTTP %1$d for %2$s. Check the platform URL — UAT and production are different hosts.', 'newtide-public-agent' ), $code, $url ),
				'latency' => $latency,
			);
		}

		return array(
			'ok'      => true,
			/* translators: %s: the platform host serving the widget loader. */
			'message' => sprintf(
				__( 'Widget loader reachable at %s, and a publishable key is set. Your key itself is checked in the visitor’s browser against the allowed-origins list, which cannot be verified from here — open a page on the live site to confirm the agent answers.', 'newtide-public-agent' ),
				(string) wp_parse_url( $url, PHP_URL_HOST )
			),
			'latency' => $latency,
		);
	}

	/**
	 * The request-body shapes the conversation probe tries, in order.
	 *
	 * The API is undocumented and its own embed client sends `{message}` alone,
	 * so the question is whether the server supports threading that the client
	 * simply never uses. Each entry builds the body for one turn; the probe runs
	 * two turns per shape and looks for a token planted in the first.
	 *
	 * @return array<string,array{label:string,build:callable}>
	 */
	private function conversation_probe_shapes() {
		$thread = 'npa-probe-' . wp_generate_uuid4();

		return array(
			'baseline'        => array(
				'label' => __( 'message only (what the embed widget sends)', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
					return array( 'message' => $message );
				},
			),
			'chat_id'         => array(
				'label' => __( 'message + chatId', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) use ( $thread ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
					return array(
						'message' => $message,
						'chatId'  => $thread,
					);
				},
			),
			'conversation_id' => array(
				'label' => __( 'message + conversationId', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) use ( $thread ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
					return array(
						'message'        => $message,
						'conversationId' => $thread,
					);
				},
			),
			'session_id'      => array(
				'label' => __( 'message + sessionId', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) use ( $thread ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
					return array(
						'message'   => $message,
						'sessionId' => $thread,
					);
				},
			),
			'history'         => array(
				'label' => __( 'message + history[]', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) {
					return array(
						'message' => $message,
						'history' => $prior,
					);
				},
			),
			'messages'        => array(
				'label' => __( 'message + messages[]', 'newtide-public-agent' ),
				'build' => static function ( $message, $prior ) {
					return array(
						'message'  => $message,
						'messages' => $prior,
					);
				},
			),
		);
	}

	/**
	 * Run one shape of the conversation probe: plant a token, then ask for it
	 * back, and report whether the second turn knew.
	 *
	 * One shape per request on purpose. Each turn is a real call to a live agent
	 * and can take seconds; doing all six in one request invites a PHP timeout
	 * halfway through and no result at all.
	 *
	 * @return void
	 */
	public function ajax_probe_conversation() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'newtide-public-agent' ) ), 403 );
		}

		$s = $this->plugin->settings;
		if ( ! $s->public_api_available() ) {
			wp_send_json_error( array( 'message' => __( 'Needs a publishable key and platform URL.', 'newtide-public-agent' ) ), 400 );
		}

		$shapes = $this->conversation_probe_shapes();
		$key    = isset( $_POST['shape'] ) ? sanitize_key( wp_unslash( $_POST['shape'] ) ) : '';

		if ( ! isset( $shapes[ $key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown probe shape.', 'newtide-public-agent' ) ), 400 );
		}

		$shape  = $shapes[ $key ];
		$build  = $shape['build'];
		$client = new NPA_Gateway_Client_Public( $s->get_public_api_base_url(), $s->get_public_key() );

		// A token the agent cannot possibly know or infer. A topical follow-up
		// would be answerable from its knowledge base with no memory at all.
		$token = 'NT' . wp_rand( 100000, 999999 );

		$first_msg = sprintf(
			/* translators: %s: a random token the agent is asked to remember. */
			__( 'Please remember this reference code for later in our conversation: %s. Reply with just OK.', 'newtide-public-agent' ),
			$token
		);

		$turn1 = $client->probe_chat( call_user_func( $build, $first_msg, array() ) );

		if ( ! $turn1['ok'] ) {
			wp_send_json_success(
				array(
					'shape'    => $key,
					'label'    => $shape['label'],
					'retained' => false,
					'status'   => 'error',
					'detail'   => sprintf(
						/* translators: %s: error detail from the API. */
						__( 'First turn failed: %s', 'newtide-public-agent' ),
						$turn1['note']
					),
				)
			);
		}

		$second_msg = __( 'What reference code did I just ask you to remember? Reply with the code only.', 'newtide-public-agent' );

		$prior = array(
			array(
				'role'    => 'user',
				'content' => $first_msg,
			),
			array(
				'role'    => 'assistant',
				'content' => $turn1['text'],
			),
		);

		$turn2 = $client->probe_chat( call_user_func( $build, $second_msg, $prior ) );

		if ( ! $turn2['ok'] ) {
			wp_send_json_success(
				array(
					'shape'    => $key,
					'label'    => $shape['label'],
					'retained' => false,
					'status'   => 'error',
					'detail'   => sprintf(
						/* translators: %s: error detail from the API. */
						__( 'Second turn failed: %s', 'newtide-public-agent' ),
						$turn2['note']
					),
				)
			);
		}

		$retained = false !== stripos( $turn2['text'], $token );

		wp_send_json_success(
			array(
				'shape'    => $key,
				'label'    => $shape['label'],
				'retained' => $retained,
				'status'   => $retained ? 'retained' : 'forgotten',
				'detail'   => sprintf(
					/* translators: 1: the planted token, 2: the agent's reply, trimmed. */
					__( 'Planted %1$s — replied: “%2$s”', 'newtide-public-agent' ),
					$token,
					wp_trim_words( $turn2['text'], 24, '…' )
				),
			)
		);
	}

	/**
	 * After a refusal, find the address-and-origin pair the key does accept.
	 *
	 * A 401 has three ordinary causes that look identical from here: a wrong
	 * key, an origin spelled differently from the one on the key's list, and a
	 * key issued in the other environment. The last is the cruellest, because
	 * the two endpoint addresses differ by four characters and the default is
	 * production. Trying the combinations names the cause instead of leaving
	 * someone to guess between them.
	 *
	 * Origins come from home_url() and endpoints from a fixed list, so this
	 * reports how to reach an agent the caller already has; it does not search.
	 * It stops at the first success.
	 *
	 * @param NPA_Settings $s Settings.
	 * @return array{base:string,origin:string}|null The working pair, or null.
	 */
	private function find_working_setup( NPA_Settings $s ) {
		$key = $s->get_agent_api_key();

		if ( '' === trim( (string) $key ) ) {
			return null;
		}

		$base_configured   = $s->get_agent_api_base_url();
		$origin_configured = $s->get_agent_api_origin();

		$bases = array_values(
			array_unique(
				array_merge( array( $base_configured ), NPA_Gateway_Client_Agent_Api::known_base_urls() )
			)
		);

		$origins = array_values(
			array_unique(
				array_merge(
					array( $origin_configured ),
					NPA_Gateway_Client_Agent_Api::origin_candidates( home_url() )
				)
			)
		);

		foreach ( $bases as $base ) {
			foreach ( $origins as $origin ) {
				// Already tried by the caller.
				if ( $base === $base_configured && $origin === $origin_configured ) {
					continue;
				}

				$health = ( new NPA_Gateway_Client_Agent_Api( $base, $key, $origin ) )->health_check();

				if ( $health->ok ) {
					return array(
						'base'   => $base,
						'origin' => $origin,
					);
				}
			}
		}

		return null;
	}

	/**
	 * Return what the API says about the agent this key resolves to.
	 *
	 * Diagnostic. When one agent answers and another returns "Internal error."
	 * under identical key handling, the difference is in the agent, and this is
	 * the only view of it reachable from WordPress. Comparing a working agent's
	 * payload against a failing one's is faster than guessing which of published
	 * state, permissions or tooling differs.
	 *
	 * @return void
	 */
	public function ajax_agent_info() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'newtide-public-agent' ) ), 403 );
		}

		$s = $this->plugin->settings;
		if ( ! $s->public_api_available() ) {
			wp_send_json_error( array( 'message' => __( 'Needs a publishable key and platform URL.', 'newtide-public-agent' ) ), 400 );
		}

		$client = new NPA_Gateway_Client_Public( $s->get_public_api_base_url(), $s->get_public_key() );
		$info   = $client->agent_info_raw();

		if ( ! $info['ok'] ) {
			wp_send_json_error(
				array(
					'message' => '' !== $info['note'] ? $info['note'] : sprintf( 'HTTP %d', $info['code'] ),
				),
				400
			);
		}

		/*
		 * Name the key that produced this. The output is meant to be compared
		 * between agents, and two runs are indistinguishable without it — a
		 * comparison was already drawn between two payloads that turned out to be
		 * the same agent twice, because the key had not actually been swapped.
		 * A prefix is enough to tell keys apart, and the key is publishable
		 * anyway.
		 */
		$key    = (string) $s->get_public_key();
		$masked = strlen( $key ) > 10 ? substr( $key, 0, 10 ) . '…' : $key;

		wp_send_json_success(
			array(
				'host' => (string) wp_parse_url( $s->get_public_api_base_url(), PHP_URL_HOST ),
				'key'  => $masked,
				'name' => isset( $info['payload']['data']['agentName'] ) ? (string) $info['payload']['data']['agentName'] : '',
				'json' => null !== $info['payload']
					? wp_json_encode( $info['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
					: $info['raw'],
			)
		);
	}

	public function ajax_test_connection() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'newtide-public-agent' ) ), 403 );
		}

		/*
		 * Embed mode does not use the gateway at all — the browser talks to the
		 * platform directly. Health-checking the gateway here reported on a
		 * subsystem the site is not using, and on an Embed site with no gateway
		 * configured that meant checking the built-in mock and calling it
		 * "Connected", which reads as confirmation that the widget is live.
		 * Test what the active mode actually depends on instead.
		 */
		if ( 'embed' === $this->plugin->settings->get_mode() ) {
			wp_send_json_success( $this->check_embed_loader() );
		}

		if ( 'api' === $this->plugin->settings->get_mode() ) {
			$s = $this->plugin->settings;

			if ( ! $s->is_agent_api_configured() ) {
				wp_send_json_success(
					array(
						'ok'      => false,
						'message' => __( 'Set the Agent API key above.', 'newtide-public-agent' ),
						'latency' => 0,
					)
				);
			}

			$configured = $s->get_agent_api_origin();
			$client     = new NPA_Gateway_Client_Agent_Api( $s->get_agent_api_base_url(), $s->get_agent_api_key(), $configured );
			$health     = $client->health_check();

			/*
			 * A refusal cannot say whether the key is wrong or the origin is, and
			 * the origin is the half a site owner can be wrong about without any
			 * way to tell: the match is exact, so www and the bare host, http and
			 * https are four different origins. Rather than have someone change
			 * the field and press this button four times, try the variants here
			 * and name the one that works. Only on a refusal, and only for the
			 * site's own host — this finds a spelling, it does not search for
			 * someone else's origin.
			 */
			if ( ! $health->ok && false !== stripos( $health->message, 'allowed origins' ) ) {
				$found = $this->find_working_setup( $s );

				if ( null !== $found ) {
					$base_wrong   = $found['base'] !== $s->get_agent_api_base_url();
					$origin_wrong = $found['origin'] !== $configured;

					if ( $base_wrong && $origin_wrong ) {
						$message = sprintf(
							/* translators: 1: the API address that worked, 2: the origin that worked. */
							__( 'The key is good, but not for this address. It connected at %1$s announcing %2$s. Set the Agent API address to %1$s and the Announced origin to %2$s, then save.', 'newtide-public-agent' ),
							$found['base'],
							$found['origin']
						);
					} elseif ( $base_wrong ) {
						$message = sprintf(
							/* translators: 1: the API address that worked, 2: the address currently set. */
							__( 'The key is good, but it belongs to a different environment. It connected at %1$s, and this site is set to %2$s. Change the Agent API address to %1$s and save.', 'newtide-public-agent' ),
							$found['base'],
							$s->get_agent_api_base_url()
						);
					} else {
						$message = sprintf(
							/* translators: 1: the origin that worked, 2: the origin currently announced. */
							__( 'The key works, but not with the address this site announces. It connected announcing %1$s, and this site announces %2$s. Put %1$s in the Announced origin field above and save.', 'newtide-public-agent' ),
							$found['origin'],
							$configured
						);
					}

					wp_send_json_success(
						array(
							'ok'      => false,
							'message' => $message,
							'latency' => (int) $health->latency_ms,
						)
					);
				}
			}

			wp_send_json_success(
				array(
					'ok'      => (bool) $health->ok,
					'message' => $health->message,
					'latency' => (int) $health->latency_ms,
				)
			);
		}

		$health = $this->plugin->gateway_client()->health_check();

		if ( $health->ok ) {
			$this->plugin->service_status->record_success( 'gateway' );
		} else {
			$this->plugin->service_status->record_failure( 'gateway' );
		}

		$this->plugin->logger->log(
			array(
				'agent_id'   => $this->plugin->settings->get_agent_id(),
				'latency_ms' => $health->latency_ms,
				'status'     => $health->ok ? 200 : 0,
				'note'       => 'health_check',
			)
		);

		/*
		 * Say so when the reply came from the mock. Without a gateway URL,
		 * credential and agent, gateway_client() falls back to the in-process
		 * mock, which answers "Connected" — indistinguishable from a live
		 * gateway unless the message admits which one replied.
		 */
		$is_mock = $this->plugin->gateway_client() instanceof NPA_Gateway_Client_Mock;
		$message = $is_mock
			? sprintf(
				/* translators: %s: the health message from the mock client. */
				__( 'Built-in mock replied: %s — no gateway is configured, so this did not reach a real service.', 'newtide-public-agent' ),
				$health->message
			)
			: $health->message;

		wp_send_json_success(
			array(
				'ok'      => (bool) $health->ok && ! $is_mock,
				'message' => $message,
				'latency' => (int) $health->latency_ms,
			)
		);
	}

	/**
	 * Run the test battery and return rendered results.
	 *
	 * @return void
	 */
	public function ajax_run_tests() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'newtide-public-agent' ) ), 403 );
		}

		/*
		 * The battery dispatches REST requests and writes to two tables, so give
		 * it room: a run cut short by the default time limit returns a truncated
		 * body, which reaches the browser as "Request failed" and says nothing.
		 */
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- disabled on some hosts.
		}

		/*
		 * Anything a suite prints — a notice, a stray warning — lands in the
		 * middle of the JSON and makes the whole response unparseable. Capture it
		 * and report it as a finding rather than letting it corrupt the reply.
		 */
		ob_start();

		try {
			$snapshot = $this->plugin->test_runner->run_all();
		} catch ( Throwable $e ) {
			$stray = ob_get_clean();

			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: 1: error message, 2: file, 3: line. */
						__( 'A test stopped the run: %1$s (%2$s line %3$d)', 'newtide-public-agent' ),
						$e->getMessage(),
						basename( $e->getFile() ),
						(int) $e->getLine()
					),
					'stray'   => trim( (string) $stray ),
				),
				500
			);
		}

		$stray = trim( (string) ob_get_clean() );

		wp_send_json_success(
			array(
				'passed' => (int) $snapshot['passed'],
				'total'  => (int) $snapshot['total'],
				'html'   => $this->results_html( $snapshot ),
				'notice' => '' !== $stray
					? sprintf(
						/* translators: %s: unexpected output produced during the run. */
						__( 'PHP produced output during the run, which would otherwise have broken this response: %s', 'newtide-public-agent' ),
						mb_substr( $stray, 0, 500 )
					)
					: '',
			)
		);
	}
}
