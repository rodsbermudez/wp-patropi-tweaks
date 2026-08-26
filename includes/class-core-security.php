<?php
/**
 * Módulo Core & Segurança.
 *
 * Implementa proteções como desativação de edição de arquivos,
 * XML-RPC, ocultação da versão do WP, limpeza de head, bloqueio
 * de enumeração de usuários e proteção da REST API.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ativa as proteções da aba Core & Segurança conforme as opções salvas.
 */
class Core_Security {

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
		$this->maybe_disable_file_edit();
		$this->maybe_disable_xmlrpc();
		$this->maybe_hide_wp_version();
		$this->maybe_clean_wp_head();
		$this->maybe_block_user_enumeration();
		$this->maybe_protect_rest_api();
	}

	/**
	 * Desativa a edição de arquivos via map_meta_cap.
	 */
	private function maybe_disable_file_edit() {
		if ( 'map_meta_cap' !== ( $this->options['file_edit_mode'] ?? 'disabled' ) ) {
			return;
		}

		add_filter( 'map_meta_cap', array( $this, 'remove_file_edit_caps' ), 10, 4 );
	}

	/**
	 * Remove capabilities de edição de temas/plugins/arquivos.
	 *
	 * @param array  $caps    Capabilities do usuário.
	 * @param string $cap     Capability solicitada.
	 * @param int    $user_id ID do usuário.
	 * @param array  $args    Argumentos adicionais.
	 * @return array
	 */
	public function remove_file_edit_caps( $caps, $cap, $user_id, $args ) {
		$blocked_caps = array( 'edit_themes', 'edit_plugins', 'edit_files' );

		if ( in_array( $cap, $blocked_caps, true ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Gerencia a desativação do XML-RPC.
	 */
	private function maybe_disable_xmlrpc() {
		$mode = $this->options['xmlrpc_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return;
		}

		if ( 'full_disable' === $mode ) {
			add_filter( 'xmlrpc_enabled', array( $this, 'return_false' ) );
		}

		// Em ambos os modos (full_disable e remove_pingback_only),
		// removemos o cabeçalho X-Pingback.
		add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ), 10, 2 );
	}

	/**
	 * Remove o cabeçalho HTTP X-Pingback.
	 *
	 * @param array  $headers Cabeçalhos HTTP.
	 * @param object $wp      Instância do WP.
	 * @return array
	 */
	public function remove_pingback_header( $headers, $wp ) {
		if ( isset( $headers['X-Pingback'] ) ) {
			unset( $headers['X-Pingback'] );
		}

		return $headers;
	}

	/**
	 * Oculta a versão do WordPress e limpa ?ver= de assets.
	 */
	private function maybe_hide_wp_version() {
		if ( 'on' !== ( $this->options['hide_wp_version'] ?? '' ) ) {
			return;
		}

		add_filter( 'the_generator', array( $this, 'return_empty_string' ) );
		add_filter( 'style_loader_src', array( $this, 'remove_version_query_string' ), 9999 );
		add_filter( 'script_loader_src', array( $this, 'remove_version_query_string' ), 9999 );
	}

	/**
	 * Remove o parâmetro ?ver= das URLs de assets.
	 *
	 * @param string $src URL do asset.
	 * @return string
	 */
	public function remove_version_query_string( $src ) {
		if ( empty( $src ) ) {
			return $src;
		}

		return remove_query_arg( 'ver', $src );
	}

	/**
	 * Retorna string vazia.
	 *
	 * Usado no lugar de __return_empty_string para que o detector de
	 * conflitos identifique corretamente o callback como deste plugin.
	 *
	 * @return string
	 */
	public function return_empty_string() {
		return '';
	}

	/**
	 * Retorna false.
	 *
	 * Usado no lugar de __return_false para que o detector de
	 * conflitos identifique corretamente o callback como deste plugin.
	 *
	 * @return bool
	 */
	public function return_false() {
		return false;
	}

	/**
	 * Remove links desnecessários do <head>.
	 */
	private function maybe_clean_wp_head() {
		if ( 'on' !== ( $this->options['clean_wp_head'] ?? '' ) ) {
			return;
		}

		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
	}

	/**
	 * Bloqueia enumeração de usuários via ?author=N.
	 */
	private function maybe_block_user_enumeration() {
		$mode = $this->options['user_enumeration_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return;
		}

		add_action(
			'template_redirect',
			function () use ( $mode ) {
				if ( ! is_author() ) {
					return;
				}

				// Administradores podem continuar vendo.
				if ( current_user_can( 'manage_options' ) ) {
					return;
				}

				if ( 'redirect_home' === $mode ) {
					wp_safe_redirect( home_url(), 301 );
					exit;
				}

				if ( 'return_404' === $mode ) {
					global $wp_query;
					$wp_query->set_404();
					status_header( 404 );
					nocache_headers();
				}
			},
			1
		);
	}

	/**
	 * Protege a REST API contra acessos anônimos.
	 */
	private function maybe_protect_rest_api() {
		$mode = $this->options['rest_api_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return;
		}

		add_filter(
			'rest_authentication_errors',
			function ( $result ) use ( $mode ) {
				if ( is_wp_error( $result ) ) {
					return $result;
				}

				if ( is_user_logged_in() ) {
					return $result;
				}

				// Modo "exceto leitura pública": permite requisições GET.
				if ( 'block_except_read' === $mode ) {
					$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';

					if ( 'GET' === $method ) {
						return $result;
					}
				}

				return new \WP_Error(
					'rest_forbidden',
					__( 'Acesso não autenticado à REST API não é permitido.', 'wp-patropi-tweaks' ),
					array( 'status' => 401 )
				);
			},
			99
		);
	}
}
