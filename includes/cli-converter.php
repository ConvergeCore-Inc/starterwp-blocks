<?php
/**
 * WP-CLI: wp swp-bb list | preview <id> | convert <id>... [--all] | revert <id>... [--all] | themer <id> --slug=header --area=header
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
});
