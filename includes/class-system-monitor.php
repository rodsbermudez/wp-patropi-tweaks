<?php
/**
 * Módulo Monitoramento do Sistema.
 *
 * Exibe informações de performance como tamanho do banco de dados
 * e tamanho da pasta uploads, com cache via Transient API.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calcula e exibe métricas do sistema.
 */
class System_Monitor {

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Nome do transient de cache.
	 *
	 * @var string
	 */
	const TRANSIENT_NAME = 'wp_patropi_system_sizes';

	/**
	 * Nonce action para recalcular tamanhos.
	 *
	 * @var string
	 */
	const RECALC_ACTION = 'wp_patropi_recalc_system_sizes';

	/**
	 * Prefixo das actions de limpeza do banco.
	 *
	 * @var string
	 */
	const CLEAN_ACTION_PREFIX = 'wp_patropi_clean_';

	/**
	 * Construtor.
	 *
	 * @param array $options Opções salvas do plugin.
	 */
	public function __construct( array $options ) {
		$this->options = $options;
	}

	/**
	 * Inicializa os hooks do módulo.
	 */
	public function init() {
		if ( ! is_admin() ) {
			return;
		}

		$this->register_recalc_handler();
		$this->register_cleanup_handlers();
	}

	/**
	 * Registra o handler do botão "Recalcular".
	 */
	private function register_recalc_handler() {
		add_action( 'admin_init', array( $this, 'handle_recalc_request' ) );
	}

	/**
	 * Registra os handlers de limpeza do banco.
	 */
	private function register_cleanup_handlers() {
		add_action( 'admin_init', array( $this, 'handle_cleanup_request' ) );
	}

