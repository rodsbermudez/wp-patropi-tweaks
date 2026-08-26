<?php
/**
 * Módulo Construtores (Elementor & Divi).
 *
 * Restringe o acesso aos editores visuais Elementor e Divi Builder
 * para usuários que não sejam administradores.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controla o bloqueio de acesso aos construtores de página.
 */
class Builders {

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Construtor.
	 *
	 * @param array $options Opções salvas do plugin.
	 */
	public function __construct( array $options ) {
		$this->options = $options;
	}

	/**
	 * Inicializa os hooks condicionais do módulo.
	 */
	public function init() {
		$mode = $this->options['builder_lock'] ?? 'none';

		if ( 'none' === $mode ) {
			return;
		}

		$block_elementor = in_array( $mode, array( 'elementor', 'both' ), true );
		$block_divi      = in_array( $mode, array( 'divi', 'both' ), true );

		if ( $block_elementor ) {
			add_action( 'admin_init', array( $this, 'maybe_block_elementor_admin' ), 1 );
			add_action( 'elementor/editor/before_enqueue_scripts', array( $this, 'block_elementor_editor' ), 1 );
		}

		if ( $block_divi ) {
			add_action( 'admin_init', array( $this, 'maybe_block_divi_admin' ), 1 );
			add_action( 'et_builder_ready', array( $this, 'block_divi_builder' ), 1 );
		}
	}

	/**
	 * Verifica se o usuário atual pode usar os construtores.
	 *
	 * @return bool
	 */
	private function user_can_use_builder() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Bloqueia acesso ao editor do Elementor via admin_init.
	 */
	public function maybe_block_elementor_admin() {
		if ( $this->user_can_use_builder() ) {
			return;
		}

		// URL padrão do editor Elementor: post.php?post=ID&action=elementor
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'elementor' === $action ) {
			$this->deny_builder_access( __( 'Elementor', 'wp-patropi-tweaks' ) );
		}
	}

	/**
	 * Bloqueia o carregamento do editor do Elementor.
	 */
	public function block_elementor_editor() {
		if ( $this->user_can_use_builder() ) {
			return;
		}

		$this->deny_builder_access( __( 'Elementor', 'wp-patropi-tweaks' ) );
	}

	/**
	 * Bloqueia acesso ao Divi Builder via admin_init.
	 */
	public function maybe_block_divi_admin() {
		if ( $this->user_can_use_builder() ) {
			return;
		}

		// O Divi Builder no admin usa URL com ?et_fb=1 ou action=edit&et_fb=1
		$et_fb = isset( $_GET['et_fb'] ) ? sanitize_text_field( wp_unslash( $_GET['et_fb'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '1' === $et_fb ) {
			$this->deny_builder_access( __( 'Divi Builder', 'wp-patropi-tweaks' ) );
		}
	}

	/**
	 * Bloqueia o carregamento do Divi Builder.
	 */
	public function block_divi_builder() {
		if ( $this->user_can_use_builder() ) {
			return;
		}

		$this->deny_builder_access( __( 'Divi Builder', 'wp-patropi-tweaks' ) );
	}

	/**
	 * Exibe mensagem de acesso negado e encerra a execução.
	 *
	 * @param string $builder_name Nome do construtor.
	 */
	private function deny_builder_access( $builder_name ) {
		wp_die(
			sprintf(
				/* translators: %s: Nome do construtor de página. */
				esc_html__( 'Você não tem permissão para acessar o %s.', 'wp-patropi-tweaks' ),
				esc_html( $builder_name )
			),
			esc_html__( 'Acesso Negado', 'wp-patropi-tweaks' ),
			array( 'response' => 403 )
		);
	}
}
