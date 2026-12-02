<?php
/**
 * Manages the editable WordPress page that hosts the PDF viewer shortcode.
 *
 * The viewer is not a custom rewrite endpoint. It is a normal page (default
 * slug: pdf-viewer) whose content is the [wp_pdf_viewer] shortcode. Editors
 * may rename the page or change its slug freely.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Viewer_Page
 */
class SPV_Viewer_Page {

	public const OPTION_PAGE_ID = 'spv_viewer_page_id';
	public const DEFAULT_SLUG   = 'pdf-viewer';

	/**
	 * Register front-end helpers.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'body_class', array( $this, 'body_class' ) );
		// WordPress reserves ?page= for multipage content and strips it via
		// redirect_canonical. PDF page deep-links use ?pdfpage= instead.
		add_filter( 'redirect_canonical', array( $this, 'preserve_deep_link_args' ), 10, 2 );
	}

	/**
	 * Ensure a WordPress page exists that contains the viewer shortcode.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_page(): int {
		$existing_id = absint( get_option( self::OPTION_PAGE_ID, 0 ) );

		if ( $existing_id > 0 ) {
			$existing = get_post( $existing_id );
			if ( $existing instanceof \WP_Post && 'trash' !== $existing->post_status ) {
				return $existing_id;
			}
		}

		// Reuse an existing page with the default slug if present.
		$by_slug = get_page_by_path( self::DEFAULT_SLUG );
		if ( $by_slug instanceof \WP_Post ) {
			update_option( self::OPTION_PAGE_ID, (int) $by_slug->ID, false );
			return (int) $by_slug->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'PDF Viewer', 'wp-pdf-viewer' ),
				'post_name'    => self::DEFAULT_SLUG,
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '[wp_pdf_viewer height="100vh"]',
				'post_author'  => get_current_user_id() ? get_current_user_id() : 1,
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		$page_id = (int) $page_id;
		update_option( self::OPTION_PAGE_ID, $page_id, false );

		return $page_id;
	}

	/**
	 * Get the configured viewer page ID.
	 *
	 * @return int
	 */
	public function get_page_id(): int {
		return absint( get_option( self::OPTION_PAGE_ID, 0 ) );
	}

	/**
	 * Whether the current request is the configured viewer page.
	 *
	 * @return bool
	 */
	public function is_viewer_page(): bool {
		$page_id = $this->get_page_id();
		if ( $page_id <= 0 || ! is_page() ) {
			return false;
		}

		return (int) get_queried_object_id() === $page_id;
	}

	/**
	 * Public URL for the viewer page, with optional deep-link args.
	 *
	 * Uses the page's current permalink, so renaming the slug keeps links working
	 * when built through this helper.
	 *
	 * @param int         $attachment_id Attachment ID.
	 * @param int|null    $page          Optional PDF page number.
	 * @param string|null $section       Optional section heading.
	 * @param string|null $title         Optional display title (query arg).
	 * @return string
	 */
	public function get_url( int $attachment_id, ?int $page = null, ?string $section = null, ?string $title = null ): string {
		$page_id = $this->get_page_id();
		$base    = $page_id > 0 ? get_permalink( $page_id ) : home_url( '/' . self::DEFAULT_SLUG . '/' );

		if ( ! is_string( $base ) || '' === $base ) {
			$base = home_url( '/' . self::DEFAULT_SLUG . '/' );
		}

		$args = array(
			'file' => $attachment_id,
		);

		if ( null !== $page && $page > 0 ) {
			// Use pdfpage — WordPress owns the `page` query var and will 301-strip it.
			$args['pdfpage'] = $page;
		}

		if ( null !== $section && '' !== $section ) {
			// Encode manually; add_query_arg() does not percent-encode new values.
			$args['section'] = rawurlencode( $section );
		}

		if ( null !== $title ) {
			$title = trim( sanitize_text_field( $title ) );
			if ( '' !== $title ) {
				$args['title'] = rawurlencode( $title );
			}
		}

		return add_query_arg( $args, $base );
	}

	/**
	 * Keep PDF deep-link query args through canonical redirects.
	 *
	 * @param string|false $redirect_url  Canonical URL WordPress wants to use.
	 * @param string       $requested_url Original request URL.
	 * @return string|false
	 */
	public function preserve_deep_link_args( $redirect_url, string $requested_url ) {
		if ( ! is_string( $redirect_url ) || '' === $redirect_url ) {
			return $redirect_url;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['file'] ) ) {
			return $redirect_url;
		}

		$args = array(
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'file' => absint( wp_unslash( $_GET['file'] ) ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['pdfpage'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$pdfpage = absint( wp_unslash( $_GET['pdfpage'] ) );
			if ( $pdfpage > 0 ) {
				$args['pdfpage'] = $pdfpage;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['section'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$section = sanitize_text_field( wp_unslash( $_GET['section'] ) );
			if ( '' !== $section ) {
				$args['section'] = rawurlencode( $section );
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['title'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$title = sanitize_text_field( wp_unslash( $_GET['title'] ) );
			if ( '' !== $title ) {
				$args['title'] = rawurlencode( $title );
			}
		}

		return add_query_arg( $args, $redirect_url );
	}

	/**
	 * Add a body class on the viewer page for layout styling.
	 *
	 * @param array<int, string> $classes Body classes.
	 * @return array<int, string>
	 */
	public function body_class( array $classes ): array {
		if ( $this->is_viewer_page() ) {
			$classes[] = 'spv-is-viewer-page';
		}

		return $classes;
	}
}
