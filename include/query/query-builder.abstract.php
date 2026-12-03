<?php

declare(strict_types=1);

namespace Lattice;

abstract class Query_Builder {

    protected static $limit_key = 'number';

    protected Query_Vars $vars;
    protected mixed $query = null;

    public function __construct (protected string $model, array $args = []) {

        $this->vars = new Query_Vars($args);

    }

    // A repeated key replaces; clause groups are ANDed.
    public function where (array $args): static {

        foreach ($args as $key => $value) {

            if (in_array($key, ['meta_query', 'tax_query'], true) && is_array($value)) $this->vars->merge_var($key, $value, true);
            else $this->vars->set($key, $value);

        }

        return $this;

    }

    public function where_meta (string $key, mixed $value = null, string $compare = '='): static {

        $clause = ['key' => $key, 'compare' => $compare];
        if ($value !== null) $clause['value'] = $value;

        return $this->add_clause('meta_query', $clause);

    }

    public function limit (int $limit): static {

        $this->vars->set(static::$limit_key, $limit);
        return $this;

    }

    public function order_by (string|array $orderby, ?string $order = null): static {

        $this->vars->set('orderby', $orderby);
        if ($order !== null) $this->vars->set('order', $order);

        return $this;

    }

    /** @return list<Model> */
    public function get (): array {

        return $this->model::query($this->get_args(), $this->query);

    }

    public function get_query (): mixed {

        return $this->query;

    }

    public function get_args (): array {

        $args = $this->vars->to_array();

        foreach (['meta_query', 'tax_query'] as $key) if (($args[$key] ?? null) === []) unset($args[$key]);

        return $args;

    }

    protected function add_clause (string $key, array $clause): static {

        $this->vars->merge_var($key, [$clause], true);
        return $this;

    }

}
