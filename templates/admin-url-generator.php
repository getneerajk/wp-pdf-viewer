<?php
/**
 * Admin template: PDF URL Generator.
 *
 * Variables provided by SPV_Admin_URL_Generator::render_page():
 *
 * @var string               $error
 * @var array<string,mixed>|null $result
 * @var int                  $file_id
 * @var string               $pdfpage
 * @var string               $title
 * @var string               $selected_label
 * @var string|false         $viewer_url
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap spv-url-generator">
	<h1><?php echo esc_html__( 'PDF URL Generator', 'wp-pdf-viewer' ); ?></h1>

	<p class="description">
		<?php
		echo esc_html__(
			'Select a PDF from the Media Library, optionally set a page and section title, then generate a shareable viewer link.',
			'wp-pdf-viewer'
		);
		?>
	</p>

	<?php if ( $viewer_url ) : ?>
		<p class="spv-url-generator__viewer-page">
			<?php echo esc_html__( 'Viewer page:', 'wp-pdf-viewer' ); ?>
			<a href="<?php echo esc_url( (string) $viewer_url ); ?>"><?php echo esc_html( (string) $viewer_url ); ?></a>
		</p>
	<?php else : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				echo esc_html__(
					'No PDF Viewer page is configured yet. Activate the plugin again, or create a page containing [wp_pdf_viewer].',
					'wp-pdf-viewer'
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<form method="post" class="spv-url-generator__form" id="spv-url-generator-form">
		<?php wp_nonce_field( 'spv_generate_url' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="spv-file-label"><?php echo esc_html__( 'PDF file', 'wp-pdf-viewer' ); ?></label>
				</th>
				<td>
					<input type="hidden" name="spv_file_id" id="spv-file-id" value="<?php echo esc_attr( (string) $file_id ); ?>" />
					<p class="spv-url-generator__file-row">
						<button type="button" class="button" id="spv-select-pdf">
							<?php
							echo $file_id > 0
								? esc_html__( 'Change PDF', 'wp-pdf-viewer' )
								: esc_html__( 'Select PDF', 'wp-pdf-viewer' );
							?>
						</button>
						<span id="spv-file-label" class="spv-url-generator__file-label">
							<?php echo $file_id > 0 ? esc_html( $selected_label ) : esc_html__( 'No file selected', 'wp-pdf-viewer' ); ?>
						</span>
					</p>
					<p class="description">
						<?php echo esc_html__( 'Choose an existing PDF attachment from the Media Library.', 'wp-pdf-viewer' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="spv-pdfpage"><?php echo esc_html__( 'Page', 'wp-pdf-viewer' ); ?></label>
				</th>
				<td>
					<input
						type="number"
						name="spv_pdfpage"
						id="spv-pdfpage"
						class="small-text"
						min="1"
						step="1"
						value="<?php echo esc_attr( $pdfpage ); ?>"
						placeholder="<?php echo esc_attr__( 'Optional', 'wp-pdf-viewer' ); ?>"
						style="width: auto;"
					/>
					<p class="description">
						<?php echo esc_html__( 'Optional. Opens the viewer on this PDF page number.', 'wp-pdf-viewer' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="spv-title"><?php echo esc_html__( 'Title / section', 'wp-pdf-viewer' ); ?></label>
				</th>
				<td>
					<input
						type="text"
						name="spv_title"
						id="spv-title"
						class="regular-text"
						value="<?php echo esc_attr( $title ); ?>"
						placeholder="<?php echo esc_attr__( 'Optional section heading', 'wp-pdf-viewer' ); ?>"
					/>
					<p class="description">
						<?php echo esc_html__( 'Optional. Added to the URL as a section= parameter so the viewer jumps to that heading.', 'wp-pdf-viewer' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Generate URL', 'wp-pdf-viewer' ), 'primary', 'spv_generate', false ); ?>
	</form>

	<?php if ( is_array( $result ) ) : ?>
		<div class="spv-url-generator__result" id="spv-url-generator-result">
			<h2><?php echo esc_html__( 'Generated link', 'wp-pdf-viewer' ); ?></h2>

			<div class="spv-url-generator__field">
				<label for="spv-output-url"><strong><?php echo esc_html__( 'Viewer URL', 'wp-pdf-viewer' ); ?></strong></label>
				<div class="spv-url-generator__copy-row">
					<input type="text" class="large-text code" id="spv-output-url" readonly value="<?php echo esc_attr( (string) $result['url'] ); ?>" />
					<button type="button" class="button spv-copy-btn" data-spv-copy-target="spv-output-url">
						<?php echo esc_html__( 'Copy', 'wp-pdf-viewer' ); ?>
					</button>
				</div>
			</div>

			<div class="spv-url-generator__field">
				<label for="spv-output-html"><strong><?php echo esc_html__( 'HTML', 'wp-pdf-viewer' ); ?></strong></label>
				<div class="spv-url-generator__copy-row">
					<input type="text" class="large-text code" id="spv-output-html" readonly value="<?php echo esc_attr( (string) $result['html'] ); ?>" />
					<button type="button" class="button spv-copy-btn" data-spv-copy-target="spv-output-html">
						<?php echo esc_html__( 'Copy', 'wp-pdf-viewer' ); ?>
					</button>
				</div>
			</div>

			<div class="spv-url-generator__field">
				<label for="spv-output-md"><strong><?php echo esc_html__( 'Markdown', 'wp-pdf-viewer' ); ?></strong></label>
				<div class="spv-url-generator__copy-row">
					<input type="text" class="large-text code" id="spv-output-md" readonly value="<?php echo esc_attr( (string) $result['markdown'] ); ?>" />
					<button type="button" class="button spv-copy-btn" data-spv-copy-target="spv-output-md">
						<?php echo esc_html__( 'Copy', 'wp-pdf-viewer' ); ?>
					</button>
				</div>
			</div>

			<p>
				<a class="button button-secondary" href="<?php echo esc_url( (string) $result['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo esc_html__( 'Open viewer', 'wp-pdf-viewer' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>
</div>
