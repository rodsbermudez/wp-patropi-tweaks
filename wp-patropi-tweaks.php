<?php
/**
 * Plugin Name: WP Patropi Tweaks
 * Plugin URI:  https://patropi.com
 * Description: Plugin modular de otimizações, segurança e performance para WordPress.
 * Version:     1.0.1
 * Author:      Patropi
 * Author URI:  https://patropi.com
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: wp-patropi-tweaks
 * Domain Path: /languages
 *
 * @package WP_Patropi
 */

// Segurança: evita acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Define constantes fundamentais do plugin.
 */
define( 'WP_PATROPI_VERSION', '1.0.1' );
define( 'WP_PATROPI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_PATROPI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WP_PATROPI_OPTION_NAME', 'wp_patropi_options' );

/**
 * Carrega a classe responsável por inicializar todos os módulos.
 */
require_once WP_PATROPI_PLUGIN_DIR . 'includes/class-loader.php';

/**
 * Inicializa o plugin após o carregamento completo do WordPress.
 */
add_action( 'plugins_loaded', array( 'WP_Patropi\Loader', 'instance' ) );
