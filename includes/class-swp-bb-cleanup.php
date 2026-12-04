<?php
/**
 * The last step of a migration: leave Beaver Builder behind.
 *
 * Conversion never touches Beaver Builder data, so a converted site still carries all of it and can be restored.
 * This class is the one place that removes it, and only when a person asks. It can:
 *
 *  - report whether the site is ready (status),
 *  - write a backup file of everything it would remove (export),
 *  - remove the Beaver Builder data for good (finalize),
 *  - put a backup back (restore).
 *
 * After finalize, "wp swp-bb revert" no longer works; restore from the backup file first.
 */

defined('ABSPATH') || exit;

final class SWP_BB_Cleanup
{
    public const OPTION_DONE = 'swp_bb_finalized';
    public const CONFIRM_PHRASE = 'LEAVE BEAVER BUILDER';

    /** Post types that exist only for Beaver Builder and Beaver Themer. */
    public const POST_TYPES = ['fl-builder-template', 'fl-theme-layout', 'fl-builder-history'];

    /** Post meta that belongs to Beaver Builder, Beaver Themer or this converter's undo data. */
    public const META_PREFIXES = ['_fl_builder_', '_fl_theme_', '_swp_bb_'];

    /** Plugins that are only needed while Beaver Builder layouts are in use. Folder name => label. */
    private const PLUGINS = [
        'bb-plugin' => 'Beaver Builder',
        'beaver-builder-lite-version' => 'Beaver Builder (Lite)',
        'bb-theme-builder' => 'Beaver Themer',
        'bb-ultimate-addon' => 'Ultimate Addons for Beaver Builder',
        'bbpowerpack' => 'PowerPack for Beaver Builder',
    ];

    // ================================================================================================ status

    /** Whether the site holds any Beaver Builder data at all. Cheap enough to run on every admin page. */
    public static function has_data(): bool
    {
        global $wpdb;
        if ($wpdb->get_var("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_fl_builder_data' LIMIT 1")) {
            return true;
        }
        $types = "'" . implode("','", array_map('esc_sql', self::POST_TYPES)) . "'";
        return (bool)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($types) LIMIT 1");
    }

