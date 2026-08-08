<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share Counts — background caching + seeded social proof.
 *
 * Two things live here, both scoped by the "Share count display" setting:
 *
 * 1. A WP-Cron job that fetches "real" share counts in small batches in the
 *    background and caches them in post meta, so nothing ever touches a
 *    remote API during a visitor's page load.
 * 2. The blending logic that adds an admin-configured "seed" number (global,
 *    or overridden per post) on top of whatever real count is cached, for
 *    social proof on new/low-traffic posts.
 *
 * IMPORTANT REALITY CHECK: Facebook, X/Twitter, LinkedIn, and Pinterest have
 * all shut down their free, keyless public share-count endpoints over the
 * years — there is currently no free way to fetch a real share count from
 * any major platform. Every "provider" below is written to fail safely
 * (return null, change nothing) when it isn't configured, so out of the box
 * the displayed count is simply the seed number — which is exactly what was
 * asked for ("without breaking on missing APIs"). The one built-in provider
 * (SharedCount.com) only activates if you supply your own API key via the
 * `sharezel_sharedcount_api_key` filter; see readme.txt.
 */
class SHAREZEL_Share_Counts {

	const META_KEY         = '_sharezel_share_count';         // Cached real counts (array): ['real' => [...], 'total_real' => int].
	const META_UPDATED_KEY = '_sharezel_share_count_updated'; // Unix timestamp of the last fetch attempt — used only to pick the stalest posts each cron run.
	const META_SEED_KEY    = '_sharezel_share_count_seed';    // Per-post seed override; '' / absent means "use the global default".
	const CRON_HOOK        = 'sharezel_refresh_share_counts';
	const CRON_INTERVAL    = 'sharezel_six_hours';
	const BATCH_SIZE       = 15; // Posts refreshed per cron run — keeps each run light regardless of site size.
	const NONCE_ACTION     = 'sharezel_save_share_count';

