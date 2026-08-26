<?php
/**
 * Módulo Comentários e Spam.
 *
 * Permite desativar comentários globalmente ou por post type,
 * bloquear o acesso ao wp-comments-post.php e limpar comentários
 * spam, lixo e pendentes de forma segura.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controla comentários e limpeza de spam.
 */
class Comments_Spam {

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Nonce action para limpeza de spam.
	 *
	 * @var string
	 */
	const CLEAN_ACTION = 'wp_patropi_clean_spam_trash';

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
		$this->maybe_disable_comments();
		$this->register_cleanup_handler();
	}

	/**
	 * Desativa comentários conforme o modo selecionado.
	 */
	private function maybe_disable_comments() {
		$mode = $this->options['comments_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return;
		}

		$post_types = $this->get_affected_post_types( $mode );

		// Remove o suporte a comentários e trackbacks dos post types afetados.
		add_action(
			'init',
			function () use ( $post_types ) {
				foreach ( $post_types as $post_type ) {
					if ( post_type_supports( $post_type, 'comments' ) ) {
						remove_post_type_support( $post_type, 'comments' );
						remove_post_type_support( $post_type, 'trackbacks' );
					}
				}
			},
			100
		);

		// Fecha comentários e pings em posts existentes dos tipos afetados.
		add_filter(
			'comments_open',
			function ( $open, $post_id ) use ( $post_types ) {
				$post_type = get_post_type( $post_id );

				if ( in_array( $post_type, $post_types, true ) ) {
					return false;
				}

				return $open;
			},
			20,
			2
		);

		add_filter(
			'pings_open',
			function ( $open, $post_id ) use ( $post_types ) {
				$post_type = get_post_type( $post_id );

				if ( in_array( $post_type, $post_types, true ) ) {
					return false;
				}

				return $open;
			},
			20,
			2
		);

		// Bloqueia o envio de comentários via wp-comments-post.php.
		add_action( 'init', array( $this, 'block_comments_post' ), 1 );

		// Oculta o menu de comentários no admin.
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'hide_comments_menu' ), 9999 );
		}
	}

	/**
	 * Retorna os post types afetados pelo modo selecionado.
	 *
	 * @param string $mode Modo de desativação.
	 * @return array
	 */
	private function get_affected_post_types( $mode ) {
		switch ( $mode ) {
			case 'posts_only':
				return array( 'post' );
			case 'pages_only':
				return array( 'page' );
			case 'all':
				return array( 'post', 'page' );
			default:
				return array();
		}
	}

	/**
	 * Bloqueia o acesso direto ao arquivo wp-comments-post.php.
	 */
	public function block_comments_post() {
		if ( ! is_admin() && isset( $_SERVER['SCRIPT_NAME'] ) && false !== strpos( wp_unslash( $_SERVER['SCRIPT_NAME'] ), 'wp-comments-post.php' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			wp_die(
				esc_html__( 'Os comentários estão desativados neste site.', 'wp-patropi-tweaks' ),
				esc_html__( 'Comentários Desativados', 'wp-patropi-tweaks' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Oculta o menu de comentários do painel administrativo.
	 */
	public function hide_comments_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Registra o handler de limpeza de spam/lixo/pendentes.
	 */
	private function register_cleanup_handler() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( $this, 'handle_cleanup_request' ) );
	}

	/**
	 * Processa a requisição de limpeza de comentários.
	 */
	public function handle_cleanup_request() {
		if ( ! isset( $_GET['wp_patropi_action'] ) || 'clean_spam_trash' !== $_GET['wp_patropi_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para executar esta ação.', 'wp-patropi-tweaks' ) );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::CLEAN_ACTION ) ) {
			wp_die( esc_html__( 'Nonce de segurança inválido.', 'wp-patropi-tweaks' ) );
		}

		$deleted = $this->clean_spam_trash_comments();

		$redirect = remove_query_arg( array( 'wp_patropi_action', '_wpnonce' ) );
		$redirect = add_query_arg(
			array(
				'tab'                => 'comments',
				'wp_patropi_message' => 'cleaned',
				'wp_patropi_count'   => absint( $deleted ),
			),
			$redirect
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Exclui comentários spam, lixo e pendentes do banco de dados.
	 *
	 * @return int Número de comentários excluídos.
	 */
	public function clean_spam_trash_comments() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->comments} WHERE comment_approved IN ( %s, %s, %s )",
				'spam',
				'trash',
				'0'
			)
		);

		return absint( $deleted );
	}

	/**
	 * Conta comentários spam, lixo e pendentes do banco de dados.
	 *
	 * @return int Número de comentários encontrados.
	 */
	public static function count_spam_trash_comments() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ( %s, %s, %s )",
				'spam',
				'trash',
				'0'
			)
		);

		return absint( $count );
	}

	/**
	 * Retorna a URL de ação para limpar spam/lixo/pendentes.
	 *
	 * @return string
	 */
	public static function get_cleanup_url() {
		$url = admin_url( 'admin.php?page=' . Admin::MENU_SLUG );

		return wp_nonce_url(
			add_query_arg( 'wp_patropi_action', 'clean_spam_trash', $url ),
			self::CLEAN_ACTION
		);
	}
}
