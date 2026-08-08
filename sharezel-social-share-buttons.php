<?php
/**
 * Plugin Name:       Sharezel – Social Share Buttons
 * Plugin URI:        https://wordpress.org/plugins/sharezel-social-share-buttons/
 * Description:       A lightweight, customizable floating/bar/inline social share menu for your posts and pages. No analytics, no visitor tracking — all icons are inline SVG. See the External services section of the readme for what happens when a share icon is clicked.
 * Version:           1.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Estiak
 * Author URI:        https://profiles.wordpress.org/estiakahamed/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sharezel-social-share-buttons
 * Domain Path:       /languages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHAREZEL_VERSION', '1.2.0' );
define( 'SHAREZEL_PLUGIN_FILE', __FILE__ );
define( 'SHAREZEL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHAREZEL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SHAREZEL_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Cache-busting version string for a plugin asset file (CSS/JS).
 *
 * Uses the file's own last-modified time rather than the static
 * SHAREZEL_VERSION constant. That way, whenever frontend.css / frontend.js /
 * admin.js actually change — whether from a real plugin update or a manual
 * edit — the `?ver=` query string WordPress appends changes automatically.
 * No one has to remember to bump SHAREZEL_VERSION for a browser or CDN
 * (Cloudflare, etc.) to stop serving the previously cached file. Falls back
 * to SHAREZEL_VERSION if the file can't be stat'd.
 *
 * @param string $relative_path Path relative to the plugin root, e.g. 'assets/css/frontend.css'.
 * @return string
 */
function sharezel_asset_version( $relative_path ) {
	$full_path = SHAREZEL_PLUGIN_DIR . $relative_path;
	$mtime     = file_exists( $full_path ) ? filemtime( $full_path ) : false;
	return $mtime ? (string) $mtime : SHAREZEL_VERSION;
}

/**
 * Include required class files.
 */
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-platforms.php';
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-settings.php';
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-frontend.php';
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-shortcode.php';
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-share-counts.php';
require_once SHAREZEL_PLUGIN_DIR . 'includes/class-sharezel-cache-purge.php';

/**
 * Bootstrap the plugin.
 */
function sharezel_init_plugin() {
	new SHAREZEL_Settings();
	new SHAREZEL_Frontend();
	new SHAREZEL_Shortcode();
	new SHAREZEL_Share_Counts();
	new SHAREZEL_Cache_Purge();
}
add_action( 'plugins_loaded', 'sharezel_init_plugin', 20 );

/**
 * Default settings used on activation.
 */
