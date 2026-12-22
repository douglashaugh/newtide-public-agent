<?php
/**
 * Same-origin REST proxy: the browser widget POSTs here, PHP relays to the
 * gateway server-side (credential never leaves the server), and a sanitized
 * envelope comes back.
 *
 * The route has a NON-EMPTY permission_callback (verifies the wp_rest nonce)
 * — public visitors may chat, but the nonce ties each call to a page load and
 * enables the courtesy throttle. Raw gateway errors never reach the visitor.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class NPA_Rest
 */
class NPA_Rest {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NS = 'npa/v1';

	/**
	 * Max message length accepted (characters).
	 *
	 * @var int
	 */
	const MAX_MESSAGE = 4000;

	/**
	 * Courtesy throttle: max requests per IP per window.
	 *
	 * @var int
	 */
	const RATE_MAX = 30;

	/**
	 * Courtesy throttle window, seconds.
	 *
	 * @var int
	 */
	const RATE_WINDOW = 60;

	/**
	 * Plugin instance.
	 *
	 * @var NPA_Plugin
	 */
	private $plugin;

	/**
	 * Where a streamed reply goes; replaced by the test battery.
	 *
	 * @var NPA_Stream|null
	 */
	private $stream_to = null;

	/**
	 * The search this request is answering, while handle_message() runs in
	 * search mode (see handle_search()); null for an ordinary chat message.
	 *
	 * @var array{query:string}|null
	 */
	private $search = null;

	/**
	 * Send the next streamed reply here instead of to the browser.
	 *
	 * For the test battery: a capture-mode NPA_Stream collects the frames and
	 * does not exit. Null restores normal behaviour.
	 *
	 * @param NPA_Stream|null $stream Stream.
	 * @return void
	 */
	public function stream_to( $stream ) {
		$this->stream_to = $stream;
	}

