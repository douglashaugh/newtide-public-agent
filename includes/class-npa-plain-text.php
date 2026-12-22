<?php
/**
 * Post content reduced to the words a visitor reads.
 *
 * Used wherever content leaves the page it was laid out on: the agent's Site
 * knowledge tools and the matching pages beside a search answer.
 *
 * **Why strip_shortcodes() is not enough (0.19.2).** Divi and similar builders
 * store a whole page as nested shortcodes with the prose inside them. Where
 * the builder has registered its shortcodes, strip_shortcodes() deletes the
 * prose along with the tags; where it has not — Divi does not on REST
 * requests — nothing is removed, and the agent reads kilobytes of layout
 * settings. So the builder's tags are taken out first, keeping what they wrap.
 *
 * @package NewTide\PublicAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class NPA_Plain_Text
 */
final class NPA_Plain_Text {

	/**
	 * Shortcode prefixes that belong to page builders: tags that wrap prose
	 * rather than embed an application.
	 */
	const BUILDER_PREFIXES = array(
		'et_pb_',     // Divi.
		'dsm_',       // Supreme Modules for Divi.
		'vc_',        // WPBakery.
		'fusion_',    // Avada.
		'av_',        // Enfold.
	);

	/**
	 * Attributes in which builders keep words the page shows, such as a
	 * blurb's heading. Everything else in a tag is layout.
	 */
	const TEXT_ATTRIBUTES = array( 'title', 'heading', 'subhead', 'button_text' );

	/**
	 * Readable text of some post content.
	 *
	 * Shortcodes are never executed: running them would render embedded
	 * applications into a payload that is meant to hold sentences.
	 *
	 * @param string $content Raw post content.
	 * @return string
	 */
	public static function from_content( $content ) {
		$text = self::unwrap_builder( (string) $content );
		$text = strip_shortcodes( $text );
		// So one table cell does not run into the next.
		$text = preg_replace( '/\s*<\/t[dh]>\s*<t[dh]\b[^>]*>\s*/i', ' | ', $text );
		// So a heading does not run into the paragraph after it.
		$text = preg_replace( '/<\/(?:p|div|h[1-6]|li|tr|blockquote|section|article)>|<br\s*\/?>/i', "$0\n", $text );
		$text = wp_strip_all_tags( $text, false );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[ \t]+/', ' ', $text );
		$text = preg_replace( "/ ?\r?\n ?/", "\n", (string) $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );

		return trim( (string) $text );
	}

	/**
	 * Remove page-builder tags, keeping what they wrap and the few attributes
	 * that hold visible words.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function unwrap_builder( $content ) {
		/**
		 * Filter the shortcode prefixes treated as page-builder layout.
		 *
		 * @param string[] $prefixes Prefixes, such as "et_pb_".
		 */
		$prefixes = (array) apply_filters( 'npa_builder_shortcode_prefixes', self::BUILDER_PREFIXES );
		$names    = array();
		foreach ( $prefixes as $prefix ) {
			if ( '' !== (string) $prefix ) {
				$names[] = preg_quote( (string) $prefix, '/' );
			}
		}

		if ( ! $names || false === strpos( $content, '[' ) ) {
			return $content;
		}

		// Quoted values may contain "]"; an unquoted one may not.
		$out = preg_replace_callback(
			'/\[(\/?)(?:' . implode( '|', $names ) . ')[a-z0-9_-]*((?:"[^"]*"|[^"\]]++)*+)\]/i',
			static function ( $m ) {
				return "\n" . ( '' === $m[1] ? self::visible_attributes( $m[2] ) : '' );
			},
			$content
		);

		return null === $out ? $content : $out;
	}

	/**
	 * The visible words among a builder tag's attributes, one per line.
	 *
	 * @param string $attributes Attribute string.
	 * @return string
	 */
	private static function visible_attributes( $attributes ) {
		if ( ! preg_match_all( '/(?<![a-z0-9_-])(' . implode( '|', self::TEXT_ATTRIBUTES ) . ')="([^"]*)"/i', $attributes, $found ) ) {
			return '';
		}

		$words = '';
		foreach ( $found[2] as $value ) {
			// Divi writes quotes and brackets inside a value as %22, %91 and %93.
			$value = trim( str_replace( array( '%22', '%91', '%93' ), array( '"', '[', ']' ), $value ) );
			// "@ET-DC@…" is a reference Divi resolves when it renders, not words.
			if ( '' !== $value && 0 !== strpos( $value, '@ET-' ) ) {
				$words .= $value . "\n";
			}
		}

		return $words;
	}
}
