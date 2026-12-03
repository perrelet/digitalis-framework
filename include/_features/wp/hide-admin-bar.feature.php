<?php

declare(strict_types=1);

// Hide the WP admin bar on the frontend, revealing on hover.

namespace Lattice\WP;

class Hide_Admin_Bar extends \Lattice\Feature {

    public function run () : void {

        $this->add_action('wp_head', 'style');

    }

    public function style () : void {

        if (!is_admin_bar_showing()) return;

        ?><style>
        body.admin-bar { margin-top: -32px !important; }
        @media screen and (max-width: 782px) { body.admin-bar { margin-top: 0 !important; } }
        @media screen and (min-width: 782px) { #wpadminbar { transition: opacity 0.5s; opacity: 0; } #wpadminbar:hover { opacity: 1; } }
        </style><?php

    }

}
