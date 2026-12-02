<?php
/**
 * PDF document resolution and validation via the Media Library.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Document
 */
class SPV_Document {

	public const MIME_PDF = 'application/pdf';

	/**
	 * Resolve and validate a Media Library PDF attachment.
	 *
	 * Architecture note: URL resolution is centralized here so a future
	 * private-storage adapter can replace public attachment URLs without
	 * changing the viewer or shortcode layers.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{
	 *     success: bool,
	 *     id?: int,
	 *     url?: string,
	 *     title?: string,
	 *     modified?: int,
	 *     filesize?: int,
	 *     error?: string,
	 *     error_code?: string
	 * }
	 */
	public function resolve( int $attachment_id ): array {
		if ( $attachment_id <= 0 ) {
			return array(
				'success'    => false,
				'error'      => __( 'A PDF attachment ID is required.', 'wp-pdf-viewer' ),
				'error_code' => 'missing_id',
			);
		}

		$post = get_post( $attachment_id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return array(
				'success'    => false,
				'error'      => __( 'The requested PDF attachment could not be found.', 'wp-pdf-viewer' ),
				'error_code' => 'not_found',
			);
		}

		$mime = get_post_mime_type( $attachment_id );

		if ( self::MIME_PDF !== $mime ) {
			return array(
				'success'    => false,
				'error'      => __( 'The selected attachment is not a PDF document.', 'wp-pdf-viewer' ),
				'error_code' => 'invalid_mime',
			);
		}

		$url = $this->get_public_url( $attachment_id );

		if ( '' === $url ) {
			return array(
				'success'    => false,
				'error'      => __( 'The PDF file URL could not be resolved.', 'wp-pdf-viewer' ),
				'error_code' => 'missing_file',
			);
		}

		$file_path = get_attached_file( $attachment_id );
		$filesize  = ( is_string( $file_path ) && file_exists( $file_path ) ) ? (int) filesize( $file_path ) : 0;
		$modified  = ( is_string( $file_path ) && file_exists( $file_path ) ) ? (int) filemtime( $file_path ) : (int) get_post_modified_time( 'U', true, $attachment_id );

		return array(
			'success'  => true,
			'id'       => $attachment_id,
			'url'      => $url,
			'title'    => get_the_title( $attachment_id ),
			'modified' => $modified,
			'filesize' => $filesize,
		);
	}

	/**
	 * Get a publicly accessible URL for an attachment.
	 *
	 * Future private-document support can override this method or filter the result.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public function get_public_url( int $attachment_id ): string {
		$url = wp_get_attachment_url( $attachment_id );

		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		/**
		 * Filter the resolved PDF URL before it is passed to the viewer.
		 *
		 * @param string $url            Attachment URL.
		 * @param int    $attachment_id  Attachment ID.
		 */
		$filtered = apply_filters( 'spv_document_url', $url, $attachment_id );

		return is_string( $filtered ) ? esc_url_raw( $filtered ) : '';
	}

	/**
	 * Sanitize a page number from request input.
	 *
	 * @param mixed $page Raw page value.
	 * @return int|null Positive page number or null when absent/invalid.
	 */
	public function sanitize_page( $page ): ?int {
		if ( null === $page || '' === $page ) {
			return null;
		}

		$page = absint( $page );

		return $page > 0 ? $page : null;
	}

	/**
	 * Sanitize a section heading from request input.
	 *
	 * @param mixed $section Raw section value.
	 * @return string|null Decoded section string or null when empty.
	 */
	public function sanitize_section( $section ): ?string {
		return $this->sanitize_text_param( $section, 500 );
	}

	/**
	 * Sanitize a display title from request input.
	 *
	 * @param mixed $title Raw title value.
	 * @return string|null
	 */
	public function sanitize_title_param( $title ): ?string {
		return $this->sanitize_text_param( $title, 200 );
	}

	/**
	 * Sanitize a free-text query/shortcode string.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $maxlen Maximum length.
	 * @return string|null
	 */
	private function sanitize_text_param( $value, int $maxlen ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = wp_strip_all_tags( rawurldecode( $value ) );
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) ?? '' );

		if ( '' === $value ) {
			return null;
		}

		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, $maxlen );
		} else {
			$value = substr( $value, 0, $maxlen );
		}

		return $value;
	}

	/**
	 * Build a cache key for extracted text / section indexes.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $modified      File modification timestamp.
	 * @return string
	 */
	public function get_index_cache_key( int $attachment_id, int $modified ): string {
		return 'spv_idx_' . $attachment_id . '_' . $modified;
	}

	/**
	 * Read a cached text index for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $modified      File modification timestamp.
	 * @return array<string, mixed>|null
	 */
	public function get_cached_index( int $attachment_id, int $modified ): ?array {
		$key  = $this->get_index_cache_key( $attachment_id, $modified );
		$data = get_transient( $key );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Store a text index for an attachment.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param int                  $modified      File modification timestamp.
	 * @param array<string, mixed> $index         Index payload.
	 * @return void
	 */
	public function set_cached_index( int $attachment_id, int $modified, array $index ): void {
		$key = $this->get_index_cache_key( $attachment_id, $modified );
		set_transient( $key, $index, WEEK_IN_SECONDS );
	}

	/**
	 * Invalidate cached indexes when an attachment file changes.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function invalidate_cache( int $attachment_id ): void {
		global $wpdb;

		$like = $wpdb->esc_like( '_transient_spv_idx_' . $attachment_id . '_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		if ( ! is_array( $keys ) ) {
			return;
		}

		foreach ( $keys as $option_name ) {
			$transient = str_replace( '_transient_', '', (string) $option_name );
			delete_transient( $transient );
		}
	}
}