    /**
     * Everything a person needs to decide whether to finish.
     *
     * @return array{ready:bool,unconverted:WP_Post[],placeholders:WP_Post[],parts_missing:WP_Post[],layouts_other:WP_Post[],
     *               block_theme:bool,plugins:string[],counts:array<string,int>,finalized:array|null}
     */
    public static function status(): array
    {
        global $wpdb;
        $posts = SWP_BB_Converter::builder_posts();
        $unconverted = array_values(array_filter($posts, static fn($p) => !get_post_meta($p->ID, SWP_BB_Converter::META_CONVERTED, true)));

        // Converted content that still shows a "could not be converted" placeholder.
        $like = '%' . $wpdb->esc_like('swp-unconverted') . '%';
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ('revision') AND post_status IN ('publish','draft','private','pending','future') ORDER BY ID",
            $like
        ));
        $placeholders = array_values(array_filter(array_map('get_post', array_map('intval', $ids))));

        $partsMissing = [];
        $layoutsOther = [];
        foreach (SWP_BB_Converter::themer_layouts() as $layout) {
            $type = (string)get_post_meta($layout->ID, '_fl_theme_layout_type', true);
            if (in_array($type, ['header', 'footer', 'part'], true)) {
                $part = (int)get_post_meta($layout->ID, '_swp_bb_template_part', true);
                if (!$part || get_post_type($part) !== 'wp_template_part') {
                    $partsMissing[] = $layout;
                }
            } else {
                $template = (int)get_post_meta($layout->ID, '_swp_bb_template', true);
                if (!$template || get_post_type($template) !== 'wp_template') {
                    $layoutsOther[] = $layout;
                }
            }
        }

        $plugins = [];
        foreach ((array)get_option('active_plugins', []) as $file) {
            $dir = strtok((string)$file, '/');
            if (isset(self::PLUGINS[$dir])) {
                $plugins[] = self::PLUGINS[$dir];
            }
        }

        $types = "'" . implode("','", array_map('esc_sql', self::POST_TYPES)) . "'";
        $done = get_option(self::OPTION_DONE);
        return [
            'ready' => !$unconverted,
            'unconverted' => $unconverted,
            'placeholders' => $placeholders,
            'parts_missing' => $partsMissing,
            'layouts_other' => $layoutsOther,
            'block_theme' => function_exists('wp_is_block_theme') && wp_is_block_theme(),
            'plugins' => array_values(array_unique($plugins)),
            'counts' => [
                'converted' => count($posts) - count($unconverted),
                'meta' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE " . self::meta_where()),
                'posts' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ($types)"),
                'options' => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('_fl_builder_') . '%')),
            ],
            'finalized' => is_array($done) ? $done : null,
        ];
    }

    /** SQL condition matching the post meta keys this class owns. */
    private static function meta_where(string $column = 'meta_key'): string
    {
        global $wpdb;
        $parts = [];
        foreach (self::META_PREFIXES as $prefix) {
            $parts[] = $wpdb->prepare("$column LIKE %s", $wpdb->esc_like($prefix) . '%');
        }
        return '(' . implode(' OR ', $parts) . ')';
    }

    private static function cache_dir(): string
    {
        $uploads = wp_get_upload_dir();
        return trailingslashit($uploads['basedir']) . 'bb-plugin';
    }

    // ================================================================================================ export

    /**
     * Writes a backup of everything finalize() can remove, as gzipped JSON lines: one header line, then one record
     * per line. Returns the number of records written per kind.
     *
     * @param string $target A file path, or "php://output" to stream a download.
     * @return array<string,int>|WP_Error
     */
    public static function export(string $target)
    {
        global $wpdb;
        if (!function_exists('gzopen')) {
            return new WP_Error('swp_bb_no_zlib', 'PHP on this server has no zlib support, so a backup file cannot be written. Take a database backup instead.');
        }
        $gz = $target === 'php://output' ? null : gzopen($target, 'wb6');
        if ($target !== 'php://output' && !$gz) {
            return new WP_Error('swp_bb_export_open', 'Could not write to ' . $target);
        }
        $deflate = $gz ? null : deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $write = static function (array $record) use ($gz, $deflate): void {
            $line = wp_json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            if ($gz) {
                gzwrite($gz, $line);
            } else {
                echo deflate_add($deflate, $line, ZLIB_NO_FLUSH); // phpcs:ignore WordPress.Security.EscapeOutput -- binary download
            }
        };
        // Values are stored exactly as they are in the database. Anything that is not valid UTF-8 is base64-encoded.
        $value = static function ($raw): array {
            $raw = (string)$raw;
            return (function_exists('mb_check_encoding') ? mb_check_encoding($raw, 'UTF-8') : (bool)preg_match('//u', $raw)) ? ['v' => $raw] : ['b64' => base64_encode($raw)];
        };
        $counts = ['post' => 0, 'terms' => 0, 'meta' => 0, 'option' => 0, 'usermeta' => 0];

        $write(['swp_bb_backup' => 1, 'created' => gmdate('c'), 'home' => home_url(), 'plugin' => SWP_BLOCKS_VERSION, 'wordpress' => get_bloginfo('version')]);

        $types = "'" . implode("','", array_map('esc_sql', self::POST_TYPES)) . "'";
        $postIds = array_map('intval', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($types) ORDER BY ID"));
        foreach ($postIds as $id) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id), ARRAY_A);
            $encoded = [];
            foreach ($row as $column => $v) {
                $encoded[$column] = $value($v);
            }
            $write(['t' => 'post', 'row' => $encoded]);
            $counts['post']++;
            // Read straight from the tables: Beaver Builder's taxonomies are not registered once it is deactivated.
            $terms = $wpdb->get_results($wpdb->prepare(
                "SELECT tt.taxonomy, t.slug FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = %d ORDER BY tt.taxonomy, t.slug",
                $id
            ), ARRAY_A);
            $byTaxonomy = [];
            foreach ($terms as $term) {
                $byTaxonomy[$term['taxonomy']][] = $term['slug'];
            }
            foreach ($byTaxonomy as $taxonomy => $slugs) {
                $write(['t' => 'terms', 'post_id' => $id, 'taxonomy' => $taxonomy, 'slugs' => $slugs]);
                $counts['terms']++;
            }
        }

        // Meta in pages of 500 rows, so a large site does not have to fit in memory.
        $ownTypes = "post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($types))";
        $last = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND (" . self::meta_where() . " OR $ownTypes) ORDER BY meta_id LIMIT 500",
                $last
            ), ARRAY_A);
            foreach ($rows as $r) {
                $write(['t' => 'meta', 'post_id' => (int)$r['post_id'], 'key' => $r['meta_key']] + $value($r['meta_value']));
                $counts['meta']++;
                $last = (int)$r['meta_id'];
            }
        } while (count($rows) === 500);

        $options = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like('_fl_builder_') . '%'), ARRAY_A);
        foreach ($options as $o) {
            $write(['t' => 'option', 'name' => $o['option_name'], 'autoload' => $o['autoload']] + $value($o['option_value']));
            $counts['option']++;
        }
        $usermeta = $wpdb->get_results("SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key = '_fl_builder_launched'", ARRAY_A);
        foreach ($usermeta as $u) {
            $write(['t' => 'usermeta', 'user_id' => (int)$u['user_id'], 'key' => $u['meta_key']] + $value($u['meta_value']));
            $counts['usermeta']++;
        }

        if ($gz) {
            gzclose($gz);
        } else {
            echo deflate_add($deflate, '', ZLIB_FINISH); // phpcs:ignore WordPress.Security.EscapeOutput -- binary download
        }
        return $counts;
    }

    // ================================================================================================ finalize

    /**
     * Permanently removes Beaver Builder data.
     *
     * @param array{templates?:bool,settings?:bool,force?:bool} $scope
     *        templates: also delete saved templates and Themer layouts (default true).
     *        settings:  also delete Beaver Builder's settings and its cached files (default true).
     *        force:     go ahead even when some Beaver Builder pages were never converted.
     * @return array<string,int>|WP_Error Rows removed per kind.
     */
    public static function finalize(array $scope = [])
    {
        global $wpdb;
        $templates = $scope['templates'] ?? true;
        $settings = $scope['settings'] ?? true;
        $status = self::status();
        if (!$status['ready'] && empty($scope['force'])) {
            return new WP_Error('swp_bb_not_ready', sprintf('%d Beaver Builder pages have not been converted yet.', count($status['unconverted'])));
        }
        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
        $removed = ['posts' => 0, 'meta' => 0, 'options' => 0, 'usermeta' => 0, 'files' => 0];
        $types = "'" . implode("','", array_map('esc_sql', self::POST_TYPES)) . "'";

        if ($templates) {
            foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($types) ORDER BY ID") as $id) {
                if (wp_delete_post((int)$id, true)) {
                    $removed['posts']++;
                    // Category links of a deactivated Beaver Builder are not cleaned up by WordPress.
                    $wpdb->delete($wpdb->term_relationships, ['object_id' => (int)$id]);
                }
            }
        }
        // With templates kept, their own meta stays too; otherwise every matching row goes.
        $keep = $templates ? '' : " AND post_id NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($types))";
        $removed['meta'] = (int)$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE " . self::meta_where() . $keep);

        if ($settings) {
            $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('_fl_builder_') . '%'));
            foreach ($names as $name) {
                if (delete_option($name)) {
                    $removed['options']++;
                }
            }
            $removed['usermeta'] = (int)$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key = '_fl_builder_launched'");
            $removed['files'] = self::delete_tree(self::cache_dir());
        }

        wp_cache_flush();
        update_option(self::OPTION_DONE, ['time' => time(), 'user' => get_current_user_id(), 'removed' => $removed, 'templates' => (bool)$templates, 'settings' => (bool)$settings], false);
        return $removed;
    }

    /** Deletes Beaver Builder's folder in uploads. Refuses anything that is not exactly that folder. Returns files removed. */
    private static function delete_tree(string $dir): int
    {
        $uploads = wp_get_upload_dir();
        $base = realpath($uploads['basedir']);
        $real = realpath($dir);
        if (!$base || !$real || is_link($dir) || $real !== $base . DIRECTORY_SEPARATOR . 'bb-plugin' || !is_dir($real)) {
            return 0;
        }
        $count = 0;
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isLink() || !$item->isDir()) {
                if (@unlink($item->getPathname())) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                    $count++;
                }
            } else {
                @rmdir($item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            }
        }
        @rmdir($real); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        return $count;
    }

    // ================================================================================================ restore

    /**
     * Puts a backup written by export() back. Existing rows are never overwritten: a post, meta key or option that
     * is already present is skipped and counted.
     *
     * @return array<string,int>|WP_Error
     */
    public static function restore(string $file)
    {
        global $wpdb;
        $gz = is_readable($file) ? gzopen($file, 'rb') : false;
        if (!$gz) {
            return new WP_Error('swp_bb_restore_open', 'Could not read ' . $file);
        }
        $header = json_decode((string)gzgets($gz), true);
        if (!is_array($header) || ($header['swp_bb_backup'] ?? 0) !== 1) {
            gzclose($gz);
            return new WP_Error('swp_bb_restore_format', 'This is not a StarterWP Blocks Beaver Builder backup.');
        }
        $decode = static function (array $r): string {
            return isset($r['b64']) ? (string)base64_decode((string)$r['b64'], true) : (string)($r['v'] ?? '');
        };
        $counts = ['posts' => 0, 'meta' => 0, 'options' => 0, 'usermeta' => 0, 'terms' => 0, 'skipped' => 0];
        // Only WordPress's own post columns are written back, whatever the file says.
        $columns = array_flip(['ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status',
            'comment_status', 'ping_status', 'post_password', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt',
            'post_content_filtered', 'post_parent', 'guid', 'menu_order', 'post_type', 'post_mime_type', 'comment_count']);
        $restoredPosts = [];
        $present = []; // "post_id|meta_key" pairs that existed before this restore started
        while (!gzeof($gz)) {
            $line = gzgets($gz);
            $r = $line ? json_decode($line, true) : null;
            if (!is_array($r) || empty($r['t'])) {
                continue;
            }
            switch ($r['t']) {
                case 'post':
                    $row = [];
                    foreach ((array)$r['row'] as $column => $v) {
                        if (isset($columns[$column])) {
                            $row[$column] = $decode((array)$v);
                        }
                    }
                    $id = (int)($row['ID'] ?? 0);
                    if (!$id || !in_array($row['post_type'] ?? '', self::POST_TYPES, true) || $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $id))) {
                        $counts['skipped']++;
                        break;
                    }
                    if ($wpdb->insert($wpdb->posts, $row)) {
                        $counts['posts']++;
                        $restoredPosts[$id] = true;
                    }
                    break;
                case 'terms':
                    // Needs the taxonomy registered, so template categories come back only while Beaver Builder is active.
                    if (isset($restoredPosts[(int)$r['post_id']]) && taxonomy_exists((string)$r['taxonomy'])) {
                        wp_set_object_terms((int)$r['post_id'], array_map('strval', (array)$r['slugs']), (string)$r['taxonomy']);
                        $counts['terms']++;
                    } else {
                        $counts['skipped']++;
                    }
                    break;
                case 'meta':
                    $postId = (int)$r['post_id'];
                    $key = (string)$r['key'];
                    $owned = false;
                    foreach (self::META_PREFIXES as $prefix) {
                        $owned = $owned || strpos($key, $prefix) === 0;
                    }
                    if (!$owned && !isset($restoredPosts[$postId])) {
                        $counts['skipped']++;
                        break;
                    }
                    $pair = $postId . '|' . $key;
                    if (!isset($present[$pair])) {
                        $exists = !isset($restoredPosts[$postId]) && $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $postId, $key));
                        $postExists = isset($restoredPosts[$postId]) || $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $postId));
                        $present[$pair] = $exists || !$postExists;
                    }
                    if ($present[$pair]) {
                        $counts['skipped']++;
                        break;
                    }
                    if ($wpdb->insert($wpdb->postmeta, ['post_id' => $postId, 'meta_key' => $key, 'meta_value' => $decode($r)])) { // phpcs:ignore WordPress.DB.SlowDBQuery
                        $counts['meta']++;
                    }
                    break;
                case 'option':
                    $name = (string)$r['name'];
                    if (strpos($name, '_fl_builder_') !== 0 || $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name))) {
                        $counts['skipped']++;
                        break;
                    }
                    if ($wpdb->insert($wpdb->options, ['option_name' => $name, 'option_value' => $decode($r), 'autoload' => (string)($r['autoload'] ?? 'yes')])) {
                        $counts['options']++;
                    }
                    break;
                case 'usermeta':
                    if ((string)$r['key'] === '_fl_builder_launched' && !get_user_meta((int)$r['user_id'], '_fl_builder_launched', true) && get_userdata((int)$r['user_id'])) {
                        $wpdb->insert($wpdb->usermeta, ['user_id' => (int)$r['user_id'], 'meta_key' => '_fl_builder_launched', 'meta_value' => $decode($r)]); // phpcs:ignore WordPress.DB.SlowDBQuery
                        $counts['usermeta']++;
                    }
                    break;
            }
        }
        gzclose($gz);
        wp_cache_flush();
        delete_option(self::OPTION_DONE);
        return $counts;
    }
}
