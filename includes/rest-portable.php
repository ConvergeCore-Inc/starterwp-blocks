<?php
/**
 * Read-only REST API for portable content: the same data `wp swp export` writes, for headless front ends.
 *
 *   GET /wp-json/starterwp/v1/site
 *   GET /wp-json/starterwp/v1/entries?type=page&page=1&per_page=100&modified_after=2026-01-01T00:00:00Z
 *   GET /wp-json/starterwp/v1/entries/<id>
 *   GET /wp-json/starterwp/v1/entry?path=/about/
 *
 * Off by default. Turn it on with `wp swp api enable`, or define( 'SWP_PORTABLE_API', true ) in wp-config.php.
 * It serves only what an anonymous visitor can already see: published, non-password-protected content of public
 * post types. Add ?relative=1 to get root-relative URLs, as in an export.
 */

defined('ABSPATH') || exit;

function swp_portable_api_enabled(): bool
{
    $on = defined('SWP_PORTABLE_API') ? (bool)SWP_PORTABLE_API : (bool)get_option('swp_portable_api', false);
    /** Final say on whether the portable content API is served. */
    return (bool)apply_filters('swp_portable_api_enabled', $on);
}

add_action('rest_api_init', static function () {
    if (!swp_portable_api_enabled()) {
        return;
    }
    $send = static function ($data, WP_REST_Request $request) {
        $response = rest_ensure_response($request->get_param('relative') ? SWP_Portable::localise($data) : $data);
        $response->header('Cache-Control', 'public, max-age=60');
        return $response;
    };
    $common = ['relative' => ['type' => 'boolean', 'default' => false]];

    register_rest_route('starterwp/v1', '/site', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'args' => $common,
        'callback' => static fn(WP_REST_Request $r) => $send(SWP_Portable::site(), $r),
    ]);

    register_rest_route('starterwp/v1', '/entries', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'args' => $common + [
            'type' => ['type' => 'string', 'sanitize_callback' => 'sanitize_key'],
            'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
            'per_page' => ['type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 100],
            'modified_after' => ['type' => 'string', 'format' => 'date-time'],
        ],
        'callback' => static function (WP_REST_Request $r) use ($send) {
            $types = array_values(array_filter(array_diff(get_post_types(['public' => true]), ['attachment']), 'is_post_type_viewable'));
            if ($r['type']) {
                if (!in_array($r['type'], $types, true)) {
                    return new WP_Error('swp_unknown_type', 'Unknown or non-public post type.', ['status' => 400]);
                }
                $types = [$r['type']];
            }
            $args = ['post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => (int)$r['per_page'], 'paged' => (int)$r['page'], 'orderby' => 'ID', 'order' => 'ASC'];
            if ($r['modified_after']) {
                $args['date_query'] = [['column' => 'post_modified_gmt', 'after' => gmdate('Y-m-d H:i:s', (int)strtotime((string)$r['modified_after']))]];
            }
            $query = new WP_Query($args);
            $items = [];
            foreach ($query->posts as $post) {
                if (SWP_Portable::is_public($post)) {
                    $items[] = [
                        'id' => $post->ID,
                        'type' => $post->post_type,
                        'path' => SWP_Portable::path((string)get_permalink($post)),
                        'title' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'modified' => mysql2date('c', $post->post_modified_gmt . ' +0000', false),
                    ];
                }
            }
            $response = $send(['format' => SWP_Portable::FORMAT, 'entries' => $items], $r);
            $response->header('X-WP-Total', (string)$query->found_posts);
            $response->header('X-WP-TotalPages', (string)$query->max_num_pages);
            return $response;
        },
    ]);

    $one = static function (?WP_Post $post, WP_REST_Request $r) use ($send) {
        // The same answer for "does not exist" and "not public", so the API cannot be used to probe for private pages.
        if (!SWP_Portable::is_public($post)) {
            return new WP_Error('swp_not_found', 'No public entry found.', ['status' => 404]);
        }
        return $send((new SWP_Portable())->entry($post), $r);
    };
    register_rest_route('starterwp/v1', '/entries/(?P<id>\d+)', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'args' => $common + ['id' => ['type' => 'integer']],
        'callback' => static fn(WP_REST_Request $r) => $one(get_post((int)$r['id']), $r),
    ]);
    register_rest_route('starterwp/v1', '/entry', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'args' => $common + ['path' => ['type' => 'string', 'required' => true]],
        'callback' => static function (WP_REST_Request $r) use ($one) {
            $path = '/' . ltrim((string)wp_parse_url((string)$r['path'], PHP_URL_PATH), '/');
            $id = $path === '/' ? (int)get_option('page_on_front') : url_to_postid(home_url($path));
            return $one($id ? get_post($id) : null, $r);
        },
    ]);
});
