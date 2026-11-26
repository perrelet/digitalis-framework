<?php

declare(strict_types=1);

namespace Lattice\DB;

// Required by load.php before the sweep: every reader reads only the lattice_ names, so the copy runs before any of them.
final class Stored_Names {

    private const FLAG = 'lattice_names_moved';

    public static function move () : void {

        global $wpdb;

        if (wp_installing() || get_option(static::FLAG)) return;

        $options = $wpdb->options;

        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$options} WHERE option_name IN (%s, %s) OR (option_name LIKE %s AND option_name NOT LIKE %s) OR option_name LIKE %s",
            'digitalis_tasks',
            'digitalis_migrations_log',
            $wpdb->esc_like('digitalis_schema_') . '%',
            $wpdb->esc_like('digitalis_schema_lock_') . '%',
            $wpdb->esc_like('digitalis_cron_') . '%',
        ));

        if ($wpdb->last_error) return;

        // The old row stays for a rollback, and an ignored insert never overwrites a lattice_ row already written.
        foreach ($names as $name) if ($wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$options} (option_name, option_value, autoload) SELECT %s, option_value, autoload FROM {$options} WHERE option_name = %s",
            'lattice_' . substr((string) $name, strlen('digitalis_')),
            $name,
        )) === false) return;

        update_option(static::FLAG, 1, true);

        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');

    }

}
