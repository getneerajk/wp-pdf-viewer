<?php
/**
 * Conditional asset registration and viewer iframe URL builders.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Assets
 */
class SPV_Assets {

	/**
	 * Whether front-end assets should load on this request.
	 *
	 * @var bool
	 */
	private $should_enqueue = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'detect_shortcode_in_content' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 20 );
		add_action( 'edit_attachment', array( $this, 'on_attachment_change' ) );
		add_action( 'delete_attachment', array( $this, 'on_attachment_change' ) );
	}

	/**
	 * Detect shortcode usage early so assets can load in the head/footer correctly.
	 *
	 * @return void
	 */
	public function detect_shortcode_in_content(): void {
		if ( $this->should_enqueue || ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( has_shortcode( $post->post_content, 'wp_pdf_viewer' ) ) {
			$this->request_assets();
			return;
		}

		// Block themes / reusable blocks may store the shortcode differently.
		if ( false !== strpos( $post->post_content, 'wp_pdf_viewer' ) ) {
			$this->request_assets();
		}
	}

	/**
	 * Mark assets as needed for the current request.
	 *
	 * @return void
	 */
	public function request_assets(): void {
		$this->should_enqueue = true;
	}

	/**
	 * Register script and style handles without loading them globally.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style(
			'spv-viewer',
			SPV_PLUGIN_URL . 'assets/css/viewer.css',
			array(),
			SPV_VERSION
		);

		wp_register_script(
			'spv-viewer',
			SPV_PLUGIN_URL . 'assets/js/viewer.js',
			array(),
			SPV_VERSION,
			true
		);
	}

	/**
	 * Enqueue assets only when a viewer is present.
	 *
	 * @return void
	 */
	public function maybe_enqueue_assets(): void {
		if ( ! $this->should_enqueue ) {
			return;
		}

		wp_enqueue_style( 'spv-viewer' );
		wp_enqueue_script( 'spv-viewer' );

		wp_localize_script(
			'spv-viewer',
			'spvViewer',
			array(
				'i18n' => array(
					'loading'          => __( 'Loading PDF…', 'wp-pdf-viewer' ),
					'loadError'        => __( 'The PDF could not be loaded.', 'wp-pdf-viewer' ),
					'sectionNotFound'  => __( 'Section not found in this document.', 'wp-pdf-viewer' ),
					'noText'           => __( 'This PDF has no extractable text. Section navigation is unavailable.', 'wp-pdf-viewer' ),
					'passwordRequired' => __( 'This PDF is password-protected and cannot be opened.', 'wp-pdf-viewer' ),
					'invalidPage'      => __( 'The requested page is outside the document range.', 'wp-pdf-viewer' ),
				),
			)
		);
	}

	/**
	 * Build the PDF.js viewer iframe URL.
	 *
	 * @param string   $pdf_url Absolute PDF URL (same origin).
	 * @param int|null $page    Optional page number.
	 * @param string|null $section Optional section heading.
	 * @return string
	 */
	public function build_viewer_iframe_src( string $pdf_url, ?int $page = null, ?string $section = null ): string {
		// Encode the PDF URL ourselves. WordPress add_query_arg() does not
		// percent-encode newly added values, which breaks PDF.js when the
		// attachment URL contains reserved characters.
		$src = SPV_PLUGIN_URL . 'pdfjs/web/viewer.html?file=' . rawurlencode( $pdf_url );

		// Toolbar / layout settings from Settings → PDF Viewer.
		if ( class_exists( 'SPV_Settings' ) ) {
			$src .= '&spvui=' . rawurlencode( SPV_Settings::query_value() );
			$src .= '&spvzoom=' . rawurlencode( SPV_Settings::default_zoom() );
			$src .= '&spvwidth=' . rawurlencode( SPV_Settings::viewer_width() );
		}

		$hash_parts = array();

		if ( null !== $page && $page > 0 ) {
			$hash_parts[] = 'page=' . $page;
		}

		if ( null !== $section && '' !== $section ) {
			$hash_parts[] = 'spvsection=' . rawurlencode( $section );
		}

		// Marker so the bridge knows WordPress launched this viewer.
		// Zoom defaults are set via AppOptions / spv-bridge (hash zoom=page-fit is invalid in PDF.js setHash).
		$hash_parts[] = 'spv=1';

		if ( ! empty( $hash_parts ) ) {
			$src .= '#' . implode( '&', $hash_parts );
		}

		return $src;
	}

	/**
	 * Absolute URL for the WordPress viewer page (current permalink + query args).
	 *
	 * @param int         $attachment_id Attachment ID.
	 * @param int|null    $page          Optional page.
	 * @param string|null $section       Optional section.
	 * @return string
	 */
	public function build_standalone_url( int $attachment_id, ?int $page = null, ?string $section = null ): string {
		return spv()->viewer_page->get_url( $attachment_id, $page, $section );
	}

	/**
	 * Invalidate document caches when attachments change.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function on_attachment_change( int $attachment_id ): void {
		$mime = get_post_mime_type( $attachment_id );

		if ( SPV_Document::MIME_PDF === $mime || false === $mime ) {
			spv()->document->invalidate_cache( $attachment_id );
		}
	}

	/**
	 * Render a viewer iframe markup block.
	 *
	 * @param array{
	 *     url: string,
	 *     id: int,
	 *     title?: string,
	 *     modified?: int,
	 *     filesize?: int
	 * }               $document Resolved document data.
	 * @param int|null $page     Optional page.
	 * @param string|null $section Optional section.
	 * @param array<string, string> $attrs Extra iframe/container attributes.
	 * @return string
	 */
	public function render_iframe( array $document, ?int $page, ?string $section, array $attrs = array() ): string {
		$src = $this->build_viewer_iframe_src( $document['url'], $page, $section );

		$width  = isset( $attrs['width'] ) ? $attrs['width'] : '100%';
		$height = isset( $attrs['height'] ) ? $attrs['height'] : '800px';
		$class  = isset( $attrs['class'] ) ? $attrs['class'] : 'spv-embed';
		$title  = isset( $document['title'] ) && '' !== $document['title']
			? $document['title']
			: __( 'PDF Viewer', 'wp-pdf-viewer' );

		$width_mode = isset( $attrs['width_mode'] ) ? (string) $attrs['width_mode'] : 'fit';
		if ( 'fit' !== $width_mode ) {
			$width_mode = 'fixed';
		}

		$wrap_style = '';
		if ( 'fixed' === $width_mode && '100%' !== $width ) {
			$wrap_style = sprintf( 'width:%s;max-width:100%%;margin-left:auto;margin-right:auto;', esc_attr( $width ) );
			$width      = '100%';
		}

		$style = sprintf(
			'width:%s;height:%s;border:0;',
			esc_attr( $width ),
			esc_attr( $height )
		);

		$wrapper_classes = array( 'spv-viewer-wrap', sanitize_html_class( $class ) );
		if ( 'fit' === $width_mode ) {
			$wrapper_classes[] = 'spv-width-fit';
		}

		ob_start();
		?>
		<div
			class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>"
			data-spv-attachment="<?php echo esc_attr( (string) $document['id'] ); ?>"
			data-spv-modified="<?php echo esc_attr( (string) ( $document['modified'] ?? 0 ) ); ?>"
			data-spv-filesize="<?php echo esc_attr( (string) ( $document['filesize'] ?? 0 ) ); ?>"
			data-spv-page="<?php echo esc_attr( null !== $page ? (string) $page : '' ); ?>"
			data-spv-section="<?php echo esc_attr( null !== $section ? $section : '' ); ?>"
			data-spv-width-mode="<?php echo esc_attr( $width_mode ); ?>"
			<?php if ( '' !== $wrap_style ) : ?>
				style="<?php echo esc_attr( $wrap_style ); ?>"
			<?php endif; ?>
		>
			<iframe
				class="spv-viewer-iframe"
				src="<?php echo esc_url( $src ); ?>"
				title="<?php echo esc_attr( $title ); ?>"
				style="<?php echo esc_attr( $style ); ?>"
				allow="fullscreen"
				referrerpolicy="no-referrer-when-downgrade"
			></iframe>
			<div class="spv-viewer-message" hidden role="status" aria-live="polite"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
