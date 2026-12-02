<?php
/**
 * Plugin settings for viewer toolbar / layout controls.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Settings
 */
class SPV_Settings {

	public const OPTION_KEY = 'spv_viewer_ui';
	public const PAGE_SLUG  = 'spv-settings';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Toolbar control definitions.
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function controls(): array {
		return array(
			'find'        => __( 'Find in document', 'wp-pdf-viewer' ),
			'page_number' => __( 'Page number (and previous/next)', 'wp-pdf-viewer' ),
			'zoom_out'    => __( 'Zoom out', 'wp-pdf-viewer' ),
			'zoom_in'     => __( 'Zoom in', 'wp-pdf-viewer' ),
			'zoom'        => __( 'Zoom dropdown', 'wp-pdf-viewer' ),
			'highlight'   => __( 'Highlight', 'wp-pdf-viewer' ),
			'text'        => __( 'Text', 'wp-pdf-viewer' ),
			'draw'        => __( 'Draw', 'wp-pdf-viewer' ),
			'tools'       => __( 'Tools menu', 'wp-pdf-viewer' ),
			'print'       => __( 'Print', 'wp-pdf-viewer' ),
			'save'        => __( 'Save / Download', 'wp-pdf-viewer' ),
		);
	}

	/**
	 * Allowed default zoom values (PDF.js scaleSelect values).
	 *
	 * @return array<string, string> Value => label.
	 */
	public static function zoom_options(): array {
		return array(
			'auto'         => __( 'Automatic Zoom', 'wp-pdf-viewer' ),
			'page-actual'  => __( 'Actual Size', 'wp-pdf-viewer' ),
			'page-fit'     => __( 'Page Fit', 'wp-pdf-viewer' ),
			'page-width'   => __( 'Page Width', 'wp-pdf-viewer' ),
			'0.5'          => __( '50%', 'wp-pdf-viewer' ),
			'0.75'         => __( '75%', 'wp-pdf-viewer' ),
			'1'            => __( '100%', 'wp-pdf-viewer' ),
			'1.25'         => __( '125%', 'wp-pdf-viewer' ),
			'1.5'          => __( '150%', 'wp-pdf-viewer' ),
			'2'            => __( '200%', 'wp-pdf-viewer' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'default_zoom' => 'page-fit',
			'viewer_width' => 'fit',
		);
		foreach ( array_keys( self::controls() ) as $key ) {
			$defaults[ $key ] = true;
		}
		return $defaults;
	}

	/**
	 * Get sanitized settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$out = self::defaults();

		foreach ( array_keys( self::controls() ) as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$out[ $key ] = (bool) $stored[ $key ];
			}
		}

		if ( isset( $stored['default_zoom'] ) && is_string( $stored['default_zoom'] ) ) {
			$zoom = self::sanitize_zoom( $stored['default_zoom'] );
			if ( null !== $zoom ) {
				$out['default_zoom'] = $zoom;
			}
		}

		if ( isset( $stored['viewer_width'] ) && is_string( $stored['viewer_width'] ) ) {
			$width = self::sanitize_width( $stored['viewer_width'] );
			if ( null !== $width ) {
				$out['viewer_width'] = $width;
			}
		}

		return $out;
	}

	/**
	 * Sanitize a zoom value.
	 *
	 * @param string $zoom Raw zoom.
	 * @return string|null
	 */
	public static function sanitize_zoom( string $zoom ): ?string {
		$zoom = trim( $zoom );
		return array_key_exists( $zoom, self::zoom_options() ) ? $zoom : null;
	}

	/**
	 * Sanitize viewer width (`fit`, `100%`, or CSS length).
	 *
	 * @param string $width Raw width.
	 * @return string|null
	 */
	public static function sanitize_width( string $width ): ?string {
		$width = trim( $width );
		if ( '' === $width ) {
			return null;
		}

		if ( 'fit' === $width || '100%' === $width ) {
			return $width;
		}

		if ( preg_match( '/^(\d+(\.\d+)?)(px|%|vh|vw|rem|em)$/', $width ) ) {
			return $width;
		}

		if ( preg_match( '/^\d+(\.\d+)?$/', $width ) ) {
			return $width . 'px';
		}

		return null;
	}

	/**
	 * Compact toolbar flag string for the viewer iframe.
	 *
	 * @return string
	 */
	public static function query_value(): string {
		$settings = self::get();
		$flags    = array();
		foreach ( array_keys( self::controls() ) as $key ) {
			$flags[] = ! empty( $settings[ $key ] ) ? '1' : '0';
		}
		return implode( '', $flags );
	}

	/**
	 * Default zoom from settings.
	 *
	 * @return string
	 */
	public static function default_zoom(): string {
		$settings = self::get();
		return is_string( $settings['default_zoom'] ) ? $settings['default_zoom'] : 'page-fit';
	}

	/**
	 * Viewer width mode/value from settings.
	 *
	 * @return string
	 */
	public static function viewer_width(): string {
		$settings = self::get();
		return is_string( $settings['viewer_width'] ) ? $settings['viewer_width'] : 'fit';
	}

	/**
	 * Whether the wrapper should hug the rendered page width.
	 *
	 * @return bool
	 */
	public static function width_is_fit(): bool {
		return 'fit' === self::viewer_width();
	}

	/**
	 * Add Settings → PDF Viewer.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_options_page(
			__( 'PDF Viewer Settings', 'wp-pdf-viewer' ),
			__( 'PDF Viewer', 'wp-pdf-viewer' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the option with Settings API.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'spv_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'spv_layout_section',
			__( 'Viewer layout', 'wp-pdf-viewer' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Default zoom and width used when a PDF opens.', 'wp-pdf-viewer' ) . '</p>';
			},
			self::PAGE_SLUG
		);

		add_settings_field(
			'spv_default_zoom',
			__( 'Default zoom', 'wp-pdf-viewer' ),
			array( $this, 'render_zoom_field' ),
			self::PAGE_SLUG,
			'spv_layout_section'
		);

		add_settings_field(
			'spv_viewer_width',
			__( 'Viewer width', 'wp-pdf-viewer' ),
			array( $this, 'render_width_field' ),
			self::PAGE_SLUG,
			'spv_layout_section'
		);

		add_settings_section(
			'spv_toolbar_section',
			__( 'Viewer toolbar', 'wp-pdf-viewer' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Choose which PDF viewer controls are available on the front end. Manage / Add pages is always disabled.', 'wp-pdf-viewer' ) . '</p>';
			},
			self::PAGE_SLUG
		);

		foreach ( self::controls() as $key => $label ) {
			add_settings_field(
				'spv_ui_' . $key,
				$label,
				array( $this, 'render_checkbox_field' ),
				self::PAGE_SLUG,
				'spv_toolbar_section',
				array(
					'key'   => $key,
					'label' => $label,
				)
			);
		}
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		$clean = self::defaults();
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		foreach ( array_keys( self::controls() ) as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] );
		}

		if ( isset( $input['default_zoom'] ) && is_string( $input['default_zoom'] ) ) {
			$zoom = self::sanitize_zoom( $input['default_zoom'] );
			if ( null !== $zoom ) {
				$clean['default_zoom'] = $zoom;
			}
		}

		if ( isset( $input['viewer_width'] ) && is_string( $input['viewer_width'] ) ) {
			$width = self::sanitize_width( $input['viewer_width'] );
			if ( null !== $width ) {
				$clean['viewer_width'] = $width;
			}
		}

		return $clean;
	}

	/**
	 * Render one checkbox field.
	 *
	 * @param array{key: string, label: string} $args Field args.
	 * @return void
	 */
	public function render_checkbox_field( array $args ): void {
		$settings = self::get();
		$key      = $args['key'];
		$checked  = ! empty( $settings[ $key ] );
		$name     = self::OPTION_KEY . '[' . $key . ']';
		$id       = 'spv_ui_' . $key;
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input
				type="checkbox"
				name="<?php echo esc_attr( $name ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				value="1"
				<?php checked( $checked ); ?>
			/>
			<?php echo esc_html__( 'Enabled', 'wp-pdf-viewer' ); ?>
		</label>
		<?php
	}

	/**
	 * Render default zoom select.
	 *
	 * @return void
	 */
	public function render_zoom_field(): void {
		$settings = self::get();
		$current  = is_string( $settings['default_zoom'] ) ? $settings['default_zoom'] : 'page-fit';
		$name     = self::OPTION_KEY . '[default_zoom]';
		?>
		<select name="<?php echo esc_attr( $name ); ?>" id="spv_default_zoom">
			<?php foreach ( self::zoom_options() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php echo esc_html__( 'Initial zoom when a PDF opens in the viewer.', 'wp-pdf-viewer' ); ?>
		</p>
		<?php
	}

	/**
	 * Render viewer width field.
	 *
	 * @return void
	 */
	public function render_width_field(): void {
		$settings = self::get();
		$current  = is_string( $settings['viewer_width'] ) ? $settings['viewer_width'] : 'fit';
		$name     = self::OPTION_KEY . '[viewer_width]';
		?>
		<input
			type="text"
			name="<?php echo esc_attr( $name ); ?>"
			id="spv_viewer_width"
			class="regular-text"
			value="<?php echo esc_attr( $current ); ?>"
			placeholder="fit"
		/>
		<p class="description">
			<?php
			echo esc_html__(
				'Use fit to match the rendered page width, 100% for full content width, or a CSS size such as 900px or 80%.',
				'wp-pdf-viewer'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-pdf-viewer' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'PDF Viewer Settings', 'wp-pdf-viewer' ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'spv_settings_group' );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
