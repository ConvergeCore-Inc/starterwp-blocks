<?php
/**
 * WP-CLI: wp swp export <folder> [--media] [--keep-urls] [--post-type=page,post]
 *         wp swp api enable|disable|status
 *         wp swp report [--pages]
 *         wp swp eject [<id>...] [--all] [--dry-run] [--undo] [--forget]
 */

defined('ABSPATH') || exit;

WP_CLI::add_command('swp', new class {
    /**
     * Writes the site's content as portable files: structured JSON, HTML and Markdown per page, plus menus,
     * design tokens, templates, styles, redirects and a media list. See docs/portable-format.md.
     *
     * ## OPTIONS
     *
     * <folder>
     * : An empty folder outside the WordPress folders.
     *
     * [--media]
     * : Also copy the media files the content uses into the folder.
     *
     * [--keep-urls]
     * : Keep full URLs to this site. By default they become root-relative ("/about/").
     *
     * [--post-type=<types>]
     * : Comma-separated post types. Default: every public type.
     *
     * ## EXAMPLES
     *
     *     wp swp export ~/site-export --media
     */
    public function export($args, $assoc): void
    {
        $options = ['media' => !empty($assoc['media']), 'keep_urls' => !empty($assoc['keep-urls'])];
        if (!empty($assoc['post-type'])) {
            $options['types'] = array_filter(array_map('sanitize_key', explode(',', (string)$assoc['post-type'])));
        }
        $report = SWP_Portable::export((string)$args[0], $options);
        if (is_wp_error($report)) {
            WP_CLI::error($report->get_error_message());
        }
        WP_CLI::log(sprintf('%d entries, %d blocks, %d media files referenced, %d copied.', $report['entries'], $report['blocks'], $report['media']['referenced'], $report['media']['copied']));
        foreach ($report['flags'] as $flag => $count) {
            WP_CLI::log(sprintf('  %-24s %d', $flag, $count));
        }
        WP_CLI::success('Exported to ' . $args[0] . '. report.json lists what needs attention on a new platform.');
    }

    /**
     * Reports what on this site would not move to another platform by itself: forms, search, shortcodes, raw HTML
     * and blocks that are not part of WordPress. Nothing is written.
     *
     * ## OPTIONS
     *
     * [--pages]
     * : Also list the pages for each item.
     */
    public function report($args, $assoc): void
    {
        $portable = new SWP_Portable();
        $types = array_values(array_filter(array_diff(get_post_types(['public' => true]), ['attachment']), 'is_post_type_viewable'));
        $totals = [];
        $where = [];
        $entries = 0;
        foreach (get_posts(['post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']) as $post) {
            $entry = $portable->entry($post);
            $entries++;
            foreach ((array)$entry['flags'] as $flag => $count) {
                $totals[$flag] = ($totals[$flag] ?? 0) + $count;
                $where[$flag][] = $entry['path'];
            }
        }
        $meaning = ['raw-html' => 'Custom HTML: passes through as-is', 'raw-css' => 'Hand-written CSS kept beside the content it styles', 'shortcode' => 'Shortcodes: exported as their output on the day', 'plugin-block' => 'Blocks from this or another plugin: need a matching component, or eject',
            'unknown-block' => 'Blocks whose plugin is not active', 'context-query' => 'Post lists that follow the page they are on'];
        ksort($totals);
        WP_CLI::log(sprintf('%d published entries checked.', $entries));
        foreach ($totals as $flag => $count) {
            $label = $meaning[$flag] ?? (strpos($flag, 'behaviour:') === 0 ? ucfirst(substr($flag, 10)) . ': needs a working replacement' : $flag);
            WP_CLI::log(sprintf('  %5d on %3d pages  %s', $count, count(array_unique($where[$flag])), $label));
            if (!empty($assoc['pages'])) {
                WP_CLI::log('        ' . implode(' ', array_slice(array_unique($where[$flag]), 0, 40)));
            }
        }
        $totals ? WP_CLI::log('Everything else is plain content that moves as-is.') : WP_CLI::success('Nothing on this site needs special handling to move.');
    }

    /**
     * Replaces this plugin's own blocks with core blocks, so content no longer needs the plugin.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : Posts to eject.
     *
     * [--all]
     * : Every post that uses one of this plugin's blocks.
     *
     * [--dry-run]
     * : Show what would change and save nothing.
     *
     * [--undo]
     * : Put back the content from before the eject.
     *
     * [--forget]
     * : Delete the saved "before" content, making the eject permanent.
     */
    public function eject($args, $assoc): void
    {
        global $wpdb;
        $stored = static fn() => array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", SWP_Eject::META_PREVIOUS)));
        if (!empty($assoc['undo']) || !empty($assoc['forget'])) {
            $ids = $args ? array_map('intval', $args) : $stored();
            $done = 0;
            foreach ($ids as $id) {
                $done += !empty($assoc['undo']) ? (int)SWP_Eject::undo($id) : (int)delete_post_meta($id, SWP_Eject::META_PREVIOUS);
            }
            WP_CLI::success(sprintf(!empty($assoc['undo']) ? 'Restored %d posts.' : 'Forgot the saved content of %d posts.', $done));
            return;
        }
        $ids = !empty($assoc['all']) ? SWP_Eject::posts_with_blocks() : array_map('intval', $args);
        if (!$ids) {
            WP_CLI::success('No content uses this plugin\'s blocks.');
            return;
        }
        $eject = new SWP_Eject();
        $total = 0;
        $notes = [];
        foreach ($ids as $id) {
            $post = get_post($id);
            if (!$post) {
                continue;
            }
            $r = !empty($assoc['dry-run']) ? $eject->convert_content($post->post_content, $post) : $eject->apply($id);
            $total += $r['changed'];
            $notes = array_merge($notes, $r['notes']);
            WP_CLI::log(sprintf('#%d %s (%s): %d blocks', $id, $post->post_title, $post->post_type, $r['changed']));
        }
        foreach (array_unique($notes) as $note) {
            WP_CLI::log('note: ' . $note);
        }
        WP_CLI::success(sprintf(!empty($assoc['dry-run']) ? '%d blocks would be replaced. Nothing was saved.' : '%d blocks replaced. Undo with: wp swp eject --undo', $total));
    }

    /**
     * Turns the read-only content API for headless front ends on or off, or shows its state.
     *
     * ## OPTIONS
     *
     * <action>
     * : enable, disable or status
     */
    public function api($args): void
    {
        $action = $args[0] ?? 'status';
        if ($action === 'enable' || $action === 'disable') {
            update_option('swp_portable_api', $action === 'enable' ? 1 : 0);
        } elseif ($action !== 'status') {
            WP_CLI::error('Use: wp swp api enable|disable|status');
        }
        $on = swp_portable_api_enabled();
        WP_CLI::log('Portable content API: ' . ($on ? 'on at ' . rest_url('starterwp/v1/') : 'off') . (defined('SWP_PORTABLE_API') ? ' (set by SWP_PORTABLE_API in wp-config.php)' : ''));
    }
});
