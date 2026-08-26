<?php
/**
 * Página de Monitoramento do plugin.
 *
 * Exibe métricas do sistema e ferramentas de diagnóstico/limpeza do banco.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza a página de Monitoramento.
 */
class Admin_Monitor {

	use Admin_Field_Renderer;

	/**
	 * Slug da página de monitoramento.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-patropi-monitor';

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Construtor.
	 *
	 * @param array $options Opções atuais do plugin.
	 */
	public function __construct( array $options ) {
		$this->options = $options;
	}

	/**
	 * Renderiza a página completa.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap wp-patropi-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_admin_notices(); ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( Admin::OPTION_NAME );
				do_settings_sections( Admin::OPTION_NAME );
				?>

				<div class="wp-patropi-card">
					<h2><?php esc_html_e( 'Monitoramento', 'wp-patropi-tweaks' ); ?></h2>

					<?php
					$this->render_toggle_field(
						'system_monitor',
						__( 'Ativar Monitoramento', 'wp-patropi-tweaks' ),
						__( 'Exibe cards com o tamanho do banco de dados e da pasta uploads.', 'wp-patropi-tweaks' )
					);

					$this->render_select_field(
						'system_cache_duration',
						__( 'Tempo de Cache', 'wp-patropi-tweaks' ),
						__( 'Define por quanto tempo os tamanhos ficam armazenados em cache.', 'wp-patropi-tweaks' ),
						array(
							'12h'   => __( '12 horas', 'wp-patropi-tweaks' ),
							'24h'   => __( '24 horas', 'wp-patropi-tweaks' ),
							'48h'   => __( '48 horas', 'wp-patropi-tweaks' ),
							'1week' => __( '1 semana', 'wp-patropi-tweaks' ),
						)
					);
					?>
				</div>

				<?php if ( 'on' === ( $this->options['system_monitor'] ?? '' ) ) : ?>
					<?php
					$monitor = new System_Monitor( $this->options );
					$sizes   = $monitor->get_sizes();
					?>
					<div class="wp-patropi-cards-grid">
						<div class="wp-patropi-card wp-patropi-card-metric">
							<h3><?php esc_html_e( 'Banco de Dados', 'wp-patropi-tweaks' ); ?></h3>
							<div class="wp-patropi-metric-value">
								<?php echo esc_html( System_Monitor::format_size( $sizes['database'] ) ); ?>
							</div>
						</div>

						<div class="wp-patropi-card wp-patropi-card-metric">
							<h3><?php esc_html_e( 'Pasta Uploads', 'wp-patropi-tweaks' ); ?></h3>
							<div class="wp-patropi-metric-value">
								<?php echo esc_html( System_Monitor::format_size( $sizes['uploads'] ) ); ?>
							</div>
						</div>
					</div>

					<div class="wp-patropi-card">
						<h2><?php esc_html_e( 'Recalcular Tamanhos', 'wp-patropi-tweaks' ); ?></h2>
						<p><?php esc_html_e( 'Remove o cache atual e recalcula os tamanhos do banco de dados e da pasta uploads.', 'wp-patropi-tweaks' ); ?></p>
						<a
							href="<?php echo esc_url( System_Monitor::get_recalc_url() ); ?>"
							class="button button-secondary wp-patropi-button-secondary"
							data-confirm="<?php esc_attr_e( 'Isso pode levar alguns segundos dependendo do tamanho do site. Deseja continuar?', 'wp-patropi-tweaks' ); ?>"
						>
							<?php esc_html_e( 'Recalcular Agora', 'wp-patropi-tweaks' ); ?>
						</a>
					</div>

					<?php $this->render_database_diagnostic( $monitor ); ?>
				<?php endif; ?>

				<?php submit_button( __( 'Salvar Alterações', 'wp-patropi-tweaks' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Renderiza notices de ação (ex: limpeza de spam e banco).
	 */
	private function render_admin_notices() {
		$message = isset( $_GET['wp_patropi_message'] ) ? sanitize_key( wp_unslash( $_GET['wp_patropi_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count   = isset( $_GET['wp_patropi_count'] ) ? absint( wp_unslash( $_GET['wp_patropi_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'cleaned' === $message ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						/* translators: %d: Quantidade de comentários excluídos. */
						esc_html( _n(
							'Limpeza concluída: %d comentário removido.',
							'Limpeza concluída: %d comentários removidos.',
							$count,
							'wp-patropi-tweaks'
						) ),
						absint( $count )
					);
					?>
				</p>
			</div>
			<?php
			return;
		}

		if ( 'db_cleaned' === $message ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						/* translators: %d: Quantidade de registros excluídos. */
						esc_html( _n(
							'Limpeza concluída: %d registro removido.',
							'Limpeza concluída: %d registros removidos.',
							$count,
							'wp-patropi-tweaks'
						) ),
						absint( $count )
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Renderiza a seção de diagnóstico e limpeza do banco.
	 *
	 * @param System_Monitor $monitor Instância do monitor.
	 */
	private function render_database_diagnostic( System_Monitor $monitor ) {
		$counts = $monitor->get_cleanup_counts();
		?>
		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Diagnóstico do Banco', 'wp-patropi-tweaks' ); ?></h2>
			<p class="wp-patropi-warning-text">
				<?php esc_html_e( 'Recomendamos fazer um backup completo antes de executar qualquer limpeza.', 'wp-patropi-tweaks' ); ?>
			</p>

			<?php
			$this->render_select_field(
				'revisions_mode',
				__( 'Modo de Limpeza de Revisões', 'wp-patropi-tweaks' ),
				__( 'Define se todas as revisões serão removidas ou se as últimas N por post serão mantidas.', 'wp-patropi-tweaks' ),
				array(
					'remove_all' => __( 'Remover todas as revisões', 'wp-patropi-tweaks' ),
					'keep_last'  => __( 'Manter as últimas N revisões por post', 'wp-patropi-tweaks' ),
				)
			);
			?>

			<div class="wp-patropi-field wp-patropi-revisions-keep" data-show-when="keep_last">
				<label for="revisions_keep"><?php esc_html_e( 'Quantidade a Manter por Post', 'wp-patropi-tweaks' ); ?></label>
				<input
					type="number"
					id="revisions_keep"
					name="<?php echo esc_attr( Admin::OPTION_NAME . '[revisions_keep]' ); ?>"
					value="<?php echo esc_attr( absint( $this->options['revisions_keep'] ?? 5 ) ); ?>"
					min="1"
					step="1"
					class="small-text"
				>
				<span class="description"><?php esc_html_e( 'Número de revisões mais recentes que serão preservadas por post.', 'wp-patropi-tweaks' ); ?></span>
			</div>

			<div class="wp-patropi-diagnostic-list">
				<?php
				$diagnostics = array(
					'revisions'          => array(
						'label'   => __( 'Revisões encontradas', 'wp-patropi-tweaks' ),
						'action'  => 'clean_revisions',
						'confirm' => __( 'Tem certeza que deseja remover as revisões? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Revisões', 'wp-patropi-tweaks' ),
					),
					'trash'              => array(
						'label'   => __( 'Posts no lixo', 'wp-patropi-tweaks' ),
						'action'  => 'clean_trash',
						'confirm' => __( 'Tem certeza que deseja remover os posts no lixo? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Esvaziar Lixo', 'wp-patropi-tweaks' ),
					),
					'autodrafts'         => array(
						'label'   => __( 'Rascunhos automáticos', 'wp-patropi-tweaks' ),
						'action'  => 'clean_autodrafts',
						'confirm' => __( 'Tem certeza que deseja remover os rascunhos automáticos? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Rascunhos', 'wp-patropi-tweaks' ),
					),
					'orphan_postmeta'    => array(
						'label'   => __( 'Post metas órfãos', 'wp-patropi-tweaks' ),
						'action'  => 'clean_orphan_postmeta',
						'confirm' => __( 'Tem certeza que deseja remover os post metas órfãos? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Post Metas', 'wp-patropi-tweaks' ),
					),
					'orphan_commentmeta' => array(
						'label'   => __( 'Comment metas órfãos', 'wp-patropi-tweaks' ),
						'action'  => 'clean_orphan_commentmeta',
						'confirm' => __( 'Tem certeza que deseja remover os comment metas órfãos? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Comment Metas', 'wp-patropi-tweaks' ),
					),
					'expired_transients' => array(
						'label'   => __( 'Transientes expirados', 'wp-patropi-tweaks' ),
						'action'  => 'clean_expired_transients',
						'confirm' => __( 'Tem certeza que deseja remover os transientes expirados? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Transientes', 'wp-patropi-tweaks' ),
					),
					'orphan_termmeta'    => array(
						'label'   => __( 'Term metas órfãos', 'wp-patropi-tweaks' ),
						'action'  => 'clean_orphan_termmeta',
						'confirm' => __( 'Tem certeza que deseja remover os term metas órfãos? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ),
						'button'  => __( 'Limpar Term Metas', 'wp-patropi-tweaks' ),
					),
				);

				foreach ( $diagnostics as $key => $diag ) :
					$extras = array();

					if ( 'clean_revisions' === $diag['action'] ) {
						$extras['revisions_keep'] = ( 'keep_last' === ( $this->options['revisions_mode'] ?? 'remove_all' ) )
							? absint( $this->options['revisions_keep'] ?? 5 )
							: 0;
					}
					?>
					<div class="wp-patropi-diagnostic-item">
						<div class="wp-patropi-diagnostic-info">
							<span class="wp-patropi-diagnostic-label"><?php echo esc_html( $diag['label'] ); ?>:</span>
							<strong class="wp-patropi-diagnostic-count"><?php echo esc_html( number_format_i18n( absint( $counts[ $key ] ) ) ); ?></strong>
						</div>
						<a
							href="<?php echo esc_url( System_Monitor::get_cleanup_url( $diag['action'], $extras ) ); ?>"
							class="button button-secondary button-small <?php echo 'clean_revisions' === $diag['action'] ? 'wp-patropi-clean-revisions' : ''; ?>"
							data-confirm="<?php echo esc_attr( $diag['confirm'] ); ?>"
						>
							<?php echo esc_html( $diag['button'] ); ?>
						</a>
						<?php if ( 'clean_revisions' === $diag['action'] ) : ?>
							<span class="wp-patropi-save-notice hidden">
								<?php esc_html_e( 'Salve as alterações antes de limpar.', 'wp-patropi-tweaks' ); ?>
							</span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
