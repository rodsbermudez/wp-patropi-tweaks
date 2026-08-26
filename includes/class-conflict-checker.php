<?php
/**
 * Sistema de detecção de conflitos com outros plugins/temas.
 *
 * Inspeciona filtros e actions ativos para avisar o usuário quando
 * outra extensão já estiver gerenciando uma funcionalidade similar.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detecta sobreposições entre funcionalidades do plugin e outros plugins/temas.
 */
class Conflict_Checker {

	/**
	 * Instância única da classe.
	 *
	 * @var Conflict_Checker|null
	 */
	private static $instance = null;

	/**
	 * Caminho base do plugin, usado para identificar callbacks próprios.
	 *
	 * @var string
	 */
	private $our_plugin_dir = '';

	/**
	 * Retorna a instância única do detector.
	 *
	 * @return Conflict_Checker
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
		$this->our_plugin_dir = trailingslashit( WP_PATROPI_PLUGIN_DIR );
	}

	/**
	 * Retorna todos os conflitos detectados, organizados por chave.
	 *
	 * @return array
	 */
	public function get_all_conflicts() {
		return array(
			'svg'          => $this->check_svg_upload(),
			'xmlrpc'       => $this->check_xmlrpc(),
			'rest_api'     => $this->check_rest_api(),
			'wp_version'   => $this->check_wp_version(),
			'head_cleanup' => $this->check_head_cleanup(),
			'comments'     => $this->check_comments(),
			'builders'     => $this->check_builders(),
		);
	}

	/**
	 * Verifica se existe conflito para uma chave específica.
	 *
	 * @param string $key Chave do conflito.
	 * @return bool
	 */
	public function has_conflict( $key ) {
		$conflicts = $this->get_all_conflicts();

		return ! empty( $conflicts[ $key ] );
	}

