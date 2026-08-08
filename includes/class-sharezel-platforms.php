<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of supported share platforms.
 *
 * Every icon is inline SVG (no external HTTP requests, no icon fonts),
 * and every share URL is built locally from the post permalink/title —
 * nothing is sent to any third-party analytics or shortening service.
 */
class SHAREZEL_Platforms {

	/**
	 * Return the full platform registry.
	 *
	 * @return array<string,array>
	 */
	public static function get_platforms() {
		return array(
			'facebook' => array(
				'label' => __( 'Facebook', 'sharezel-social-share-buttons' ),
				'url'   => 'https://www.facebook.com/sharer/sharer.php?u={url}',
				'color' => '#1877F2',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12.06C22 6.51 17.52 2 12 2S2 6.51 2 12.06c0 5 3.66 9.16 8.44 9.94v-7.03H7.9v-2.91h2.54V9.85c0-2.51 1.49-3.9 3.77-3.9 1.09 0 2.24.2 2.24.2v2.47h-1.26c-1.24 0-1.63.78-1.63 1.57v1.87h2.78l-.44 2.91h-2.34V22c4.78-.78 8.44-4.94 8.44-9.94Z"/></svg>',
			),
			'whatsapp' => array(
				'label' => __( 'WhatsApp', 'sharezel-social-share-buttons' ),
				'url'   => 'https://api.whatsapp.com/send?text={title}%20{url}',
				'color' => '#25D366',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.7-.9-2-1s-.5-.1-.7.1-.8 1-.9 1.2-.3.2-.6.1a8 8 0 0 1-2.3-1.5 9 9 0 0 1-1.6-2c-.2-.3 0-.5.1-.6l.4-.5.2-.4c.1-.1 0-.3 0-.4L9 6.9c-.2-.4-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.4-.3.3-1 1-1 2.4s1 2.8 1.2 3c.1.2 2 3.2 5 4.4.7.3 1.2.5 1.7.6.7.2 1.3.2 1.8.1.6-.1 1.7-.7 2-1.4.2-.6.2-1.2.1-1.3s-.3-.2-.5-.3ZM12 2C6.5 2 2 6.5 2 12c0 1.8.5 3.5 1.4 5L2 22l5.2-1.4A10 10 0 0 0 12 22c5.5 0 10-4.5 10-10S17.5 2 12 2Z"/></svg>',
			),
			'x' => array(
				'label' => __( 'X (Twitter)', 'sharezel-social-share-buttons' ),
				'url'   => 'https://twitter.com/intent/tweet?url={url}&text={title}',
				'color' => '#000000',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.9 2H22l-7.6 8.7L23.3 22h-6.9l-5.4-6.9L4.7 22H1.6l8.1-9.3L1 2h7l4.9 6.3L18.9 2Zm-1.2 18h1.9L6.4 3.9H4.4L17.7 20Z"/></svg>',
			),
			'telegram' => array(
				'label' => __( 'Telegram', 'sharezel-social-share-buttons' ),
				'url'   => 'https://t.me/share/url?url={url}&text={title}',
				'color' => '#26A5E4',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 3 2.5 10.7c-1.3.5-1.3 1.2-.2 1.6l5 1.6 1.9 5.9c.2.6.4.9.9.9.4 0 .6-.2.9-.5l2.2-2.1 4.6 3.4c.8.5 1.4.2 1.6-.7L22.9 4.4C23.2 3.2 22.7 2.7 22 3ZM7.9 13.5l10.5-6.6c.5-.3.9-.1.6.2L10.2 15l-.3 3-1-4.5Z"/></svg>',
			),
			/*
			 * Messenger is intentionally NOT in this registry.
			 *
			 * Its share dialog (facebook.com/dialog/send) requires a real,
			 * registered Meta/Facebook App ID — `app_id=0` (the previous
			 * value here) is not a usable ID and the link would fail for
			 * every site. Rather than ship a fake/placeholder App ID, the
			 * platform is removed until a real per-site App ID field can be
			 * added to Settings (a larger feature, not a safe drop-in for a
			 * bug fix). Sites that previously had "messenger" saved in
			 * their platform list will simply have it silently dropped the
			 * next time settings are saved, since it's no longer a
			 * recognized platform key.
			 */
			'linkedin' => array(
				'label' => __( 'LinkedIn', 'sharezel-social-share-buttons' ),
				'url'   => 'https://www.linkedin.com/sharing/share-offsite/?url={url}',
				'color' => '#0A66C2',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.94 5a2 2 0 1 1-4-.02 2 2 0 0 1 4 .02ZM7 8.5H3V21h4V8.5Zm6.4 0H9.6V21h4v-6.4c0-3.6 4.6-3.9 4.6 0V21h4v-7.2c0-6.4-7-6.2-8.6-3V8.5Z"/></svg>',
			),
			'pinterest' => array(
				'label' => __( 'Pinterest', 'sharezel-social-share-buttons' ),
				'url'   => 'https://pinterest.com/pin/create/button/?url={url}&description={title}',
				'color' => '#E60023',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-3.6 19.3c0-.8 0-1.7.2-2.6l1.4-6s-.3-.7-.3-1.7c0-1.6.9-2.8 2.1-2.8 1 0 1.5.7 1.5 1.6 0 1-.6 2.5-1 3.9-.2 1.1.6 2 1.7 2 2.1 0 3.5-2.6 3.5-5.8 0-2.4-1.6-4.2-4.6-4.2-3.3 0-5.4 2.5-5.4 5.2 0 1 .3 1.6.7 2.2.2.2.2.3.1.6l-.3 1c-.1.3-.3.4-.6.3-1.6-.7-2.4-2.5-2.4-4.5 0-3.4 2.8-7.4 8.4-7.4 4.5 0 7.4 3.2 7.4 6.7 0 4.6-2.6 8-6.3 8-1.3 0-2.5-.7-2.9-1.4l-.8 3.2c-.3 1-1 2.3-1.5 3.1A10 10 0 1 0 12 2Z"/></svg>',
			),
			'reddit' => array(
				'label' => __( 'Reddit', 'sharezel-social-share-buttons' ),
				'url'   => 'https://www.reddit.com/submit?url={url}&title={title}',
				'color' => '#FF4500',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.48 2 2 6.02 2 11c0 2.8 1.44 5.3 3.7 6.96-.12.4-.65 2.2-.7 2.55 0 0-.02.15.08.2.1.06.22 0 .22 0 .3-.04 2.4-1.58 2.78-1.85A11.6 11.6 0 0 0 12 20c5.52 0 10-4.02 10-9s-4.48-9-10-9Zm5.16 6.5a1.24 1.24 0 0 1 1.24 1.24c0 .5-.28.93-.68 1.14.02.15.03.3.03.46 0 2.34-2.6 4.24-5.8 4.24s-5.8-1.9-5.8-4.24c0-.16.01-.31.03-.46a1.24 1.24 0 0 1-.68-1.14A1.24 1.24 0 0 1 7.74 8.5c.35 0 .66.14.9.36 1-.67 2.32-1.1 3.78-1.15l.72-2.6c.04-.15.2-.24.35-.2l1.9.43a.85.85 0 1 1-.1.55l-1.65-.37-.62 2.25c1.4.07 2.65.5 3.6 1.15.24-.22.55-.36.9-.36Zm-7.6 2.5a.98.98 0 1 0 0 1.96.98.98 0 0 0 0-1.96Zm5 2.83c-.62.44-1.5.68-2.56.68s-1.94-.24-2.56-.68a.28.28 0 0 1 .34-.44c.5.36 1.24.56 2.22.56s1.72-.2 2.22-.56a.28.28 0 1 1 .34.44Zm-.32-1.85a.98.98 0 1 1 0-1.96.98.98 0 0 1 0 1.96Z"/></svg>',
			),
			'threads' => array(
				'label' => __( 'Threads', 'sharezel-social-share-buttons' ),
				'url'   => 'https://www.threads.net/intent/post?text={title}%20{url}',
				'color' => '#000000',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.5 11.2c-.1-.05-.2-.1-.3-.14-.18-3.3-2-5.2-5.06-5.22-1.83-.02-3.35.72-4.28 2.1l1.5 1.03c.7-1.03 1.7-1.35 2.76-1.35h.02c1.32.01 2.3.5 2.9 1.44.44.68.66 1.5.7 2.44-1.06-.18-2.2-.24-3.4-.16-3.06.2-5.03 1.94-4.9 4.4.06 1.25.7 2.32 1.8 3.02 1 .6 2.24.86 3.6.8 1.8-.1 3.2-.8 4.16-2.06.72-.96 1.18-2.2 1.36-3.7.7.42 1.2.98 1.5 1.66.5 1.14.5 3-1 4.5-1.3 1.3-2.9 1.87-5.17 1.9-2.53.02-4.44-.83-5.7-2.5C4.9 17.6 4.3 15.6 4.28 12s.62-5.6 1.9-7.28c1.26-1.68 3.17-2.53 5.7-2.55 2.55-.02 4.5.83 5.77 2.53.62.83 1.09 1.86 1.4 3.08l1.83-.5c-.36-1.5-.94-2.8-1.74-3.87C17.5 1.1 15 .05 11.87.08 8.8.1 6.35 1.16 4.6 3.24 3.04 5.1 2.24 7.66 2.22 12s.8 6.9 2.4 8.76c1.74 2.08 4.2 3.14 7.27 3.16h.05c2.75-.03 4.86-.75 6.5-2.4 2.13-2.13 2.07-4.8 1.36-6.44-.5-1.16-1.5-2.1-2.8-2.68a1 1 0 0 0-.5-.2Zm-4.7 4.7c-1.5.08-3.06-.6-3.13-2.06-.05-1.08.78-2.28 3.2-2.44.28-.02.55-.03.82-.03.9 0 1.73.1 2.5.28-.28 3.5-1.9 4.16-3.4 4.25Z"/></svg>',
			),
			'bluesky' => array(
				'label' => __( 'Bluesky', 'sharezel-social-share-buttons' ),
				'url'   => 'https://bsky.app/intent/compose?text={title}%20{url}',
				'color' => '#1185FE',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 9.6C10.9 7.5 8 3.7 5.3 1.8 2.7-.1 1.7.5 1.1 1c-.7.6-.8 2-.8 2.8 0 .8.5 6.5.8 7.5.9 3.2 4.1 4.3 7.1 4-.4.06-4.7.8-5.5 3.4-.7 2.5 1.4 3.6 3.2 3.6 3.3 0 5.8-3.2 6.1-3.6.3.4 2.8 3.6 6.1 3.6 1.8 0 3.9-1.1 3.2-3.6-.8-2.6-5.1-3.34-5.5-3.4 3 .3 6.2-.8 7.1-4 .3-1 .8-6.7.8-7.5 0-.8-.1-2.2-.8-2.8-.6-.5-1.6-1.1-4.2.8C16 3.7 13.1 7.5 12 9.6Z"/></svg>',
			),
			'email' => array(
				'label' => __( 'Email', 'sharezel-social-share-buttons' ),
				'url'   => 'mailto:?subject={title}&body={url}',
				'color' => '#6b7280',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 5.5A1.5 1.5 0 0 1 3.5 4h17A1.5 1.5 0 0 1 22 5.5v13a1.5 1.5 0 0 1-1.5 1.5h-17A1.5 1.5 0 0 1 2 18.5v-13Zm2.2.5 7.8 5.9L19.8 6H4.2ZM20 8.1l-7.4 5.6a1 1 0 0 1-1.2 0L4 8.1V18h16V8.1Z"/></svg>',
			),
			'copy_link' => array(
				'label' => __( 'Copy Link', 'sharezel-social-share-buttons' ),
				'url'   => '', // handled entirely in JS via clipboard API
				'color' => '#374151',
				'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M10.6 13.4a1 1 0 0 0 1.4 1.4l3-3a3 3 0 0 0 0-4.2l-2-2a3 3 0 0 0-4.2 0l-1.6 1.6a1 1 0 1 0 1.4 1.4l1.6-1.6a1 1 0 0 1 1.4 0l2 2a1 1 0 0 1 0 1.4l-3 3ZM13.4 10.6a1 1 0 0 0-1.4-1.4l-3 3a3 3 0 0 0 0 4.2l2 2a3 3 0 0 0 4.2 0l1.6-1.6a1 1 0 1 0-1.4-1.4l-1.6 1.6a1 1 0 0 1-1.4 0l-2-2a1 1 0 0 1 0-1.4l3-3Z"/></svg>',
			),
		);
	}

