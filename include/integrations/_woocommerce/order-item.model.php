<?php

declare(strict_types=1);

namespace Lattice;

use \WC_Order_Item;
use \WC_Order_Item_Product;

/**
 * @mixin \WC_Order_Item_Product   (every call __call forwards reaches the item, typed from the stubs; the row below overrides the one return type the stub gets wrong)
 * @method \WC_Order|\WC_Order_Refund|false get_order()   // WC_Order_Item_Product::get_order() is wc_get_order(), which the stub types false|WC_Order|WC_Order_Refund where WC_Order_Item::get_order() says WC_Order; the callers guard for false and for a refund
 */
class Order_Item extends Model {

    // Item saves are followed by Has_WC_Data; no other record stands on an item's row.
    protected static function get_record_rows (int|string $id) : array {

        return [];

    }

    protected static function get_record_storage () : string {

        return 'wc_order_item';

    }

    protected static function get_record_properties () : array {

        return [...parent::get_record_properties(), 'item'];

    }

    use Has_WC_Data;

    const WC_DATA = 'item';

    protected static $product_type = null;

    public static function extract_id ($data = null) : mixed {

        if ($data instanceof WC_Order_Item) return $data->get_id();

        return parent::extract_id($data);

    }

    public static function validate_id ($id) : bool {

        if (!static::exists($id)) return false; // WC_Order_Item_Product's constructor throws "Invalid order item" for an unknown id and wraps an empty item for a non-numeric one, where a model answers null

        if (!static::$product_type) return true;

        $wc_item = new WC_Order_Item_Product($id);
        return (($wc_product = $wc_item->get_product()) && ($wc_product->get_type() == static::$product_type));

    }

    public static function exists ($item_id) : bool {

        global $wpdb;

        if (!is_numeric($item_id)) return false; // %d would read a request's '7abc' as 7; numeric values pass as extract_id() casts them, so a consumer's exists() then get_instance() agree on every value

        return $wpdb->get_var($wpdb->prepare("SELECT order_item_type FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_id = %d", $item_id)) === 'line_item';

    }

    //

    protected $item;

    protected function build_instance ($data) : void {

        if (is_array($data)) $data = (object) $data;

        $this->item = new \WC_Order_Item_Product($data);

        $this->hold_wc_data();

    }

    protected function hydrate_instance () : void {

        $this->item     = new \WC_Order_Item_Product($this->id);

        $this->hold_wc_data();

    }

    public function clear_cache () : void {

        wp_cache_delete('item-' . $this->get_id(), 'order-items');
        wp_cache_delete($this->get_id(), 'order_item_meta');
        \WC_Cache_Helper::invalidate_cache_group('object_' . $this->get_id());

        if ($order_id = $this->item->get_order_id()) wp_cache_delete('order-items-' . $order_id, 'orders');

    }

    public function get_item () : WC_Order_Item_Product {

        return $this->item;

    }

    public function get_item_id () : int {

        return $this->item->get_id();

    }

    public function get_group_id () : mixed { // !!! '_group' meta is written by an events plugin, not WooCommerce

        return $this->get_item()->get_meta('_group', true);

    }

    public function get_customer_id () : ?int {

        return (($wc_order = $this->get_order()) && method_exists($wc_order, 'get_customer_id')) ? $wc_order->get_customer_id() : null; // Refunded orders dont have get_customer_id method

    }

    public function get_order_status () : ?string {

        return ($wc_order = $this->get_order()) ? $wc_order->get_status() : null;

    }

    public function get_date ($event = 'created', $format = 'Y-m-d H:i:s') : string|\WC_DateTime|null {

        if (!method_exists($this, $getter = "get_date_{$event}") || !$date = $this->$getter()) return null; // an unknown event would reach __call and the item, which has no such method
        return $format ? $date->format($format) : $date;

    }

    public function get_date_completed () : ?\WC_DateTime {

        return ($wc_order = $this->get_order()) ? $wc_order->get_date_completed() : null;

    }

    public function get_date_created () : ?\WC_DateTime {

        return ($wc_order = $this->get_order()) ? $wc_order->get_date_created() : null;

    }

    public function get_date_modified () : ?\WC_DateTime {

        return ($wc_order = $this->get_order()) ? $wc_order->get_date_modified() : null;

    }

    public function get_date_paid () : ?\WC_DateTime {

        return ($wc_order = $this->get_order()) ? $wc_order->get_date_paid() : null;

    }

    //

    public function get_siblings ($product_type = false) : array { // !!! '_group' meta is written by an events plugin, not WooCommerce

        if (!$group_id = $this->get_group_id()) return [];

        $siblings = $this->remember('siblings', function () use ($group_id) {

            $siblings = [];

            if (($wc_order = $this->get_order()) && ($wc_items = $wc_order->get_items())) foreach ($wc_items as $wc_item) {

                if ($wc_item->get_id() == $this->get_item_id()) continue;
                if (($sibling_group_id = $wc_item->get_meta('_group', true)) && ($sibling_group_id == $group_id)) $siblings[] = $wc_item;

            }

            return $siblings;

        });

        if ($product_type) {

            $filtered = [];

            if ($siblings) foreach ($siblings as $wc_sibling) {

                if (($wc_product = $wc_sibling->get_product()) && ($wc_product->get_type() == $product_type)) $filtered[] = $wc_sibling;

            }

            return $filtered;

        } else {

            return $siblings;

        }

    }

}