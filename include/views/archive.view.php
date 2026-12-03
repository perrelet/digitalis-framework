<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Field_Group;

abstract class Archive extends Component {

    protected static $template = 'archive';
    protected static $template_path = LATTICE_PATH . "templates/lattice/components/";

    protected static $defaults = [
        'id'             => 'lattice-archive',
        'classes'        => ['lattice-archive'],
        'query_vars'     => [],
        // null  → auto-detect via $item_model::main_query_is_archive()
        // true  → force get_from_main_query() (use page's main loop)
        // false → force query() (fresh query with our $query_vars)
        'use_main_query' => null,
        'items_only'     => false,
        'items'          => null,
        'no_items'       => null,
        'pagination'     => true,
        'paginate_args'  => [],
        'loader'         => 'sliding-dots.gif',
        'loader_type'    => 'image',
        'controls'       => [],
        'item_model'     => null,
        'child_classes'  => [
            'items' => 'items',
        ],
    ];

    protected static $merge = [
        'classes',
        'query_vars',
    ];

    public function params (array &$p) : void {

        $p['no_items'] ??= __('No items found.', 'lattice');

        parent::params($p);

    }

    public function get_content () : string {

        ob_start();

        if (!$this['items_only']) {

            if ($controls = $this->get_archive_controls()) {

                echo new Field_Group([
                    'fields'    => $controls,
                    'id'        => "{$this['id']}-controls",
                    'classes'   => [
                        'archive-controls',
                        "{$this['id']}-controls",
                    ],
                    'tag'       => 'form',
                ]);
    
            }

            echo  "<div class='lattice-loader'>{$this->get_loader()}</div>";
            echo  "<div class='" . esc_attr($this['child_classes']['items']) . "'>";

        }

        $query = null;

        if (is_null($this['items'])) $this['items'] = $this->get_items($this['query_vars'], $query);

        if ($this['items']) {

            $this->before_items();
            $this->render_items($this['items']);
            $this->after_items();

            if ($this['pagination']) {

                $page_links = $this->get_page_links($query);
                $this->filter_page_links($page_links);
                $this->render_pagination($page_links);

            }

        } else {

            if ($this['no_items'] !== false) {

                $this->render_no_items();

            }

        }

        if (!$this['items_only']) {
            
            echo  "</div>";

        }

        $content = ob_get_contents();
        ob_end_clean();

        return $content;

    }

    /** @return list<Model> */
    public function get_items (array $query_vars, &$query) : array {

        if (!$this['item_model']) return [];

        $model = $this['item_model'];

        $use_main = $this['use_main_query'];

        if ($use_main === null) {
            global $wp_query;
            $use_main = is_callable([$model, 'main_query_is_archive'])
                     && $model::main_query_is_archive($wp_query);
        }

        if ($use_main && is_callable([$model, 'get_from_main_query'])) {
            return $model::get_from_main_query($query);
        }

        return is_callable([$model, 'query'])
            ? $model::query($query_vars, $query)
            : [];

    }

    public function before_items () : void {}
    public function after_items ()  : void {}

    public function render_items (iterable $items) : void {
        
        foreach ($items as $i => $item) $this->render_item($item, $i);
        
    }

    public function render_item (mixed $item, int|string $i) : void {

        //
    
    }

    public function render_no_items () : void {
        
        echo "<div class='no_items'>{$this['no_items']}</div>";
        
    }

    public function get_page_links (mixed $query) : ?array {

        return null;

    }

    public function filter_page_links (?array &$page_links) : void {

        //

    }

    public function render_pagination (?array $page_links) : void {

        if ($page_links) echo  "<div class='pagination-wrap'>" . implode("\n", $page_links) . "</div>";
    
    }

    public function get_archive_controls () : mixed {
    
        return $this['controls'];
    
    }

    public function get_loader () : string {

        switch ($this['loader_type']) {

            case "image":

                $url = file_exists(LATTICE_PATH . "assets/img/loaders/" . $this['loader']) ?
                    LATTICE_URI . "assets/img/loaders/" . $this['loader'] :
                    $this['loader'];

                return "<img role='progressbar' aria-valuetext='" . esc_attr__('Loading', 'lattice') . "' loading='lazy' alt='" . esc_attr__('Loading Icon', 'lattice') . "' src='" . esc_url($url) . "'>";

            case "file":

                return (file_exists((string) $this['loader']) && is_string($html = file_get_contents((string) $this['loader']))) ? $html : '';

            case "callback":

                return is_callable($this['loader']) ? call_user_func($this['loader']) : '';

            case "html":
            default:

                return $this['loader'];

        }

    }

}