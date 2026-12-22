<?php
/**
 * MCP tools — what the agent can ask about the site it is deployed on.
 *
 * Deliberately site-agnostic. Nothing here knows what the site is about: post
 * types, taxonomies and terms are enumerated at runtime, so a site with a
 * case_study type or a region taxonomy exposes them without anyone editing this
 * file.
 *
 * Two rules shaped the tool set:
 *
 *   A tool's description is the only thing the model sees when deciding whether
 *   to call it, so each says what it returns and when to reach for it.
 *
 *   Discovery comes first. An agent arriving at an unfamiliar site cannot guess
 *   its content model, so describe_site exists to be called before anything
 *   else. Without it the other tools are guesswork.
 *
 * Sites that want domain tools on top register them through the npa_mcp_tools
 * filter rather than by editing this class.
 *
 * Everything is read-only. There is no write path, and every tool is annotated
 * readOnlyHint so a client can call it without prompting.
 *
 * @package NewTide_Public_Agent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry and handlers for the MCP tool surface.
 */
class NPA_MCP_Tools {

	/**
	 * Hard cap on rows returned by any single call.
	 *
	 * @var int
	 */
	const MAX_ROWS = 100;

	/**
	 * Ceiling on an encoded tool result, in bytes.
	 *
	 * Tool output lands directly in the agent's context, so an unbounded result
	 * is not merely slow — it is billed to the conversation and crowds out the
	 * answer the visitor asked for.
	 *
	 * @var int
	 */
	const MAX_RESULT_BYTES = 49152;

	/**
	 * Minimum words before a page counts as readable prose.
	 *
	 * Sites routinely have pages that are pure layout — a shortcode, a block
	 * pattern, a landing shell. Returning them gives the agent a title and an
	 * empty body, which reads as "nothing was published about this" rather than
	 * "this is an interactive page over there".
	 *
	 * @var int
	 */
	const MIN_WORDS = 20;

	/**
	 * Most pages one search will generate to read them; how much of a
	 * generated page is kept to search in; and how much is handed over in
	 * full. In bytes: a glossary or directory can run to hundreds of thousands.
	 */
	const MAX_GENERATED       = 3;
	const MAX_GENERATED_TEXT  = 200000;
	const MAX_GENERATED_GIVEN = 32000;

	/** Fewer pages than this with every word, and close ones are added. */
	const FEW_RESULTS = 3;

	/** Most close pages added to a search. */
	const MAX_CLOSE = 5;

	/**
	 * Cached tool table.
	 *
	 * @var array|null
	 */
	private $registry = null;

	/**
	 * Build the tool table, including anything contributed by the site.
	 *
	 * @return array Tool name => definition.
	 */
	private function registry() {
		if ( null !== $this->registry ) {
			return $this->registry;
		}

		$tools = array(

			'describe_site' => array(
				'title'       => __( 'Describe this website', 'newtide-public-agent' ),
				'group'       => __( 'Discovery', 'newtide-public-agent' ),
				'description' => 'Describe the website you are answering for: its name, tagline, what kinds '
					. 'of content it publishes, how much of each, the date range covered, and the '
					. 'categories and other taxonomies available for filtering. CALL THIS FIRST, before '
					. 'any other content tool. Content types and taxonomy names vary from site to site '
					. 'and cannot be guessed — this tells you what actually exists here and what values '
					. 'the other tools will accept.',
				'schema'      => array( 'type' => 'object', 'properties' => new stdClass() ),
				'handler'     => 'describe_site',
			),

			'search_content' => array(
				'title'       => __( 'Search this site', 'newtide-public-agent' ),
				'group'       => __( 'Content', 'newtide-public-agent' ),
				'description' => 'Search the site\'s published pages, posts and other public content by free '
					. 'text, content type, taxonomy term or date. Returns titles, dates, content type, '
					. 'links and short excerpts around the matching words — not full bodies. Use it to find what the site says '
					. 'about a subject, then get_content for the piece you need in full. A row with '
					. 'missing_words is only close: the page does not contain those words. Omit the query '
					. 'to list the most recent content. Search matches words rather than meaning, so if '
					. 'nothing comes back, try a synonym or browse by taxonomy term before concluding '
					. 'the site does not cover the topic.',
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'query'     => array( 'type' => 'string', 'description' => 'Free text matched against titles and body. Omit to list the most recent content.' ),
						'type'      => array( 'type' => 'string', 'description' => 'Content type to restrict to, from describe_site (e.g. post, page).' ),
						'taxonomy'  => array( 'type' => 'string', 'description' => 'Taxonomy to filter on, from describe_site (e.g. category).' ),
						'term'      => array( 'type' => 'string', 'description' => 'Term name or slug within that taxonomy.' ),
						'days'      => array( 'type' => 'integer', 'description' => 'Only content published in the last N days.' ),
						'limit'     => array( 'type' => 'integer', 'description' => 'Maximum results (default 10, max 100).' ),
					),
				),
				'handler'     => 'search_content',
			),

