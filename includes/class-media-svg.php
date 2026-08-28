<?php
/**
 * Módulo Media & SVG.
 *
 * Habilita o upload de arquivos SVG e aplica sanitização rigorosa
 * para remover conteúdo malicioso do arquivo antes do upload.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controla uploads e sanitização de SVG.
 */
class Media_SVG {

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Tags sempre proibidas em arquivos SVG.
	 *
	 * @var array
	 */
	private $blocked_tags = array( 'script', 'embed', 'object' );

	/**
	 * Tags adicionais proibidas no modo strict.
	 *
	 * @var array
	 */
	private $strict_blocked_tags = array( 'iframe', 'foreignobject' );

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
		$mode = $this->options['svg_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return;
		}

		add_filter( 'upload_mimes', array( $this, 'enable_svg_mime' ) );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_svg_upload' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'check_svg_filetype' ), 10, 4 );

		if ( is_admin() ) {
			add_action( 'admin_head', array( $this, 'admin_svg_styles' ) );
		}
	}

	/**
	 * Adiciona o mime type SVG à lista de tipos permitidos.
	 *
	 * @param array $mimes Mime types existentes.
	 * @return array
	 */
	public function enable_svg_mime( $mimes ) {
		$mimes['svg'] = 'image/svg+xml';

		return $mimes;
	}

	/**
	 * Corrige a verificação de tipo para arquivos SVG.
	 *
	 * @param array  $data     Dados do arquivo.
	 * @param string $file     Caminho do arquivo.
	 * @param string $filename Nome do arquivo.
	 * @param array  $mimes    Mime types permitidos.
	 * @return array
	 */
	public function check_svg_filetype( $data, $file, $filename, $mimes ) {
		$ext = pathinfo( $filename, PATHINFO_EXTENSION );

		if ( 'svg' !== strtolower( $ext ) ) {
			return $data;
		}

		return array(
			'ext'             => 'svg',
			'type'            => 'image/svg+xml',
			'proper_filename' => $data['proper_filename'] ?? '',
		);
	}

	/**
	 * Sanitiza o arquivo SVG antes do upload.
	 *
	 * @param array $file Dados do arquivo sendo enviado.
	 * @return array
	 */
	public function sanitize_svg_upload( $file ) {
		if ( ! isset( $file['tmp_name'] ) || empty( $file['tmp_name'] ) ) {
			return $file;
		}

		$ext = pathinfo( $file['name'], PATHINFO_EXTENSION );

		if ( 'svg' !== strtolower( $ext ) ) {
			return $file;
		}

		$mode = $this->options['svg_mode'] ?? 'disabled';

		if ( 'disabled' === $mode ) {
			return $file;
		}

		$original = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $original ) {
			$file['error'] = __( 'Não foi possível ler o arquivo SVG.', 'wp-patropi-tweaks' );

			return $file;
		}

		$cleaned = $this->sanitize_svg_content( $original, $mode );

		if ( is_wp_error( $cleaned ) ) {
			$file['error'] = $cleaned->get_error_message();

			return $file;
		}

		$written = file_put_contents( $file['tmp_name'], $cleaned ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents

		if ( false === $written ) {
			$file['error'] = __( 'Não foi possível salvar o arquivo SVG limpo.', 'wp-patropi-tweaks' );
		}

		return $file;
	}

	/**
	 * Sanitiza o conteúdo de um SVG.
	 *
	 * @param string $content Conteúdo do SVG.
	 * @param string $mode    Modo de sanitização (light ou strict).
	 * @return string|\WP_Error
	 */
	private function sanitize_svg_content( $content, $mode ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new \WP_Error(
				'wp_patropi_no_dom',
				__( 'A extensão DOMDocument não está disponível no servidor. O upload de SVG foi bloqueado.', 'wp-patropi-tweaks' )
			);
		}

		$previous = libxml_use_internal_errors( true );

		if ( \PHP_VERSION_ID < 80000 ) {
			$disabled = libxml_disable_entity_loader( true );
		}

		$dom = new \DOMDocument();
		$dom->preserveWhiteSpace = false;
		$dom->formatOutput       = false;

		$loaded = $dom->loadXML( $content, LIBXML_NONET | LIBXML_NOENT );

		if ( ! $loaded ) {
			libxml_use_internal_errors( $previous );

			if ( \PHP_VERSION_ID < 80000 ) {
				libxml_disable_entity_loader( $disabled );
			}

			return new \WP_Error(
				'wp_patropi_invalid_svg',
				__( 'O arquivo SVG não pôde ser parseado e foi rejeitado.', 'wp-patropi-tweaks' )
			);
		}

		$blocked_tags = $this->blocked_tags;

		if ( 'strict' === $mode ) {
			$blocked_tags = array_merge( $blocked_tags, $this->strict_blocked_tags );
		}

		$xpath = new \DOMXPath( $dom );

		$all_nodes       = $xpath->query( '//*' );
		$nodes_to_remove = array();

		if ( $all_nodes ) {
			foreach ( $all_nodes as $node ) {
				// Remove tags proibidas (case-insensitive e prevenindo bypass de namespace).
				$tag_name = strtolower( $node->localName );

				if ( in_array( $tag_name, $blocked_tags, true ) ) {
					$nodes_to_remove[] = $node;
					continue;
				}

				// Remove atributos de eventos on* e URIs perigosas.
				if ( ! $node->hasAttributes() ) {
					continue;
				}

				$attributes_to_remove = array();

				foreach ( $node->attributes as $attribute ) {
					// Remove event handlers (on*).
					if ( 0 === stripos( $attribute->name, 'on' ) ) {
						$attributes_to_remove[] = $attribute->name;
						continue;
					}

					// Remove URIs perigosas (javascript:, data:, vbscript:).
					// Adicionado preg_replace para limpar espaços/tabulações internas do valor.
					$val = strtolower( preg_replace( '/[\s\x00-\x1F]+/', '', $attribute->value ) );
					if ( 0 === strpos( $val, 'javascript:' ) || 0 === strpos( $val, 'data:' ) || 0 === strpos( $val, 'vbscript:' ) ) {
						$attributes_to_remove[] = $attribute->name;
					}
				}

				foreach ( $attributes_to_remove as $attr_name ) {
					$node->removeAttribute( $attr_name );
				}
			}

			// Remove as tags proibidas de forma segura após o loop de atributos.
			foreach ( $nodes_to_remove as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}

		$cleaned = $dom->saveXML();

		libxml_use_internal_errors( $previous );
		if ( \PHP_VERSION_ID < 80000 ) {
			libxml_disable_entity_loader( $disabled );
		}

		if ( false === $cleaned ) {
			return new \WP_Error(
				'wp_patropi_svg_save_failed',
				__( 'Não foi possível gerar o SVG limpo.', 'wp-patropi-tweaks' )
			);
		}

		return $cleaned;
	}

	/**
	 * Injeta CSS no admin para exibir SVGs corretamente na biblioteca.
	 */
	public function admin_svg_styles() {
		?>
		<style type="text/css">
			.wp_attachment_image img[src$=".svg"],
			img[src$=".svg"] {
				width: 100% !important;
				height: auto !important;
			}

			.media-icon img[src$=".svg"] {
				width: 60px;
				height: 60px;
			}
		</style>
		<?php
	}
}
