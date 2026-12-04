<?php
/**
 * WP-CLI: wp swp export <folder> [--media] [--keep-urls] [--post-type=page,post]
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
});
