<?php
/**
 * Classe responsável pela área administrativa do plugin.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controla o menu, Settings API e renderização das abas.
 */
class Admin {

	/**
	 * Slug da página principal do plugin.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-patropi';

	/**
	 * Nome da opção única no banco de dados.
	 *
	 * @var string
	 */
	const OPTION_NAME = WP_PATROPI_OPTION_NAME;

	/**
	 * Configuração das abas da interface.
	 *
	 * @var array
	 */
	private $tabs;

	/**
	 * Cache local das opções salvas.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Detector de conflitos com outros plugins/temas.
	 *
	 * @var Conflict_Checker
	 */
	private $conflict_checker;

	/**
	 * Construtor.
	 *
	 * @param Conflict_Checker $conflict_checker Instância do detector de conflitos.
	 * @param array            $options          Opções atuais do plugin.
	 */
	public function __construct( Conflict_Checker $conflict_checker, array $options ) {
		$this->conflict_checker = $conflict_checker;
		$this->options          = $options;
		$this->tabs             = array(
			'core'      => __( 'Core & Segurança', 'wp-patropi-tweaks' ),
			'comments'  => __( 'Spam & Comentários', 'wp-patropi-tweaks' ),
			'media'     => __( 'Media & SVG', 'wp-patropi-tweaks' ),
			'builders'  => __( 'Construtores', 'wp-patropi-tweaks' ),
			'system'    => __( 'Monitoramento', 'wp-patropi-tweaks' ),
		);
	}

	/**
	 * Retorna as opções do plugin.
	 *
	 * @return array
	 */
	public function get_options() {
		return $this->options;
	}

	/**
	 * Adiciona o menu principal no painel administrativo.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'WP Patropi', 'wp-patropi-tweaks' ),
			__( 'WP Patropi', 'wp-patropi-tweaks' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-shield',
			80
		);
	}

	/**
	 * Registra a configuração única do plugin na Settings API.
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_NAME,
			self::OPTION_NAME,
			array(
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitiza as opções enviadas pelo formulário.
	 *
	 * @param array $input Dados brutos do formulário.
	 * @return array Dados sanitizados.
	 */
	public function sanitize_options( $input ) {
		$sanitized = array();

		// Modo de edição de arquivos.
		$sanitized['file_edit_mode'] = in_array( $input['file_edit_mode'] ?? 'disabled', array( 'disabled', 'map_meta_cap' ), true )
			? $input['file_edit_mode']
			: 'disabled';

		// Modo XML-RPC.
		$sanitized['xmlrpc_mode'] = in_array( $input['xmlrpc_mode'] ?? 'disabled', array( 'disabled', 'remove_pingback_only', 'full_disable' ), true )
			? $input['xmlrpc_mode']
			: 'disabled';

		// Opcionais binários (toggle).
		$sanitized['hide_wp_version'] = ! empty( $input['hide_wp_version'] ) ? 'on' : '';
		$sanitized['clean_wp_head']   = ! empty( $input['clean_wp_head'] ) ? 'on' : '';

		// Modo de enumeração de usuários.
		$sanitized['user_enumeration_mode'] = in_array( $input['user_enumeration_mode'] ?? 'disabled', array( 'disabled', 'redirect_home', 'return_404' ), true )
			? $input['user_enumeration_mode']
			: 'disabled';

		// Modo de proteção da REST API.
		$sanitized['rest_api_mode'] = in_array( $input['rest_api_mode'] ?? 'disabled', array( 'disabled', 'block_all', 'block_except_read' ), true )
			? $input['rest_api_mode']
			: 'disabled';

		// Modo de comentários.
		$sanitized['comments_mode'] = in_array( $input['comments_mode'] ?? 'disabled', array( 'disabled', 'posts_only', 'pages_only', 'all' ), true )
			? $input['comments_mode']
			: 'disabled';

		// Modo SVG.
		$sanitized['svg_mode'] = in_array( $input['svg_mode'] ?? 'disabled', array( 'disabled', 'light', 'strict' ), true )
			? $input['svg_mode']
			: 'disabled';

		// Bloqueio de construtores.
		$sanitized['builder_lock'] = in_array( $input['builder_lock'] ?? 'none', array( 'none', 'elementor', 'divi', 'both' ), true )
			? $input['builder_lock']
			: 'none';

		// Monitoramento.
		$sanitized['system_monitor'] = ! empty( $input['system_monitor'] ) ? 'on' : '';

		$sanitized['system_cache_duration'] = in_array( $input['system_cache_duration'] ?? '24h', array( '12h', '24h', '48h', '1week' ), true )
			? $input['system_cache_duration']
			: '24h';

		// Diagnóstico do banco.
		$sanitized['revisions_mode'] = in_array( $input['revisions_mode'] ?? 'remove_all', array( 'remove_all', 'keep_last' ), true )
			? $input['revisions_mode']
			: 'remove_all';

		$sanitized['revisions_keep'] = absint( $input['revisions_keep'] ?? 5 );

		return $sanitized;
	}

