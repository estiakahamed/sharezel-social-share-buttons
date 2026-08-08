<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings > Share Menu admin page.
 */
class SHAREZEL_Settings {

	const OPTION_KEY = 'sharezel_settings';
	const PAGE_SLUG  = 'sharezel-social-share-buttons';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Add the settings page under Settings.
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Sharezel', 'sharezel-social-share-buttons' ),
			__( 'Sharezel', 'sharezel-social-share-buttons' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register the option + sanitize callback.
	 */
	public function register_settings() {
		register_setting(
			'sharezel_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => sharezel_default_settings(),
			)
		);
	}

	/**
	 * Enqueue color picker + admin JS/CSS only on our settings screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'sharezel-admin', SHAREZEL_PLUGIN_URL . 'assets/css/admin.css', array(), sharezel_asset_version( 'assets/css/admin.css' ) );
		// The live preview reuses the real front-end stylesheet so what
		// you see in Settings matches the actual site exactly — same
		// classes, same CSS custom properties, same rules.
		wp_enqueue_style( 'sharezel-frontend', SHAREZEL_PLUGIN_URL . 'assets/css/frontend.css', array(), sharezel_asset_version( 'assets/css/frontend.css' ) );

		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_script( 'sharezel-admin', SHAREZEL_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), sharezel_asset_version( 'assets/js/admin.js' ), true );

		$platforms_data = array();
		foreach ( SHAREZEL_Platforms::get_platforms() as $key => $platform ) {
			$platforms_data[ $key ] = array(
				'label' => $platform['label'],
				'color' => $platform['color'],
				'icon'  => $platform['icon'],
			);
		}

		wp_localize_script(
			'sharezel-admin',
			'sharezelAdminData',
			array(
				'platforms'       => $platforms_data,
				'toggleIcon'      => SHAREZEL_Platforms::get_toggle_icon(),
				'nativeShareIcon' => SHAREZEL_Platforms::get_native_share_icon(),
				'qrIcon'          => SHAREZEL_Platforms::get_qr_icon(),
				'i18n'            => array(
					'previewShareLabel'  => __( 'Share…', 'sharezel-social-share-buttons' ),
					'previewToggleLabel' => __( 'Open share menu', 'sharezel-social-share-buttons' ),
					'previewQrLabel'     => __( 'Show QR code', 'sharezel-social-share-buttons' ),
					'previewEmpty'       => __( 'Select at least one platform to see a preview.', 'sharezel-social-share-buttons' ),
					'previewSharesLabel' => __( 'Shares', 'sharezel-social-share-buttons' ),
				),
			)
		);
	}

	/**
	 * Sanitize all settings fields on save.
	 *
	 * @param array $input Raw POSTed values.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$defaults = sharezel_default_settings();

		/*
		 * A legitimate save from our own settings form always arrives here
		 * as an array — WordPress serializes every field under
		 * sharezel_settings[...]. Something else calling
		 * update_option( 'sharezel_settings', $scalar ) directly (a
		 * malformed request, a buggy integration, etc.) would instead hand
		 * this a string/int/bool/null. Continuing on into the per-field
		 * logic below would try to read offsets like $input['style'] off a
		 * non-array — at best triggering PHP warnings, and at worst
		 * defaulting nearly every field (style, colors, icon shape, all the
		 * toggles...) back to its shipped default, silently discarding
		 * whatever the site had actually configured. Treat that case as
		 * "nothing valid to sanitize" and hand back the current saved
		 * settings untouched instead.
		 */
		if ( ! is_array( $input ) ) {
			$existing = get_option( self::OPTION_KEY, array() );
			return wp_parse_args( is_array( $existing ) ? $existing : array(), $defaults );
		}

		$output = array();

