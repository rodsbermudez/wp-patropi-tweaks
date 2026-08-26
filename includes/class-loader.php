<?php
/**
 * Loader principal do plugin.
 *
 * Responsável por carregar dependências, configurar o text domain
 * e registrar os hooks administrativos.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe singleton que inicializa o plugin.
 */
class Loader {

	/**
	 * Instância única da classe.
	 *
	 * @var Loader|null
	 */
	private static $instance = null;

	/**
	 * Retorna a instância única do loader.
	 *
	 * @return Loader
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Construtor privado para garantir o padrão singleton.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->set_locale();
		$this->define_frontend_hooks();
		$this->define_admin_hooks();
	}

	/**
	 * Carrega os arquivos de dependência do plugin.
	 */
	private function load_dependencies() {
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-conflict-checker.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-core-security.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-comments-spam.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-media-svg.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-builders.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-system-monitor.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-logs.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'admin/class-admin-field-renderer.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'admin/class-admin-security.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'admin/class-admin-monitor.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'admin/class-admin-logs.php';
		require_once WP_PATROPI_PLUGIN_DIR . 'admin/class-admin.php';
	}

	/**
	 * Retorna as opções do plugin com valores padrão.
	 *
	 * @return array
	 */
	private function get_options() {
		$defaults = array(
			'file_edit_mode'        => 'disabled',
			'xmlrpc_mode'           => 'disabled',
			'hide_wp_version'       => '',
			'clean_wp_head'         => '',
			'user_enumeration_mode' => 'disabled',
			'rest_api_mode'         => 'disabled',
			'comments_mode'         => 'disabled',
			'svg_mode'              => 'disabled',
			'builder_lock'          => 'none',
			'system_monitor'        => '',
			'system_cache_duration' => '24h',
			'revisions_mode'        => 'remove_all',
			'revisions_keep'        => 5,
		);

		$options = get_option( WP_PATROPI_OPTION_NAME, array() );

		return wp_parse_args( $options, $defaults );
	}

	/**
	 * Registra os hooks que atuam no frontend (não apenas no admin).
	 */
	private function define_frontend_hooks() {
		$options = $this->get_options();

		$core_security = new Core_Security( $options );
		$core_security->init();

		$comments_spam = new Comments_Spam( $options );
		$comments_spam->init();

		$media_svg = new Media_SVG( $options );
		$media_svg->init();

		$builders = new Builders( $options );
		$builders->init();

		$system_monitor = new System_Monitor( $options );
		$system_monitor->init();
	}

	/**
	 * Configura o carregamento do text domain para traduções.
	 */
	private function set_locale() {
		add_action( 'plugins_loaded', array( $this, 'load_plugin_textdomain' ) );
	}

	/**
	 * Carrega o text domain do plugin.
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'wp-patropi-tweaks',
			false,
			dirname( plugin_basename( WP_PATROPI_PLUGIN_DIR . 'wp-patropi-tweaks.php' ) ) . '/languages/'
		);
	}

	/**
	 * Registra os hooks específicos da área administrativa.
	 */
	private function define_admin_hooks() {
		if ( ! is_admin() ) {
			return;
		}

		$options          = $this->get_options();
		$conflict_checker = Conflict_Checker::instance();
		$admin            = new Admin( $conflict_checker, $options );

		add_action( 'admin_menu', array( $admin, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $admin, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $admin, 'enqueue_assets' ) );
	}
}
