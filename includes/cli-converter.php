<?php
/**
 * WP-CLI: wp swp-bb list | preview <id> | convert <id>... [--all] | revert <id>... [--all] | themer <id> --slug=header --area=header
 *         wp swp-bb status | export <file> | finalize --backup=<file> | restore <file>
 */

defined('ABSPATH') || exit;

WP_CLI::add_command('swp-bb', new class {
    /** Lists Beaver Builder content and whether it's converted. */
    public function list($args, $assoc): void
    {
        $rows = [];
        foreach (SWP_BB_Converter::builder_posts() as $p) {
            $rows[] = ['ID' => $p->ID, 'type' => $p->post_type, 'title' => $p->post_title, 'converted' => get_post_meta($p->ID, SWP_BB_Converter::META_CONVERTED, true) ? 'yes' : 'no'];
        }
        foreach (SWP_BB_Converter::themer_layouts() as $l) {
            $rows[] = ['ID' => $l->ID, 'type' => 'themer:' . get_post_meta($l->ID, '_fl_theme_layout_type', true), 'title' => $l->post_title, 'converted' => get_post_meta($l->ID, '_swp_bb_template_part', true) ? 'yes' : 'no'];
        }
        WP_CLI\Utils\format_items('table', $rows, ['ID', 'type', 'title', 'converted']);
    }

    /** Prints the block markup for one layout without saving. */
    public function preview($args): void
    {
        $id = (int)$args[0];
        $r = (new SWP_BB_Converter())->convert_post($id, get_post_type($id) === 'fl-theme-layout' ? 'themer' : 'page');
        WP_CLI::line($r['markup']);
        WP_CLI::log(sprintf('%d blocks; unconverted: %s', $r['report']['blocks'], implode(', ', $r['report']['unconverted']) ?: 'none'));
        foreach ($r['report']['notes'] as $n) {
            WP_CLI::log('note: ' . $n);
        }
    }

    /** Converts posts (IDs, or --all). */
    public function convert($args, $assoc): void
    {
        $ids = !empty($assoc['all']) ? array_map(static fn($p) => $p->ID, SWP_BB_Converter::builder_posts()) : array_map('intval', $args);
        $c = new SWP_BB_Converter();
        foreach ($ids as $id) {
            $r = $c->apply($id);
            $r['ok'] ? WP_CLI::log(sprintf('#%d %s: %d blocks%s', $id, get_the_title($id), $r['report']['blocks'], $r['report']['unconverted'] ? ' (unconverted: ' . implode(', ', $r['report']['unconverted']) . ')' : ''))
                : WP_CLI::warning(sprintf('#%d: %s', $id, $r['error'] ?? 'failed'));
        }
    }

    /** Restores posts to Beaver Builder (IDs, or --all). */
    public function revert($args, $assoc): void
    {
        $ids = !empty($assoc['all']) ? array_map(static fn($p) => $p->ID, SWP_BB_Converter::builder_posts()) : array_map('intval', $args);
        foreach ($ids as $id) {
            WP_CLI::log(sprintf('#%d: %s', $id, SWP_BB_Converter::revert($id) ? 'restored' : 'not converted'));
        }
    }

    /** Converts a Themer layout into a template part: wp swp-bb themer 185 --slug=header --area=header */
    public function themer($args, $assoc): void
    {
        $r = (new SWP_BB_Converter())->apply_themer_part((int)$args[0], (string)($assoc['slug'] ?? 'header'), (string)($assoc['area'] ?? 'header'));
        $r['ok'] ? WP_CLI::success('Template part #' . $r['id']) : WP_CLI::error($r['error'] ?? 'failed');
    }

    /** Shows whether the site is ready to leave Beaver Builder, and what "finalize" would remove. */
    public function status(): void
    {
        $s = SWP_BB_Cleanup::status();
        if (!SWP_BB_Cleanup::has_data()) {
            WP_CLI::success('No Beaver Builder data on this site.' . ($s['finalized'] ? ' Removed on ' . gmdate('Y-m-d', (int)$s['finalized']['time']) . '.' : ''));
            return;
        }
        WP_CLI::log(sprintf('Converted pages: %d. Not converted: %d.', $s['counts']['converted'], count($s['unconverted'])));
        foreach ($s['unconverted'] as $p) {
            WP_CLI::log(sprintf('  not converted: #%d %s', $p->ID, $p->post_title));
        }
        foreach ($s['placeholders'] as $p) {
            WP_CLI::log(sprintf('  still has a "could not be converted" placeholder: #%d %s (%s)', $p->ID, $p->post_title, $p->post_type));
        }
        foreach ($s['parts_missing'] as $p) {
            WP_CLI::log(sprintf('  Themer layout with no template part yet: #%d %s', $p->ID, $p->post_title));
        }
        foreach ($s['layouts_other'] as $p) {
            WP_CLI::log(sprintf('  Themer layout to rebuild as a block template: #%d %s (%s)', $p->ID, $p->post_title, get_post_meta($p->ID, '_fl_theme_layout_type', true)));
        }
        if (!$s['block_theme']) {
            WP_CLI::log('  The active theme is not a block theme.');
        }
        if ($s['plugins']) {
            WP_CLI::log('  Still active: ' . implode(', ', $s['plugins']) . '.');
        }
        WP_CLI::log(sprintf('Finalize would remove %d post meta rows, %d saved templates and Themer layouts, and %d settings.', $s['counts']['meta'], $s['counts']['posts'], $s['counts']['options']));
        $s['ready'] ? WP_CLI::success('Ready to finalize.') : WP_CLI::warning('Not ready: convert the remaining pages first, or use --force to discard their Beaver Builder data.');
    }

    /** Writes a backup of all Beaver Builder data: wp swp-bb export /path/outside/the/web/root/bb-backup.jsonl.gz */
    public function export($args): void
    {
        if (empty($args[0])) {
            WP_CLI::error('Give a file to write, e.g. wp swp-bb export ~/bb-backup.jsonl.gz');
        }
        $r = SWP_BB_Cleanup::export((string)$args[0]);
        is_wp_error($r) ? WP_CLI::error($r->get_error_message()) : WP_CLI::success(sprintf('Wrote %s: %d posts, %d meta rows, %d settings.', $args[0], $r['post'], $r['meta'], $r['option']));
    }

    /**
     * Permanently removes Beaver Builder data. After this, "revert" no longer works.
     *
     * ## OPTIONS
     *
     * [--backup=<file>]
     * : Write a backup to this file first. Required unless --no-backup is given.
     *
     * [--no-backup]
     * : Skip the backup file. Use only when you have a database backup.
     *
     * [--keep-templates]
     * : Keep saved templates and Themer layouts.
     *
     * [--keep-settings]
     * : Keep Beaver Builder's settings and cached files.
     *
     * [--force]
     * : Go ahead even if some Beaver Builder pages were never converted.
     *
     * [--yes]
     * : Do not ask for confirmation.
     */
    public function finalize($args, $assoc): void
    {
        if (!SWP_BB_Cleanup::has_data()) {
            WP_CLI::success('No Beaver Builder data on this site. Nothing to do.');
            return;
        }
        $backup = $assoc['backup'] ?? null;
        if ($backup === false) { // --no-backup
            $backup = '';
        } elseif (!is_string($backup) || $backup === '') {
            WP_CLI::error('Pass --backup=<file> to save a backup first, or --no-backup if you already have a database backup.');
        }
        $s = SWP_BB_Cleanup::status();
        if (!$s['ready'] && empty($assoc['force'])) {
            WP_CLI::error(sprintf('%d Beaver Builder pages are not converted (see "wp swp-bb status"). Convert them, or pass --force to discard their Beaver Builder data.', count($s['unconverted'])));
        }
        WP_CLI::confirm(sprintf('Permanently remove Beaver Builder data (%d post meta rows, %d templates and layouts)? This cannot be undone without the backup.', $s['counts']['meta'], empty($assoc['keep-templates']) ? $s['counts']['posts'] : 0), $assoc);
        if ($backup !== '') {
            $r = SWP_BB_Cleanup::export($backup);
            if (is_wp_error($r)) {
                WP_CLI::error($r->get_error_message());
            }
            WP_CLI::log(sprintf('Backup written to %s (%d meta rows).', $backup, $r['meta']));
        }
        $r = SWP_BB_Cleanup::finalize(['templates' => empty($assoc['keep-templates']), 'settings' => empty($assoc['keep-settings']), 'force' => !empty($assoc['force'])]);
        if (is_wp_error($r)) {
            WP_CLI::error($r->get_error_message());
        }
        WP_CLI::success(sprintf('Removed %d post meta rows, %d templates and layouts, %d settings and %d cached files.', $r['meta'], $r['posts'], $r['options'], $r['files']));
        if ($s['plugins']) {
            WP_CLI::log('You can now deactivate and delete: ' . implode(', ', $s['plugins']) . '.');
        }
    }

    /** Puts back a backup written by export or finalize: wp swp-bb restore bb-backup.jsonl.gz */
    public function restore($args, $assoc): void
    {
        if (empty($args[0])) {
            WP_CLI::error('Give the backup file to restore.');
        }
        WP_CLI::confirm('Restore Beaver Builder data from ' . $args[0] . '? Existing rows are kept, not overwritten.', $assoc);
        $r = SWP_BB_Cleanup::restore((string)$args[0]);
        is_wp_error($r) ? WP_CLI::error($r->get_error_message()) : WP_CLI::success(sprintf('Restored %d posts, %d meta rows, %d settings. Skipped %d that already existed or whose post is gone.', $r['posts'], $r['meta'], $r['options'], $r['skipped']));
    }
});
