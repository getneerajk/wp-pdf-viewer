<?php
/**
 * Admin UI: generate shareable PDF viewer URLs under Media.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Admin_URL_Generator
 */
class SPV_Admin_URL_Generator {

	public const MENU_SLUG = 'spv-url-generator';

	/**
	 * Document service.
	 *
	 * @var SPV_Document
	 */
	private $document;

	/**
	 * Viewer page service.
	 *
	 * @var SPV_Viewer_Page
	 */
	private $viewer_page;

	/**
	 * Constructor.
	 *
	 * @param SPV_Document    $document    Document service.
	 * @param SPV_Viewer_Page $viewer_page Viewer page service.
	 */
	public function __construct( SPV_Document $document, SPV_Viewer_Page $viewer_page ) {
		$this->document    = $document;
		$this->viewer_page = $viewer_page;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Add submenu under Media.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_media_page(
			__( 'PDF URL Generator', 'wp-pdf-viewer' ),
			__( 'PDF URL Generator', 'wp-pdf-viewer' ),
			'upload_files',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue media modal + admin scripts on this screen only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'media_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'spv-admin-url-generator',
			SPV_PLUGIN_URL . 'assets/css/admin-url-generator.css',
			array(),
			SPV_VERSION
		);

		wp_enqueue_script(
			'spv-admin-url-generator',
			SPV_PLUGIN_URL . 'assets/js/admin-url-generator.js',
			array( 'jquery' ),
			SPV_VERSION,
			true
		);

		wp_localize_script(
			'spv-admin-url-generator',
			'spvUrlGenerator',
			array(
				'i18n' => array(
					'selectPdf'   => __( 'Select PDF', 'wp-pdf-viewer' ),
					'usePdf'      => __( 'Use this PDF', 'wp-pdf-viewer' ),
					'changePdf'   => __( 'Change PDF', 'wp-pdf-viewer' ),
					'copied'      => __( 'Copied!', 'wp-pdf-viewer' ),
					'copy'        => __( 'Copy', 'wp-pdf-viewer' ),
					'copyFailed'  => __( 'Could not copy. Select the text and copy manually.', 'wp-pdf-viewer' ),
					'noFile'      => __( 'Please select a PDF file.', 'wp-pdf-viewer' ),
					'invalidPage' => __( 'Page must be a positive number.', 'wp-pdf-viewer' ),
				),
			)
		);
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-pdf-viewer' ) );
		}

		SPV_Viewer_Page::ensure_page();

		$result  = null;
		$error   = '';
		$file_id = 0;
		$pdfpage = '';
		$title   = '';

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			check_admin_referer( 'spv_generate_url' );

			$file_id = isset( $_POST['spv_file_id'] ) ? absint( wp_unslash( $_POST['spv_file_id'] ) ) : 0;
			$pdfpage = isset( $_POST['spv_pdfpage'] ) ? sanitize_text_field( wp_unslash( $_POST['spv_pdfpage'] ) ) : '';
			$title   = isset( $_POST['spv_title'] ) ? sanitize_text_field( wp_unslash( $_POST['spv_title'] ) ) : '';

			$result = $this->generate( $file_id, $pdfpage, $title );
			if ( is_wp_error( $result ) ) {
				$error  = $result->get_error_message();
				$result = null;
			}
		}

		$selected_label = '';
		if ( $file_id > 0 ) {
			$selected_label = get_the_title( $file_id );
			if ( ! is_string( $selected_label ) || '' === $selected_label ) {
				$selected_label = sprintf(
					/* translators: %d: attachment ID */
					__( 'Attachment #%d', 'wp-pdf-viewer' ),
					$file_id
				);
			}
		}

		$viewer_page_id = $this->viewer_page->get_page_id();
		$viewer_url     = $viewer_page_id > 0 ? get_permalink( $viewer_page_id ) : '';

		include SPV_PLUGIN_DIR . 'templates/admin-url-generator.php';
	}

	/**
	 * Build a viewer URL from form input.
	 *
	 * @param int    $file_id Attachment ID.
	 * @param string $pdfpage Optional page number (raw string).
	 * @param string $title   Optional link title / label.
	 * @return array{url: string, title: string, file_id: int, pdfpage: int|null, html: string, markdown: string}|\WP_Error
	 */
	private function generate( int $file_id, string $pdfpage, string $title ) {
		$resolved = $this->document->resolve( $file_id );
		if ( empty( $resolved['success'] ) ) {
			return new \WP_Error(
				'spv_invalid_file',
				(string) ( $resolved['error'] ?? __( 'Please select a valid PDF from the Media Library.', 'wp-pdf-viewer' ) )
			);
		}

		$page_number = null;
		$pdfpage     = trim( $pdfpage );
		if ( '' !== $pdfpage ) {
			if ( ! ctype_digit( $pdfpage ) || (int) $pdfpage < 1 ) {
				return new \WP_Error(
					'spv_invalid_page',
					__( 'Page must be a positive whole number.', 'wp-pdf-viewer' )
				);
			}
			$page_number = (int) $pdfpage;
		}

		$title   = trim( $title );
		$section = '' !== $title ? $this->document->sanitize_section( $title ) : null;
		$url     = $this->viewer_page->get_url( $file_id, $page_number, $section, null );
		if ( '' === $url ) {
			return new \WP_Error(
				'spv_missing_viewer',
				__( 'The PDF Viewer page could not be found. Reactivate the plugin or create a page with the [wp_pdf_viewer] shortcode.', 'wp-pdf-viewer' )
			);
		}

		$link_title = null !== $section
			? $section
			: (string) ( $resolved['title'] ?? __( 'View PDF', 'wp-pdf-viewer' ) );

		return array(
			'url'     => $url,
			'title'   => $link_title,
			'file_id' => $file_id,
			'pdfpage' => $page_number,
			'html'    => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html( $link_title )
			),
			'markdown' => sprintf(
				'[%s](%s)',
				str_replace( array( '[', ']' ), array( '\\[', '\\]' ), $link_title ),
				$url
			),
		);
	}
}
