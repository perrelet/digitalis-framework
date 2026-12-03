<?php

declare(strict_types=1);

namespace Lattice;

abstract class Order_Status extends Post_Status {

    protected $slug       = 'wc-order-status';

    protected $singular   = 'Order Status';
    protected $plural     = 'Order Statuses';

    protected $position   = 0;
    protected $before     = true;
    protected $priority   = 11;

    protected $allow_edit = true;
    protected $is_pending = false;
    protected $is_paid    = false;

    protected function filter_args (&$args) : void {

        // ...
    
    }

    public function __construct () {

        if (substr($this->slug, 0, 2) != 'wc') $this->slug = 'wc-' . $this->slug;

        $this->get_args();

    }

    // Replaces Post_Status's registration with WooCommerce's, so it skips to the singleton step.
    protected function switch_on () : void {

        if ($this->register)   $this->add_action('woocommerce_register_shop_order_post_statuses', [$this, 'register_order_status'], 10, 1);
        if ($this->add_to_ui)  $this->add_to_ui();
        if ($this->allow_edit) $this->add_filter('wc_order_is_editable', [$this, 'wc_order_is_editable'], 9999, 2);
        if ($this->is_pending) $this->add_filter('woocommerce_order_is_pending_statuses', [$this, 'order_is_pending_statuses'], 10, 1);
        if ($this->is_paid)    $this->add_filter('woocommerce_order_is_paid_statuses', [$this, 'order_is_paid_statuses'], 10, 1);

        Singleton::switch_on();
    
    }

    public function register_order_status ($order_statuses) : array {

        $order_statuses[$this->slug] = $this->args;

        return $order_statuses;

    }

    protected $wc_order_statuses = null;

    public function add_to_ui () : void {

        add_filter('wc_order_statuses', function ($order_statuses) {

            if (is_null($this->wc_order_statuses)) {

                $position = $this->get_position();

                if (!is_int($position)) $position = array_search($position, array_keys($order_statuses));
                if (!is_int($position)) $position = count($order_statuses) - 1;
                if (!$this->before) $position++;

                $position = min($position, count($order_statuses) - 1);

                $this->wc_order_statuses =
                    array_slice($order_statuses, 0, $position, true) +
                    [$this->slug => $this->args['label']] +
                    array_slice($order_statuses, $position, count($order_statuses), true)
                ;
    
            }

            return $this->wc_order_statuses;

        }, $this->priority);
    
    }

    public function wc_order_is_editable ($allow_edit, $order) : mixed {
    
        if ($order->get_status() == str_replace('wc-', '', $this->slug)) return true;

        return $allow_edit;
    
    }

    public function order_is_pending_statuses ($statuses) : array {
    
        $statuses[] = str_replace('wc-', '', $this->slug);

        return $statuses;
    
    }

    public function order_is_paid_statuses ($statuses) : array {
    
        $statuses[] = str_replace('wc-', '', $this->slug);

        return $statuses;
    
    }

}