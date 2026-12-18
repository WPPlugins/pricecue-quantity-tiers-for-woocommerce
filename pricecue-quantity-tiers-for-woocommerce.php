<?php
/**
 * Plugin Name: PriceCue Quantity Tiers for WooCommerce
 * Description: Create mobile-friendly quantity-tier offer cards and server-side per-unit pricing for WooCommerce simple and supported variable products.
 * Version: 1.1.2
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 10.1
 * Requires Plugins: woocommerce
 * Author: StoreOpsWP
 * Author URI: https://storeopswp.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pricecue-quantity-tiers-for-woocommerce
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('PCQT_VERSION', '1.1.2');
define('PCQT_FILE', __FILE__);
define('PCQT_PATH', plugin_dir_path(__FILE__));
define('PCQT_URL', plugin_dir_url(__FILE__));

add_action(
    'before_woocommerce_init',
    static function (): void {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
        }
    }
);

require_once PCQT_PATH . 'includes/class-rule-repository.php';
require_once PCQT_PATH . 'includes/class-tier-resolver.php';
require_once PCQT_PATH . 'includes/class-pricing.php';
require_once PCQT_PATH . 'includes/class-variable-offers.php';
require_once PCQT_PATH . 'includes/class-rule-admin.php';
require_once PCQT_PATH . 'includes/class-frontend.php';
require_once PCQT_PATH . 'includes/class-cart.php';
require_once PCQT_PATH . 'includes/class-orders.php';
require_once PCQT_PATH . 'includes/class-plugin.php';

add_action(
    'plugins_loaded',
    static function (): void {
        if (! class_exists('WooCommerce')) {
            add_action(
                'admin_notices',
                static function (): void {
                    if (! current_user_can('activate_plugins')) {
                        return;
                    }

                    $screen = get_current_screen();
                    if (! $screen || 'plugins' !== $screen->id) {
                        return;
                    }

                    echo '<div class="notice notice-error"><p>'
                        . esc_html__('PriceCue Quantity Tiers for WooCommerce requires WooCommerce to be active.', 'pricecue-quantity-tiers-for-woocommerce')
                        . '</p></div>';
                }
            );
            return;
        }

        \PriceCue\QuantityTiers\Plugin::instance()->init();
    },
    20
);