	/**
	 * Processa a requisição de recalcular tamanhos.
	 */
	public function handle_recalc_request() {
		if ( ! isset( $_GET['wp_patropi_action'] ) || 'recalc_system_sizes' !== $_GET['wp_patropi_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para executar esta ação.', 'wp-patropi-tweaks' ) );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::RECALC_ACTION ) ) {
			wp_die( esc_html__( 'Nonce de segurança inválido.', 'wp-patropi-tweaks' ) );
		}

		delete_transient( self::TRANSIENT_NAME );

		$redirect = remove_query_arg( array( 'wp_patropi_action', '_wpnonce' ) );
		$redirect = add_query_arg( 'tab', 'system', $redirect );

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Processa requisições de limpeza do banco de dados.
	 */
	public function handle_cleanup_request() {
		$action = isset( $_GET['wp_patropi_action'] ) ? sanitize_key( wp_unslash( $_GET['wp_patropi_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$allowed = array(
			'clean_revisions',
			'clean_trash',
			'clean_autodrafts',
			'clean_orphan_postmeta',
			'clean_orphan_commentmeta',
			'clean_expired_transients',
			'clean_orphan_termmeta',
		);

		if ( ! in_array( $action, $allowed, true ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para executar esta ação.', 'wp-patropi-tweaks' ) );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::CLEAN_ACTION_PREFIX . $action ) ) {
			wp_die( esc_html__( 'Nonce de segurança inválido.', 'wp-patropi-tweaks' ) );
		}

		$deleted = 0;

		switch ( $action ) {
			case 'clean_revisions':
				$keep = isset( $_GET['revisions_keep'] ) ? absint( wp_unslash( $_GET['revisions_keep'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$deleted = $this->clean_revisions( $keep );
				break;
			case 'clean_trash':
				$deleted = $this->clean_trash();
				break;
			case 'clean_autodrafts':
				$deleted = $this->clean_autodrafts();
				break;
			case 'clean_orphan_postmeta':
				$deleted = $this->clean_orphan_postmeta();
				break;
			case 'clean_orphan_commentmeta':
				$deleted = $this->clean_orphan_commentmeta();
				break;
			case 'clean_expired_transients':
				$deleted = $this->clean_expired_transients();
				break;
			case 'clean_orphan_termmeta':
				$deleted = $this->clean_orphan_termmeta();
				break;
		}

		$redirect = remove_query_arg( array( 'wp_patropi_action', '_wpnonce', 'revisions_keep' ) );
		$redirect = add_query_arg(
			array(
				'tab'                => 'system',
				'wp_patropi_message' => 'db_cleaned',
				'wp_patropi_count'   => absint( $deleted ),
			),
			$redirect
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Retorna os tamanhos do banco e uploads (do cache ou recalculado).
	 *
	 * @return array
	 */
	public function get_sizes() {
		$cached = get_transient( self::TRANSIENT_NAME );

		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$sizes = array(
			'database' => $this->get_database_size(),
			'uploads'  => $this->get_uploads_size(),
		);

		set_transient( self::TRANSIENT_NAME, $sizes, $this->get_cache_duration() );

		return $sizes;
	}

	/**
	 * Retorna a duração do cache em segundos.
	 *
	 * @return int
	 */
	private function get_cache_duration() {
		$durations = array(
			'12h'   => 12 * HOUR_IN_SECONDS,
			'24h'   => 24 * HOUR_IN_SECONDS,
			'48h'   => 48 * HOUR_IN_SECONDS,
			'1week' => 7 * DAY_IN_SECONDS,
		);

		$selected = $this->options['system_cache_duration'] ?? '24h';

		return $durations[ $selected ] ?? $durations['24h'];
	}

	/**
	 * Calcula o tamanho total do banco de dados.
	 *
	 * @return int Tamanho em bytes.
	 */
	private function get_database_size() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$size = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s",
				DB_NAME
			)
		);

		return absint( $size );
	}

	/**
	 * Calcula o tamanho total da pasta uploads.
	 *
	 * @return int Tamanho em bytes.
	 */
	private function get_uploads_size() {
		$upload_dir = wp_upload_dir();

		if ( empty( $upload_dir['basedir'] ) || ! is_dir( $upload_dir['basedir'] ) ) {
			return 0;
		}

		if ( function_exists( 'recurse_dirsize' ) ) {
			$size = recurse_dirsize( $upload_dir['basedir'] );

			if ( false === $size || is_wp_error( $size ) ) {
				$size = 0;
			}

			return absint( $size );
		}

		return $this->recurse_dirsize( $upload_dir['basedir'] );
	}

	/**
	 * Fallback para calcular o tamanho de um diretório recursivamente.
	 *
	 * @param string $dir Caminho do diretório.
	 * @return int Tamanho em bytes.
	 */
	private function recurse_dirsize( $dir ) {
		$size = 0;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$size += $file->getSize();
			}
		}

		return absint( $size );
	}

	/**
	 * Retorna a contagem de itens limpáveis no banco.
	 *
	 * @return array
	 */
	public function get_cleanup_counts() {
		return array(
			'revisions'           => $this->count_revisions(),
			'trash'               => $this->count_trash(),
			'autodrafts'          => $this->count_autodrafts(),
			'orphan_postmeta'     => $this->count_orphan_postmeta(),
			'orphan_commentmeta'  => $this->count_orphan_commentmeta(),
			'expired_transients'  => $this->count_expired_transients(),
			'orphan_termmeta'     => $this->count_orphan_termmeta(),
		);
	}

	/**
	 * Conta revisões.
	 *
	 * @return int
	 */
	private function count_revisions() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ) );
	}

	/**
	 * Conta posts no lixo.
	 *
	 * @return int
	 */
	private function count_trash() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ) );
	}

	/**
	 * Conta rascunhos automáticos.
	 *
	 * @return int
	 */
	private function count_autodrafts() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ) );
	}

	/**
	 * Conta post metas órfãos.
	 *
	 * @return int
	 */
	private function count_orphan_postmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE p.ID IS NULL" ) );
	}

	/**
	 * Conta comment metas órfãos.
	 *
	 * @return int
	 */
	private function count_orphan_commentmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID WHERE c.comment_ID IS NULL" ) );
	}

	/**
	 * Conta transientes expirados.
	 *
	 * @return int
	 */
	private function count_expired_transients() {
		global $wpdb;

		$now = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		) );
	}

	/**
	 * Conta term metas órfãos.
	 *
	 * @return int
	 */
	private function count_orphan_termmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id WHERE t.term_id IS NULL" ) );
	}

	/**
	 * Remove revisões, mantendo as N mais recentes por post.
	 *
	 * @param int $keep Quantidade de revisões a manter por post (0 = todas).
	 * @return int
	 */
	private function clean_revisions( $keep ) {
		global $wpdb;

		$keep = absint( $keep );

		if ( 0 === $keep ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return absint( $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" ) );
		}

		// Define variáveis de sessão para numerar revisões por post.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'SET @row_number = 0' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "SET @current_parent = ''" );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query(
			$wpdb->prepare(
				"DELETE p FROM {$wpdb->posts} p
				LEFT JOIN (
					SELECT ranked.ID FROM (
						SELECT ID,
							@row_number := CASE WHEN @current_parent = post_parent THEN @row_number + 1 ELSE 1 END AS row_num,
							@current_parent := post_parent
						FROM {$wpdb->posts}
						WHERE post_type = 'revision'
						ORDER BY post_parent, post_modified DESC
					) ranked
					WHERE ranked.row_num <= %d
				) keep ON p.ID = keep.ID
				WHERE p.post_type = 'revision' AND keep.ID IS NULL",
				$keep
			)
		) );
	}

	/**
	 * Remove posts no lixo.
	 *
	 * @return int
	 */
	private function clean_trash() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'" ) );
	}

	/**
	 * Remove rascunhos automáticos.
	 *
	 * @return int
	 */
	private function clean_autodrafts() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ) );
	}

	/**
	 * Remove post metas órfãos.
	 *
	 * @return int
	 */
	private function clean_orphan_postmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE p.ID IS NULL" ) );
	}

	/**
	 * Remove comment metas órfãos.
	 *
	 * @return int
	 */
	private function clean_orphan_commentmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query( "DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID WHERE c.comment_ID IS NULL" ) );
	}

	/**
	 * Remove transientes expirados.
	 *
	 * @return int
	 */
	private function clean_expired_transients() {
		global $wpdb;

		$now = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$timeouts = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);

		if ( empty( $timeouts ) ) {
			return 0;
		}

		$deleted = 0;

		foreach ( $timeouts as $timeout_name ) {
			$transient_name = str_replace( '_transient_timeout_', '_transient_', $timeout_name );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted += absint( $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)",
					$timeout_name,
					$transient_name
				)
			) );
		}

		return $deleted;
	}

	/**
	 * Remove term metas órfãos.
	 *
	 * @return int
	 */
	private function clean_orphan_termmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->query( "DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id WHERE t.term_id IS NULL" ) );
	}

	/**
	 * Formata um tamanho em bytes para formato legível.
	 *
	 * @param int $bytes    Tamanho em bytes.
	 * @param int $decimals Quantidade de casas decimais.
	 * @return string
	 */
	public static function format_size( $bytes, $decimals = 2 ) {
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );

		$bytes  = max( $bytes, 0 );
		$pow    = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
		$pow    = min( $pow, count( $units ) - 1 );
		$bytes /= pow( 1024, $pow );

		return round( $bytes, $decimals ) . ' ' . $units[ $pow ];
	}

	/**
	 * Retorna a URL de ação para recalcular os tamanhos.
	 *
	 * @return string
	 */
	public static function get_recalc_url() {
		$url = admin_url( 'admin.php?page=' . Admin::MENU_SLUG );

		return wp_nonce_url(
			add_query_arg( 'wp_patropi_action', 'recalc_system_sizes', $url ),
			self::RECALC_ACTION
		);
	}

	/**
	 * Retorna a URL de ação para limpar uma categoria do banco.
	 *
	 * @param string $action  Nome da ação de limpeza.
	 * @param array  $extras  Parâmetros extras para a URL.
	 * @return string
	 */
	public static function get_cleanup_url( $action, array $extras = array() ) {
		$url = admin_url( 'admin.php?page=' . Admin::MENU_SLUG );

		$url = add_query_arg( 'wp_patropi_action', $action, $url );

		if ( ! empty( $extras ) ) {
			$url = add_query_arg( $extras, $url );
		}

		return wp_nonce_url( $url, self::CLEAN_ACTION_PREFIX . $action );
	}
}