function sharezel_default_settings() {
	return array(
		'post_types'    => array( 'post' ),
		'platforms'     => array( 'facebook', 'whatsapp', 'x', 'telegram', 'linkedin', 'pinterest', 'email', 'copy_link' ),
		'style'         => 'floating', // floating | bar | inline | inline_top | sticky
		'position'      => 'right',    // left | right (floating), top | bottom (bar) — unused by inline/inline_top/sticky
		'icon_shape'    => 'circle',   // circle | rounded | square
		'primary_color' => '#2563eb',
		'bg_color'      => '#ffffff',
		'show_labels'   => 0,
		'vertical_offset' => 40,
		// Adds a "native share" button that opens the device's own OS
		// share sheet via the Web Share API on browsers that support
		// it (mainly mobile). Progressive enhancement only — falls
		// back to nothing extra on unsupported browsers, so it's safe
		// to default on.
		'native_share'  => 1,
		// When on, and only when the admin-chosen background color is
		// still light (the default #ffffff, or anything else visually
		// "light"), the menu automatically swaps to a dark-friendly
		// background for visitors whose OS/browser is in dark mode
		// (via `prefers-color-scheme: dark`). Deliberately chosen dark
		// background colors are left untouched either way, since
		// that's already an intentional admin choice.
		'dark_mode'     => 1,
		// Adds a "Show QR code" button to the menu that opens a small
		// modal with a scannable QR code for the current page — handy
		// for mobile-to-mobile or offline sharing. Generated entirely
		// client-side (no external QR image service), so nothing about
		// the visitor or the URL is ever sent to a third party.
		'qr_code'       => 1,
		/*
		 * When on, selecting/highlighting text inside the post content
		 * shows a small "share this quote" popup near the selection,
		 * using the same platforms chosen above. Off by default since
		 * it's a more visible behavior change than the other additive
		 * options here — sites can opt in from Settings.
		 */
		'text_selection_share' => 0,
		/*
		 * Phase 2 — Growth & Virality: "seeded social proof" share counts.
		 * Off by default (it's a visible content change, same reasoning as
		 * text_selection_share above). The displayed number is this seed
		 * plus whatever real count is cached in post meta by the
		 * background cron job — see class-sharezel-share-counts.php.
		 */
		'share_count_enabled' => 0,
		'share_count_seed'    => 0, // Site-wide default; overridable per post from the post edit screen.

		/*
		 * Phase 2 — UTM campaign builder. Off by default; when on, these
		 * are appended to every generated share link (including Copy Link,
		 * QR code, and native share). `{platform}` in any of the three
		 * fields is replaced with the platform's key (e.g. "facebook"),
		 * so the default utm_source setting attributes each channel
		 * separately without any per-platform configuration needed.
		 */
		'utm_enabled'  => 0,
		'utm_source'   => '{platform}',
		'utm_medium'   => 'social',
		'utm_campaign' => '',

		/*
		 * Phase 2 — exit-intent share prompt. Off by default (it's an
		 * interruptive UI pattern, more so than anything else in this
		 * plugin). Detected via mouseleave toward the top of the viewport
		 * on desktop, and a fast upward scroll near the top of the page on
		 * mobile — see frontend.js. Shown at most once per browser session
		 * (sessionStorage), and never before the visitor has been on the
		 * page for at least exit_intent_min_seconds, so it doesn't
		 * interrupt someone who bounces immediately.
		 */
		'exit_intent_enabled'     => 0,
		'exit_intent_min_seconds' => 8,
		'exit_intent_message'     => 'Enjoying this? Share it before you go!',

		/*
		 * Phase 2 — Pinterest multi-image picker. Off by default. When on
		 * (and Pinterest is one of the active platforms), clicking the
		 * Pinterest icon first shows a thumbnail grid of the images found
		 * in the post content so the visitor can pick which one gets
		 * pinned, instead of leaving the image choice up to Pinterest's
		 * own (often unreliable) auto-detection. Falls back to Pinterest's
		 * normal sharing behavior if the post has no usable images.
		 */
		'pinterest_image_picker' => 0,

		/*
		 * Cache & CDN — auto-purge on settings save.
		 *
		 * Popular server-side cache plugins (WP Rocket, LiteSpeed Cache,
		 * W3 Total Cache, WP Super Cache, Autoptimize) are detected and
		 * purged automatically whenever these settings change — no
		 * credentials needed for those, since they run on the same server.
		 * Cloudflare sits in front of the server, so purging it needs an
		 * API token + zone ID the admin provides here; left blank, Cloudflare
		 * purging is simply skipped.
		 */
		'cloudflare_zone_id'    => '',
		'cloudflare_api_token'  => '',
	);
}

/**
 * Runs on plugin activation — sets sane defaults without overwriting
 * existing settings on reactivation.
 */
function sharezel_activate_plugin() {
	if ( false === get_option( 'sharezel_settings' ) ) {
		add_option( 'sharezel_settings', sharezel_default_settings() );
	}
	SHAREZEL_Share_Counts::activate();
}
register_activation_hook( __FILE__, 'sharezel_activate_plugin' );

/**
 * Runs on plugin deactivation — stops the background share-count job.
 * Doesn't touch any saved settings or cached counts (those only go away
 * via uninstall.php, i.e. when the plugin is actually deleted).
 */
function sharezel_deactivate_plugin() {
	SHAREZEL_Share_Counts::deactivate();
}
register_deactivation_hook( __FILE__, 'sharezel_deactivate_plugin' );

/**
 * Add a "Settings" link on the Plugins list page.
 */
function sharezel_settings_action_link( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=sharezel-social-share-buttons' ) ) . '">' . esc_html__( 'Settings', 'sharezel-social-share-buttons' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . SHAREZEL_PLUGIN_BASENAME, 'sharezel_settings_action_link' );
