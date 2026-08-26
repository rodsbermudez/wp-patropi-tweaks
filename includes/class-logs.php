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
	 * Retorna a lista de arquivos de log descobertos.
	 *
	 * @return array Lista de caminhos absolutos indexados por identificador seguro.
	 */
	public function discover_log_files() {
		$files = array();

		// Debug log padrão do WordPress.
		$debug_log = WP_CONTENT_DIR . '/debug.log';
		if ( file_exists( $debug_log ) && is_readable( $debug_log ) ) {
			$files['wp-content-debug-log'] = $debug_log;
		}

		// Arquivos .log dentro de wp-content/.
		$log_files = $this->find_files_by_extension( WP_CONTENT_DIR, 'log' );
		foreach ( $log_files as $file ) {
			$key = $this->generate_file_key( $file );
			if ( ! isset( $files[ $key ] ) ) {
				$files[ $key ] = $file;
			}
		}

		// Arquivos comuns na raiz do WordPress.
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
	 * Encontra arquivos por extensão dentro de um diretório.
	 *
	 * @param string $dir       Diretório base.
	 * @param string $extension Extensão sem ponto.
	 * @return array
	 */
	private function find_files_by_extension( $dir, $extension ) {
		$files = array();

		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return $files;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			if ( strtolower( $file->getExtension() ) === strtolower( $extension ) ) {
				$files[] = $file->getPathname();
			}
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

		return sanitize_key( str_replace( array( '/', '\\', '.', ':' ), '-', $file ) );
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
		$file = wp_normalize_path( realpath( $file ) );

		if ( false === $file ) {
			return false;
		}

		$allowed_roots = array(
			wp_normalize_path( ABSPATH ),
			wp_normalize_path( WP_CONTENT_DIR ),
		);

		foreach ( $allowed_roots as $root ) {
			if ( 0 === strpos( $file, $root ) ) {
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
}
