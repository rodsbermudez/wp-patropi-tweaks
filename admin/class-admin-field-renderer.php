<?php
/**
 * Trait para renderização de campos do formulário admin.
 *
 * @package WP_Patropi
 */

namespace WP_Patropi;

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Métodos reutilizáveis para renderizar selects, toggles e inputs.
 */
trait Admin_Field_Renderer {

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
				name="<?php echo esc_attr( Admin::OPTION_NAME . '[' . $name . ']' ); ?>"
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
						name="<?php echo esc_attr( Admin::OPTION_NAME . '[' . $name . ']' ); ?>"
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