	/**
	 * Carrega os assets necessários apenas na página do plugin.
	 *
	 * @param string $hook Slug da página atual.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wp-patropi-admin-css',
			WP_PATROPI_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			WP_PATROPI_VERSION
		);

		wp_enqueue_script(
			'wp-patropi-admin-js',
			WP_PATROPI_PLUGIN_URL . 'admin/js/admin.js',
			array(),
			WP_PATROPI_VERSION,
			true
		);

		wp_localize_script(
			'wp-patropi-admin-js',
			'wpPatropi',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'enabled'  => __( 'Ativado', 'wp-patropi-tweaks' ),
					'disabled' => __( 'Desativado', 'wp-patropi-tweaks' ),
				),
			)
		);
	}

	/**
	 * Renderiza a página de opções completa.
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
				settings_fields( self::OPTION_NAME );
				do_settings_sections( self::OPTION_NAME );
				?>

				<?php $this->render_tabs(); ?>

				<div class="wp-patropi-tab-content">
					<?php $this->render_tab_content(); ?>
				</div>

				<?php submit_button( __( 'Salvar Alterações', 'wp-patropi-tweaks' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Renderiza notices de ação (ex: limpeza de spam).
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
	 * Retorna a aba atualmente ativa.
	 *
	 * @return string
	 */
	private function get_current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'core'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return array_key_exists( $tab, $this->tabs ) ? $tab : 'core';
	}

	/**
	 * Renderiza as abas de navegação.
	 */
	private function render_tabs() {
		$current = $this->get_current_tab();
		?>
		<input type="hidden" name="wp_patropi_tab" value="<?php echo esc_attr( $current ); ?>">
		<h2 class="nav-tab-wrapper wp-patropi-tabs">
			<?php foreach ( $this->tabs as $slug => $label ) : ?>
				<a
					href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $slug ) ); ?>"
					class="nav-tab <?php echo $slug === $current ? 'nav-tab-active' : ''; ?>"
				>
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</h2>
		<?php
	}

	/**
	 * Renderiza o conteúdo da aba ativa.
	 */
	private function render_tab_content() {
		$current = $this->get_current_tab();

		switch ( $current ) {
			case 'core':
				$this->render_core_tab();
				break;
			case 'comments':
				$this->render_comments_tab();
				break;
			case 'media':
				$this->render_media_tab();
				break;
			case 'builders':
				$this->render_builders_tab();
				break;
			case 'system':
				$this->render_system_tab();
				break;
		}
	}

	/**
	 * Renderiza a aba Core & Segurança.
	 */
	private function render_core_tab() {
		?>
		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Core & Segurança', 'wp-patropi-tweaks' ); ?></h2>
			<?php
			$this->conflict_checker->render_notice( 'xmlrpc' );
			$this->conflict_checker->render_notice( 'wp_version' );
			$this->conflict_checker->render_notice( 'head_cleanup' );
			$this->conflict_checker->render_notice( 'rest_api' );

			$this->render_select_field(
				'file_edit_mode',
				__( 'Edição de Arquivos', 'wp-patropi-tweaks' ),
				__( 'Remove a capacidade de editar temas, plugins e arquivos diretamente pelo painel.', 'wp-patropi-tweaks' ),
				array(
					'disabled'     => __( 'Desativado', 'wp-patropi-tweaks' ),
					'map_meta_cap' => __( 'Bloquear via capabilities', 'wp-patropi-tweaks' ),
				)
			);

			$this->render_select_field(
				'xmlrpc_mode',
				__( 'XML-RPC', 'wp-patropi-tweaks' ),
				__( 'Controla o acesso ao xmlrpc.php e ao cabeçalho X-Pingback.', 'wp-patropi-tweaks' ),
				array(
					'disabled'             => __( 'Desativado', 'wp-patropi-tweaks' ),
					'remove_pingback_only' => __( 'Apenas remover cabeçalho X-Pingback', 'wp-patropi-tweaks' ),
					'full_disable'         => __( 'Desativar completamente', 'wp-patropi-tweaks' ),
				)
			);

			$this->render_toggle_field(
				'hide_wp_version',
				__( 'Ocultar Versão do WordPress', 'wp-patropi-tweaks' ),
				__( 'Remove a meta tag generator e limpa o parâmetro ?ver= dos assets.', 'wp-patropi-tweaks' )
			);

			$this->render_toggle_field(
				'clean_wp_head',
				__( 'Limpar Head', 'wp-patropi-tweaks' ),
				__( 'Remove os links RSD e WLW Manifest do <head>.', 'wp-patropi-tweaks' )
			);

			$this->render_select_field(
				'user_enumeration_mode',
				__( 'Bloquear Enumeração de Usuários', 'wp-patropi-tweaks' ),
				__( 'Bloqueia tentativas de descobrir usuários através de /?author=N.', 'wp-patropi-tweaks' ),
				array(
					'disabled'      => __( 'Desativado', 'wp-patropi-tweaks' ),
					'redirect_home' => __( 'Redirecionar para a home', 'wp-patropi-tweaks' ),
					'return_404'    => __( 'Retornar erro 404', 'wp-patropi-tweaks' ),
				)
			);

			$this->render_select_field(
				'rest_api_mode',
				__( 'Proteger REST API', 'wp-patropi-tweaks' ),
				__( 'Restringe o acesso à REST API para usuários não logados.', 'wp-patropi-tweaks' ),
				array(
					'disabled'          => __( 'Desativado', 'wp-patropi-tweaks' ),
					'block_all'         => __( 'Bloquear tudo para anônimos', 'wp-patropi-tweaks' ),
					'block_except_read' => __( 'Bloquear exceto rotas de leitura pública', 'wp-patropi-tweaks' ),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Renderiza a aba Spam & Comentários.
	 */
	private function render_comments_tab() {
		?>
		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Spam & Comentários', 'wp-patropi-tweaks' ); ?></h2>
			<?php $this->conflict_checker->render_notice( 'comments' ); ?>

			<?php
			$this->render_select_field(
				'comments_mode',
				__( 'Desativar Comentários', 'wp-patropi-tweaks' ),
				__( 'Desativa o suporte a comentários e trackbacks nos tipos de post selecionados.', 'wp-patropi-tweaks' ),
				array(
					'disabled'   => __( 'Comentários ativos nos posts e páginas', 'wp-patropi-tweaks' ),
					'posts_only' => __( 'Desativar nos posts', 'wp-patropi-tweaks' ),
					'pages_only' => __( 'Desativar nas páginas', 'wp-patropi-tweaks' ),
					'all'        => __( 'Desativar no site todo', 'wp-patropi-tweaks' ),
				)
			);
			?>
		</div>

		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Limpar Comentários', 'wp-patropi-tweaks' ); ?></h2>
			<?php
			$spam_count = Comments_Spam::count_spam_trash_comments();
			?>
			<p>
				<?php
				printf(
					/* translators: %d: Quantidade de comentários spam, lixo ou pendentes. */
					esc_html( _n(
						'Remove permanentemente o comentário marcado como spam, lixo ou pendente. Atualmente há %d comentário para excluir.',
						'Remove permanentemente todos os comentários marcados como spam, lixo ou pendentes. Atualmente há %d comentários para excluir.',
						$spam_count,
						'wp-patropi-tweaks'
					) ),
					absint( $spam_count )
				);
				?>
			</p>
			<a
				href="<?php echo esc_url( Comments_Spam::get_cleanup_url() ); ?>"
				class="button button-secondary wp-patropi-button-secondary"
				data-confirm="<?php esc_attr_e( 'Tem certeza que deseja excluir todos os comentários spam, lixo e pendentes? Esta ação não pode ser desfeita.', 'wp-patropi-tweaks' ); ?>"
			>
				<?php esc_html_e( 'Limpar Spam / Lixo / Pendentes', 'wp-patropi-tweaks' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Renderiza a aba Media & SVG.
	 */
	private function render_media_tab() {
		?>
		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Media & SVG', 'wp-patropi-tweaks' ); ?></h2>
			<?php $this->conflict_checker->render_notice( 'svg' ); ?>

			<?php
			$this->render_select_field(
				'svg_mode',
				__( 'Upload de SVG', 'wp-patropi-tweaks' ),
				__( 'Habilita o upload de arquivos SVG e define o nível de sanitização aplicado.', 'wp-patropi-tweaks' ),
				array(
					'disabled' => __( 'Desativado', 'wp-patropi-tweaks' ),
					'light'    => __( 'Habilitar - Sanitização leve (remove script, embed, object)', 'wp-patropi-tweaks' ),
					'strict'   => __( 'Habilitar - Sanitização rigorosa (também remove eventos on*, iframe, foreignObject)', 'wp-patropi-tweaks' ),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Renderiza a aba Construtores.
	 */
	private function render_builders_tab() {
		?>
		<div class="wp-patropi-card">
			<h2><?php esc_html_e( 'Construtores', 'wp-patropi-tweaks' ); ?></h2>
			<?php $this->conflict_checker->render_notice( 'builders' ); ?>

			<?php
			$this->render_select_field(
				'builder_lock',
				__( 'Bloquear Acesso aos Editores', 'wp-patropi-tweaks' ),
				__( 'Restringe o acesso aos construtores visuais apenas para administradores.', 'wp-patropi-tweaks' ),
				array(
					'none'      => __( 'Desativado', 'wp-patropi-tweaks' ),
					'elementor' => __( 'Bloquear Elementor', 'wp-patropi-tweaks' ),
					'divi'      => __( 'Bloquear Divi Builder', 'wp-patropi-tweaks' ),
					'both'      => __( 'Bloquear Ambos', 'wp-patropi-tweaks' ),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Renderiza a aba Monitoramento.
	 */
	private function render_system_tab() {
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
		<?php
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
					name="<?php echo esc_attr( self::OPTION_NAME . '[revisions_keep]' ); ?>"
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

	/**
	 * Renderiza um campo do tipo select.
	 *
	 * @param string $name        Nome da opção.
	 * @param string $label       Label do campo.
	 * @param string $description Descrição abaixo do campo.
	 * @param array  $options     Opções do select (valor => label).
	 */
	private function render_select_field( $name, $label, $description, array $options ) {
		$current = $this->options[ $name ] ?? '';
		?>
		<div class="wp-patropi-field">
			<label for="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
			<select
				id="<?php echo esc_attr( $name ); ?>"
				name="<?php echo esc_attr( self::OPTION_NAME . '[' . $name . ']' ); ?>"
			>
				<?php foreach ( $options as $value => $option_label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>>
						<?php echo esc_html( $option_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php if ( ! empty( $description ) ) : ?>
				<span class="description"><?php echo esc_html( $description ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renderiza um campo do tipo toggle switch.
	 *
	 * @param string $name        Nome da opção.
	 * @param string $label       Label do campo.
	 * @param string $description Descrição abaixo do campo.
	 */
	private function render_toggle_field( $name, $label, $description ) {
		$checked = 'on' === ( $this->options[ $name ] ?? '' );
		?>
		<div class="wp-patropi-field">
			<label><?php echo esc_html( $label ); ?></label>
			<div class="wp-patropi-toggle-row">
				<label class="wp-patropi-toggle" for="<?php echo esc_attr( $name ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $name ); ?>"
						name="<?php echo esc_attr( self::OPTION_NAME . '[' . $name . ']' ); ?>"
						value="on"
						<?php checked( $checked ); ?>
					>
					<span class="wp-patropi-toggle-slider"></span>
				</label>
				<span class="toggle-label"></span>
			</div>
			<?php if ( ! empty( $description ) ) : ?>
				<span class="description"><?php echo esc_html( $description ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}
}
