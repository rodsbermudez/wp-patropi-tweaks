<?php
/**
 * Página de Segurança do plugin.
 *
 * Reúne as abas: Core & Segurança, Spam & Comentários,
 * Media & SVG e Construtores.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza a página de Segurança com suas abas.
 */
class Admin_Security {

	use Admin_Field_Renderer;

	/**
	 * Slug da página de segurança.
	 *
	 * Compartilha o slug do menu principal para evitar submenu duplicado.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-patropi';

	/**
	 * Detector de conflitos com outros plugins/temas.
	 *
	 * @var Conflict_Checker
	 */
	private $conflict_checker;

	/**
	 * Opções do plugin.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Configuração das abas da página.
	 *
	 * @var array
	 */
	private $tabs;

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
			'core'     => __( 'Core & Segurança', 'wp-patropi-tweaks' ),
			'comments' => __( 'Spam & Comentários', 'wp-patropi-tweaks' ),
			'media'    => __( 'Media & SVG', 'wp-patropi-tweaks' ),
			'builders' => __( 'Construtores', 'wp-patropi-tweaks' ),
		);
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

			<form method="post" action="options.php">
				<?php
				settings_fields( Admin::OPTION_NAME );
				do_settings_sections( Admin::OPTION_NAME );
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
}