		/*
		 * Post types.
		 *
		 * Unchecked checkboxes are never submitted by the browser, so an
		 * input array that's missing/empty is ambiguous on its own: it could
		 * mean "the user unticked every post type" (a valid, intentional
		 * choice — the menu should then render nowhere automatically) or it
		 * could mean this callback was invoked by something else entirely
		 * that never sent a post_types key at all. The hidden
		 * "post_types_submitted" field (added to our settings form below)
		 * resolves that: its presence confirms this save came from our form,
		 * so a missing/empty post_types selection is trusted as empty rather
		 * than falling back to the 'post' default.
		 */
		$valid_post_types     = array_keys( get_post_types( array( 'public' => true ) ) );
		$output['post_types'] = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $pt ) {
				$pt = sanitize_key( $pt );
				if ( in_array( $pt, $valid_post_types, true ) ) {
					$output['post_types'][] = $pt;
				}
			}
		}
		if ( empty( $output['post_types'] ) && ! isset( $input['post_types_submitted'] ) ) {
			// Not our settings form (or an older/external caller) — fall back
			// to the previously saved value, or the default if there isn't one.
			$existing             = get_option( self::OPTION_KEY, array() );
			$output['post_types'] = ( ! empty( $existing['post_types'] ) && is_array( $existing['post_types'] ) )
				? $existing['post_types']
				: $defaults['post_types'];
		}

		// Platforms — same empty-is-valid reasoning as post_types above.
		$valid_platforms     = array_keys( SHAREZEL_Platforms::get_platforms() );
		$output['platforms'] = array();
		if ( ! empty( $input['platforms'] ) && is_array( $input['platforms'] ) ) {
			foreach ( $input['platforms'] as $p ) {
				$p = sanitize_key( $p );
				if ( in_array( $p, $valid_platforms, true ) ) {
					$output['platforms'][] = $p;
				}
			}
		}
		if ( empty( $output['platforms'] ) && ! isset( $input['platforms_submitted'] ) ) {
			$existing            = get_option( self::OPTION_KEY, array() );
			$output['platforms'] = ( ! empty( $existing['platforms'] ) && is_array( $existing['platforms'] ) )
				? $existing['platforms']
				: $defaults['platforms'];
		}

		// Style.
		$output['style'] = in_array( $input['style'] ?? '', array( 'floating', 'bar', 'inline', 'inline_top', 'sticky' ), true )
			? $input['style']
			: $defaults['style'];

		/*
		 * Position — valid values depend on the chosen style:
		 * floating -> left/right, bar -> top/bottom.
		 * inline / inline_top / sticky don't use position at all (inline
		 * variants follow the content flow; sticky is always left-anchored).
		 * An invalid/mismatched combination (including old data saved before
		 * this validation existed) is normalized to a sane default per style
		 * instead of being rejected outright.
		 */
		$position_input = $input['position'] ?? '';
		if ( 'floating' === $output['style'] ) {
			$output['position'] = in_array( $position_input, array( 'left', 'right' ), true )
				? $position_input
				: 'right';
		} elseif ( 'bar' === $output['style'] ) {
			$output['position'] = in_array( $position_input, array( 'top', 'bottom' ), true )
				? $position_input
				: 'bottom';
		} elseif ( 'sticky' === $output['style'] ) {
			/*
			 * The Position field is hidden entirely for this style (see
			 * admin.js togglePositionRow()), so its submitted value is
			 * whatever was last selected for floating/bar (often "right",
			 * the plugin default) — never an actual user choice for sticky.
			 * Force the documented "(left of content)" behavior here rather
			 * than trusting that stale, hidden-field value.
			 */
			$output['position'] = 'left';
		} else {
			// inline / inline_top: position genuinely isn't used, but keep it a
			// valid value so it means something sensible if the style is
			// changed later.
			$output['position'] = in_array( $position_input, array( 'left', 'right', 'top', 'bottom' ), true )
				? $position_input
				: $defaults['position'];
		}

		// Icon shape.
		$output['icon_shape'] = in_array( $input['icon_shape'] ?? '', array( 'circle', 'rounded', 'square' ), true )
			? $input['icon_shape']
			: $defaults['icon_shape'];

		// Primary color.
		$color                    = sanitize_hex_color( $input['primary_color'] ?? '' );
		$output['primary_color']  = $color ? $color : $defaults['primary_color'];

		// Background color (behind icons — floating/bar/sticky styles).
		$bg_color              = sanitize_hex_color( $input['bg_color'] ?? '' );
		$output['bg_color']    = $bg_color ? $bg_color : $defaults['bg_color'];

		// Show labels.
		$output['show_labels'] = empty( $input['show_labels'] ) ? 0 : 1;

		// Native Web Share API button (progressive enhancement — safe default on).
		$output['native_share'] = empty( $input['native_share'] ) ? 0 : 1;

		// Auto dark mode (CSS `prefers-color-scheme` adaptation — safe default on).
		$output['dark_mode'] = empty( $input['dark_mode'] ) ? 0 : 1;

		// QR code modal button (client-side generated, safe default on).
		$output['qr_code'] = empty( $input['qr_code'] ) ? 0 : 1;

		// Text-selection share popup (more visible behavior change — default off).
		$output['text_selection_share'] = empty( $input['text_selection_share'] ) ? 0 : 1;

		// Share count display (Phase 2 — off by default, same reasoning as above).
		$output['share_count_enabled'] = empty( $input['share_count_enabled'] ) ? 0 : 1;

		// Global default seed number blended with the real cached count.
		$output['share_count_seed'] = isset( $input['share_count_seed'] )
			? max( 0, absint( $input['share_count_seed'] ) )
			: $defaults['share_count_seed'];

		// UTM campaign builder.
		$output['utm_enabled'] = empty( $input['utm_enabled'] ) ? 0 : 1;
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $utm_field ) {
			$output[ $utm_field ] = isset( $input[ $utm_field ] )
				? sanitize_text_field( wp_unslash( $input[ $utm_field ] ) )
				: $defaults[ $utm_field ];
		}

		// Exit-intent share prompt.
		$output['exit_intent_enabled']     = empty( $input['exit_intent_enabled'] ) ? 0 : 1;
		$output['exit_intent_min_seconds'] = isset( $input['exit_intent_min_seconds'] )
			? max( 0, min( 300, absint( $input['exit_intent_min_seconds'] ) ) )
			: $defaults['exit_intent_min_seconds'];
		$exit_message                   = isset( $input['exit_intent_message'] )
			? sanitize_text_field( wp_unslash( $input['exit_intent_message'] ) )
			: '';
		$output['exit_intent_message']  = '' !== trim( $exit_message ) ? $exit_message : $defaults['exit_intent_message'];

		// Pinterest multi-image picker.
		$output['pinterest_image_picker'] = empty( $input['pinterest_image_picker'] ) ? 0 : 1;

		// Vertical offset.
		$output['vertical_offset'] = isset( $input['vertical_offset'] )
			? max( 0, min( 500, absint( $input['vertical_offset'] ) ) )
			: $defaults['vertical_offset'];

		// Cloudflare — used only to auto-purge on save; see class-sharezel-cache-purge.php.
		$output['cloudflare_zone_id']   = isset( $input['cloudflare_zone_id'] )
			? sanitize_text_field( wp_unslash( $input['cloudflare_zone_id'] ) )
			: $defaults['cloudflare_zone_id'];
		$output['cloudflare_api_token'] = isset( $input['cloudflare_api_token'] )
			? sanitize_text_field( wp_unslash( $input['cloudflare_api_token'] ) )
			: $defaults['cloudflare_api_token'];

		return $output;
	}

	/**
	 * Render the settings screen.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = wp_parse_args( get_option( self::OPTION_KEY, array() ), sharezel_default_settings() );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$platforms  = SHAREZEL_Platforms::get_platforms();

		if ( isset( $_GET['notice'] ) ) {
			$notice = sanitize_key( wp_unslash( $_GET['notice'] ) );
			if ( 'sharezel_purged' === $notice ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cache purge triggered for all detected caching plugins and Cloudflare (if configured).', 'sharezel-social-share-buttons' ) . '</p></div>';
			} elseif ( 'sharezel_purge_cf_failed' === $notice ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Local caching plugins were purged, but the Cloudflare purge request failed — double-check the Zone ID and API Token below.', 'sharezel-social-share-buttons' ) . '</p></div>';
			} elseif ( 'sharezel_purge_cf_invalid' === $notice ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Local caching plugins were purged, but the Cloudflare Zone ID doesn\'t look valid (it should be a 32-character ID from your domain\'s Overview page) — Cloudflare was not purged.', 'sharezel-social-share-buttons' ) . '</p></div>';
			}
		}
		?>
		<div class="wrap sharezel-settings-wrap">
			<h1><?php esc_html_e( 'Sharezel – Social Share Buttons', 'sharezel-social-share-buttons' ); ?></h1>
			<p><?php esc_html_e( 'Configure your floating, bar, or inline social share menu below. The preview on the right updates instantly as you change options — nothing here is saved until you click Save Changes.', 'sharezel-social-share-buttons' ); ?></p>

			<div class="sharezel-settings-columns">
				<div class="sharezel-settings-main">
					<form method="post" action="options.php" id="sharezel-settings-form">
						<?php settings_fields( 'sharezel_settings_group' ); ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Show on', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[post_types_submitted]" value="1" />
									<?php foreach ( $post_types as $pt ) : ?>
										<label style="display:inline-block;margin-right:16px;">
											<input type="checkbox"
												name="<?php echo esc_attr( self::OPTION_KEY ); ?>[post_types][]"
												value="<?php echo esc_attr( $pt->name ); ?>"
												<?php checked( in_array( $pt->name, $settings['post_types'], true ) ); ?> />
											<?php echo esc_html( $pt->labels->singular_name ); ?>
										</label>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'Post types where the share menu should appear. CSS/JS are only ever loaded on pages of these types (or wherever the shortcode is actually used) — never site-wide.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Platforms', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[platforms_submitted]" value="1" />
									<?php foreach ( $platforms as $key => $platform ) : ?>
										<label style="display:inline-block;width:180px;margin-bottom:8px;">
											<input type="checkbox"
												class="sharezel-live-field"
												name="<?php echo esc_attr( self::OPTION_KEY ); ?>[platforms][]"
												value="<?php echo esc_attr( $key ); ?>"
												<?php checked( in_array( $key, $settings['platforms'], true ) ); ?> />
											<?php echo esc_html( $platform['label'] ); ?>
										</label>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'Choose which share options to display, and in what order they were added.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_style"><?php esc_html_e( 'Menu style', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<select id="sharezel_style" class="sharezel-live-field" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[style]">
										<option value="floating" <?php selected( $settings['style'], 'floating' ); ?>><?php esc_html_e( 'Floating button (popup)', 'sharezel-social-share-buttons' ); ?></option>
										<option value="bar" <?php selected( $settings['style'], 'bar' ); ?>><?php esc_html_e( 'Floating bar', 'sharezel-social-share-buttons' ); ?></option>
										<option value="inline" <?php selected( $settings['style'], 'inline' ); ?>><?php esc_html_e( 'Inline (below content)', 'sharezel-social-share-buttons' ); ?></option>
										<option value="inline_top" <?php selected( $settings['style'], 'inline_top' ); ?>><?php esc_html_e( 'Inline (below title)', 'sharezel-social-share-buttons' ); ?></option>
										<option value="sticky" <?php selected( $settings['style'], 'sticky' ); ?>><?php esc_html_e( 'Sticky (left of content)', 'sharezel-social-share-buttons' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( '"Inline (below title)" is placed at the very start of the post content, which in almost all themes falls below the title and any author byline. "Sticky (left of content)" stays vertically centered beside the content while scrolling, and hides once the footer comes into view.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr id="sharezel_position_row">
								<th scope="row"><label for="sharezel_position"><?php esc_html_e( 'Position', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<select id="sharezel_position" class="sharezel-live-field" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[position]">
										<option value="right" data-styles="floating" <?php selected( $settings['position'], 'right' ); ?>><?php esc_html_e( 'Right', 'sharezel-social-share-buttons' ); ?></option>
										<option value="left" data-styles="floating" <?php selected( $settings['position'], 'left' ); ?>><?php esc_html_e( 'Left', 'sharezel-social-share-buttons' ); ?></option>
										<option value="bottom" data-styles="bar" <?php selected( $settings['position'], 'bottom' ); ?>><?php esc_html_e( 'Bottom', 'sharezel-social-share-buttons' ); ?></option>
										<option value="top" data-styles="bar" <?php selected( $settings['position'], 'top' ); ?>><?php esc_html_e( 'Top', 'sharezel-social-share-buttons' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Left/Right for the floating button, Top/Bottom for the floating bar. Not shown for the inline style.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_icon_shape"><?php esc_html_e( 'Icon shape', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<select id="sharezel_icon_shape" class="sharezel-live-field" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[icon_shape]">
										<option value="circle" <?php selected( $settings['icon_shape'], 'circle' ); ?>><?php esc_html_e( 'Circle', 'sharezel-social-share-buttons' ); ?></option>
										<option value="rounded" <?php selected( $settings['icon_shape'], 'rounded' ); ?>><?php esc_html_e( 'Rounded square', 'sharezel-social-share-buttons' ); ?></option>
										<option value="square" <?php selected( $settings['icon_shape'], 'square' ); ?>><?php esc_html_e( 'Square', 'sharezel-social-share-buttons' ); ?></option>
									</select>
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_primary_color"><?php esc_html_e( 'Toggle button color', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_primary_color" class="sharezel-color-picker sharezel-live-field"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[primary_color]"
										value="<?php echo esc_attr( $settings['primary_color'] ); ?>" />
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_bg_color"><?php esc_html_e( 'Background color', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_bg_color" class="sharezel-color-picker sharezel-live-field"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[bg_color]"
										value="<?php echo esc_attr( $settings['bg_color'] ); ?>" />
									<p class="description"><?php esc_html_e( 'Background behind each icon for the floating, floating bar, and sticky styles.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Show text labels', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											class="sharezel-live-field"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_labels]"
											value="1" <?php checked( $settings['show_labels'], 1 ); ?> />
										<?php esc_html_e( 'Display platform names next to icons', 'sharezel-social-share-buttons' ); ?>
									</label>
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_vertical_offset"><?php esc_html_e( 'Vertical offset (px)', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="number" id="sharezel_vertical_offset" min="0" max="500"
										class="sharezel-live-field"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[vertical_offset]"
										value="<?php echo esc_attr( $settings['vertical_offset'] ); ?>" class="small-text sharezel-live-field" />
									<p class="description"><?php esc_html_e( 'Distance from the top of the viewport for floating styles.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Native share sheet', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											class="sharezel-live-field"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[native_share]"
											value="1" <?php checked( $settings['native_share'], 1 ); ?> />
										<?php esc_html_e( 'Add a "Share…" button that opens the device\'s own native share sheet', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Progressive enhancement — only ever appears for visitors whose browser supports the Web Share API (mainly mobile). Safe to leave on; it adds nothing extra for visitors whose browser doesn\'t support it.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Auto dark mode', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[dark_mode]"
											value="1" <?php checked( $settings['dark_mode'], 1 ); ?> />
										<?php esc_html_e( 'Automatically switch to a dark-friendly background for visitors whose browser/OS is set to dark mode', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Pure CSS (prefers-color-scheme) — no JavaScript, no flash of the wrong theme. Only applies when your chosen Background color above is still light; a background color you\'ve deliberately set to something dark is never overridden. Not reflected in the preview to the right, since previews always render in your current browser theme regardless of the visitor\'s.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'QR code button', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											class="sharezel-live-field"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[qr_code]"
											value="1" <?php checked( $settings['qr_code'], 1 ); ?> />
										<?php esc_html_e( 'Add a button that opens a scannable QR code for the current page', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Generated entirely in the visitor\'s browser — no external QR image service is contacted, so the URL is never sent to a third party. Useful for mobile-to-mobile or offline sharing.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Text-selection share popup', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[text_selection_share]"
											value="1" <?php checked( $settings['text_selection_share'], 1 ); ?> />
										<?php esc_html_e( 'Show a small share popup when a visitor selects/highlights text in the post content', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Uses the platforms selected above. Off by default since it\'s a more noticeable behavior change than the other options here. Not reflected in the Live Preview, since it only triggers on a real text selection.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Share count display', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											class="sharezel-live-field"
											id="sharezel_share_count_enabled"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[share_count_enabled]"
											value="1" <?php checked( $settings['share_count_enabled'], 1 ); ?> />
										<?php esc_html_e( 'Show a share count badge on the menu ("1.2K Shares")', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'The number shown is your seed count below plus any real counts cached in the background — see "Default seed count". Real counts require configuring a provider (e.g. a SharedCount.com API key via the sharezel_sharedcount_api_key filter); with none configured, the badge shows just the seed number, and stays hidden entirely while that number is 0.', 'sharezel-social-share-buttons' ); ?>
									</p>
								</td>
							</tr>

							<tr>
								<th scope="row"><label for="sharezel_share_count_seed"><?php esc_html_e( 'Default seed count', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="number" min="0" id="sharezel_share_count_seed"
										class="sharezel-live-field"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[share_count_seed]"
										value="<?php echo esc_attr( $settings['share_count_seed'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Site-wide starting number blended into every post\'s share count — useful as social proof on a brand-new site. Override it for an individual post from the "Sharezel Share Count" box on that post\'s edit screen.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'UTM campaign builder', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											id="sharezel_utm_enabled"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[utm_enabled]"
											value="1" <?php checked( $settings['utm_enabled'], 1 ); ?> />
										<?php esc_html_e( 'Automatically append UTM parameters to every shared link', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Applies to every platform link, plus Copy Link, QR code, and native share — so shares are attributable in Google Analytics / GA4 no matter which button was used. Not reflected in the Live Preview (the preview never builds real links).', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_utm_source"><?php esc_html_e( 'utm_source', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_utm_source"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[utm_source]"
										value="<?php echo esc_attr( $settings['utm_source'] ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'Use the token {platform} to fill in the platform being shared to automatically — e.g. "facebook", "whatsapp", "copy_link". Leave blank to omit utm_source entirely.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_utm_medium"><?php esc_html_e( 'utm_medium', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_utm_medium"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[utm_medium]"
										value="<?php echo esc_attr( $settings['utm_medium'] ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'Also supports the {platform} token. Leave blank to omit utm_medium entirely.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_utm_campaign"><?php esc_html_e( 'utm_campaign', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_utm_campaign"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[utm_campaign]"
										value="<?php echo esc_attr( $settings['utm_campaign'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. summer-2026-launch', 'sharezel-social-share-buttons' ); ?>" />
									<p class="description"><?php esc_html_e( 'Also supports the {platform} token. Left blank by default — utm_campaign is only added once you set one.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Exit-intent share prompt', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[exit_intent_enabled]"
											value="1" <?php checked( $settings['exit_intent_enabled'], 1 ); ?> />
										<?php esc_html_e( 'Show a one-time share prompt when an engaged visitor is about to leave', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Detected via the cursor moving up toward the browser\'s tab/address bar on desktop, and a fast upward scroll near the top of the page on mobile. Shown at most once per browser session. Off by default since it\'s the most interruptive option in this plugin — try it before turning it on for all visitors. Not reflected in the Live Preview, since it only triggers on real exit behavior.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_exit_intent_min_seconds"><?php esc_html_e( 'Minimum engaged time (seconds)', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="number" min="0" max="300" id="sharezel_exit_intent_min_seconds"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[exit_intent_min_seconds]"
										value="<?php echo esc_attr( $settings['exit_intent_min_seconds'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'The prompt never triggers before the visitor has spent at least this long on the page — avoids interrupting someone who bounces immediately.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_exit_intent_message"><?php esc_html_e( 'Prompt message', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_exit_intent_message"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[exit_intent_message]"
										value="<?php echo esc_attr( $settings['exit_intent_message'] ); ?>" class="regular-text" />
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Pinterest image picker', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<label>
										<input type="checkbox"
											name="<?php echo esc_attr( self::OPTION_KEY ); ?>[pinterest_image_picker]"
											value="1" <?php checked( $settings['pinterest_image_picker'], 1 ); ?> />
										<?php esc_html_e( 'Let visitors choose which image gets pinned before opening the Pinterest share dialog', 'sharezel-social-share-buttons' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Only relevant if Pinterest is one of the platforms selected above. Scans the post content for images entirely in the visitor\'s browser — nothing is sent anywhere until they actually pick an image and Pinterest\'s own dialog opens. Falls back to Pinterest\'s normal (auto-detected image) sharing if the post has no usable images.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>

							<tr>
								<th colspan="2"><h2 style="margin-bottom:0;"><?php esc_html_e( 'Cache & CDN', 'sharezel-social-share-buttons' ); ?></h2></th>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto-purge on save', 'sharezel-social-share-buttons' ); ?></th>
								<td>
									<p class="description">
										<?php esc_html_e( 'Whenever you save changes here, Sharezel automatically clears the cache for WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, and Autoptimize if any of them are active — no extra setup needed for those. Cloudflare sits in front of your server, so it needs the credentials below to be purged automatically too; leave them blank to skip Cloudflare purging.', 'sharezel-social-share-buttons' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_cloudflare_zone_id"><?php esc_html_e( 'Cloudflare Zone ID', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="text" id="sharezel_cloudflare_zone_id"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cloudflare_zone_id]"
										value="<?php echo esc_attr( $settings['cloudflare_zone_id'] ); ?>" class="regular-text" autocomplete="off" />
									<p class="description"><?php esc_html_e( 'Found on your domain\'s Overview page in the Cloudflare dashboard, in the right-hand API section.', 'sharezel-social-share-buttons' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sharezel_cloudflare_api_token"><?php esc_html_e( 'Cloudflare API Token', 'sharezel-social-share-buttons' ); ?></label></th>
								<td>
									<input type="password" id="sharezel_cloudflare_api_token"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cloudflare_api_token]"
										value="<?php echo esc_attr( $settings['cloudflare_api_token'] ); ?>" class="regular-text" autocomplete="off" />
									<p class="description">
										<?php
										printf(
											/* translators: %s: link to Cloudflare's token creation page */
											esc_html__( 'Create one at %s using the "Purge Cache" permission template (Zone → Cache Purge → Purge), scoped to this zone only.', 'sharezel-social-share-buttons' ),
											'<a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">dash.cloudflare.com/profile/api-tokens</a>'
										);
										?>
									</p>
								</td>
							</tr>
						</table>

						<?php submit_button(); ?>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px;">
						<?php wp_nonce_field( 'sharezel_purge_cache' ); ?>
						<input type="hidden" name="action" value="sharezel_purge_cache" />
						<?php submit_button( __( 'Purge Cache Now', 'sharezel-social-share-buttons' ), 'secondary', 'submit', false ); ?>
						<p class="description"><?php esc_html_e( 'Runs the same cache purge as above on demand, without needing to change and re-save a setting first.', 'sharezel-social-share-buttons' ); ?></p>
					</form>

					<p><?php esc_html_e( 'You can also place the menu manually anywhere using the shortcode:', 'sharezel-social-share-buttons' ); ?> <code>[sharezel_share_menu]</code></p>
				</div>

				<div class="sharezel-settings-preview">
					<div class="sharezel-preview-panel">
						<h2><?php esc_html_e( 'Live Preview', 'sharezel-social-share-buttons' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Updates instantly as you change any option on the left — nothing is saved or reloaded.', 'sharezel-social-share-buttons' ); ?></p>
						<div class="sharezel-preview-stage" id="sharezel-preview-stage" aria-hidden="true">
							<span class="sharezel-preview-stage-label"><?php esc_html_e( 'Page content', 'sharezel-social-share-buttons' ); ?></span>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
