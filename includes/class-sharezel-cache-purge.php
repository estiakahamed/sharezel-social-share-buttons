<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auto-purges known caching layers whenever Sharezel settings change, so a
 * style/layout fix is visible immediately instead of waiting for a cache
 * plugin's own expiry window or a manual purge in a separate dashboard.
 *
 * This does NOT solve stale browser caching on its own — that part is
 * handled by sharezel_asset_version() (filemtime-based `?ver=`, so the CSS/JS
 * URL itself changes whenever the file's contents do). This class handles
 * the other half: server-side full-page caches and CDNs, which cache the
 * *rendered HTML* (including whatever asset URL was in it at the time), and
 * a CDN can also cache the asset files themselves independently of query
 * strings if configured to ignore them.
 */
class SHAREZEL_Cache_Purge {

	public function __construct() {
		// Fires only when the option's value actually changes — not on
		// every settings-page save if nothing was different.
		add_action( 'update_option_sharezel_settings', array( $this, 'purge_all' ), 10, 0 );

		// Manual "Purge Cache Now" button on the settings page.
		add_action( 'admin_post_sharezel_purge_cache', array( $this, 'handle_manual_purge' ) );
	}

	/**
	 * Purge every detected caching layer. Safe to call even when none of
	 * these plugins are installed or Cloudflare isn't configured — each
	 * check is a no-op when its plugin/credentials aren't present.
	 */
	public function purge_all() {
		$this->purge_wp_rocket();
		$this->purge_litespeed_cache();
		$this->purge_w3_total_cache();
		$this->purge_wp_super_cache();
		$this->purge_autoptimize();
		$this->purge_cloudflare();
	}

	/**
	 * WP Rocket — clears the whole page cache (not just this site's, in
	 * multisite; rocket_clean_domain() is the documented "everything" call).
	 */
	protected function purge_wp_rocket() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}

	/**
	 * LiteSpeed Cache — fires the plugin's own documented purge-all hook
	 * rather than calling an internal class directly, so it keeps working
	 * across LiteSpeed Cache versions that refactor their internals.
	 */
	protected function purge_litespeed_cache() {
		if ( has_action( 'litespeed_purge_all' ) || defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
		}
	}

	/**
	 * W3 Total Cache.
	 */
	protected function purge_w3_total_cache() {
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
	}

	/**
	 * WP Super Cache.
	 */
	protected function purge_wp_super_cache() {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
	}

	/**
	 * Autoptimize — clears its combined/minified CSS & JS cache, which is
	 * the specific layer that would otherwise keep serving a pre-fix,
	 * combined copy of frontend.css independent of our own `?ver=`.
	 */
	protected function purge_autoptimize() {
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
		}
	}

	/**
	 * Whether a string looks like a real Cloudflare zone ID (a 32-character
	 * lowercase hex string — the format Cloudflare has always issued them
	 * in). Guards against building a request URL out of garbage/partial
	 * input (e.g. a copy-paste mistake, or a malformed external write to
	 * the option — see sanitize_settings() hardening in class-sharezel-settings.php),
	 * which would otherwise silently hit a 400/404 on every single save.
	 *
	 * @param string $zone_id
	 * @return bool
	 */
	protected function is_valid_cloudflare_zone_id( $zone_id ) {
		return (bool) preg_match( '/^[a-f0-9]{32}$/', $zone_id );
	}

	/**
	 * Cloudflare zone ID + API token from settings, only when both are
	 * present AND the zone ID is well-formed. Returns null otherwise so
	 * every call site has one place to no-op against.
	 *
	 * @return array{zone_id:string,token:string}|null
	 */
	protected function get_cloudflare_credentials() {
		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );
		$zone_id  = trim( (string) ( $settings['cloudflare_zone_id'] ?? '' ) );
		$token    = trim( (string) ( $settings['cloudflare_api_token'] ?? '' ) );

		if ( '' === $zone_id || '' === $token || ! $this->is_valid_cloudflare_zone_id( $zone_id ) ) {
			return null;
		}

		return array(
			'zone_id' => $zone_id,
			'token'   => $token,
		);
	}

	/**
	 * Shared request args for the Cloudflare "purge everything" call. The
	 * token only ever lives in this one Authorization header, built fresh
	 * for each call — never returned, logged, or passed through a notice,
	 * URL, or localized script data.
	 *
	 * @param string $token
	 * @param bool   $blocking
	 * @return array
	 */
	protected function build_cloudflare_purge_request( $token, $blocking ) {
		return array(
			'headers'  => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'     => wp_json_encode( array( 'purge_everything' => true ) ),
			'timeout'  => $blocking ? 15 : 5,
			'blocking' => $blocking,
		);
	}

	/**
	 * Cloudflare — the one layer that isn't a WordPress plugin, so it needs
	 * an API token + zone ID (entered in Settings) rather than a function
	 * call. Silently does nothing if either is missing or the zone ID
	 * doesn't look valid, so sites without Cloudflare configured are
	 * unaffected.
	 *
	 * This is the automatic path, triggered on every settings save via
	 * update_option_sharezel_settings — genuinely fire-and-forget
	 * (`blocking => false`), so a slow or unreachable Cloudflare API can
	 * never make Save Changes hang. Nothing here inspects or reports the
	 * result; use the manual "Purge Cache Now" button (handle_manual_purge()
	 * below) for a purge whose outcome you actually need to see.
	 */
	protected function purge_cloudflare() {
		$credentials = $this->get_cloudflare_credentials();
		if ( null === $credentials ) {
			return;
		}

		wp_remote_post(
			"https://api.cloudflare.com/client/v4/zones/{$credentials['zone_id']}/purge_cache",
			$this->build_cloudflare_purge_request( $credentials['token'], false )
		);
	}

	/**
	 * Handles the manual "Purge Cache Now" button — same purge routine, but
	 * with a visible admin notice reporting what happened (specifically for
	 * Cloudflare, since that's the one call worth reporting failures on).
	 */
	public function handle_manual_purge() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sharezel_purge_cache' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'sharezel-social-share-buttons' ) );
		}

		$this->purge_wp_rocket();
		$this->purge_litespeed_cache();
		$this->purge_w3_total_cache();
		$this->purge_wp_super_cache();
		$this->purge_autoptimize();

		$settings       = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );
		$raw_zone_id    = trim( (string) ( $settings['cloudflare_zone_id'] ?? '' ) );
		$raw_token      = trim( (string) ( $settings['cloudflare_api_token'] ?? '' ) );
		$credentials    = $this->get_cloudflare_credentials();
		$result_key     = 'sharezel_purged';
		$cf_configured  = ( '' !== $raw_zone_id || '' !== $raw_token );

		if ( $cf_configured && null === $credentials ) {
			// Something is filled in, but didn't pass validation (most likely
			// a malformed Zone ID) — report that plainly rather than a
			// silent no-op that a "Purge Cache Now" click would otherwise
			// read as "everything succeeded".
			$result_key = 'sharezel_purge_cf_invalid';
		} elseif ( null !== $credentials ) {
			$response = wp_remote_post(
				"https://api.cloudflare.com/client/v4/zones/{$credentials['zone_id']}/purge_cache",
				$this->build_cloudflare_purge_request( $credentials['token'], true )
			);

			if ( is_wp_error( $response ) ) {
				$result_key = 'sharezel_purge_cf_failed';
			} else {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( empty( $body['success'] ) ) {
					$result_key = 'sharezel_purge_cf_failed';
				}
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'sharezel-social-share-buttons',
					'notice' => $result_key,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
