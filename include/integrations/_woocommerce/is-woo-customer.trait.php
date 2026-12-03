<?php

declare(strict_types=1);

namespace Lattice;

use \WC_Customer;
use \WC_Order_Item_Product;
use \WC_Order_Query;

// https://woocommerce.github.io/code-reference/classes/WC-Customer.html

/** @mixin \WC_Customer   (every call __call forwards reaches the WC_Customer, typed from the stubs) */
trait Is_Woo_Customer {

    protected $customer;

    public function __call ($name, $arguments) : mixed {

        if (preg_match('/^(set|add|update|delete|remove)_/', (string) $name)) $this->touch_record();

        return call_user_func_array([$this->get_customer(), $name], $arguments);
    
    }

    public function get_customer () : WC_Customer {

        if (is_null($this->customer)) {

            $this->customer = new WC_Customer($this->id);

        }

        return $this->customer;

    }

    public function reload () : static {

        $this->customer = null;

        return parent::reload();

    }

    public function get_orders ($args = []) : array|object {

        $args = wp_parse_args($args, [
            'status' => 'paid',
            'limit'  => -1,
        ]);

        $args['customer_id'] = $this->id;

        if ($args['status'] == 'paid')              $args['status'] = wc_get_is_paid_statuses();
        if ($args['status'] == 'pending')           $args['status'] = wc_get_is_pending_statuses();
        if ($args['status'] == 'paid_and_pending')  $args['status'] = array_merge(wc_get_is_paid_statuses(), wc_get_is_pending_statuses());

        return (new WC_Order_Query($args))->get_orders();

    }

    public function has_ordered ($product_id) : \WC_Order|false {

        if ($orders = $this->get_orders()) foreach ($orders as $order) {
            
            if ($items = $order->get_items()) foreach ($items as $item) {

                if (($item instanceof WC_Order_Item_Product) && ($product_id == $item->get_product_id())) return $order;

            }

        }

        return false;

    }

    public function get_first_name () : string {

        if ($this->get_wp_user() && ($name = parent::get_first_name())) return $name;
        if ($name = $this->get_billing_first_name())  return $name;
        if ($name = $this->get_shipping_first_name()) return $name;

        return '';

    }

    public function get_last_name () : string {

        if ($this->get_wp_user() && ($name = parent::get_last_name()))  return $name;
        if ($name = $this->get_billing_last_name())  return $name;
        if ($name = $this->get_shipping_last_name()) return $name;

        return '';

    }

}