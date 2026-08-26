<?php
/**
 * Página de Logs do plugin.
 *
 * Permite visualizar e filtrar arquivos de log do WordPress.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza a página de Logs.
 */
class Admin_Logs {

	/**
	 * Slug da página de logs.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-patropi-logs';

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Gerenciador de logs.
	 *
	 * @var Logs
	 */
	private $logs;

	/**
	 * Construtor.
	 *
	 * @param array $options Opções atuais do plugin.
	 */
	public function __construct( array $options ) {
		$this->options = $options;
		$this->logs    = new Logs();
	}

	/**
	 * Renderiza a página completa.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$files       = $this->logs->discover_log_files();
		$current_key = $this->get_current_file_key( $files );
		$entries     = array();

		if ( $current_key && isset( $files[ $current_key ] ) ) {
			$file = $files[ $current_key ];

			if ( $this->logs->is_allowed_path( $file ) ) {
				$lines   = $this->logs->read_last_lines( $file, Logs::DEFAULT_LINE_LIMIT );
				$entries = array_map( array( $this->logs, 'parse_entry' ), $lines );
			}
		}

		$type_labels = $this->logs->get_log_type_labels();
		$type_counts = $this->count_entries_by_type( $entries );
		?>
		<div class="wrap wp-patropi-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wp-patropi-card">
				<h2><?php esc_html_e( 'Arquivo de Log', 'wp-patropi-tweaks' ); ?></h2>

				<?php if ( empty( $files ) ) : ?>
					<div class="wp-patropi-notice">
						<p><?php esc_html_e( 'Nenhum arquivo de log foi encontrado.', 'wp-patropi-tweaks' ); ?></p>
					</div>

					<?php
					$debug = $this->logs->get_debug_info();
					?>
					<div class="wp-patropi-card">
						<h3><?php esc_html_e( 'Informações de Diagnóstico', 'wp-patropi-tweaks' ); ?></h3>
						<p><?php esc_html_e( 'Caminhos verificados pelo plugin:', 'wp-patropi-tweaks' ); ?></p>
						<ul>
							<li>
								<strong>WP_DEBUG_LOG:</strong>
								<?php echo esc_html( is_bool( $debug['wp_debug_log_constant'] ) ? ( $debug['wp_debug_log_constant'] ? 'true' : 'false' ) : $debug['wp_debug_log_constant'] ); ?>
							</li>
							<li>
								<strong><?php esc_html_e( 'Caminho do debug log:', 'wp-patropi-tweaks' ); ?></strong>
								<?php echo esc_html( $debug['wp_debug_log_path'] ); ?>
								(<?php echo $debug['wp_debug_log_exists'] ? esc_html__( 'existe', 'wp-patropi-tweaks' ) : esc_html__( 'não encontrado ou sem permissão', 'wp-patropi-tweaks' ); ?>)
							</li>
							<li>
								<strong><?php esc_html_e( 'PHP error_log:', 'wp-patropi-tweaks' ); ?></strong>
								<?php echo esc_html( $debug['php_error_log'] ?: __( 'não configurado', 'wp-patropi-tweaks' ) ); ?>
								(<?php echo $debug['php_error_log_exists'] ? esc_html__( 'existe', 'wp-patropi-tweaks' ) : esc_html__( 'não encontrado ou sem permissão', 'wp-patropi-tweaks' ); ?>)
							</li>
							<li>
								<strong><?php esc_html_e( 'WP_CONTENT_DIR:', 'wp-patropi-tweaks' ); ?></strong>
								<?php echo esc_html( $debug['wp_content_dir'] ); ?>
							</li>
							<li>
								<strong><?php esc_html_e( 'ABSPATH:', 'wp-patropi-tweaks' ); ?></strong>
								<?php echo esc_html( $debug['abspath'] ); ?>
							</li>
						</ul>
						<p class="description">
							<?php esc_html_e( 'Dica: para ativar o log de debug do WordPress, adicione as seguintes constantes ao wp-config.php:', 'wp-patropi-tweaks' ); ?>
						</p>
						<pre><code>define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );</code></pre>
					</div>
				<?php else : ?>
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>">

						<div class="wp-patropi-field">
							<label for="wp_patropi_log_file"><?php esc_html_e( 'Selecionar arquivo', 'wp-patropi-tweaks' ); ?></label>
							<select id="wp_patropi_log_file" name="log_file">
								<?php foreach ( $files as $key => $file ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current_key, $key ); ?>>
										<?php echo esc_html( $this->get_file_display_name( $file ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<?php submit_button( __( 'Carregar Log', 'wp-patropi-tweaks' ), 'primary', '', false ); ?>
					</form>

					<?php if ( ! empty( $entries ) ) : ?>
						<h3><?php esc_html_e( 'Filtrar por Tipo', 'wp-patropi-tweaks' ); ?></h3>
						<div class="wp-patropi-log-filters">
							<?php foreach ( $type_labels as $type => $label ) : ?>
								<?php
								$count = $type_counts[ $type ] ?? 0;
								if ( 0 === $count ) {
									continue;
								}
								?>
								<label class="wp-patropi-log-filter" data-type="<?php echo esc_attr( $type ); ?>">
									<input type="checkbox" checked value="<?php echo esc_attr( $type ); ?>">
									<span class="wp-patropi-log-badge wp-patropi-log-badge-<?php echo esc_attr( $type ); ?>">
										<?php echo esc_html( $label ); ?>
									</span>
									<small>(<?php echo esc_html( number_format_i18n( $count ) ); ?>)</small>
								</label>
							<?php endforeach; ?>
						</div>

						<div class="wp-patropi-log-table-wrapper">
							<table class="wp-patropi-log-table widefat">
								<thead>
									<tr>
										<th class="wp-patropi-log-col-type"><?php esc_html_e( 'Tipo', 'wp-patropi-tweaks' ); ?></th>
										<th class="wp-patropi-log-col-time"><?php esc_html_e( 'Data/Hora', 'wp-patropi-tweaks' ); ?></th>
										<th><?php esc_html_e( 'Mensagem', 'wp-patropi-tweaks' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $entries as $index => $entry ) : ?>
										<tr data-type="<?php echo esc_attr( $entry['type'] ); ?>">
											<td>
												<span class="wp-patropi-log-badge wp-patropi-log-badge-<?php echo esc_attr( $entry['type'] ); ?>">
													<?php echo esc_html( $type_labels[ $entry['type'] ] ?? $entry['type'] ); ?>
												</span>
											</td>
											<td><?php echo esc_html( $entry['time'] ); ?></td>
											<td><code><?php echo esc_html( $entry['message'] ); ?></code></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php elseif ( $current_key ) : ?>
						<p><?php esc_html_e( 'Nenhuma entrada encontrada no arquivo selecionado.', 'wp-patropi-tweaks' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Retorna a chave do arquivo atualmente selecionado.
	 *
	 * @param array $files Lista de arquivos disponíveis.
	 * @return string
	 */
	private function get_current_file_key( array $files ) {
		$key = isset( $_GET['log_file'] ) ? sanitize_key( wp_unslash( $_GET['log_file'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! empty( $key ) && isset( $files[ $key ] ) ) {
			return $key;
		}

		// Seleciona o primeiro arquivo disponível.
		$keys = array_keys( $files );

		return $keys[0] ?? '';
	}

	/**
	 * Retorna um nome amigável para exibição do arquivo.
	 *
	 * @param string $file Caminho absoluto.
	 * @return string
	 */
	private function get_file_display_name( $file ) {
		$file       = wp_normalize_path( $file );
		$abspath    = wp_normalize_path( ABSPATH );
		$wp_content = wp_normalize_path( WP_CONTENT_DIR );

		if ( 0 === strpos( $file, $wp_content ) ) {
			return str_replace( trailingslashit( $wp_content ), 'wp-content/', $file );
		}

		if ( 0 === strpos( $file, $abspath ) ) {
			return str_replace( trailingslashit( $abspath ), '', $file );
		}

		return basename( $file );
	}

	/**
	 * Conta entradas por tipo.
	 *
	 * @param array $entries Entradas parseadas.
	 * @return array
	 */
	private function count_entries_by_type( array $entries ) {
		$counts = array_fill_keys( array_keys( $this->logs->get_log_type_labels() ), 0 );

		foreach ( $entries as $entry ) {
			if ( isset( $counts[ $entry['type'] ] ) ) {
				$counts[ $entry['type'] ]++;
			}
		}

		return $counts;
	}
}
