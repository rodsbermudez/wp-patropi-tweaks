<?php
/**
 * Classe responsável pela área administrativa do plugin.
 *
 * Orquestra o menu principal, submenus, Settings API e assets.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controla o menu, Settings API e renderização das páginas.
 */
class Admin {

	/**
	 * Slug do menu principal do plugin.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-patropi';

	/**
	 * Nome da opção única no banco de dados.
	 *
	 * @var string
	 */
	const OPTION_NAME = WP_PATROPI_OPTION_NAME;

	/**
	 * Detector de conflitos com outros plugins/temas.
	 *
	 * @var Conflict_Checker
	 */
	private $conflict_checker;

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Construtor.
	 *
	 * @param Conflict_Checker $conflict_checker Instância do detector de conflitos.
	 * @param array            $options          Opções atuais do plugin.
	 */
	public function __construct( Conflict_Checker $conflict_checker, array $options ) {
		$this->conflict_checker = $conflict_checker;
		$this->options          = $options;
	}

	/**
	 * Adiciona o menu principal e submenus no painel administrativo.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'WP Patropi', 'wp-patropi-tweaks' ),
			__( 'WP Patropi', 'wp-patropi-tweaks' ),
			'manage_options',
			self::MENU_SLUG,
			array( new Admin_Security( $this->conflict_checker, $this->options ), 'render_page' ),
			'dashicons-shield',
			80
		);

		// Submenu com mesmo slug do menu principal substitui o item padrão do WordPress.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Segurança', 'wp-patropi-tweaks' ),
			__( 'Segurança', 'wp-patropi-tweaks' ),
			'manage_options',
			self::MENU_SLUG,
			array( new Admin_Security( $this->conflict_checker, $this->options ), 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Monitoramento', 'wp-patropi-tweaks' ),
			__( 'Monitoramento', 'wp-patropi-tweaks' ),
			'manage_options',
			Admin_Monitor::MENU_SLUG,
			array( new Admin_Monitor( $this->options ), 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Logs', 'wp-patropi-tweaks' ),
			__( 'Logs', 'wp-patropi-tweaks' ),
			'manage_options',
			Admin_Logs::MENU_SLUG,
			array( new Admin_Logs( $this->options ), 'render_page' )
		);
	}

	/**
	 * Registra a configuração única do plugin na Settings API.
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_NAME,
			self::OPTION_NAME,
			array(
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitiza as opções enviadas pelo formulário.
	 *
	 * @param array $input Dados brutos do formulário.
	 * @return array Dados sanitizados.
	 */
	public function sanitize_options( $input ) {
		$sanitized = array();

		// Modo de edição de arquivos.
		$sanitized['file_edit_mode'] = in_array( $input['file_edit_mode'] ?? 'disabled', array( 'disabled', 'map_meta_cap' ), true )
			? $input['file_edit_mode']
			: 'disabled';

		// Modo XML-RPC.
		$sanitized['xmlrpc_mode'] = in_array( $input['xmlrpc_mode'] ?? 'disabled', array( 'disabled', 'remove_pingback_only', 'full_disable' ), true )
			? $input['xmlrpc_mode']
			: 'disabled';

		// Opcionais binários (toggle).
		$sanitized['hide_wp_version'] = ! empty( $input['hide_wp_version'] ) ? 'on' : '';
		$sanitized['clean_wp_head']   = ! empty( $input['clean_wp_head'] ) ? 'on' : '';

		// Modo de enumeração de usuários.
		$sanitized['user_enumeration_mode'] = in_array( $input['user_enumeration_mode'] ?? 'disabled', array( 'disabled', 'redirect_home', 'return_404' ), true )
			? $input['user_enumeration_mode']
			: 'disabled';

		// Modo de proteção da REST API.
		$sanitized['rest_api_mode'] = in_array( $input['rest_api_mode'] ?? 'disabled', array( 'disabled', 'block_all', 'block_except_read' ), true )
			? $input['rest_api_mode']
			: 'disabled';

		// Modo de comentários.
		$sanitized['comments_mode'] = in_array( $input['comments_mode'] ?? 'disabled', array( 'disabled', 'posts_only', 'pages_only', 'all' ), true )
			? $input['comments_mode']
			: 'disabled';

		// Modo SVG.
		$sanitized['svg_mode'] = in_array( $input['svg_mode'] ?? 'disabled', array( 'disabled', 'light', 'strict' ), true )
			? $input['svg_mode']
			: 'disabled';

		// Bloqueio de construtores.
		$sanitized['builder_lock'] = in_array( $input['builder_lock'] ?? 'none', array( 'none', 'elementor', 'divi', 'both' ), true )
			? $input['builder_lock']
			: 'none';

		// Monitoramento.
		$sanitized['system_monitor'] = ! empty( $input['system_monitor'] ) ? 'on' : '';

		$sanitized['system_cache_duration'] = in_array( $input['system_cache_duration'] ?? '24h', array( '12h', '24h', '48h', '1week' ), true )
			? $input['system_cache_duration']
			: '24h';

		// Diagnóstico do banco.
		$sanitized['revisions_mode'] = in_array( $input['revisions_mode'] ?? 'remove_all', array( 'remove_all', 'keep_last' ), true )
			? $input['revisions_mode']
			: 'remove_all';

		$sanitized['revisions_keep'] = absint( $input['revisions_keep'] ?? 5 );

		return $sanitized;
	}

	/**
	 * Carrega os assets necessários apenas nas páginas do plugin.
	 *
	 * @param string $hook Slug da página atual.
	 */
	public function enqueue_assets( $hook ) {
		$allowed_hooks = array(
			'toplevel_page_' . self::MENU_SLUG,
			'wp-patropi_page_' . Admin_Security::MENU_SLUG,
			'wp-patropi_page_' . Admin_Monitor::MENU_SLUG,
			'wp-patropi_page_' . Admin_Logs::MENU_SLUG,
		);

		if ( ! in_array( $hook, $allowed_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'wp-patropi-admin-css',
			WP_PATROPI_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			WP_PATROPI_VERSION
		);

		wp_enqueue_script(
			'wp-patropi-admin-js',
			WP_PATROPI_PLUGIN_URL . 'admin/js/admin.js',
			array(),
			WP_PATROPI_VERSION,
			true
		);

		wp_localize_script(
			'wp-patropi-admin-js',
			'wpPatropi',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'enabled'  => __( 'Ativado', 'wp-patropi-tweaks' ),
					'disabled' => __( 'Desativado', 'wp-patropi-tweaks' ),
				),
			)
		);
	}
}
