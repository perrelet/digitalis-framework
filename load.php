<?php

declare(strict_types=1);

if (PHP_VERSION_ID < 80200) throw new RuntimeException('Lattice needs PHP 8.2 or later; this site runs PHP ' . PHP_VERSION . '.');

// Every 0.x copy defines DIGITALIS_FRAMEWORK_PATH; 1.0 defines only the VERSION lock below.
if (defined('DIGITALIS_FRAMEWORK_PATH')) {

    $lattice_locked = 'Lattice in ' . __DIR__ . ' did not load: a 0.x framework copy (' . (string) DIGITALIS_FRAMEWORK_VERSION . ') loaded first. Move every plugin and theme on this site to 1.0 together.';

    error_log($lattice_locked);

    add_action('admin_notices', function () use ($lattice_locked) {

        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($lattice_locked));

    });

    return;

}

// A second 1.x copy stands down; the report lives in this copy, so an older second copy stays silent. The version literal repeats the define below (tests/Load_Test.php).
if (defined('LATTICE_VERSION')) {

    if (plugin_dir_path(__FILE__) !== LATTICE_PATH) {

        $lattice_twin = 'the copy of Lattice 0.27.0 in ' . plugin_dir_path(__FILE__) . ' did not load: Lattice ' . LATTICE_VERSION . ' from ' . LATTICE_PATH . ' loaded first, and every plugin on this site runs on that copy.';

        // Strict::report() arrived in 0.13.0: an older first copy throws Error here and gets the same line.
        try {
            Lattice\Strict::report('Lattice', $lattice_twin, 'Keep one framework copy on the site and have every plugin require it.');
        } catch (Error) {
            error_log("Lattice: Lattice: {$lattice_twin}");
        }

    }

    return;

}

define('LATTICE_VERSION',       '0.27.0');
define('LATTICE_PATH',          plugin_dir_path( __FILE__ ));
define('LATTICE_LIBRARY_PATH',  plugin_dir_path( __FILE__ ) . 'include/_features/');
define('LATTICE_URI',           plugin_dir_url(__FILE__));

// The lock for a 0.x copy from before the Lattice\ rename (0.4.0); later 0.x copies return on LATTICE_VERSION, defined above.
define('DIGITALIS_FRAMEWORK_VERSION', LATTICE_VERSION);

require LATTICE_PATH . 'include/db/stored-names.final.php';

Lattice\DB\Stored_Names::move();

add_action('switch_blog', [Lattice\DB\Stored_Names::class, 'move'], 10, 0);

// Registers languages/ for the 'lattice' domain; since WP 6.7 this only records the path and the .mo loads on first use (eagerly before that; the registry exists since 6.1).
if (str_starts_with(wp_normalize_path(LATTICE_PATH), wp_normalize_path(trailingslashit(WPMU_PLUGIN_DIR)))) {
    load_muplugin_textdomain('lattice', plugin_basename(LATTICE_PATH) . '/languages');
} elseif (str_starts_with(wp_normalize_path(LATTICE_PATH), wp_normalize_path(trailingslashit(WP_PLUGIN_DIR)))) {
    load_plugin_textdomain('lattice', false, plugin_basename(LATTICE_PATH) . '/languages');
} elseif (isset($GLOBALS['wp_textdomain_registry'])) {
    $GLOBALS['wp_textdomain_registry']->set_custom_path('lattice', LATTICE_PATH . 'languages');
}

// Bootstrap: what autoload() itself reaches for before the sweep can run.
require LATTICE_PATH . 'include/core/utility.abstract.php';
require LATTICE_PATH . 'include/core/hook.utility.php';
require LATTICE_PATH . 'include/core/plugins.utility.php';
require LATTICE_PATH . 'include/core/autoloader.trait.php';
require LATTICE_PATH . 'include/core/classmap.final.php';
require LATTICE_PATH . 'include/core/strict.final.php';
require LATTICE_PATH . 'include/core/strict-violation.logic-exception.php';
require LATTICE_PATH . 'include/core/replacements.final.php';
require LATTICE_PATH . 'include/core/framework-loader.final.php';

// Declared, not instantiated: the framework is a library of base classes, unlike a consuming plugin.
(new Lattice\Framework_Loader)->use_classmap(LATTICE_PATH . '.classmap.php')->load();

Lattice\Framework::get_instance();

if (Lattice\Strict::enabled()) Lattice\Query_Manager::strict_hooks();

add_action('wp_loaded', [Lattice\Hook::class, 'audit_legacy_names']);
add_action('wp_loaded', [Lattice\Replacements::class, 'audit']);

// WooCommerce fires woocommerce_loaded at plugins_loaded:-1; the did_action branch covers a framework included after that.
// Bare requires on purpose: a sweep would fire static_init, Customer would tie every User resolution and Order::validate_id calls wc_get_order.
$lattice_woocommerce = function () {

    require_once LATTICE_PATH . 'include/integrations/_woocommerce/is-woo-customer.trait.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/customer.user.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/has-wc-data.trait.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/order-item.model.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/order-status.post-status.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/has-order-version.trait.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/order.abstract.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/product-type.abstract.php';
    require_once LATTICE_PATH . 'include/integrations/_woocommerce/woo-account-page.factory.php';

    add_action('woocommerce_delete_order', fn ($id) => Lattice\Model_Record::mark_deleted('wc_order', (int) $id), PHP_INT_MAX, 1);
    add_action('woocommerce_delete_subscription', fn ($id) => Lattice\Model_Record::mark_deleted('wc_order', (int) $id), PHP_INT_MAX, 1);
    add_action('woocommerce_delete_order_item', fn ($id) => Lattice\Model_Record::mark_deleted('wc_order_item', (int) $id), PHP_INT_MAX, 1);

};

if (did_action('woocommerce_loaded')) $lattice_woocommerce(); else add_action('woocommerce_loaded', $lattice_woocommerce);

//


if (defined('WP_CLI') && WP_CLI) {

    require LATTICE_PATH . 'include/_cli/classmap.command.php';
    require LATTICE_PATH . 'include/_cli/iterator.command.php';
    Lattice\Classmap_Command::register();
    Lattice\Iterator_Command::register();

}
