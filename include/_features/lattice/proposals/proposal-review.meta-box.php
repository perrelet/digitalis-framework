<?php

declare(strict_types=1);

namespace Lattice;

class Proposal_Review_Box extends Meta_Box {

    const ID = 'lattice-proposal-review';

    protected $id       = self::ID;
    protected $title    = 'Proposed Changes';
    protected $context  = 'normal';
    protected $priority = 'high';
    protected $view     = Proposal_Review::class;

    public function get_screen () : string|array|\WP_Screen|null {

        return Proposal::get_post_types();

    }

    public function condition () : bool {

        return ($wp_post = get_post()) && Proposal::find_model($wp_post->ID)?->is_proposal();

    }

}