	public function __construct() {
		add_filter( 'cron_schedules', array( $this, 'register_cron_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::CRON_HOOK, array( $this, 'run_cron_batch' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 1 );
		add_action( 'admin_init', array( $this, 'maybe_handle_manual_refresh' ) );
	}

	/**
	 * Schedule the cron job. Called from the plugin's activation hook.
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON_INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule the cron job. Called from the plugin's deactivation hook.
	 */
	public static function deactivate() {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Registers a 6-hour interval for the cron job. Share counts don't need
	 * to be near-real-time, and checking less often is kinder to whatever
	 * remote API a site owner eventually wires in via the provider filter.
	 *
	 * @param array $schedules
	 * @return array
	 */
	public function register_cron_interval( $schedules ) {
		$schedules[ self::CRON_INTERVAL ] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 6 hours (Sharezel share counts)', 'sharezel-social-share-buttons' ),
		);
		return $schedules;
	}

	/**
	 * The cron callback: refreshes a small batch of the stalest posts.
	 * Runs via WP-Cron's normal non-blocking loopback request — never
	 * inline during a visitor's page load, and does nothing at all (no
	 * query, no HTTP request) when the feature is switched off.
	 */
	public function run_cron_batch() {
		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );

		if ( empty( $settings['share_count_enabled'] ) ) {
			return;
		}

		$post_types = ! empty( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );

		$query = new WP_Query(
			array(
				'post_type'           => $post_types,
				'post_status'         => 'publish',
				'posts_per_page'      => self::BATCH_SIZE,
				'fields'              => 'ids',
				'orderby'             => 'meta_value_num',
				'order'               => 'ASC',
				'meta_key'            => self::META_UPDATED_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, rate-limited batch; needed to order by staleness so every post eventually gets refreshed.
				'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => self::META_UPDATED_KEY, 'compare' => 'NOT EXISTS' ), // Never-fetched posts go first.
					array( 'key' => self::META_UPDATED_KEY, 'compare' => 'EXISTS' ),
				),
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		foreach ( $query->posts as $post_id ) {
			self::refresh_post_count( (int) $post_id );
		}
	}

	/**
	 * Fetch + cache real share counts for one post. Safe to call directly
	 * (e.g. the manual "Refresh now" link below) as well as from the cron
	 * batch. Never throws, never fatals — every provider call is guarded.
	 *
	 * @param int $post_id
	 */
	public static function refresh_post_count( $post_id ) {
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}

		$real = array();
		foreach ( self::get_providers() as $key => $callback ) {
			if ( ! is_callable( $callback ) ) {
				continue;
			}
			$count = call_user_func( $callback, $url, $post_id );
			// null means "nothing to report" (not configured, or the
			// request failed) — never recorded as a fabricated zero.
			if ( null !== $count && is_int( $count ) && $count >= 0 ) {
				$real[ $key ] = $count;
			}
		}

		update_post_meta(
			$post_id,
			self::META_KEY,
			array(
				'real'       => $real,
				'total_real' => array_sum( $real ),
			)
		);
		update_post_meta( $post_id, self::META_UPDATED_KEY, time() );
	}

	/**
	 * Registered real-count providers: platform/source key => callable
	 * (string $url, int $post_id) : int|null. Filterable so a site owner
	 * or developer can register their own (e.g. an internally tracked
	 * count) without touching plugin code.
	 *
	 * @return callable[]
	 */
	protected static function get_providers() {
		return apply_filters(
			'sharezel_share_count_providers',
			array(
				'sharedcount' => array( __CLASS__, 'fetch_via_sharedcount' ),
			)
		);
	}

	/**
	 * Optional real-count provider via SharedCount.com's API (reports
	 * Facebook + Pinterest engagement). Requires your own API key — get
	 * one at https://www.sharedcount.com/ and filter it in, e.g. in your
	 * theme's functions.php or a small site-specific plugin:
	 *
	 *     add_filter( 'sharezel_sharedcount_api_key', function () {
	 *         return 'your-api-key-here';
	 *     } );
	 *
	 * With no key filtered in, this returns null immediately — no HTTP
	 * request is made, so it costs nothing when left unconfigured.
	 *
	 * @param string $url
	 * @return int|null
	 */
	protected static function fetch_via_sharedcount( $url ) {
		$api_key = apply_filters( 'sharezel_sharedcount_api_key', '' );
		if ( empty( $api_key ) ) {
			return null;
		}

		// Pass the plain (not pre-encoded) URL — add_query_arg() builds the
		// final query string itself, so encoding it here first would send a
		// double-encoded "url" value to SharedCount.
		$endpoint = add_query_arg(
			array(
				'url'    => $url,
				'apikey' => $api_key,
			),
			'https://api.sharedcount.com/v1.1/'
		);

		$response = wp_remote_get( $endpoint, array( 'timeout' => 5 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$total = 0;
		if ( isset( $data['Pinterest'] ) ) {
			$total += absint( $data['Pinterest'] );
		}
		if ( isset( $data['Facebook']['total_count'] ) ) {
			$total += absint( $data['Facebook']['total_count'] );
		}

		return $total;
	}

	/**
	 * The number actually shown to visitors: the configured seed (per-post
	 * override, else the site-wide default) plus whatever real count is
	 * currently cached. Computed at render time — not baked into the
	 * cached meta — so changing the seed anywhere takes effect immediately
	 * without waiting for the next cron run.
	 *
	 * @param int   $post_id
	 * @param array $settings Plugin settings (already merged with defaults).
	 * @return int
	 */
	public static function get_display_count( $post_id, $settings ) {
		$cached     = get_post_meta( $post_id, self::META_KEY, true );
		$total_real = ( is_array( $cached ) && isset( $cached['total_real'] ) ) ? absint( $cached['total_real'] ) : 0;

		$override = get_post_meta( $post_id, self::META_SEED_KEY, true );
		$seed     = ( '' !== $override && is_numeric( $override ) )
			? max( 0, absint( $override ) )
			: max( 0, absint( $settings['share_count_seed'] ?? 0 ) );

		return $seed + $total_real;
	}

	/**
	 * Human-friendly formatting for large counts, e.g. 12345 -> "12.3K".
	 *
	 * @param int $count
	 * @return string
	 */
	public static function format_count( $count ) {
		$count = absint( $count );

		if ( $count >= 1000000 ) {
			return rtrim( rtrim( number_format( $count / 1000000, 1 ), '0' ), '.' ) . 'M';
		}
		if ( $count >= 1000 ) {
			return rtrim( rtrim( number_format( $count / 1000, 1 ), '0' ), '.' ) . 'K';
		}
		return (string) $count;
	}

	/* -----------------------------------------------------------------
	 * Per-post seed override (meta box on the post edit screen).
	 * ----------------------------------------------------------------- */

	/**
	 * Registers the meta box, only on the post types Sharezel is enabled
	 * for, and only when the share count feature itself is on.
	 */
	public function add_meta_box() {
		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );
		if ( empty( $settings['share_count_enabled'] ) ) {
			return;
		}

		$post_types = ! empty( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );
		add_meta_box(
			'sharezel-share-count',
			__( 'Sharezel Share Count', 'sharezel-social-share-buttons' ),
			array( $this, 'render_meta_box' ),
			$post_types,
			'side',
			'default'
		);
	}

	/**
	 * @param WP_Post $post
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, 'sharezel_share_count_nonce' );

		$settings    = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );
		$global_seed = absint( $settings['share_count_seed'] ?? 0 );
		$override    = get_post_meta( $post->ID, self::META_SEED_KEY, true );
		$cached      = get_post_meta( $post->ID, self::META_KEY, true );
		$total_real  = ( is_array( $cached ) && isset( $cached['total_real'] ) ) ? absint( $cached['total_real'] ) : 0;
		$updated     = get_post_meta( $post->ID, self::META_UPDATED_KEY, true );
		?>
		<p>
			<label for="sharezel_share_count_seed"><strong><?php esc_html_e( 'Seed override for this post', 'sharezel-social-share-buttons' ); ?></strong></label><br />
			<input type="number" min="0" id="sharezel_share_count_seed" name="sharezel_share_count_seed"
				value="<?php echo esc_attr( $override ); ?>"
				placeholder="<?php echo esc_attr(
					sprintf(
						/* translators: %d: the site-wide default seed number */
						__( 'Use global default (%d)', 'sharezel-social-share-buttons' ),
						$global_seed
					)
				); ?>" class="small-text" />
		</p>
		<p class="description"><?php esc_html_e( 'Leave blank to use the site-wide default set in Settings > Sharezel.', 'sharezel-social-share-buttons' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: 1: real cached share count, 2: last-checked relative time or "never yet" */
				esc_html__( 'Real cached count: %1$d (last checked: %2$s)', 'sharezel-social-share-buttons' ),
				(int) $total_real,
				$updated ? esc_html( human_time_diff( (int) $updated ) . ' ' . __( 'ago', 'sharezel-social-share-buttons' ) ) : esc_html__( 'never yet', 'sharezel-social-share-buttons' )
			);
			?>
		</p>
		<p>
			<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'sharezel_refresh_count', '1' ), self::NONCE_ACTION . '_' . $post->ID, 'sharezel_refresh_nonce' ) ); ?>">
				<?php esc_html_e( 'Refresh real count now', 'sharezel-social-share-buttons' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Saves the per-post seed override.
	 *
	 * @param int $post_id
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['sharezel_share_count_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sharezel_share_count_nonce'] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['sharezel_share_count_seed'] ) && '' !== $_POST['sharezel_share_count_seed'] ) {
			update_post_meta( $post_id, self::META_SEED_KEY, max( 0, absint( $_POST['sharezel_share_count_seed'] ) ) );
		} else {
			delete_post_meta( $post_id, self::META_SEED_KEY );
		}
	}

	/**
	 * Handles the meta box's "Refresh real count now" link: a plain GET
	 * action (no AJAX needed) that re-fetches just that one post, then
	 * redirects back to a clean edit URL.
	 */
	public function maybe_handle_manual_refresh() {
		if ( empty( $_GET['sharezel_refresh_count'] ) || empty( $_GET['post'] ) ) {
			return;
		}

		$post_id = absint( $_GET['post'] );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! isset( $_GET['sharezel_refresh_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sharezel_refresh_nonce'] ) ), self::NONCE_ACTION . '_' . $post_id ) ) {
			return;
		}

		self::refresh_post_count( $post_id );
		wp_safe_redirect( remove_query_arg( array( 'sharezel_refresh_count', 'sharezel_refresh_nonce' ) ) );
		exit;
	}

	/**
	 * Deletes every post's cached share-count meta. Used on uninstall.
	 */
	public static function delete_all_meta() {
		global $wpdb;
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::META_KEY ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::META_UPDATED_KEY ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::META_SEED_KEY ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
