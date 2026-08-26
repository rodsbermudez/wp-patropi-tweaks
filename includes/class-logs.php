<?php
/**
 * Módulo de Logs do WordPress.
 *
 * Descobre, lê e parseia arquivos de log do WordPress de forma segura.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gerencia a descoberta e leitura de logs do WordPress.
 */
class Logs {

	/**
	 * Limite padrão de linhas a ler.
	 *
	 * @var int
	 */
	const DEFAULT_LINE_LIMIT = 100;

	/**
	 * Tamanho máximo de leitura em bytes (2 MB).
	 *
	 * @var int
	 */
	const MAX_READ_SIZE = 2097152;

	/**
	 * Profundidade máxima para busca recursiva.
	 *
	 * @var int
	 */
	const MAX_SEARCH_DEPTH = 3;

	/**
	 * Retorna a lista de arquivos de log descobertos.
	 *
	 * @return array Lista de caminhos absolutos indexados por identificador seguro.
	 */
	public function discover_log_files() {
		$files = array();

		// 1. Debug log configurado pela constante WP_DEBUG_LOG.
		$debug_log = $this->get_debug_log_path();
		if ( $debug_log && file_exists( $debug_log ) && is_readable( $debug_log ) ) {
			$key = $this->generate_file_key( $debug_log );
			$files[ $key ] = $debug_log;
		}

		// 2. Arquivos .log dentro de wp-content/ (com limite de profundidade).
		try {
			$log_files = $this->find_files_by_extension( WP_CONTENT_DIR, 'log', self::MAX_SEARCH_DEPTH );
			foreach ( $log_files as $file ) {
				$key = $this->generate_file_key( $file );
				if ( ! isset( $files[ $key ] ) ) {
					$files[ $key ] = $file;
				}
			}
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Ignora erros de permissão na busca recursiva.
		}

		// 3. Log configurado no PHP (error_log), se estiver dentro do WordPress.
		$php_error_log = ini_get( 'error_log' );
		if ( $php_error_log && file_exists( $php_error_log ) && is_readable( $php_error_log ) ) {
			$key = $this->generate_file_key( $php_error_log );
			if ( ! isset( $files[ $key ] ) && $this->is_allowed_path( $php_error_log ) ) {
				$files[ $key ] = $php_error_log;
			}
		}

		// 4. Arquivos comuns na raiz do WordPress.
		$root_logs = array(
			ABSPATH . 'error_log',
			ABSPATH . 'php_errorlog',
			ABSPATH . 'debug.log',
		);

		foreach ( $root_logs as $file ) {
			if ( file_exists( $file ) && is_readable( $file ) ) {
				$key = $this->generate_file_key( $file );
				if ( ! isset( $files[ $key ] ) ) {
					$files[ $key ] = $file;
				}
			}
		}

		return $files;
	}

	/**
	 * Retorna o caminho do debug log baseado na constante WP_DEBUG_LOG.
	 *
	 * @return string|null
	 */
	private function get_debug_log_path() {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			if ( true === WP_DEBUG_LOG ) {
				return WP_CONTENT_DIR . '/debug.log';
			}

			if ( is_string( WP_DEBUG_LOG ) ) {
				return WP_DEBUG_LOG;
			}
		}

