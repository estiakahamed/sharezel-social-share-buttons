<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [sharezel_share_menu] shortcode — lets users drop the menu anywhere manually.
 */
class SHAREZEL_Shortcode {

	public function __construct() {
		add_shortcode( 'sharezel_share_menu', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_early' ) );
	}

	/**
	 * Detect [sharezel_share_menu] in the queried singular post's content
	 * early enough (wp_enqueue_scripts, before wp_head) to enqueue its
	 * CSS/JS in time. Shortcodes only actually run during the_content, which
	 * fires after wp_head — enqueuing from render() alone is too late for
	 * styles/scripts printed in the header, so we scan post_content up front
	 * instead. This only fires when the shortcode is really present, so
	 * pages/widgets that never use it still never load Sharezel's assets.
	 */
	public function maybe_enqueue_early() {
		if ( ! is_singular() ) {
			return; // Archive/widget usage is handled defensively by render() instead.
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post || ! has_shortcode( $post->post_content, 'sharezel_share_menu' ) ) {
			return;
		}

		SHAREZEL_Frontend::enqueue_frontend_assets( $post_id );
	}

	/**
	 * Render the shortcode output.
	 *
	 * Also defensively enqueues assets here for contexts where the early
	 * wp_enqueue_scripts detection above can't see the shortcode in advance
	 * (widgets, blocks/templates outside the queried post_content, archive
	 * loops, etc.). enqueue_frontend_assets() guards against double
	 * enqueuing/localizing, so this is a no-op when maybe_enqueue_early()
	 * already handled it.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'sharezel_share_menu'
		);

		$post_id = $atts['id'] ? absint( $atts['id'] ) : get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		// Conditional loading: in the normal singular-post-content case
		// these were already enqueued early (before wp_head) by
		// maybe_enqueue_early(); this call is the fallback for widget/block/
		// template contexts that method can't detect in advance. Either way,
		// a page/widget that never uses [sharezel_share_menu] never loads
		// Sharezel's CSS/JS at all, and the class-level guard prevents a
		// second, redundant enqueue/localize here.
		//
		// Deliberately NOT passing $post_id here: it may come from this
		// shortcode's own id="123" attribute (which post's menu to display),
		// which is independent of exit-intent's "the page currently being
		// left" — that should still resolve to the actual current page, so
		// we let enqueue_frontend_assets() fall back to the queried
		// object / get_the_ID() on its own.
		SHAREZEL_Frontend::enqueue_frontend_assets();

		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );

		// Shortcode placements always render as an inline-style block,
		// regardless of the global style setting, since they're placed
		// intentionally by the user in specific content.
		$settings['style'] = 'inline';

		return SHAREZEL_Frontend::build_menu_html( $settings, $post_id );
	}
}