	/**
	 * Constructor.
	 *
	 * @param NPA_Plugin $plugin Plugin instance.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register the REST routes.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the /message route.
	 *
	 * @return void
	 */
	public function register_routes() {
		$this->register_feedback_route();
		$this->register_search_routes();

		register_rest_route(
			self::NS,
			'/message',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_message' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'message'         => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'conversation_id' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'agent_id'        => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'agent_token'     => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'new_conversation' => array(
						'type' => 'boolean',
					),
					'turn_id'         => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'previous_turn'   => array(
						'type' => 'object',
					),
					'stream'          => array(
						'type' => 'boolean',
					),
				),
			)
		);

		/*
		 * What the browser saw of a turn. Same nonce as /message, and it can
		 * only describe a turn, never create one — see
		 * NPA_Diagnostics::record_client().
		 */
		register_rest_route(
			self::NS,
			'/report',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_report' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'turn_id'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'kind'       => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => NPA_Diagnostics::CLIENT_KINDS,
					),
					'status'     => array(
						'type' => 'integer',
					),
					'elapsed_ms' => array(
						'type' => 'integer',
					),
				),
			)
		);
	}

	/**
	 * The /search routes (0.19.0): a question from the site's search box, and
	 * an administrator saving a good answer as a page.
	 *
	 * @return void
	 */
	private function register_search_routes() {
		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_search' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'q'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'turn_id' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'stream'  => array(
						'type' => 'boolean',
					),
					'refresh' => array(
						'type' => 'boolean',
					),
					'waiting' => array(
						'type' => 'boolean',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/search/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_search_save' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'q'         => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'reply'     => array(
						'type' => 'string',
					),
					'sources'   => array(
						'type' => 'array',
					),
					'followups' => array(
						'type' => 'array',
					),
				),
			)
		);
	}

	/**
	 * Permission callback for administrator-only routes: the nonce, and the
	 * capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function check_admin_permission( $request ) {
		$nonce = $this->check_permission( $request );
		if ( true !== $nonce ) {
			return $nonce;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'npa_forbidden',
				__( 'Only an administrator can do this.', 'newtide-public-agent' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * POST /search: answer a question from the site's search box.
	 *
	 * A published answer wins, then a kept one; otherwise the question goes
	 * through handle_message() in search mode, which briefs the agent, lifts
	 * the sources and follow-ups out of the reply, keeps it and logs it. The
	 * same throttle, budget, diagnostics and feedback as a chat turn apply.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|null Null only after a captured stream.
	 */
	public function handle_search( $request ) {
		$search = $this->plugin->search;

		if ( ! $search->enabled() ) {
			return $this->error_response( 'search_off', __( 'Agent search is not available on this site.', 'newtide-public-agent' ), 404 );
		}

		$query = NPA_Search::clean_query( (string) $request->get_param( 'q' ) );
		if ( '' === $query ) {
			return $this->error_response( 'empty_query', __( 'Please type a question.', 'newtide-public-agent' ), 400 );
		}

		if ( ! $this->throttle_ok() ) {
			return $this->error_response( 'rate_limited', self::friendly_message( 'rate_limited' ), 429 );
		}

		$turn_id = (string) $request->get_param( 'turn_id' );
		if ( ! NPA_Diagnostics::is_valid_turn_id( $turn_id ) ) {
			$turn_id = NPA_Diagnostics::new_turn_id();
		}

		/*
		 * Search answers on arrival, so a crawler that follows an example
		 * question would cost an agent turn (0.19.3). It still gets a published
		 * or kept answer, uncounted; it just cannot ask the agent. A turn id
		 * already used gives away a crawler that does not say it is one: a
		 * browser never makes the same random id twice, but one with a fixed
		 * random seed makes it on every page.
		 */
		$crawler = self::is_crawler( (string) $request->get_header( 'user_agent' ) )
			|| null !== $this->plugin->store->find_by_turn( $turn_id );

		// A page the site owner published for this question answers it.
		$published = $search->published_answer( $query );
		if ( null !== $published ) {
			$published['turn_id'] = $turn_id;
			if ( $crawler ) {
				return new WP_REST_Response( $published, 200 );
			}
			$search->record( $turn_id, 'published', 0, $query );
			return new WP_REST_Response( $search->own_conversation( $published, $query ), 200 );
		}

		/*
		 * A kept answer, unless an administrator asked for a fresh one. The
		 * kept payload carries the turn the agent answered, so a rating lands
		 * on that turn.
		 */
		$refresh = $request->get_param( 'refresh' ) && current_user_can( 'manage_options' );
		if ( ! $refresh ) {
			$cached = $search->cache_get( $query );
			if ( null !== $cached ) {
				if ( $crawler ) {
					return new WP_REST_Response( $cached, 200 );
				}
				$search->record( $turn_id, 'cached', 0, $query );
				return new WP_REST_Response( $search->own_conversation( $cached, $query ), 200 );
			}
		}

		if ( $crawler ) {
			$search->record( $turn_id, 'crawler', 0, '' );
			return $this->error_response( 'automated_visit', __( 'This looks like an automated visit, so the question was not sent to the agent.', 'newtide-public-agent' ), 403 );
		}

		/*
		 * The results page is open but nobody has been seen on it (0.19.7).
		 * Most such visits are crawlers with an ordinary browser's name,
		 * following an example question. The page asks again, under the same
		 * turn id, at the first sign of a person.
		 */
		if ( $request->get_param( 'waiting' ) ) {
			$search->record( $turn_id, 'waiting', 0, '' );
			return new WP_REST_Response(
				array(
					'waiting' => true,
					'turn_id' => $turn_id,
				),
				200
			);
		}

		$request->set_param( 'message', $query );
		$request->set_param( 'turn_id', $turn_id );
		$request->set_param( 'new_conversation', true );
		$request->set_param( 'conversation_id', '' );
		$request->set_param( 'agent_id', '' );
		$request->set_param( 'agent_token', '' );
		$request->set_param( 'previous_turn', null );
		$request->set_param(
			'context',
			array(
				'page_url'   => $search->results_url( $query ),
				/* translators: %s: the search query. */
				'page_title' => sprintf( __( 'Search: %s', 'newtide-public-agent' ), $query ),
			)
		);

		$this->search = array( 'query' => $query );

		try {
			return $this->handle_message( $request );
		} finally {
			$this->search = null;
		}
	}

	/**
	 * Whether a user agent names a crawler or an automated browser (0.19.3).
	 *
	 * Only what the visitor says about itself: this saves agent turns, it is
	 * not a defense. A missing user agent is not taken as a crawler.
	 *
	 * @param string $user_agent User-Agent header.
	 * @return bool
	 */
	public static function is_crawler( $user_agent ) {
		// "Cubot" is a phone maker.
		$match = 1 === preg_match( '/(?<!cu)bot|crawl|spider|slurp|headless|lighthouse|inspectiontool|mediapartners|facebookexternalhit|bingpreview/i', (string) $user_agent );

		/**
		 * Filter whether a search comes from a crawler, which is never sent to the agent.
		 *
		 * @param bool   $match      Whether the user agent names one.
		 * @param string $user_agent The User-Agent header.
		 */
		return (bool) apply_filters( 'npa_is_crawler', $match, (string) $user_agent );
	}

	/**
	 * POST /search/save: keep an answer as a draft page (administrators).
	 *
	 * The kept answer for the question is used when there is one, since it is
	 * what the agent actually said; the posted reply is the fallback for an
	 * answer the cache no longer holds.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_search_save( $request ) {
		$search = $this->plugin->search;

		if ( ! $this->plugin->settings->get( 'search_saved_answers', true ) ) {
			return $this->error_response( 'saving_off', __( 'Published answers are switched off on this site.', 'newtide-public-agent' ), 404 );
		}

		$query = NPA_Search::clean_query( (string) $request->get_param( 'q' ) );
		if ( '' === $query ) {
			return $this->error_response( 'empty_query', __( 'Please type a question.', 'newtide-public-agent' ), 400 );
		}

		$cached    = $search->cache_get( $query );
		$reply     = null !== $cached ? (string) $cached['reply'] : (string) $request->get_param( 'reply' );
		$sources   = null !== $cached ? (array) $cached['sources'] : array();
		$followups = null !== $cached ? (array) $cached['followups'] : array();

		// Control characters out; the Markdown is rendered through NPA_Markdown when shown.
		$reply = trim( (string) preg_replace( '/[^\P{C}\n\t]/u', '', $reply ) );
		if ( '' === $reply ) {
			return $this->error_response( 'nothing_to_save', __( 'There is no answer to save for that question.', 'newtide-public-agent' ), 400 );
		}

		$id = $search->save_answer( $query, $reply, $sources, $followups );
		if ( 0 === $id ) {
			return $this->error_response( 'save_failed', __( 'The answer could not be saved.', 'newtide-public-agent' ), 500 );
		}

		return new WP_REST_Response(
			array(
				'id'       => $id,
				'status'   => 'draft',
				'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			),
			200
		);
	}

	/**
	 * Record a failure the browser saw.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_report( $request ) {
		if ( ! $this->throttle_ok() ) {
			return $this->error_response( 'rate_limited', self::friendly_message( 'rate_limited' ), 429 );
		}

		$result = $this->plugin->diagnostics->record_client(
			array(
				'turn_id'    => (string) $request->get_param( 'turn_id' ),
				'kind'       => (string) $request->get_param( 'kind' ),
				'status'     => (int) $request->get_param( 'status' ),
				'elapsed_ms' => (int) $request->get_param( 'elapsed_ms' ),
			)
		);

		return new WP_REST_Response( array( 'recorded' => '' !== $result ), '' !== $result ? 200 : 400 );
	}

	/**
	 * The /feedback route: a visitor's rating of one reply (0.18.0).
	 *
	 * @return void
	 */
	private function register_feedback_route() {
		register_rest_route(
			self::NS,
			'/feedback',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_feedback' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'turn_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'rating'  => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'comment' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * POST /feedback: thumbs up or down on a reply, with optional words.
	 *
	 * Same nonce as /message. It can only annotate a turn this site answered
	 * (NPA_Diagnostics::record_rating), so it writes nothing on its own.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_feedback( $request ) {
		if ( ! $this->plugin->settings->get( 'feedback', true ) ) {
			return $this->error_response( 'feedback_off', __( 'Feedback is switched off on this site.', 'newtide-public-agent' ), 404 );
		}
		if ( ! $this->throttle_ok() ) {
			return $this->error_response( 'rate_limited', self::friendly_message( 'rate_limited' ), 429 );
		}

		$rating = strtolower( (string) $request->get_param( 'rating' ) );
		$result = $this->plugin->diagnostics->record_rating(
			(string) $request->get_param( 'turn_id' ),
			$rating,
			(string) $request->get_param( 'comment' )
		);

		if ( '' === $result ) {
			return new WP_REST_Response( array( 'recorded' => false ), 400 );
		}

		return new WP_REST_Response(
			array(
				'recorded' => true,
				'rating'   => $rating,
			),
			200
		);
	}

	/**
	 * Write a turn's outcome: into the row opened for it, or as a new row
	 * when diagnostics are off and none was opened.
	 *
	 * @param int   $row_id Row from NPA_Diagnostics::begin(), or 0.
	 * @param array $fields Usage fields.
	 * @return void
	 */
	private function finish_turn( $row_id, array $fields ) {
		$diagnostics = $this->plugin->diagnostics;

		if ( $row_id > 0 ) {
			$diagnostics->end( $fields );
			return;
		}

		$diagnostics->end( array() );
		$this->plugin->store->record( $fields );
	}

	/**
	 * Permission callback: require a valid wp_rest nonce (works for anonymous
	 * visitors too — the widget mints one via wp_create_nonce( 'wp_rest' )).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function check_permission( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'npa_forbidden',
				__( 'Your session token is missing or expired. Please reload the page.', 'newtide-public-agent' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Sign an agent id so the widget can name which agent it is talking to.
	 *
	 * The browser cannot be trusted to pick an agent: the gateway credential can
	 * usually reach every agent in the tenant, so an unsigned id would let any
	 * visitor address an internal agent by editing one request. The mount markup
	 * therefore carries a token derived from the site's salts, and the proxy
	 * honours an id only when it verifies — meaning only ids this server itself
	 * rendered are ever routed to.
	 *
	 * @param string $agent_id Agent id.
	 * @return string Token.
	 */
	public static function agent_token( $agent_id ) {
		return wp_hash( 'npa_agent|' . (string) $agent_id );
	}

	/**
	 * Which agent this request is for: the signed id from the widget when the
	 * signature verifies, otherwise the site-wide default.
	 *
	 * Falling back rather than erroring keeps a stale cached page working — it
	 * answers as the default agent instead of failing the visitor outright.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string Agent id.
	 */
	private function resolve_agent( $request ) {
		$settings = $this->plugin->settings;

		/*
		 * Label, not identifier. Agents are configured by key now, so a stored
		 * agent id is at best a UUID and at worst a leftover — and Service
		 * Status is asking "which of my agents is busy", which only reads if
		 * additional agents show their row name and the default shows as the
		 * default rather than as an opaque string beside them.
		 */
		$default = array(
			'label'  => __( 'Main agent', 'newtide-public-agent' ),
			'client' => null,
		);

		$named = trim( (string) $request->get_param( 'agent_id' ) );
		$token = (string) $request->get_param( 'agent_token' );

		if ( '' === $named || '' === $token ) {
			return $default;
		}

		if ( ! hash_equals( self::agent_token( $named ), $token ) ) {
			return $default;
		}

		$agent = $settings->agent_by_fingerprint( $named );

		if ( null === $agent ) {
			return $default;
		}

		/*
		 * An additional agent answers with its own key, so the call has to be
		 * made with that key rather than the site's. The signature above proves
		 * the browser named a row this site rendered; the lookup proves the row
		 * still exists. Only then is a client built for it.
		 */
		$client = null;
		if ( $settings->public_api_available() && $agent['key'] !== $settings->get_public_key() ) {
			$client = new NPA_Gateway_Client_Public( $settings->get_public_api_base_url(), $agent['key'], null, $settings->agent_timeout() );
		}

		return array(
			'label'  => $agent['label'],
			'client' => $client,
		);
	}

	/**
	 * Handle a chat message: throttle, budget-check, relay to the gateway,
	 * dual-write usage, and return a clean envelope.
	 *
	 * A streamed reply (`stream: true`) is written straight to the browser as
	 * Server-Sent Events and the request ends there; see NPA_Stream.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|null Null only after a captured stream.
	 */
	public function handle_message( $request ) {
		$message = trim( (string) $request->get_param( 'message' ) );

		if ( '' === $message ) {
			return $this->error_response( 'empty_message', __( 'Please enter a message.', 'newtide-public-agent' ), 400 );
		}

		if ( mb_strlen( $message ) > self::MAX_MESSAGE ) {
			return $this->error_response( 'message_too_long', __( 'That message is too long. Please shorten it.', 'newtide-public-agent' ), 400 );
		}

		if ( ! $this->throttle_ok() ) {
			return $this->error_response( 'rate_limited', self::friendly_message( 'rate_limited' ), 429 );
		}

		// A chat message from a declared crawler costs no agent turn either (0.19.7).
		if ( null === $this->search && self::is_crawler( (string) $request->get_header( 'user_agent' ) ) ) {
			return $this->error_response( 'automated_visit', __( 'This looks like an automated visit, so the question was not sent to the agent.', 'newtide-public-agent' ), 403 );
		}

		if ( $this->plugin->budget->is_exhausted() ) {
			return $this->error_response( 'budget_exhausted', __( 'The assistant has reached today’s message limit. Please try again tomorrow.', 'newtide-public-agent' ), 429 );
		}

		$conversation_id = sanitize_text_field( (string) $request->get_param( 'conversation_id' ) );

		/*
		 * The browser names the turn, so it can still refer to it if this
		 * request never answers. Anything not in the expected shape is
		 * replaced rather than trusted.
		 */
		$turn_id = (string) $request->get_param( 'turn_id' );
		if ( ! NPA_Diagnostics::is_valid_turn_id( $turn_id ) ) {
			$turn_id = NPA_Diagnostics::new_turn_id();
		}

		// How long the visitor actually waited for the last reply.
		$previous = $request->get_param( 'previous_turn' );
		if ( is_array( $previous ) && isset( $previous['turn_id'], $previous['client_ms'] ) ) {
			$this->plugin->diagnostics->record_client(
				array(
					'turn_id'    => (string) $previous['turn_id'],
					'ok'         => true,
					'elapsed_ms' => (int) $previous['client_ms'],
				)
			);
		}

		/*
		 * Conversation memory.
		 *
		 * This used to also require the transport to be NPA_Gateway_Client_Public,
		 * written when that was the only transport and memory was purely a
		 * workaround for its single-turn API. The Agent API arrived in 0.8.0 with
		 * real threading and that condition was never revisited, so on the one
		 * transport that models a conversation properly the history was always
		 * empty and every question arrived unaccompanied. Which transport it is
		 * decides how the turns travel, below — not whether they are kept.
		 */
		$remember = (bool) $this->plugin->settings->get( 'conversation_memory' );

		if ( $request->get_param( 'new_conversation' ) ) {
			NPA_Conversation::forget( $conversation_id );
			$conversation_id = '';
		}

		/*
		 * Mint an id whatever the memory setting says. It is what groups a
		 * stored transcript into a conversation, and without one every message
		 * lands under the empty string — which is why stored transcripts could
		 * be counted but never read back as exchanges.
		 *
		 * Only ever continue an id this server issued; anything else starts a
		 * new conversation rather than failing.
		 */
		if ( ! NPA_Conversation::is_valid_id( $conversation_id ) ) {
			$conversation_id = NPA_Conversation::new_id();
		}

		$history = $remember ? NPA_Conversation::load( $conversation_id ) : array();
		$context         = $this->sanitize_context( (array) $request->get_param( 'context' ) );
		$resolved        = $this->resolve_agent( $request );
		$agent_id        = $resolved['label'];

		// A page-targeted agent brings its own client, keyed to its own agent.
		$client = ( null !== $resolved['client'] ) ? $resolved['client'] : $this->plugin->gateway_client();

		/*
		 * A transport that models a conversation is handed the turns and threads
		 * them itself. One that takes a single string gets the transcript folded
		 * into the message, which is the workaround NPA_Conversation exists for.
		 * Asking the client which it is keeps that decision in one place.
		 */
		$native   = $client->supports_history();
		// The page the visitor is on, and anything the page handed over, go
		// ahead of their words (0.18.0). Transcripts keep the words alone.
		$sent     = NPA_Context::with( $context, $message, (bool) $this->plugin->settings->get( 'page_context', true ) );

		/*
		 * A search (0.19.0) is a fresh question with its own brief: the agent
		 * is told it is answering the site's search box and how, and no
		 * earlier conversation travels with it. The exchange is still kept,
		 * so "Continue in chat" can pick it up.
		 */
		if ( null !== $this->search ) {
			$sent    = NPA_Search::preface( $message, $this->plugin->search->host() );
			$history = array();
		}

		$outbound = ( $remember && ! $native ) ? NPA_Conversation::compose( $history, $sent ) : $sent;
		$send_history = $native ? $history : array();
		// Mock-served calls are flagged so their ~0 ms timings stay out of the
		// latency average (see NPA_Store::aggregates).
		$is_mock = $client instanceof NPA_Gateway_Client_Mock;

		/*
		 * Never let the mock answer a real visitor.
		 *
		 * Proxy mode falls back to the mock whenever a gateway is not configured,
		 * which is deliberate — it lets an admin preview the widget before the
		 * gateway exists. On a live site it also meant a visitor could be told
		 * "Mock agent reply. You said: …" by what looks like the company's
		 * support agent. Previewing is an admin activity, so gate it on the
		 * capability rather than on the environment: an admin still sees the
		 * mock, everyone else gets the configured error message.
		 */
		if ( $is_mock && ! current_user_can( 'manage_options' ) ) {
			$this->plugin->logger->log(
				array(
					'agent_id'   => $agent_id,
					'status'     => 503,
					'error_code' => 'not_configured',
					'note'       => 'mock_withheld',
				)
			);

			return $this->error_response(
				'not_configured',
				(string) $this->plugin->settings->get( 'error_message' ),
				503
			);
		}

		/*
		 * The row goes in before the agent is called, so a request the host
		 * kills mid-wait still leaves a trace. 0 when diagnostics are off.
		 */
		$row_id = $this->plugin->diagnostics->begin(
			$turn_id,
			array(
				'agent_id'        => $agent_id,
				'conversation_id' => $conversation_id,
				'is_mock'         => $is_mock,
				'page_path'       => $context['page_url'],
				'page_title'      => $context['page_title'],
			)
		);

		/*
		 * Stream when the widget asked, the site allows it and the transport
		 * can. Everything above has already answered with plain JSON where it
		 * had to refuse, so the widget only ever sees a stream that carries a
		 * reply or the agent's own error.
		 */
		$stream = null;
		if ( $request->get_param( 'stream' ) && $this->plugin->settings->get( 'streaming' ) && $client instanceof NPA_Gateway_Streaming && $client->supports_streaming() ) {
			$stream = ( null !== $this->stream_to ) ? $this->stream_to : new NPA_Stream();
			$stream->open( NPA_Gateway_Client_Agent_Api::stream_limit( $this->plugin->settings->agent_timeout() ) );
		}

		$start = microtime( true );

		try {
			if ( null !== $stream ) {
				$result = $client->stream_message(
					$agent_id,
					$outbound,
					$conversation_id,
					$context,
					$send_history,
					array( $stream, 'text' ),
					array( $stream, 'tick' )
				);
			} else {
				$result = $client->send_message( $agent_id, $outbound, $conversation_id, $context, $send_history );
			}
			$latency = (int) round( ( microtime( true ) - $start ) * 1000 );

			/*
			 * A transport may echo the id, mint its own, or return nothing.
			 * Falling back to ours keeps the usage row, the transcript and the
			 * browser all naming the same conversation.
			 */
			$thread_id = ( '' !== (string) $result->conversation_id ) ? (string) $result->conversation_id : $conversation_id;

			$this->finish_turn(
				$row_id,
				array(
					'turn_id'         => $turn_id,
					'agent_id'        => $agent_id,
					'conversation_id' => $thread_id,
					'status'          => 200,
					'finish_reason'   => $result->finish_reason,
					'latency_ms'      => $latency,
					'first_ms'        => null !== $stream ? $stream->first_ms() : 0,
					'input_tokens'    => $result->input_tokens,
					'output_tokens'   => $result->output_tokens,
					'is_mock'         => $is_mock,
					// Where the visitor was. Stored as a path with the query
					// string dropped — see NPA_Store::page_path.
					'page_path'       => $context['page_url'],
					'page_title'      => $context['page_title'],
				)
			);
			if ( $remember ) {
				NPA_Conversation::append( $conversation_id, $message, $result->reply_text );
			}

			// Transcripts store what was actually said, never the composed prompt.
			$this->store_turn( $agent_id, $thread_id, $message, $result->reply_text );
			$this->plugin->service_status->record_success( 'gateway' );
			$this->plugin->logger->log(
				array(
					'agent_id'      => $agent_id,
					'latency_ms'    => $latency,
					'status'        => 200,
					'finish_reason' => $result->finish_reason,
					'note'          => 'message',
				)
			);

			$payload = array(
				'reply'           => $result->reply_text,
				// Rendered here rather than in the widget: turning model
				// output into markup is the one place a mistake is an XSS
				// hole, and in PHP it is covered by the test battery.
				'reply_html'      => NPA_Markdown::to_html( $result->reply_text ),
				'conversation_id' => $thread_id,
				'finish_reason'   => $result->finish_reason,
				'turn_id'         => $turn_id,
			);

			// A search answer is taken apart, kept and logged (0.19.0).
			if ( null !== $this->search ) {
				$payload = $this->plugin->search->finish( $payload, $result->reply_text, $this->search['query'], $latency );
			}

			if ( null !== $stream ) {
				$stream->send( 'done', $payload );
				$stream->close();
				return null;
			}

			return new WP_REST_Response( $payload, 200 );
		} catch ( NPA_Gateway_Exception $e ) {
			$latency = (int) round( ( microtime( true ) - $start ) * 1000 );

			$this->finish_turn(
				$row_id,
				array(
					'turn_id'         => $turn_id,
					'agent_id'        => $agent_id,
					'conversation_id' => $conversation_id,
					'status'          => $e->get_http_status(),
					'finish_reason'   => 'error',
					'latency_ms'      => $latency,
					'first_ms'        => null !== $stream ? $stream->first_ms() : 0,
					'error_code'      => $e->get_error_code(),
					'is_mock'         => $is_mock,
					// The failing page matters more than the successful one:
					// it is how a site owner finds where the agent is letting
					// visitors down.
					'page_path'       => $context['page_url'],
					'page_title'      => $context['page_title'],
				)
			);
			$this->plugin->service_status->record_failure( 'gateway' );
			$this->plugin->logger->log(
				array(
					'agent_id'   => $agent_id,
					'latency_ms' => $latency,
					'status'     => $e->get_http_status(),
					'error_code' => $e->get_error_code(),
					'note'       => 'message_error',
				)
			);

			/*
				 * Keep the visitor's message generic — gateway internals must never
				 * reach the browser — but stop the admin flying blind. The upstream
				 * detail is the only thing that distinguishes "the agent's bound
				 * user lacks permission" from "the stream was empty" from "the key
				 * is for the other environment", and all three surface to a visitor
				 * as the same sentence. Stashed for Service Status, and returned
				 * inline only to someone who could read it in the admin anyway.
				 */
			self::remember_error( $e->get_error_code(), $e->getMessage(), $e->get_http_status() );

			if ( null !== $this->search ) {
				$this->plugin->search->record( $turn_id, 'error', $latency, $this->search['query'] );
			}

			$http     = ( 429 === $e->get_http_status() ) ? 429 : 502;
			$response = $this->error_response( $e->get_error_code(), self::friendly_message( $e->get_error_code() ), $http );
			$data     = $response->get_data();

			// The reference a visitor can quote, and an admin can look up.
			$data['turn_id'] = $turn_id;

			if ( current_user_can( 'manage_options' ) ) {
				$data['error']['detail'] = $e->getMessage();
			}

			if ( null !== $stream ) {
				$data['status'] = $http;
				$stream->send( 'error', $data );
				$stream->close();
				return null;
			}

			$response->set_data( $data );

			return $response;
		}
	}

	/**
	 * Persist one exchange when transcript storage is switched on.
	 *
	 * Off by default and a no-op unless the site owner opted in — this is the
	 * only path in the plugin that writes visitor-authored content to the
	 * database, so the gate lives here rather than being spread across callers.
	 *
	 * @param string $agent_id        Agent that answered.
	 * @param string $conversation_id Conversation the turn belongs to.
	 * @param string $message         The visitor's message.
	 * @param string $reply           The agent's reply.
	 * @return void
	 */
	private function store_turn( $agent_id, $conversation_id, $message, $reply ) {
		if ( ! $this->plugin->settings->get( 'store_transcripts' ) ) {
			return;
		}

		$turn = array(
			'visitor' => $message,
			'agent'   => $reply,
		);

		foreach ( $turn as $role => $content ) {
			$this->plugin->store->record_transcript(
				array(
					'conversation_id' => $conversation_id,
					'agent_id'        => $agent_id,
					'role'            => $role,
					'content'         => $content,
				)
			);
		}
	}

	/**
	 * Transient holding the most recent upstream failure, for the admin.
	 *
	 * @var string
	 */
	const LAST_ERROR = 'npa_last_error';

	/**
	 * Record the most recent upstream failure so an administrator can see what
	 * actually went wrong. Message content is never included — only the code,
	 * the API's own explanation, and when it happened.
	 *
	 * @param string $code    Stable error code.
	 * @param string $detail  Upstream message.
	 * @param int    $status  HTTP status.
	 * @return void
	 */
	private static function remember_error( $code, $detail, $status ) {
		set_transient(
			self::LAST_ERROR,
			array(
				'code'   => (string) $code,
				'detail' => wp_strip_all_tags( (string) $detail ),
				'status' => (int) $status,
				'time'   => time(),
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * The most recent upstream failure, or null.
	 *
	 * @return array|null
	 */
	public static function last_error() {
		$stored = get_transient( self::LAST_ERROR );

		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * A suggestion to accompany an upstream failure, for the admin only.
	 *
	 * "Internal error." is what a permissions gap looks like from outside: the
	 * agent is registered, the key resolves, `/public/agent/info` succeeds, and
	 * then execution fails with a string that names nothing. It cost a long
	 * investigation to land on the cause the Publishing tab already warns about,
	 * so say it at the point of failure rather than leaving it in a guide.
	 *
	 * @param string $code   Stable error code.
	 * @param string $detail Upstream message.
	 * @return string Suggestion, or '' when there is nothing useful to add.
	 */
	public static function error_hint( $code, $detail ) {
		$detail = strtolower( (string) $detail );

		if ( false !== strpos( $detail, 'internal error' ) ) {
			return __( 'The agent itself failed — the connection, key and origin were all fine. The usual cause is permissions: a publishable key runs as the non-admin user it is bound to, and that user needs the agent’s “use” permission plus access to every knowledge or data source the agent reads. A newly created agent does not inherit these; check the agent’s Permissions tab in RisingTide.', 'newtide-public-agent' );
		}

		if ( 'unauthorized' === $code ) {
			return __( 'Check the key was created on the platform this site points at — a UAT key cannot be used against production, or the reverse.', 'newtide-public-agent' );
		}

		if ( 'rate_limited' === $code ) {
			return __( 'The agent API is throttling this site. It clears on its own; the expected traffic level set when the key was created governs the limit.', 'newtide-public-agent' );
		}

		return '';
	}

	/**
	 * Generic, visitor-safe message for a gateway error code. Never leaks the
	 * raw gateway message or the fact that a credential was rejected.
	 *
	 * @param string $code Stable error code.
	 * @return string
	 */
	public static function friendly_message( $code ) {
		switch ( $code ) {
			case 'rate_limited':
				return __( 'The assistant is busy right now. Please try again in a moment.', 'newtide-public-agent' );
			case 'unauthorized':
				return __( 'The assistant is temporarily unavailable. Please try again later.', 'newtide-public-agent' );
			case 'server_error':
			default:
				return __( 'Something went wrong reaching the assistant. Please try again.', 'newtide-public-agent' );
		}
	}

	/**
	 * Build an error envelope response.
	 *
	 * @param string $code    Machine code.
	 * @param string $message Visitor-facing message.
	 * @param int    $status  HTTP status.
	 * @return WP_REST_Response
	 */
	private function error_response( $code, $message, $status ) {
		return new WP_REST_Response(
			array(
				'error' => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			$status
		);
	}

	/**
	 * Sanitize the optional page context.
	 *
	 * @param array $ctx Raw context.
	 * @return array
	 */
	private function sanitize_context( array $ctx ) {
		return NPA_Context::sanitize( $ctx );
	}

	/**
	 * Courtesy per-IP throttle (NOT abuse defense — the gateway owns that).
	 *
	 * @return bool True if the request is under the limit.
	 */
	private function throttle_ok() {
		$key   = 'npa_rl_' . md5( $this->client_ip() );
		$count = (int) get_transient( $key );

		if ( $count >= self::RATE_MAX ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );
		return true;
	}

	/**
	 * Best-effort client IP for throttling.
	 *
	 * @return string
	 */
	private function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return '' !== $ip ? $ip : 'unknown';
	}
}