	/**
	 * Renderiza um aviso de conflito, se houver.
	 *
	 * @param string $key Chave do conflito.
	 */
	public function render_notice( $key ) {
		$conflicts = $this->get_all_conflicts();

		if ( empty( $conflicts[ $key ] ) ) {
			return;
		}
		?>
		<div class="wp-patropi-notice">
			<p>
				<strong><?php esc_html_e( 'Aviso:', 'wp-patropi-tweaks' ); ?></strong>
				<?php echo esc_html( $conflicts[ $key ] ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Detecta conflitos no upload de SVG.
	 *
	 * @return string
	 */
	private function check_svg_upload() {
		return $this->check_filter(
			'upload_mimes',
			__( 'também está gerenciando uploads SVG.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Detecta conflitos na desativação do XML-RPC.
	 *
	 * @return string
	 */
	private function check_xmlrpc() {
		return $this->check_filter(
			'xmlrpc_enabled',
			__( 'também está gerenciando o XML-RPC.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Detecta conflitos na proteção da REST API.
	 *
	 * @return string
	 */
	private function check_rest_api() {
		return $this->check_filter(
			'rest_authentication_errors',
			__( 'também está protegendo a REST API.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Detecta conflitos na ocultação da versão do WordPress.
	 *
	 * @return string
	 */
	private function check_wp_version() {
		return $this->check_filter(
			'the_generator',
			__( 'também está ocultando a versão do WordPress.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Detecta se outro plugin já removeu RSD/WLW Manifest.
	 *
	 * @return string
	 */
	private function check_head_cleanup() {
		if ( ! has_action( 'wp_head', 'rsd_link' ) && ! has_action( 'wp_head', 'wlwmanifest_link' ) ) {
			return __( 'Detectamos que outro plugin ou tema já removeu os links RSD e WLW Manifest do head.', 'wp-patropi-tweaks' );
		}

		return '';
	}

	/**
	 * Detecta conflitos no gerenciamento de comentários.
	 *
	 * @return string
	 */
	private function check_comments() {
		$open = $this->check_filter(
			'comments_open',
			__( 'também está gerenciando o status dos comentários.', 'wp-patropi-tweaks' )
		);

		if ( ! empty( $open ) ) {
			return $open;
		}

		return $this->check_filter(
			'pings_open',
			__( 'também está gerenciando o status dos pings/trackbacks.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Detecta conflitos no controle de acesso aos construtores.
	 *
	 * @return string
	 */
	private function check_builders() {
		$elementor = $this->check_action(
			'elementor/editor/before_enqueue_scripts',
			__( 'também está controlando o acesso ao Elementor.', 'wp-patropi-tweaks' )
		);

		if ( ! empty( $elementor ) ) {
			return $elementor;
		}

		return $this->check_action(
			'et_builder_ready',
			__( 'também está controlando o acesso ao Divi Builder.', 'wp-patropi-tweaks' )
		);
	}

	/**
	 * Verifica se um filtro possui callbacks de outras extensões.
	 *
	 * @param string $tag     Nome do filtro.
	 * @param string $message Mensagem de aviso (sem prefixo).
	 * @return string
	 */
	private function check_filter( $tag, $message ) {
		if ( ! has_filter( $tag ) ) {
			return '';
		}

		$origins = $this->get_external_origins( $tag );

		if ( empty( $origins ) ) {
			return '';
		}

		return $this->format_conflict_message( $origins, $message );
	}

	/**
	 * Verifica se uma action possui callbacks de outras extensões.
	 *
	 * @param string $tag     Nome da action.
	 * @param string $message Mensagem de aviso (sem prefixo).
	 * @return string
	 */
	private function check_action( $tag, $message ) {
		if ( ! has_action( $tag ) ) {
			return '';
		}

		$origins = $this->get_external_origins( $tag );

		if ( empty( $origins ) ) {
			return '';
		}

		return $this->format_conflict_message( $origins, $message );
	}

	/**
	 * Retorna as origens externas (plugins/temas/core) registradas em um hook.
	 *
	 * @param string $tag Nome do hook.
	 * @return array Lista de origens únicas.
	 */
	private function get_external_origins( $tag ) {
		global $wp_filter;

		$origins = array();

		if ( empty( $wp_filter[ $tag ] ) || ! isset( $wp_filter[ $tag ]->callbacks ) ) {
			return $origins;
		}

		foreach ( $wp_filter[ $tag ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( ! isset( $callback['function'] ) ) {
					continue;
				}

				$origin = $this->get_callback_origin( $callback['function'] );

				if ( empty( $origin ) || 'self' === $origin['type'] ) {
					continue;
				}

				$key = $origin['type'] . '::' . $origin['name'];

				if ( ! isset( $origins[ $key ] ) ) {
					$origins[ $key ] = $origin;
				}
			}
		}

		return array_values( $origins );
	}

	/**
	 * Formata a mensagem de conflito com base nas origens detectadas.
	 *
	 * @param array  $origens Lista de origens.
	 * @param string $message Ação que está sendo feita pela origem.
	 * @return string
	 */
	private function format_conflict_message( $origens, $message ) {
		$nomes = wp_list_pluck( $origens, 'name' );

		if ( 1 === count( $nomes ) ) {
			$tipo = $origens[0]['type'];

			// Caso especial: WordPress core não deve repetir o nome.
			if ( 'core' === $tipo ) {
				return sprintf(
					/* translators: %s: Ação detectada. */
					__( 'Detectamos que o WordPress %s', 'wp-patropi-tweaks' ),
					$message
				);
			}

			$label = $this->get_origin_type_label( $tipo );

			return sprintf(
				/* translators: 1: Tipo (Plugin/Tema), 2: Nome da origem, 3: Ação detectada. */
				__( 'Detectamos que o %1$s "%2$s" %3$s', 'wp-patropi-tweaks' ),
				$label,
				$nomes[0],
				$message
			);
		}

		$ultimo  = array_pop( $nomes );
		$lista   = implode( ', ', $nomes );
		$label   = __( 'plugins/temas', 'wp-patropi-tweaks' );
		$origens_plugins = array_filter(
			$origens,
			function ( $o ) {
				return 'plugin' === $o['type'];
			}
		);
		$origens_temas   = array_filter(
			$origens,
			function ( $o ) {
				return 'theme' === $o['type'];
			}
		);

		if ( count( $origens_plugins ) === count( $origens ) ) {
			$label = __( 'plugins', 'wp-patropi-tweaks' );
		} elseif ( count( $origens_temas ) === count( $origens ) ) {
			$label = __( 'temas', 'wp-patropi-tweaks' );
		}

		return sprintf(
			/* translators: 1: Lista de nomes, 2: Último nome, 3: Tipo (plugins/temas), 4: Ação detectada. */
			__( 'Detectamos que os %3$s "%1$s" e "%2$s" %4$s', 'wp-patropi-tweaks' ),
			$lista,
			$ultimo,
			$label,
			$message
		);
	}

	/**
	 * Retorna o rótulo traduzido para o tipo de origem.
	 *
	 * @param string $type Tipo de origem.
	 * @return string
	 */
	private function get_origin_type_label( $type ) {
		$labels = array(
			'plugin'   => __( 'plugin', 'wp-patropi-tweaks' ),
			'theme'    => __( 'tema', 'wp-patropi-tweaks' ),
			'core'     => __( 'WordPress', 'wp-patropi-tweaks' ),
			'unknown'  => __( 'plugin ou tema', 'wp-patropi-tweaks' ),
		);

		return $labels[ $type ] ?? $labels['unknown'];
	}

	/**
	 * Tenta descobrir a origem de um callback (plugin, tema, core, self ou unknown).
	 *
	 * @param mixed $callback Callback do WordPress.
	 * @return array|null Array com 'type' e 'name' ou null.
	 */
	private function get_callback_origin( $callback ) {
		$file = $this->get_callback_file( $callback );

		if ( ! $file ) {
			return array(
				'type' => 'unknown',
				'name' => __( 'desconhecido', 'wp-patropi-tweaks' ),
			);
		}

		$file = wp_normalize_path( $file );

		// Verifica se é o próprio plugin.
		$our_dir = wp_normalize_path( $this->our_plugin_dir );
		if ( strpos( $file, $our_dir ) === 0 ) {
			return array(
				'type' => 'self',
				'name' => 'WP Patropi Tweaks',
			);
		}

		// Verifica se é um plugin.
		$plugins_dir = wp_normalize_path( WP_PLUGIN_DIR );
		if ( strpos( $file, $plugins_dir ) === 0 ) {
			return array(
				'type' => 'plugin',
				'name' => $this->get_plugin_name_from_file( $file ),
			);
		}

		// Verifica se é o tema ativo.
		$theme_dirs = array(
			wp_normalize_path( get_template_directory() ),
			wp_normalize_path( get_stylesheet_directory() ),
		);

		foreach ( $theme_dirs as $theme_dir ) {
			if ( strpos( $file, $theme_dir ) === 0 ) {
				return array(
					'type' => 'theme',
					'name' => $this->get_theme_name_from_file( $theme_dir ),
				);
			}
		}

		// Verifica se é o core do WordPress.
		$core_dirs = array(
			wp_normalize_path( ABSPATH . WPINC ),
			wp_normalize_path( ABSPATH . 'wp-admin' ),
		);

		foreach ( $core_dirs as $core_dir ) {
			if ( strpos( $file, $core_dir ) === 0 ) {
				return array(
					'type' => 'core',
					'name' => __( 'WordPress', 'wp-patropi-tweaks' ),
				);
			}
		}

		return array(
			'type' => 'unknown',
			'name' => __( 'desconhecido', 'wp-patropi-tweaks' ),
		);
	}

	/**
	 * Tenta descobrir o nome de um plugin a partir do caminho de um arquivo.
	 *
	 * @param string $file Caminho absoluto do arquivo.
	 * @return string
	 */
	private function get_plugin_name_from_file( $file ) {
		$plugins_dir = wp_normalize_path( WP_PLUGIN_DIR );
		$relative    = substr( $file, strlen( $plugins_dir ) + 1 );
		$parts       = explode( '/', $relative );
		$plugin_dir  = $parts[0];

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Tenta encontrar o arquivo principal do plugin na pasta.
		$plugin_files = glob( WP_PLUGIN_DIR . '/' . $plugin_dir . '/*.php' );

		if ( ! empty( $plugin_files ) && is_array( $plugin_files ) ) {
			foreach ( $plugin_files as $plugin_file ) {
				$data = get_plugin_data( $plugin_file, false, false );

				if ( ! empty( $data['Name'] ) ) {
					return $data['Name'];
				}
			}
		}

		return $plugin_dir;
	}

	/**
	 * Tenta descobrir o nome do tema a partir do diretório.
	 *
	 * @param string $theme_dir Caminho absoluto do diretório do tema.
	 * @return string
	 */
	private function get_theme_name_from_file( $theme_dir ) {
		$theme = wp_get_theme( basename( $theme_dir ) );

		if ( $theme->exists() && ! empty( $theme->get( 'Name' ) ) ) {
			return $theme->get( 'Name' );
		}

		return basename( $theme_dir );
	}

	/**
	 * Tenta descobrir o arquivo de origem de um callback.
	 *
	 * @param mixed $callback Callback do WordPress.
	 * @return string Caminho do arquivo ou string vazia.
	 */
	private function get_callback_file( $callback ) {
		try {
			// Função anônima (closure).
			if ( is_object( $callback ) && ( $callback instanceof \Closure ) ) {
				$reflection = new \ReflectionFunction( $callback );
				return $reflection->getFileName();
			}

			// Função nomeada.
			if ( is_string( $callback ) && function_exists( $callback ) ) {
				$reflection = new \ReflectionFunction( $callback );
				return $reflection->getFileName();
			}

			// Método de instância.
			if ( is_array( $callback ) && is_object( $callback[0] ) ) {
				$reflection = new \ReflectionClass( get_class( $callback[0] ) );
				return $reflection->getFileName();
			}

			// Método estático.
			if ( is_array( $callback ) && is_string( $callback[0] ) ) {
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
				return $reflection->getFileName();
			}
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Em caso de erro na reflexão, assume origem desconhecida.
		}

		return '';
	}
}
