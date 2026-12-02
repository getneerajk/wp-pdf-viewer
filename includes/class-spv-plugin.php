<?php
/**
 * Main plugin orchestrator.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SPV_Plugin
 */
final class SPV_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Document helper.
	 *
	 * @var SPV_Document
	 */
	public $document;

	/**
	 * Asset manager.
	 *
	 * @var SPV_Assets
	 */
	public $assets;

	/**
	 * Shortcode handler.
	 *
	 * @var SPV_Shortcode
	 */
	public $shortcode;

	/**
	 * Viewer page manager (normal WP page, not a custom endpoint).
	 *
	 * @var SPV_Viewer_Page
	 */
	public $viewer_page;

	/**
	 * Admin URL generator.
	 *
	 * @var SPV_Admin_URL_Generator
	 */
	public $admin_url_generator;

	/**
	 * Plugin settings.
	 *
	 * @var SPV_Settings
	 */
	public $settings;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->document            = new SPV_Document();
		$this->assets              = new SPV_Assets();
		$this->shortcode           = new SPV_Shortcode( $this->document, $this->assets );
		$this->viewer_page         = new SPV_Viewer_Page();
		$this->admin_url_generator = new SPV_Admin_URL_Generator( $this->document, $this->viewer_page );
		$this->settings            = new SPV_Settings();

		add_action( 'init', array( $this, 'init' ) );
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
	}

	/**
	 * Initialize plugin components.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->viewer_page->register();
		$this->shortcode->register();
		$this->assets->register();
		$this->admin_url_generator->register();
		$this->settings->register();
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'wp-pdf-viewer',
			false,
			dirname( plugin_basename( SPV_PLUGIN_FILE ) ) . '/languages'
		);
	}
}