			'get_content' => array(
				'title'       => __( 'Read one page or post in full', 'newtide-public-agent' ),
				'group'       => __( 'Content', 'newtide-public-agent' ),
				'description' => 'Return the full text of a single page or post, with its title, publication '
					. 'date, content type, taxonomy terms and permalink. Use after search_content when an '
					. 'excerpt is not enough to answer properly. Always link the page when you use it, and '
					. 'give its date (the updated date when there is one) — anything time-sensitive in '
					. 'the text was true when written.',
				'schema'      => array(
					'type'       => 'object',
					'required'   => array( 'identifier' ),
					'properties' => array(
						'identifier' => array( 'type' => 'string', 'description' => 'Slug, numeric ID or full URL, as returned by search_content.' ),
					),
				),
				'handler'     => 'get_content',
			),

			'list_taxonomy_terms' => array(
				'title'       => __( 'List the terms in a taxonomy', 'newtide-public-agent' ),
				'group'       => __( 'Discovery', 'newtide-public-agent' ),
				'description' => 'List the available terms in one of the site\'s taxonomies — its categories, '
					. 'tags or any custom grouping — with how much content sits under each. Use it to '
					. 'browse when a text search misses, or to offer a visitor the subjects this site '
					. 'actually covers. Taxonomy names come from describe_site.',
				'schema'      => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy' ),
					'properties' => array(
						'taxonomy' => array( 'type' => 'string', 'description' => 'Taxonomy name from describe_site, e.g. category or post_tag.' ),
						'limit'    => array( 'type' => 'integer', 'description' => 'Maximum terms (default 50, max 100).' ),
					),
				),
				'handler'     => 'list_taxonomy_terms',
			),
		);

		/**
		 * Filter the MCP tool table.
		 *
		 * The extension point for domain tools — a site whose plugin exposes
		 * market data, product availability or booking state contributes them
		 * here rather than forking this class. A contributed tool supplies a
		 * 'callback' instead of a 'handler':
		 *
		 *     $tools['get_stock_level'] = array(
		 *         'title'       => 'Check stock',
		 *         'group'       => 'Inventory',
		 *         'description' => 'Say what the model needs to decide to call this.',
		 *         'schema'      => array( 'type' => 'object', 'properties' => array( ... ) ),
		 *         'callback'    => function ( array $args ) { return array( ... ); },
		 *     );
		 *
		 * Callbacks must read only, and should throw InvalidArgumentException
		 * with a message aimed at the model when arguments are unusable.
		 *
		 * @param array $tools Tool name => definition.
		 */
		$tools = (array) apply_filters( 'npa_mcp_tools', $tools );

		$this->registry = $this->validate( $tools );

		return $this->registry;
	}

	/**
	 * Drop malformed contributions rather than letting them break tools/list.
	 *
	 * A site registering a broken tool should lose that tool, not the whole
	 * server — an agent with fifteen working tools and one missing is far more
	 * useful than one that cannot enumerate anything.
	 *
	 * @param array $tools Candidate tool table.
	 * @return array
	 */
	private function validate( array $tools ) {
		$valid = array();

		foreach ( $tools as $name => $tool ) {
			$has_runner = ( isset( $tool['handler'] ) && method_exists( $this, 'tool_' . $tool['handler'] ) )
				|| ( isset( $tool['callback'] ) && is_callable( $tool['callback'] ) );

			if ( ! is_string( $name ) || '' === $name || ! is_array( $tool ) ) {
				continue;
			}

			if ( empty( $tool['description'] ) || empty( $tool['schema'] ) || ! $has_runner ) {
				/*
				 * Dropped silently from the caller's point of view, but recorded:
				 * a site that registers a broken tool needs to find out somewhere,
				 * and the agent needs a working tools/list more than it needs this
				 * one entry.
				 */
				$plugin = NPA_Plugin::instance();

				if ( isset( $plugin->logger ) ) {
					$plugin->logger->log(
						array(
							'error_code' => 'mcp_bad_tool',
							'note'       => 'ignored malformed tool: ' . $name,
						)
					);
				}

				continue;
			}

			$valid[ $name ] = $tool;
		}

		return $valid;
	}

	/**
	 * The tools/list payload.
	 *
	 * @return array
	 */
	public function definitions() {
		$out = array();

		foreach ( $this->registry() as $name => $tool ) {
			$out[] = array(
				'name'        => $name,
				'title'       => isset( $tool['title'] ) ? $tool['title'] : $name,
				'description' => $tool['description'],
				'inputSchema' => $tool['schema'],
				'annotations' => array(
					'readOnlyHint'  => true,
					'openWorldHint' => false,
				),
			);
		}

		return $out;
	}

	/**
	 * Tool names and titles, including any contributed by the site.
	 *
	 * @return array
	 */
	public function names() {
		$out = array();

		foreach ( $this->registry() as $name => $tool ) {
			$out[ $name ] = isset( $tool['title'] ) ? $tool['title'] : $name;
		}

		return $out;
	}

	/**
	 * Whether a tool exists.
	 *
	 * @param string $name Tool name.
	 * @return bool
	 */
	public function exists( $name ) {
		$registry = $this->registry();

		return isset( $registry[ $name ] );
	}

	/**
	 * Run a tool and bound its result.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Arguments from the caller.
	 * @return mixed
	 * @throws InvalidArgumentException When the tool is unknown or the arguments are unusable.
	 */
	public function call( $name, array $args ) {
		$registry = $this->registry();

		if ( ! isset( $registry[ $name ] ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown tool: %s', $name ) );
		}

		$tool = $registry[ $name ];

		if ( isset( $tool['callback'] ) && is_callable( $tool['callback'] ) ) {
			$result = call_user_func( $tool['callback'], $args );
		} else {
			$method = 'tool_' . $tool['handler'];
			$result = $this->$method( $args );
		}

		return $this->bound( $result );
	}

	// ── Handlers ────────────────────────────────────────────────────────────

	/**
	 * Describe the site's identity and content model.
	 *
	 * @param array $args Unused.
	 * @return array
	 */
	private function tool_describe_site( array $args ) {
		$types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue; // Media is not readable content for these purposes.
			}

			$counts     = wp_count_posts( $type->name );
			$published  = isset( $counts->publish ) ? (int) $counts->publish : 0;

			if ( 0 === $published ) {
				continue; // An empty type is noise the agent would waste a call on.
			}

			$types[] = array(
				'name'        => $type->name,
				'label'       => $type->label,
				'published'   => $published,
				'taxonomies'  => array_values( get_object_taxonomies( $type->name ) ),
			);
		}

		$taxonomies = array();

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$count = wp_count_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => true ) );

			if ( is_wp_error( $count ) || 0 === (int) $count ) {
				continue;
			}

			$taxonomies[] = array(
				'name'  => $tax->name,
				'label' => $tax->label,
				'terms' => (int) $count,
			);
		}

		global $wpdb;

		$range = $wpdb->get_row(
			"SELECT MIN(post_date) AS first_published, MAX(post_date) AS last_published
			 FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = ''",
			ARRAY_A
		);

		return array(
			'name'            => get_bloginfo( 'name' ),
			'tagline'         => get_bloginfo( 'description' ),
			'url'             => home_url( '/' ),
			'language'        => get_bloginfo( 'language' ),
			'content_types'   => $types,
			'taxonomies'      => $taxonomies,
			'first_published' => isset( $range['first_published'] ) ? substr( (string) $range['first_published'], 0, 10 ) : null,
			'last_published'  => isset( $range['last_published'] ) ? substr( (string) $range['last_published'], 0, 10 ) : null,
			'note'            => 'Use these content type and taxonomy names as the type, taxonomy and term arguments to search_content and list_taxonomy_terms.',
		);
	}

	/**
	 * Search public content.
	 *
	 * @param array $args Tool arguments.
	 * @return array
	 * @throws InvalidArgumentException When a filter names something that does not exist.
	 */
	private function tool_search_content( array $args ) {
		$limit = $this->clamp( isset( $args['limit'] ) ? $args['limit'] : 10, 1, self::MAX_ROWS );

		$query_args = $this->public_content_args();

		/*
		 * IDs only, hydrated one at a time below. Loading the matched bodies up
		 * front is what exhausts memory on a content-heavy site: long-form posts
		 * run to tens of kilobytes each and WP_Query loads every one whether or
		 * not it is ultimately returned.
		 *
		 * The window has a floor rather than being a plain multiple of $limit,
		 * because layout-only pages are dropped below: a small limit with a
		 * small window can filter everything out and return nothing at all.
		 */
		$query_args['fields']         = 'ids';
		$query_args['posts_per_page'] = min( 200, max( 40, $limit * 4 ) );
		$query_args['orderby']        = empty( $args['query'] ) ? 'date' : 'relevance';
		$query_args['order']          = 'DESC';

		if ( ! empty( $args['query'] ) ) {
			$query_args['s'] = (string) $args['query'];
		}

		if ( ! empty( $args['type'] ) ) {
			$type = sanitize_key( (string) $args['type'] );

			if ( ! in_array( $type, $this->public_types(), true ) ) {
				throw new InvalidArgumentException(
					sprintf( 'This site has no public content type "%s". Call describe_site for the types it does have.', $type )
				);
			}

			$query_args['post_type'] = $type;
		}

		if ( ! empty( $args['taxonomy'] ) && ! empty( $args['term'] ) ) {
			$taxonomy = sanitize_key( (string) $args['taxonomy'] );

			if ( ! taxonomy_exists( $taxonomy ) ) {
				throw new InvalidArgumentException(
					sprintf( 'This site has no taxonomy "%s". Call describe_site for the taxonomies it does have.', $taxonomy )
				);
			}

			$term = get_term_by( 'name', (string) $args['term'], $taxonomy );

			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( (string) $args['term'] ), $taxonomy );
			}

			if ( ! $term ) {
				throw new InvalidArgumentException(
					sprintf( 'No term "%s" in %s. Call list_taxonomy_terms for the available terms.', $args['term'], $taxonomy )
				);
			}

			$query_args['tax_query'] = array(
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $term->term_id,
				),
			);
		}

		if ( ! empty( $args['days'] ) ) {
			$query_args['date_query'] = array(
				array( 'after' => $this->clamp( $args['days'], 1, 20000 ) . ' days ago' ),
			);
		}

		$query     = new WP_Query( $query_args );
		$words     = empty( $args['query'] ) ? array() : self::query_words( (string) $args['query'] );
		$results   = array();
		$others    = array();
		$seen      = array();
		$generated = 0;

		foreach ( $query->posts as $post_id ) {
			$seen[ (int) $post_id ] = true;
			$row                    = $this->result_row( (int) $post_id, $words, $generated );

			if ( ! $row ) {
				continue;
			}

			/*
			 * WordPress matches letters, not words: "SAP" also finds
			 * "disappear". Pages holding the words themselves go first (0.19.5).
			 */
			if ( empty( $row['missing_words'] ) ) {
				$results[] = $row;
			} elseif ( count( $others ) < $limit ) {
				$others[] = $row;
			}

			if ( count( $results ) >= $limit ) {
				break;
			}
		}

		/*
		 * WordPress wants every word on the page. "Events in February 2027"
		 * then misses an event whose text says "convention", and the agent
		 * says there is none. So when few pages have them all, the closest are
		 * added, each saying which words it lacks (0.19.6). A search with
		 * quotes or an excluded word asked for exactly that, and is left alone.
		 */
		if ( count( $words ) > 1 && count( $results ) < min( self::FEW_RESULTS, $limit ) && ! preg_match( '/"|(?:^|\s)-\S/', (string) $args['query'] ) ) {
			list( $ids, $weights ) = $this->close_ids( $query_args, $words );
			$need                  = (int) ceil( count( $words ) / 2 );
			$close                 = array();

			foreach ( $ids as $post_id ) {
				$row = isset( $seen[ $post_id ] ) ? null : $this->result_row( $post_id, $words, $generated );

				if ( ! $row ) {
					continue;
				}

				$missing = isset( $row['missing_words'] ) ? $row['missing_words'] : array();

				if ( ! $missing ) {
					$results[] = $row;
				} elseif ( count( $words ) - count( $missing ) >= $need ) {
					// An event counts for more than a page that mentions one.
					$told    = array_merge( array( $row['title'] ), self::type_names( $row['type'] ) );
					$close[] = array(
						'row'   => $row,
						'score' => array_sum( array_diff_key( $weights, array_flip( $missing ) ) )
							+ array_sum( array_diff_key( $weights, array_flip( self::missing( implode( "\n", $told ), $words ) ) ) ),
					);
				}
			}

			usort( $close, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
			$others = array_merge( array_column( array_slice( $close, 0, self::MAX_CLOSE ), 'row' ), $others );
		}

		$results = array_slice( array_merge( $results, $others ), 0, $limit );
		$note    = 'Nothing matched. Search matches words, not meaning: try a synonym, or browse with list_taxonomy_terms before concluding the site does not cover this.';

		if ( $results ) {
			$note = 'Excerpts only: the opening of each page and, when the match is further down, the passage around it. Call get_content with a slug or URL for the full text.';

			if ( array_filter( array_column( $results, 'missing_words' ) ) ) {
				$note .= ' A row with missing_words does not contain those words: it is a close match, which may use another word for the same thing, or not cover it at all.';
			}
		}

		return array(
			'results' => $results,
			'count'   => count( $results ),
			'note'    => $note,
		);
	}

	/**
	 * One search result, or null for a page with nothing to read.
	 *
	 * @param int      $post_id   Post.
	 * @param string[] $words     Lower-case words looked for.
	 * @param int      $generated Pages generated so far in this search.
	 * @return array|null
	 */
	private function result_row( $post_id, array $words, &$generated ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return null;
		}

		$text = $this->post_text( $post );

		if ( str_word_count( $text ) < self::MIN_WORDS ) {
			// Generating a page costs a page view: only where its title is asked for.
			if ( $generated >= self::MAX_GENERATED || count( self::missing( get_the_title( $post ), $words ) ) === count( $words ) ) {
				return null;
			}

			++$generated;
			$text = $this->generated_text( $post );

			if ( str_word_count( $text ) < self::MIN_WORDS ) {
				return null;
			}
		}

		$row               = $this->post_meta( $post );
		$row['excerpt']    = self::excerpt_for( $text, $words, 400 );
		$row['word_count'] = str_word_count( $text );

		// "Event" and "Fleet Cards" describe the page too, wherever they are kept.
		$about   = array_merge( array( $row['title'] ), self::type_names( $post->post_type ), ...array_values( $row['terms'] ) );
		$missing = self::missing( implode( "\n", $about ) . "\n" . $text, $words );

		if ( $missing ) {
			$row['missing_words'] = $missing;
		}

		return $row;
	}

	/**
	 * Pages holding some of the words, those with the most and rarest first.
	 *
	 * @param array    $query_args The search, with its filters.
	 * @param string[] $words      Lower-case words.
	 * @return array{0:int[],1:array<string,float>} Post IDs, and what each word counts for.
	 */
	private function close_ids( array $query_args, array $words ) {
		$most    = 100;
		$scores  = array();
		$weights = array();

		foreach ( $words as $word ) {
			$one = array_merge(
				$query_args,
				array(
					's'              => NPA_Search::stem( $word ),
					'posts_per_page' => $most,
				)
			);
			$ids = ( new WP_Query( $one ) )->posts;

			// A word that names a content type means everything of that type.
			$types = array_filter(
				(array) $query_args['post_type'],
				static fn( $type ) => ! self::missing( implode( "\n", self::type_names( $type ) ), array( $word ) )
			);

			if ( $types ) {
				unset( $one['s'] );
				$one['post_type'] = array_values( $types );
				$one['orderby']   = 'date';
				$ids              = array_merge( $ids, ( new WP_Query( $one ) )->posts );
			}

			$ids              = array_unique( array_map( 'intval', $ids ) );
			$weights[ $word ] = 1 + 2 * log( $most / min( $most, max( 1, count( $ids ) ) ) ) / log( $most );

			foreach ( $ids as $id ) {
				$scores[ $id ] = ( isset( $scores[ $id ] ) ? $scores[ $id ] : 0 ) + $weights[ $word ];
			}
		}

		arsort( $scores );

		return array( array_slice( array_keys( $scores ), 0, 40 ), $weights );
	}

	/**
	 * What a content type is called. Posts and pages are left out: "page" in a
	 * question says nothing about which.
	 *
	 * @param string $type Post type.
	 * @return string[]
	 */
	private static function type_names( $type ) {
		$object = in_array( $type, array( 'post', 'page' ), true ) ? null : get_post_type_object( $type );

		return $object ? array( (string) $object->labels->name, (string) $object->labels->singular_name ) : array();
	}

	/**
	 * Return one piece of content in full.
	 *
	 * @param array $args Tool arguments.
	 * @return array
	 * @throws InvalidArgumentException When nothing public matches.
	 */
	private function tool_get_content( array $args ) {
		$identifier = isset( $args['identifier'] ) ? trim( (string) $args['identifier'] ) : '';

		if ( '' === $identifier ) {
			throw new InvalidArgumentException( 'identifier is required — pass a slug, numeric ID or URL from search_content.' );
		}

		$post = null;

		if ( ctype_digit( $identifier ) ) {
			$post = get_post( (int) $identifier );
		} elseif ( false !== strpos( $identifier, '://' ) ) {
			$post_id = url_to_postid( $identifier );
			$post    = $post_id ? get_post( $post_id ) : null;
		}

		if ( ! $post ) {
			$found = get_posts(
				array_merge(
					$this->public_content_args(),
					array(
						'name'           => sanitize_title( $identifier ),
						'posts_per_page' => 1,
					)
				)
			);

			$post = $found ? $found[0] : null;
		}

		/*
		 * Re-check visibility rather than trusting the lookup. A numeric ID or a
		 * URL can name a draft, a private post or a password-protected one, none
		 * of which a visitor could read — and the agent speaks with the site's
		 * voice, so it must not see more than the site shows.
		 */
		if ( ! $post
			|| 'publish' !== $post->post_status
			|| '' !== $post->post_password
			|| ! in_array( $post->post_type, $this->public_types(), true ) ) {
			throw new InvalidArgumentException(
				sprintf( 'No published content matching "%s". Use search_content to find it.', $identifier )
			);
		}

		$text      = $this->post_text( $post );
		$words     = str_word_count( $text );
		$generated = false;

		if ( $words < self::MIN_WORDS ) {
			$page = $this->generated_text( $post );

			if ( str_word_count( $page ) >= self::MIN_WORDS ) {
				$text      = $page;
				$words     = str_word_count( $page );
				$generated = true;
			}
		}

		if ( $words < self::MIN_WORDS ) {
			return array_merge(
				$this->post_meta( $post ),
				array(
					'word_count' => $words,
					'content'    => '',
					'note'       => 'This page carries no readable text — it is built from layout blocks or an '
						. 'embedded application rather than written content. Point the visitor to the URL '
						. 'rather than describing it as empty.',
				)
			);
		}

		$meta = $this->post_meta( $post );

		if ( $generated ) {
			$note = 'This page is generated each time it is opened. The text is what a visitor who is not signed in sees now, without charts or anything interactive. Cite the page; its published date does not date its figures.';

			if ( strlen( $text ) > self::MAX_GENERATED_GIVEN ) {
				$text  = wp_check_invalid_utf8( self::excerpt( $text, self::MAX_GENERATED_GIVEN ), true );
				$note .= ' This is only the start of a long page: do not say it lacks something. Search for the word with search_content to see the passage about it.';
			}
		} elseif ( isset( $meta['updated'] ) ) {
			$note = sprintf(
				'Published %1$s, last updated %2$s. Cite the page and give the updated date — anything time-sensitive was accurate then.',
				get_the_date( 'j F Y', $post ),
				get_the_modified_date( 'j F Y', $post )
			);
		} else {
			$note = sprintf(
				'Published %s. Anything time-sensitive in this text was accurate then — cite the page and its date.',
				get_the_date( 'j F Y', $post )
			);
		}

		return array_merge(
			$meta,
			array(
				'word_count' => $words,
				'content'    => $text,
				'note'       => $note,
			)
		);
	}

	/**
	 * List the terms in one taxonomy.
	 *
	 * @param array $args Tool arguments.
	 * @return array
	 * @throws InvalidArgumentException When the taxonomy does not exist.
	 */
	private function tool_list_taxonomy_terms( array $args ) {
		$taxonomy = isset( $args['taxonomy'] ) ? sanitize_key( (string) $args['taxonomy'] ) : '';

		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			throw new InvalidArgumentException(
				sprintf( 'No taxonomy "%s" on this site. Call describe_site for the taxonomies it has.', $taxonomy )
			);
		}

		$limit = $this->clamp( isset( $args['limit'] ) ? $args['limit'] : 50, 1, self::MAX_ROWS );

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => $limit,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			throw new InvalidArgumentException( $terms->get_error_message() );
		}

		$out = array();

		foreach ( $terms as $term ) {
			$out[] = array(
				'name'  => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'slug'  => $term->slug,
				'count' => (int) $term->count,
			);
		}

		return array(
			'taxonomy' => $taxonomy,
			'terms'    => $out,
			'count'    => count( $out ),
			'note'     => 'Pass a name or slug as the "term" argument to search_content, with "taxonomy" set to ' . $taxonomy . '.',
		);
	}

	// ── Helpers ─────────────────────────────────────────────────────────────

	/**
	 * Public post types this server will serve.
	 *
	 * @return array
	 */
	private function public_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );

		unset( $types['attachment'] );

		return array_values( $types );
	}

	/**
	 * Query arguments restricting results to what a logged-out visitor can see.
	 *
	 * Deliberately independent of who is calling. The agent answers in public,
	 * so it must see exactly what the public sees — never drafts, never private
	 * posts, never password-protected content.
	 *
	 * @return array
	 */
	private function public_content_args() {
		return array(
			'post_type'           => $this->public_types(),
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'suppress_filters'    => false,
		);
	}

	/**
	 * Reduce a post to readable prose.
	 *
	 * Shortcodes are removed, not run, and page-builder layout is taken off the
	 * prose it wraps. See NPA_Plain_Text, and generated_text() for pages that
	 * are nothing but shortcodes.
	 *
	 * @param WP_Post $post Post to render.
	 * @return string
	 */
	private function post_text( WP_Post $post ) {
		return NPA_Plain_Text::from_content( $post->post_content );
	}

	/**
	 * The words of a page that another plugin writes when it is opened: a
	 * price list, a plan comparison, a directory. Its stored content is only
	 * the shortcode, so the agent said the site did not have it (0.19.6).
	 *
	 * This is the one place a shortcode is run, and only for a public page
	 * with no text of its own. It is run as a visitor who is not signed in, so
	 * the agent sees what the public sees. Kept for a quarter of an hour.
	 *
	 * @param WP_Post $post Public post.
	 * @return string Empty when there is nothing to read.
	 */
	private function generated_text( WP_Post $post ) {
		// This plugin's own chat and search box say nothing about the site.
		$content = (string) preg_replace( '/\[\/?newtide_[^\]]*\]/i', '', NPA_Plain_Text::unwrap_builder( $post->post_content ) );

		/**
		 * Filter whether the agent may read a page made only of shortcodes.
		 *
		 * @param bool    $read Whether to generate and read it.
		 * @param WP_Post $post The page.
		 */
		if ( strip_shortcodes( $content ) === $content || ! apply_filters( 'npa_read_generated_page', true, $post ) ) {
			return '';
		}

		$key  = 'npa_generated_' . md5( NPA_VERSION . '|' . $post->ID . '|' . $post->post_modified_gmt . '|' . $content );
		$kept = get_transient( $key );

		if ( is_string( $kept ) ) {
			return $kept;
		}

		$user   = get_current_user_id();
		$before = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$level  = ob_get_level();
		$html   = '';

		wp_set_current_user( 0 );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		setup_postdata( $post );
		ob_start();

		try {
			$html = do_shortcode( $content );
		} catch ( Throwable $e ) {
			$html = '';
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			$GLOBALS['post'] = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( $before instanceof WP_Post ) {
				setup_postdata( $before );
			}
			wp_set_current_user( $user );
		}

		// Controls and drawings are not sentences.
		$html = (string) preg_replace( '/<(script|style|noscript|template|select|svg|canvas)\b.*?<\/\1>/is', ' ', (string) $html );
		$text = self::excerpt( NPA_Plain_Text::from_content( $html ), self::MAX_GENERATED_TEXT );
		$text = wp_check_invalid_utf8( $text, true );

		set_transient( $key, $text, 15 * MINUTE_IN_SECONDS );

		return $text;
	}

	/**
	 * Shared metadata shape, so search and fetch describe content identically.
	 *
	 * @param WP_Post $post Post to describe.
	 * @return array
	 */
	private function post_meta( WP_Post $post ) {
		$terms = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$names = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );

			if ( ! is_wp_error( $names ) && $names ) {
				$terms[ $taxonomy ] = array_values( $names );
			}
		}

		$published = get_the_date( 'Y-m-d', $post );
		$updated   = get_the_modified_date( 'Y-m-d', $post );

		$meta = array(
			'id'        => $post->ID,
			'slug'      => $post->post_name,
			/*
			 * Decoded: get_the_title() returns HTML entities, so a curly
			 * apostrophe reaches the agent as "Can&#8217;t" — which it will
			 * repeat to the visitor verbatim.
			 */
			'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'url'       => get_permalink( $post ),
			'type'      => $post->post_type,
			'published' => $published,
			'terms'     => $terms,
		);

		// An old page kept up to date is not old (0.19.6).
		if ( $updated > $published ) {
			$meta['updated'] = $updated;
		}

		return $meta;
	}

	/**
	 * The words of a query worth looking for in a text.
	 *
	 * @param string $query Search query.
	 * @return string[] Lower case.
	 */
	private static function query_words( $query ) {
		$words = NPA_Search::significant_words( $query );

		if ( ! $words ) {
			$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query ), -1, PREG_SPLIT_NO_EMPTY );
		}

		$words = array_values( array_unique( (array) $words ) );

		// Every page is about the site itself: its name finds nothing.
		$name = mb_strtolower( get_bloginfo( 'name' ) );
		$host = (string) preg_replace( '/^www\./', '', mb_strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$told = array_values( array_filter( $words, static fn( $word ) => $word !== $name && 0 !== strpos( $host, $word . '.' ) ) );

		return $told ? $told : $words;
	}

	/**
	 * The words a text does not hold, as words.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $words Lower-case words.
	 * @return string[]
	 */
	private static function missing( $text, array $words ) {
		return array_values( array_filter( $words, static fn( $word ) => ! preg_match( NPA_Search::word_pattern( $word ), $text ) ) );
	}

	/**
	 * An excerpt that shows why a page matched: its opening and, when the
	 * words are further down, the passage holding most of them. An opening
	 * alone hid a system named deep in a long page, and the agent then said
	 * the site did not mention it (0.19.5).
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $words Lower-case words looked for.
	 * @param int      $chars Maximum length, roughly.
	 * @return string
	 */
	public static function excerpt_for( $text, array $words, $chars ) {
		$text    = (string) $text;
		$opening = self::excerpt( $text, $chars );

		if ( strlen( $text ) <= $chars ) {
			return $opening;
		}

		$hits   = array();
		$hidden = false;

		foreach ( $words as $word ) {
			if ( ! preg_match_all( NPA_Search::word_pattern( $word ), $text, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}

			$offsets = array_column( array_slice( $m[0], 0, 50 ), 1 );

			$hits[ $word ] = $offsets;
			$hidden        = $hidden || $offsets[0] + strlen( $m[0][0][0] ) > strlen( $opening );
		}

		if ( ! $hidden ) {
			return $opening;
		}

		$lead   = self::excerpt( $text, (int) ( $chars * 0.35 ) );
		$window = (int) ( $chars * 0.65 );
		$before = (int) ( $window / 3 );
		$best   = 0;
		$start  = 0;

		foreach ( $hits as $offsets ) {
			foreach ( $offsets as $offset ) {
				$from  = max( 0, $offset - $before );
				$score = 0;

				// A word the page uses once says more than one it repeats.
				foreach ( $hits as $others ) {
					foreach ( $others as $other ) {
						if ( $other >= $from && $other < $from + $window - 20 ) {
							$score += 1 + 1 / count( $others );
							break;
						}
					}
				}

				if ( $score > $best || ( $score === $best && $from < $start ) ) {
					$best  = $score;
					$start = $from;
				}
			}
		}

		// Overlapping the opening: one longer run of text reads better.
		if ( $start <= strlen( $lead ) ) {
			return self::excerpt( $text, $start + $window );
		}

		$part  = substr( $text, $start, $window );
		$space = strpos( $part, ' ' );
		$part  = false === $space || $space > $before ? $part : substr( $part, $space + 1 );

		if ( $start + $window < strlen( $text ) ) {
			$space = strrpos( $part, ' ' );
			$part  = ( false === $space ? $part : substr( $part, 0, $space ) ) . '…';
		}

		return wp_check_invalid_utf8( $lead . ' ' . trim( $part ), true );
	}

	/**
	 * Trim to a word boundary.
	 *
	 * @param string $text  Source text.
	 * @param int    $chars Maximum characters.
	 * @return string
	 */
	private static function excerpt( $text, $chars ) {
		if ( strlen( $text ) <= $chars ) {
			return $text;
		}

		$cut   = substr( $text, 0, $chars );
		$space = strrpos( $cut, ' ' );

		return rtrim( false === $space ? $cut : substr( $cut, 0, $space ), " ,.;:" ) . '…';
	}

	/**
	 * Keep a result inside MAX_RESULT_BYTES by trimming its largest list.
	 *
	 * Applied to every tool, including contributed ones, because the expensive
	 * results are the ones nobody predicts. Trimming degrades gracefully: the
	 * shape survives and the agent is told what was dropped, so it can narrow
	 * the request rather than reasoning from a silent partial answer.
	 *
	 * @param mixed $payload Tool result.
	 * @return mixed
	 */
	private function bound( $payload ) {
		if ( ! is_array( $payload ) ) {
			return $payload;
		}

		$encoded = wp_json_encode( $payload );

		if ( false === $encoded || strlen( $encoded ) <= self::MAX_RESULT_BYTES ) {
			return $payload;
		}

		$dropped = array();

		for ( $pass = 0; $pass < 12; $pass++ ) {
			$key = $this->largest_list_key( $payload );

			if ( null === $key ) {
				break;
			}

			$total = count( $payload[ $key ] );
			$keep  = (int) max( 1, floor( $total / 2 ) );

			$payload[ $key ]  = array_slice( $payload[ $key ], 0, $keep );
			$dropped[ $key ]  = array( 'kept' => $keep, 'of' => $total );

			$encoded = wp_json_encode( $payload );

			if ( false === $encoded || strlen( $encoded ) <= self::MAX_RESULT_BYTES ) {
				break;
			}
		}

		if ( $dropped ) {
			$parts = array();

			foreach ( $dropped as $where => $info ) {
				$parts[] = sprintf( '%s (kept %d of %d)', $where, $info['kept'], $info['of'] );
			}

			$payload['truncated']         = true;
			$payload['truncation_notice'] = 'Result exceeded the size limit and was trimmed: '
				. implode( ', ', $parts )
				. '. Narrow the request to see the full set.';
		}

		return $payload;
	}

	/**
	 * Key of the longest top-level list in a payload.
	 *
	 * @param array $payload Payload to inspect.
	 * @return string|int|null
	 */
	private function largest_list_key( array $payload ) {
		$best  = null;
		$count = 1;

		foreach ( $payload as $key => $value ) {
			if ( is_array( $value ) && count( $value ) > $count && array_keys( $value ) === range( 0, count( $value ) - 1 ) ) {
				$best  = $key;
				$count = count( $value );
			}
		}

		return $best;
	}

	/**
	 * Clamp an integer argument.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @return int
	 */
	private function clamp( $value, $min, $max ) {
		return max( $min, min( $max, (int) $value ) );
	}
}
