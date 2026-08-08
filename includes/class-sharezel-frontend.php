<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and enqueues the share menu on the front end.
 */
class SHAREZEL_Frontend {

	/**
	 * Counter used to generate a unique list id per rendered menu instance,
	 * since a page can contain both the automatic footer menu and one or
	 * more [sharezel_share_menu] shortcode placements.
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Guards against enqueuing/localizing the frontend assets more than
	 * once per request — enqueue_frontend_assets() can now be reached from
	 * both the automatic hook and the shortcode's early wp_enqueue_scripts
	 * detection (and, defensively, from render() itself) on the same page.
	 *
	 * @var bool
	 */
	protected static $assets_enqueued = false;

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'output_menu' ) );
		add_filter( 'the_content', array( $this, 'maybe_append_inline_menu' ) );
	}

	/**
	 * Resolve the current post ID reliably, including on early hooks
	 * (wp_enqueue_scripts / wp_head) where the global $post / get_the_ID()
	 * may not be set up yet even on a singular request. get_queried_object_id()
	 * is populated as soon as WP has parsed the main query (by the `wp`
	 * action, well before wp_enqueue_scripts fires), so it's the reliable
	 * source here; get_the_ID() is only used as a fallback, and only when
	 * we're actually inside The Loop where it's meaningful.
	 *
	 * @return int Post ID, or 0 if none could be resolved.
	 */
	protected function get_current_post_id() {
		if ( is_singular() ) {
			$queried_id = get_queried_object_id();
			if ( $queried_id ) {
				return $queried_id;
			}
		}

		return in_the_loop() ? (int) get_the_ID() : 0;
	}

	/**
	 * Whether the share menu should render on the current request.
	 *
	 * @param int|null $post_id Optional resolved post ID (avoids re-resolving
	 *                          it when the caller already has one).
	 * @return bool
	 */
	protected function should_render( $post_id = null ) {
		if ( ! is_singular() ) {
			return false;
		}

		$post_id = null !== $post_id ? $post_id : $this->get_current_post_id();
		if ( ! $post_id ) {
			return false;
		}

		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );
		return in_array( get_post_type( $post_id ), $settings['post_types'], true );
	}

	/**
	 * Enqueue frontend CSS/JS + localize shared data. Used both by the
	 * automatic footer/inline menu (only when should_render() allows it —
	 * i.e. conditional on the current post type being enabled in Settings)
	 * and by the shortcode (which enqueues on-demand only when it actually
	 * outputs a menu, e.g. inside a widget or archive template). Either
	 * way, these assets are never loaded on a page that doesn't actually
	 * contain a Sharezel menu.
	 *
	 * @param int|null $post_id Optional reliable post ID for the current
	 *                          request (used to build exit-intent data).
	 *                          Falls back to the queried object / get_the_ID()
	 *                          when not supplied, e.g. widget/block contexts.
	 */
	public static function enqueue_frontend_assets( $post_id = null ) {
		// Enqueue/localize at most once per request — both the automatic
		// hook and the shortcode's early detection (below) can reach this.
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );

		wp_enqueue_style( 'sharezel-frontend', SHAREZEL_PLUGIN_URL . 'assets/css/frontend.css', array(), sharezel_asset_version( 'assets/css/frontend.css' ) );

		$frontend_deps = array();

		/*
		 * QR generation runs 100% client-side (Kazuhiko Arase's MIT-licensed
		 * qrcode-generator, vendored locally — no external QR image service
		 * is ever contacted), so the vendor script is only enqueued at all
		 * when the "QR code button" setting is on.
		 */
		if ( ! empty( $settings['qr_code'] ) ) {
			wp_enqueue_script( 'sharezel-qrcode', SHAREZEL_PLUGIN_URL . 'assets/js/sharezel-qrcode.js', array(), sharezel_asset_version( 'assets/js/sharezel-qrcode.js' ), true );
			$frontend_deps[] = 'sharezel-qrcode';
		}

		wp_enqueue_script( 'sharezel-frontend', SHAREZEL_PLUGIN_URL . 'assets/js/frontend.js', $frontend_deps, sharezel_asset_version( 'assets/js/frontend.js' ), true );

		// Platforms usable by the text-selection popup — same platforms (and
		// order) the admin picked for the main menu, minus Email (a mailto:
		// prompt is a poor fit for a "quote a sentence" popup).
		$quick_platforms = array();
		if ( ! empty( $settings['text_selection_share'] ) ) {
			$platforms = SHAREZEL_Platforms::get_platforms();
			foreach ( $settings['platforms'] as $key ) {
				if ( 'email' === $key || ! isset( $platforms[ $key ] ) ) {
					continue;
				}
				$quick_platforms[ $key ] = array(
					'label' => $platforms[ $key ]['label'],
					'url'   => $platforms[ $key ]['url'],
					'color' => $platforms[ $key ]['color'],
					'icon'  => $platforms[ $key ]['icon'],
				);
			}
		}

		/*
		 * Exit-intent platform data — fully-built (and, if UTM is on,
		 * UTM-tagged) share links/labels/icons for the current post, so
		 * frontend.js can build the whole modal without duplicating any
		 * URL-building logic. Only meaningful on a genuinely singular page:
		 * the shortcode can also run in an archive/widget context (see
		 * class-sharezel-shortcode.php), where "the post about to be left"
		 * isn't well-defined, so the exit-intent prompt simply doesn't
		 * activate there — email is left out for the same reason it's left
		 * out of the text-selection popup above (a mailto: prompt is a
		 * poor fit for an interruptive "before you go" moment).
		 */
		$exit_intent_platforms = array();
		if ( ! empty( $settings['exit_intent_enabled'] ) && is_singular() ) {
			// Prefer the reliable, explicitly-resolved post ID (works even
			// on early hooks before the global $post is set); fall back to
			// the queried object, then get_the_ID() for callers (e.g. the
			// shortcode/widget contexts) that don't pass one.
			$ei_post_id = $post_id ? $post_id : get_queried_object_id();
			if ( ! $ei_post_id ) {
				$ei_post_id = get_the_ID();
			}
			if ( $ei_post_id ) {
				$ei_permalink  = get_permalink( $ei_post_id );
				$ei_title      = html_entity_decode( get_the_title( $ei_post_id ), ENT_QUOTES, 'UTF-8' );
				$all_platforms = SHAREZEL_Platforms::get_platforms();

				foreach ( $settings['platforms'] as $key ) {
					if ( 'email' === $key || ! isset( $all_platforms[ $key ] ) ) {
						continue;
					}
					$platform = $all_platforms[ $key ];

					if ( 'copy_link' === $key ) {
						$exit_intent_platforms[ $key ] = array(
							'type'  => 'copy',
							'label' => $platform['label'],
							'color' => $platform['color'],
							'icon'  => $platform['icon'],
							'href'  => self::maybe_add_utm( html_entity_decode( $ei_permalink ), $key, $settings ),
						);
						continue;
					}

					$tagged_url                    = self::maybe_add_utm( html_entity_decode( $ei_permalink ), $key, $settings );
					$exit_intent_platforms[ $key ] = array(
						'type'  => 'link',
						'label' => $platform['label'],
						'color' => $platform['color'],
						'icon'  => $platform['icon'],
						'href'  => str_replace(
							array( '{url}', '{title}' ),
							array( rawurlencode( $tagged_url ), rawurlencode( $ei_title ) ),
							$platform['url']
						),
					);
				}
			}
		}

		wp_localize_script(
			'sharezel-frontend',
			'sharezelData',
			array(
				'copiedText'    => __( 'Link copied!', 'sharezel-social-share-buttons' ),
				'copyErrorText' => __( 'Could not copy link.', 'sharezel-social-share-buttons' ),
				/*
				 * Used only by the "sticky" style to find the main content
				 * column (to sit beside it) and the footer (to hide once it
				 * scrolls into view). Filterable since theme markup varies.
				 */
				'stickyContentSelector' => apply_filters( 'sharezel_sticky_content_selector', 'article .entry-content, .entry-content, article, #content, main' ),
				'stickyFooterSelector'  => apply_filters( 'sharezel_sticky_footer_selector', 'footer, .site-footer, #colophon' ),

				// QR modal.
				'qrEnabled'    => ! empty( $settings['qr_code'] ),
				'qrTitleText'  => __( 'Scan to open this page', 'sharezel-social-share-buttons' ),
				'qrCloseLabel' => __( 'Close', 'sharezel-social-share-buttons' ),
				'qrCloseIcon'  => SHAREZEL_Platforms::get_close_icon(),
				'qrOpenedText' => __( 'QR code opened.', 'sharezel-social-share-buttons' ),
				'qrErrorText'  => __( 'Could not generate QR code.', 'sharezel-social-share-buttons' ),

				// Text-selection popup.
				'selectionShareEnabled'   => ! empty( $settings['text_selection_share'] ),
				'selectionContentSelector' => apply_filters( 'sharezel_selection_content_selector', 'article .entry-content, .entry-content, article, #content, main' ),
				'selectionPlatforms'      => $quick_platforms,
				'selectionCopyLabel'      => __( 'Copy quote', 'sharezel-social-share-buttons' ),
				'selectionCopyIcon'       => SHAREZEL_Platforms::get_platform( 'copy_link' ) ? SHAREZEL_Platforms::get_platform( 'copy_link' )['icon'] : '',
				'openingText'             => /* translators: %s: platform name, e.g. "Facebook" */ __( 'Opening %s share window.', 'sharezel-social-share-buttons' ),

				// Exit-intent share prompt.
				'exitIntentEnabled'    => ! empty( $settings['exit_intent_enabled'] ) && ! empty( $exit_intent_platforms ),
				'exitIntentMinSeconds' => absint( $settings['exit_intent_min_seconds'] ),
				'exitIntentMessage'    => $settings['exit_intent_message'],
				'exitIntentPlatforms'  => $exit_intent_platforms,
				'exitIntentCloseLabel' => __( 'Close', 'sharezel-social-share-buttons' ),
				'exitIntentCloseIcon'  => SHAREZEL_Platforms::get_close_icon(),
				'exitIntentCopyLabel'  => __( 'Copy Link', 'sharezel-social-share-buttons' ),

				// Pinterest multi-image picker.
				'pinterestPickerEnabled'    => ! empty( $settings['pinterest_image_picker'] ) && in_array( 'pinterest', $settings['platforms'], true ),
				'pinterestContentSelector'  => apply_filters( 'sharezel_pinterest_content_selector', 'article .entry-content, .entry-content, article, #content, main' ),
				'pinterestPickerTitle'      => __( 'Choose an image to pin', 'sharezel-social-share-buttons' ),
				'pinterestPickerCloseLabel' => __( 'Close', 'sharezel-social-share-buttons' ),
				'pinterestPickerCloseIcon'  => SHAREZEL_Platforms::get_close_icon(),
				/* translators: %s: platform name, "Pinterest" */
				'pinterestOpeningText'      => __( 'Opening %s share window.', 'sharezel-social-share-buttons' ),
			)
		);
	}

	/**
	 * Enqueue frontend CSS/JS only where needed.
	 *
	 * Runs on wp_enqueue_scripts (before wp_head), and resolves the post ID
	 * via get_queried_object_id() first — the global $post / get_the_ID()
	 * isn't reliably populated this early — so the automatic menu's assets
	 * actually load instead of silently being skipped.
	 */
	public function enqueue_assets() {
		$post_id = $this->get_current_post_id();
		if ( ! $this->should_render( $post_id ) ) {
			return;
		}

		self::enqueue_frontend_assets( $post_id );
	}

	/**
	 * Output the floating/bar menu markup in the footer.
	 */
	public function output_menu() {
		$post_id = $this->get_current_post_id();
		if ( ! $this->should_render( $post_id ) ) {
			return;
		}

		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );

		if ( in_array( $settings['style'], array( 'inline', 'inline_top' ), true ) ) {
			return; // These variants are inserted via the_content instead.
		}

		echo self::build_menu_html( $settings, $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/**
	 * Append/prepend the inline variants directly to post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function maybe_append_inline_menu( $content ) {
		// the_content runs inside The Loop, so get_current_post_id() will
		// resolve via get_queried_object_id() (is_singular() context here).
		$post_id = $this->get_current_post_id();
		if ( ! $this->should_render( $post_id ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$settings = wp_parse_args( get_option( 'sharezel_settings', array() ), sharezel_default_settings() );

		if ( 'inline' === $settings['style'] ) {
			return $content . self::build_menu_html( $settings, $post_id );
		}

		if ( 'inline_top' === $settings['style'] ) {
			/*
			 * Prepending to the_content places the menu at the very start of
			 * the post's main content block. In virtually every WordPress
			 * theme the title (and any author byline, which themes render as
			 * template markup above the_content) already sit above this
			 * point, so this naturally lands "below the title, after the
			 * author name" without needing theme-specific markup detection.
			 */
			return self::build_menu_html( $settings, $post_id ) . $content;
		}

		return $content;
	}

	/**
	 * Appends admin-configured UTM parameters to a plain (not yet
	 * URL-encoded) URL, if the UTM builder is enabled. Any of the three
	 * fields may contain the token `{platform}`, replaced with the given
	 * platform key (e.g. "facebook", "copy_link", "qr_code") — this is how
	 * the default settings ("utm_source: {platform}") attribute each share
	 * channel separately with zero per-platform configuration needed. A
	 * field left blank in Settings is omitted entirely rather than added
	 * as an empty query parameter.
	 *
	 * @param string $url          Plain, decoded URL (e.g. from get_permalink()).
	 * @param string $platform_key Platform/channel key, substituted for {platform}.
	 * @param array  $settings     Plugin settings.
	 * @return string
	 */
	protected static function maybe_add_utm( $url, $platform_key, $settings ) {
		if ( empty( $settings['utm_enabled'] ) ) {
			return $url;
		}

		$args = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $field ) {
			$value = isset( $settings[ $field ] ) ? trim( (string) $settings[ $field ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			$args[ $field ] = sanitize_text_field( str_replace( '{platform}', $platform_key, $value ) );
		}

		return empty( $args ) ? $url : add_query_arg( $args, $url );
	}

	/**
	 * Build the share menu markup for the current post.
	 *
	 * Static so the shortcode class can reuse it without re-registering hooks.
	 *
	 * @param array    $settings Plugin settings.
	 * @param int|null $post_id  Optional explicit post ID (used by the shortcode).
	 * @return string
	 */
	public static function build_menu_html( $settings, $post_id = null ) {
		$post_id = $post_id ? $post_id : get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		$permalink   = get_permalink( $post_id );
		$plain_title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
		$title       = rawurlencode( $plain_title );

		// The "plain" (UTM-tagged, not-yet-encoded) URL used for Copy Link,
		// QR code, and native share — each gets its own utm_source via the
		// {platform} token, e.g. "copy_link", "qr_code", "native_share".
		$plain_url          = self::maybe_add_utm( html_entity_decode( $permalink ), 'copy_link', $settings );
		$plain_url_qr       = self::maybe_add_utm( html_entity_decode( $permalink ), 'qr_code', $settings );
		$plain_url_native   = self::maybe_add_utm( html_entity_decode( $permalink ), 'native_share', $settings );

		$platforms      = SHAREZEL_Platforms::get_platforms();
		$active         = array_intersect_key( $platforms, array_flip( $settings['platforms'] ) );
		// Preserve the admin-selected order.
		$ordered_active = array();
		foreach ( $settings['platforms'] as $key ) {
			if ( isset( $active[ $key ] ) ) {
				$ordered_active[ $key ] = $active[ $key ];
			}
		}

		if ( empty( $ordered_active ) ) {
			return '';
		}

		$style        = $settings['style'];
		// "Sticky" is documented/labeled as always left-anchored, and its
		// Settings-page Position field is hidden entirely for this style —
		// so any stored position value for it is stale leftover from
		// floating/bar, not a real user choice. Force "left" here so
		// existing saved settings render correctly even before Settings is
		// re-saved (see class-sharezel-settings.php for the save-time fix).
		$position     = 'sticky' === $style ? 'left' : $settings['position'];
		$shape        = $settings['icon_shape'];
		$color        = $settings['primary_color'];
		$bg_color     = $settings['bg_color'];
		$show_label   = ! empty( $settings['show_labels'] );
		$offset       = absint( $settings['vertical_offset'] );
		$native_share = ! empty( $settings['native_share'] );
		$dark_mode    = ! empty( $settings['dark_mode'] );
		$qr_code      = ! empty( $settings['qr_code'] );

		/*
		 * Share count badge (Phase 2 — seeded social proof). Computed at
		 * render time from cached post meta + current settings, so it's
		 * always instantly up to date with the Settings page — no cron
		 * wait needed for a seed number change to show up.
		 */
		$share_count_enabled = ! empty( $settings['share_count_enabled'] );
		$share_count         = $share_count_enabled ? SHAREZEL_Share_Counts::get_display_count( $post_id, $settings ) : 0;
		$show_share_count    = $share_count_enabled && $share_count > 0; // A "0 Shares" badge helps no one — just hide it.

		self::$instance_count++;
		$list_id = 'sharezel-list-' . self::$instance_count;

		$wrapper_classes = array(
			'sharezel-menu',
			'sharezel-style-' . sanitize_html_class( $style ),
			'sharezel-position-' . sanitize_html_class( $position ),
			'sharezel-shape-' . sanitize_html_class( $shape ),
		);
		if ( $show_share_count ) {
			$wrapper_classes[] = 'sharezel-has-count';
		}

		/*
		 * Dark mode auto-detection: only kicks in for visitors whose
		 * browser/OS reports `prefers-color-scheme: dark` (pure CSS, no
		 * JS needed — see the @media block in frontend.css), and only
		 * touches the background if it's still "light" — a deliberately
		 * chosen dark background is left exactly as configured.
		 */
		$dark_bg_color = '';
		if ( $dark_mode && self::is_light_color( $bg_color ) ) {
			$wrapper_classes[] = 'sharezel-darkmode-auto';
			$dark_bg_color     = '#1f2937';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>"
			style="<?php echo in_array( $style, array( 'floating', 'bar' ), true ) ? esc_attr( '--sharezel-offset:' . $offset . 'px;' ) : ''; ?>--sharezel-color:<?php echo esc_attr( $color ); ?>;--sharezel-bg-color:<?php echo esc_attr( $bg_color ); ?>;<?php echo $dark_bg_color ? '--sharezel-bg-color-dark:' . esc_attr( $dark_bg_color ) . ';' : ''; ?>"
			data-labels="<?php echo $show_label ? '1' : '0'; ?>"
			data-sharezel-copy-text="<?php echo esc_url( $plain_url ); ?>"
			data-sharezel-qr-text="<?php echo esc_url( $plain_url_qr ); ?>"
			data-sharezel-native-text="<?php echo esc_url( $plain_url_native ); ?>"
			data-sharezel-share-title="<?php echo esc_attr( $plain_title ); ?>">

			<?php if ( $show_share_count ) : ?>
				<span class="sharezel-share-count">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: formatted share count, e.g. "1.2K" */
							__( '%s Shares', 'sharezel-social-share-buttons' ),
							SHAREZEL_Share_Counts::format_count( $share_count )
						)
					);
					?>
				</span>
			<?php endif; ?>

			<?php if ( 'floating' === $style ) : ?>
				<button type="button" class="sharezel-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-label="<?php esc_attr_e( 'Open share menu', 'sharezel-social-share-buttons' ); ?>">
					<span class="sharezel-icon"><?php echo SHAREZEL_Platforms::get_toggle_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				</button>
			<?php endif; ?>

			<div class="sharezel-list" id="<?php echo esc_attr( $list_id ); ?>" <?php echo 'floating' === $style ? 'aria-hidden="true"' : ''; ?>>
				<?php if ( $native_share ) : ?>
					<button type="button" class="sharezel-item sharezel-native-share" data-platform="native_share" style="--sharezel-item-color:#111827" aria-label="<?php esc_attr_e( 'Share…', 'sharezel-social-share-buttons' ); ?>">
						<span class="sharezel-item-icon"><?php echo SHAREZEL_Platforms::get_native_share_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<?php if ( $show_label ) : ?><span class="sharezel-item-label"><?php esc_html_e( 'Share', 'sharezel-social-share-buttons' ); ?></span><?php endif; ?>
					</button>
				<?php endif; ?>

				<?php if ( $qr_code ) : ?>
					<button type="button" class="sharezel-item sharezel-qr-toggle" data-platform="qr_code" style="--sharezel-item-color:#111827" aria-label="<?php esc_attr_e( 'Show QR code', 'sharezel-social-share-buttons' ); ?>" aria-haspopup="dialog">
						<span class="sharezel-item-icon"><?php echo SHAREZEL_Platforms::get_qr_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<?php if ( $show_label ) : ?><span class="sharezel-item-label"><?php esc_html_e( 'QR code', 'sharezel-social-share-buttons' ); ?></span><?php endif; ?>
					</button>
				<?php endif; ?>

				<?php foreach ( $ordered_active as $key => $platform ) : ?>
					<?php if ( 'copy_link' === $key ) : ?>
						<button type="button" class="sharezel-item sharezel-copy-link" data-platform="copy_link" style="--sharezel-item-color:<?php echo esc_attr( $platform['color'] ); ?>" aria-label="<?php echo esc_attr( $platform['label'] ); ?>">
							<span class="sharezel-item-icon"><?php echo $platform['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<?php if ( $show_label ) : ?><span class="sharezel-item-label"><?php echo esc_html( $platform['label'] ); ?></span><?php endif; ?>
						</button>
					<?php else : ?>
						<?php
						$tagged_url = self::maybe_add_utm( html_entity_decode( $permalink ), $key, $settings );
						$share_url  = str_replace( array( '{url}', '{title}' ), array( rawurlencode( $tagged_url ), $title ), $platform['url'] );
						?>
						<a href="<?php echo esc_url( $share_url ); ?>"
							class="sharezel-item"
							data-platform="<?php echo esc_attr( $key ); ?>"
							style="--sharezel-item-color:<?php echo esc_attr( $platform['color'] ); ?>"
							target="_blank" rel="noopener noreferrer"
							aria-label="<?php echo esc_attr( $platform['label'] ); ?>"
							<?php echo 'email' !== $key ? 'data-sharezel-popup="1"' : ''; ?>>
							<span class="sharezel-item-icon"><?php echo $platform['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<?php if ( $show_label ) : ?><span class="sharezel-item-label"><?php echo esc_html( $platform['label'] ); ?></span><?php endif; ?>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>

				<?php if ( 'floating' === $style ) : ?>
					<noscript>
						<style>
							/*
							 * Zero-JS fallback: without frontend.js the .is-open
							 * class can never be added by a click handler, so
							 * force this specific instance's list open and back
							 * into normal flow. Every platform link above still
							 * works with no JavaScript at all — this rule only
							 * makes sure the visitor can actually SEE them.
							 */
							#<?php echo esc_attr( $list_id ); ?> {
								max-height: none !important;
								opacity: 1 !important;
								pointer-events: auto !important;
								position: static !important;
								transform: none !important;
								margin-top: 8px;
							}
						</style>
					</noscript>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $native_share ) : ?>
			<script>
			/*
			 * Tiny, inline, synchronous, per-instance feature detection.
			 * Runs immediately as the parser reaches this point in the
			 * HTML stream — i.e. before the browser's first paint of this
			 * menu — so adding the .sharezel-webshare class here never
			 * shows up as a post-paint layout shift. This is intentionally
			 * NOT in frontend.js: that file loads later (footer, deferred
			 * execution) which would make the native-share button appear
			 * to "pop in" after the page is already visible.
			 */
			(function(){
				var m = document.currentScript.previousElementSibling;
				if ( m && 'share' in navigator ) {
					m.classList.add( 'sharezel-webshare' );
				}
			})();
			</script>
		<?php endif; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * Whether a hex color is "light" enough that white/dark text or a dark
	 * mode background swap would read better against it, using the
	 * standard relative-luminance approximation (ITU-R BT.601).
	 *
	 * @param string $hex Hex color, e.g. '#ffffff' or '#fff'.
	 * @return bool
	 */
	protected static function is_light_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			// Not a recognizable hex color — treat as "not light" so we
			// never override something we can't confidently parse.
			return false;
		}

		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		$luminance = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;

		return $luminance > 0.6;
	}
}
