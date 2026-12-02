<?php
/**
 * Shortcode for the PDF viewer.
 *
 * Used both as the main viewer on a normal WordPress page (file/page/section
 * from the URL) and as an embed on any other content.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Shortcode
 */
class SPV_Shortcode {

	/**
	 * Document service.
	 *
	 * @var SPV_Document
	 */
	private $document;

	/**
	 * Asset service.
	 *
	 * @var SPV_Assets
	 */
	private $assets;

	/**
	 * Constructor.
	 *
	 * @param SPV_Document $document Document service.
	 * @param SPV_Assets   $assets   Asset service.
	 */
	public function __construct( SPV_Document $document, SPV_Assets $assets ) {
		$this->document = $document;
		$this->assets   = $assets;
	}

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'wp_pdf_viewer', array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * Attribute priority:
	 * - Explicit shortcode attributes win when provided.
	 * - Otherwise URL query args (`file`, `pdfpage`, `section`, `title`) are used.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'file'    => '',
				'height'  => '',
				'width'   => '',
				'page'    => '',
				'section' => '',
				'title'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'wp_pdf_viewer'
		);

		$this->assets->request_assets();

		$attachment_id = absint( $atts['file'] );
		if ( $attachment_id <= 0 ) {
			$attachment_id = $this->query_attachment_id();
		}

		if ( $attachment_id <= 0 ) {
			return $this->render_error(
				__( 'A PDF attachment ID is required. Add file="123" to the shortcode or open this page with ?file=123.', 'wp-pdf-viewer' )
			);
		}

		$resolved = $this->document->resolve( $attachment_id );

		if ( empty( $resolved['success'] ) ) {
			return $this->render_error( (string) ( $resolved['error'] ?? __( 'Unable to load PDF.', 'wp-pdf-viewer' ) ) );
		}

		$page = $this->document->sanitize_page( $atts['page'] );
		if ( null === $page ) {
			$page = $this->query_page();
		}

		$section = $this->document->sanitize_section( $atts['section'] );
		if ( null === $section ) {
			$section = $this->query_section();
		}

		$title = $this->document->sanitize_title_param( $atts['title'] );
		if ( null === $title ) {
			$title = $this->query_title();
		}
		if ( null !== $title ) {
			$resolved['title'] = $title;
		}

		$is_viewer_page = spv()->viewer_page->is_viewer_page();
		$default_height = $is_viewer_page ? '100vh' : '800px';
		$height_raw     = '' !== trim( (string) $atts['height'] ) ? (string) $atts['height'] : $default_height;
		$height         = $this->sanitize_css_size( $height_raw, $default_height );
		$class          = $is_viewer_page ? 'spv-page' : 'spv-embed';

		$settings_width = class_exists( 'SPV_Settings' ) ? SPV_Settings::viewer_width() : 'fit';
		$width_attr     = trim( (string) $atts['width'] );
		$width_mode     = 'fixed';
		$width          = '100%';

		if ( '' !== $width_attr ) {
			$width = $this->sanitize_css_size( $width_attr, '100%' );
		} elseif ( 'fit' === $settings_width ) {
			$width_mode = 'fit';
			$width      = '100%';
		} else {
			$width = $this->sanitize_css_size( $settings_width, '100%' );
		}

		return $this->assets->render_iframe(
			$resolved,
			$page,
			$section,
			array(
				'height'     => $height,
				'width'      => $width,
				'width_mode' => $width_mode,
				'class'      => $class,
			)
		);
	}

	/**
	 * Read attachment ID from the current request.
	 *
	 * @return int
	 */
	private function query_attachment_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['file'] ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return absint( wp_unslash( $_GET['file'] ) );
	}

	/**
	 * Read PDF page number from the current request.
	 *
	 * Prefer `pdfpage` — WordPress reserves `page` for multipage content and
	 * redirect_canonical strips invalid `?page=` values from normal Pages.
	 *
	 * @return int|null
	 */
	private function query_page(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['pdfpage'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return $this->document->sanitize_page( wp_unslash( $_GET['pdfpage'] ) );
		}

		// Legacy alias; may be stripped by WordPress on ordinary Pages.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return $this->document->sanitize_page( wp_unslash( $_GET['page'] ) );
		}

		return null;
	}

	/**
	 * Read section heading from the current request.
	 *
	 * @return string|null
	 */
	private function query_section(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['section'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return $this->document->sanitize_section( wp_unslash( $_GET['section'] ) );
	}

	/**
	 * Read optional display title from the current request.
	 *
	 * @return string|null
	 */
	private function query_title(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['title'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return $this->document->sanitize_title_param( wp_unslash( $_GET['title'] ) );
	}

	/**
	 * Sanitize a CSS length value.
	 *
	 * @param string $value    Raw value.
	 * @param string $fallback Fallback size.
	 * @return string
	 */
	private function sanitize_css_size( string $value, string $fallback ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return $fallback;
		}

		if ( preg_match( '/^(\d+(\.\d+)?)(px|%|vh|vw|rem|em)$/', $value ) ) {
			return $value;
		}

		if ( preg_match( '/^\d+(\.\d+)?$/', $value ) ) {
			return $value . 'px';
		}

		return $fallback;
	}

	/**
	 * Render an error notice for visitors.
	 *
	 * @param string $message Error message.
	 * @return string
	 */
	private function render_error( string $message ): string {
		return sprintf(
			'<div class="spv-viewer-error" role="alert">%s</div>',
			esc_html( $message )
		);
	}
}