	/**
	 * Get a single platform definition by key.
	 *
	 * @param string $key Platform key.
	 * @return array|null
	 */
	public static function get_platform( $key ) {
		$platforms = self::get_platforms();
		return isset( $platforms[ $key ] ) ? $platforms[ $key ] : null;
	}

	/**
	 * The generic "share" icon used as the floating toggle button.
	 *
	 * @return string
	 */
	public static function get_toggle_icon() {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.6" y1="10.6" x2="15.4" y2="6.4"></line><line x1="8.6" y1="13.4" x2="15.4" y2="17.6"></line></svg>';
	}

	/**
	 * Icon used by the native Web Share API button. Only rendered when
	 * the visitor's browser is confirmed (via inline feature detection)
	 * to support `navigator.share()`.
	 *
	 * @return string
	 */
	public static function get_native_share_icon() {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7"></path><polyline points="16 6 12 2 8 6"></polyline><line x1="12" y1="2" x2="12" y2="15"></line></svg>';
	}

	/**
	 * Icon used by the "Show QR code" button.
	 *
	 * @return string
	 */
	public static function get_qr_icon() {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><line x1="14" y1="14" x2="14" y2="14.01"></line><line x1="14" y1="18" x2="14" y2="21"></line><line x1="18" y1="14" x2="21" y2="14"></line><line x1="18" y1="18" x2="21" y2="18"></line><line x1="18" y1="21" x2="21" y2="21"></line><line x1="21" y1="18" x2="21" y2="18.01"></line></svg>';
	}

	/**
	 * Generic "close" (×) icon used by the QR modal.
	 *
	 * @return string
	 */
	public static function get_close_icon() {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
	}
}