		return WP_CONTENT_DIR . '/debug.log';
	}

	/**
	 * Encontra arquivos por extensão dentro de um diretório.
	 *
	 * @param string $dir       Diretório base.
	 * @param string $extension Extensão sem ponto.
	 * @param int    $depth     Profundidade máxima de busca.
	 * @return array
	 */
	private function find_files_by_extension( $dir, $extension, $depth = 3 ) {
		$files = array();

		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return $files;
		}

		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);
			$iterator->setMaxDepth( $depth );

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				if ( strtolower( $file->getExtension() ) === strtolower( $extension ) ) {
					$files[] = $file->getPathname();
				}
			}
		} catch ( \Exception $e ) {
			// Retorna o que conseguiu encontrar antes do erro.
		}

		return $files;
	}

	/**
	 * Gera uma chave segura para identificar o arquivo.
	 *
	 * @param string $file Caminho absoluto.
	 * @return string
	 */
	private function generate_file_key( $file ) {
		$file = wp_normalize_path( $file );
		$key  = str_replace( array( '/', '\\', '.', ':' ), '-', $file );

		// Evita chaves muito longas.
		if ( strlen( $key ) > 80 ) {
			$key = substr( $key, -80 );
		}

		return sanitize_key( $key );
	}

	/**
	 * Recupera o caminho absoluto de um arquivo a partir da chave.
	 *
	 * @param string $key Chave do arquivo.
	 * @return string|null
	 */
	public function get_file_by_key( $key ) {
		$files = $this->discover_log_files();

		return $files[ $key ] ?? null;
	}

	/**
	 * Verifica se o caminho do arquivo é permitido para leitura.
	 *
	 * @param string $file Caminho absoluto.
	 * @return bool
	 */
	public function is_allowed_path( $file ) {
		$real_file = wp_normalize_path( realpath( $file ) );

		if ( false === $real_file ) {
			// Se realpath falhar, valida pelo caminho informado.
			$real_file = wp_normalize_path( $file );
		}

		$allowed_roots = array(
			wp_normalize_path( ABSPATH ),
			wp_normalize_path( WP_CONTENT_DIR ),
		);

		foreach ( $allowed_roots as $root ) {
			if ( 0 === strpos( $real_file, $root ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Lê as últimas N linhas de um arquivo.
	 *
	 * @param string $file  Caminho absoluto.
	 * @param int    $limit Quantidade de linhas.
	 * @return array
	 */
	public function read_last_lines( $file, $limit = self::DEFAULT_LINE_LIMIT ) {
		if ( ! file_exists( $file ) || ! is_readable( $file ) ) {
			return array();
		}

		$file_size = filesize( $file );

		if ( false === $file_size || 0 === $file_size ) {
			return array();
		}

		$read_size = min( $file_size, self::MAX_READ_SIZE );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents(
			$file,
			false,
			null,
			$file_size - $read_size,
			$read_size
		);

		if ( false === $content ) {
			return array();
		}

		$lines = explode( "\n", $content );
		$lines = array_filter( $lines, 'strlen' );
		$lines = array_slice( $lines, -$limit );

		return array_values( $lines );
	}

	/**
	 * Parseia uma linha de log e classifica por tipo.
	 *
	 * @param string $line Linha bruta do log.
	 * @return array
	 */
	public function parse_entry( $line ) {
		$type    = 'info';
		$message = $line;
		$time    = '';

		// Tenta extrair timestamp no formato: [20-Jan-2025 10:00:00 UTC]
		if ( preg_match( '/^\[([^\]]+)\]\s*(.*)$/', $line, $matches ) ) {
			$time    = $matches[1];
			$message = $matches[2];
		}

		// Classifica por padrões.
		if ( false !== stripos( $message, 'Fatal error' ) || false !== stripos( $message, 'PHP Fatal' ) ) {
			$type = 'fatal';
		} elseif ( false !== stripos( $message, 'WordPress database error' ) ) {
			$type = 'database';
		} elseif ( false !== stripos( $message, 'PHP Warning' ) ) {
			$type = 'warning';
		} elseif ( false !== stripos( $message, 'PHP Notice' ) ) {
			$type = 'notice';
		} elseif ( false !== stripos( $message, 'PHP Deprecated' ) ) {
			$type = 'deprecated';
		} elseif ( false !== stripos( $message, 'PHP Parse' ) ) {
			$type = 'parse';
		} elseif ( false !== stripos( $message, 'PHP Stack trace' ) || false !== stripos( $message, 'Stack trace:' ) ) {
			$type = 'stack';
		}

		return array(
			'type'    => $type,
			'time'    => $time,
			'message' => $message,
			'raw'     => $line,
		);
	}

	/**
	 * Retorna os rótulos dos tipos de log.
	 *
	 * @return array
	 */
	public function get_log_type_labels() {
		return array(
			'fatal'      => __( 'Fatal Error', 'wp-patropi-tweaks' ),
			'error'      => __( 'Error', 'wp-patropi-tweaks' ),
			'warning'    => __( 'Warning', 'wp-patropi-tweaks' ),
			'notice'     => __( 'Notice', 'wp-patropi-tweaks' ),
			'deprecated' => __( 'Deprecated', 'wp-patropi-tweaks' ),
			'parse'      => __( 'Parse Error', 'wp-patropi-tweaks' ),
			'database'   => __( 'Database Error', 'wp-patropi-tweaks' ),
			'stack'      => __( 'Stack Trace', 'wp-patropi-tweaks' ),
			'info'       => __( 'Info / Outro', 'wp-patropi-tweaks' ),
		);
	}

	/**
	 * Retorna informações de debug sobre os caminhos verificados.
	 *
	 * Útil para entender por que um log não foi encontrado.
	 *
	 * @return array
	 */
	public function get_debug_info() {
		$debug_log = $this->get_debug_log_path();

		return array(
			'wp_debug_log_constant' => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : __( 'não definido', 'wp-patropi-tweaks' ),
			'wp_debug_log_path'     => $debug_log,
			'wp_debug_log_exists'   => file_exists( $debug_log ) && is_readable( $debug_log ),
			'php_error_log'         => ini_get( 'error_log' ),
			'php_error_log_exists'  => ini_get( 'error_log' ) && file_exists( ini_get( 'error_log' ) ) && is_readable( ini_get( 'error_log' ) ),
			'wp_content_dir'        => WP_CONTENT_DIR,
			'abspath'               => ABSPATH,
		);
	}
}
