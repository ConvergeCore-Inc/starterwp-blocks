<?php
/**
 * Tools → Beaver Builder to Blocks.
 */

defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    add_management_page(__('Beaver Builder to Blocks', 'starterwp-blocks'), __('Beaver Builder to Blocks', 'starterwp-blocks'), 'manage_options', 'swp-bb-to-blocks', 'swp_bb_admin_page');
});

add_action('admin_post_swp_bb_action', static function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Not allowed.', 'starterwp-blocks'));
    }
    check_admin_referer('swp_bb_action');
    $do = sanitize_key($_POST['do'] ?? '');
    $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
    $converter = new SWP_BB_Converter();
    $msgs = [];
    switch ($do) {
        case 'convert':
            foreach ($ids as $id) {
                $r = $converter->apply($id);
                $msgs[] = sprintf('%s: %s', get_the_title($id), $r['ok'] ? sprintf('converted (%d blocks)%s', $r['report']['blocks'], $r['report']['unconverted'] ? ' — not converted: ' . implode(', ', array_unique($r['report']['unconverted'])) : '') : 'FAILED — ' . ($r['error'] ?? ''));
            }
            break;
        case 'revert':
            foreach ($ids as $id) {
                $msgs[] = sprintf('%s: %s', get_the_title($id), SWP_BB_Converter::revert($id) ? 'restored to Beaver Builder' : 'was not converted');
            }
            break;
        case 'themer':
            foreach ($ids as $id) {
                $type = (string)get_post_meta($id, '_fl_theme_layout_type', true);
                $slug = in_array($type, ['header', 'footer'], true) ? $type : sanitize_title(get_the_title($id));
                $area = in_array($type, ['header', 'footer'], true) ? $type : 'uncategorized';
                $r = $converter->apply_themer_part($id, $slug, $area);
                $msgs[] = sprintf('%s → template part "%s": %s', get_the_title($id), $slug, $r['ok'] ? 'saved' : 'FAILED — ' . ($r['error'] ?? ''));
            }
            break;
    }
    set_transient('swp_bb_msgs_' . get_current_user_id(), $msgs, 300);
    wp_safe_redirect(add_query_arg(['page' => 'swp-bb-to-blocks', 'done' => 1], admin_url('tools.php')));
    exit;
});

function swp_bb_admin_page(): void
{
    $converter = new SWP_BB_Converter();
    $preview = isset($_GET['preview']) ? (int)$_GET['preview'] : 0;
    echo '<div class="wrap"><h1>' . esc_html__('Beaver Builder to Blocks', 'starterwp-blocks') . '</h1>';

    $msgs = get_transient('swp_bb_msgs_' . get_current_user_id());
    if ($msgs) {
        delete_transient('swp_bb_msgs_' . get_current_user_id());
        echo '<div class="notice notice-info"><ul style="list-style:disc;margin-left:1.5em">';
        foreach ((array)$msgs as $m) {
            echo '<li>' . esc_html($m) . '</li>';
        }
        echo '</ul></div>';
    }

    $isBlockTheme = function_exists('wp_is_block_theme') && wp_is_block_theme();
    echo '<p>' . esc_html__('Converts Beaver Builder layouts into core blocks. Beaver Builder data is kept, so any page can be restored.', 'starterwp-blocks') . '</p>';
    echo '<p><strong>' . esc_html__('Active theme:', 'starterwp-blocks') . '</strong> ' . esc_html(wp_get_theme()->get('Name')) . ' — ' . ($isBlockTheme ? esc_html__('block theme ✓', 'starterwp-blocks') : '<span style="color:#b32d2e">' . esc_html__('not a block theme. Activate the block theme first so colors map to its palette.', 'starterwp-blocks') . '</span>') . '</p>';

    if ($preview) {
        $r = $converter->convert_post($preview, get_post_type($preview) === 'fl-theme-layout' ? 'themer' : 'page');
        echo '<h2>' . esc_html(sprintf(__('Preview: %s', 'starterwp-blocks'), get_the_title($preview))) . '</h2>';
        echo '<p>' . esc_html(sprintf(__('%d blocks.', 'starterwp-blocks'), $r['report']['blocks']));
        if ($r['report']['unconverted']) {
            echo ' <strong style="color:#b32d2e">' . esc_html__('Not converted:', 'starterwp-blocks') . '</strong> ' . esc_html(implode(', ', array_unique($r['report']['unconverted'])));
        }
        echo '</p>';
        foreach ($r['report']['notes'] as $n) {
            echo '<p>• ' . esc_html($n) . '</p>';
        }
        echo '<textarea readonly style="width:100%;height:420px;font-family:monospace;font-size:12px" id="swp-bb-preview">' . esc_textarea($r['markup']) . '</textarea>';
        echo '<p><a class="button" href="' . esc_url(admin_url('tools.php?page=swp-bb-to-blocks')) . '">' . esc_html__('Back', 'starterwp-blocks') . '</a></p></div>';
        return;
    }

    $form = static function (string $do, array $ids, string $label, string $class = 'button') {
        $h = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
        $h .= wp_nonce_field('swp_bb_action', '_wpnonce', true, false) . '<input type="hidden" name="action" value="swp_bb_action"><input type="hidden" name="do" value="' . esc_attr($do) . '">';
        foreach ($ids as $id) {
            $h .= '<input type="hidden" name="ids[]" value="' . (int)$id . '">';
        }
        return $h . '<button type="submit" class="' . esc_attr($class) . '">' . esc_html($label) . '</button></form> ';
    };

    $posts = SWP_BB_Converter::builder_posts();
    $todo = array_map(static fn($p) => $p->ID, array_filter($posts, static fn($p) => !get_post_meta($p->ID, SWP_BB_Converter::META_CONVERTED, true)));
    $done = array_map(static fn($p) => $p->ID, array_filter($posts, static fn($p) => get_post_meta($p->ID, SWP_BB_Converter::META_CONVERTED, true)));
    echo '<h2>' . esc_html__('Pages and posts', 'starterwp-blocks') . '</h2><p>';
    if ($todo) {
        echo $form('convert', $todo, sprintf(__('Convert all remaining (%d)', 'starterwp-blocks'), count($todo)), 'button button-primary'); // phpcs:ignore
    }
    if ($done) {
        echo $form('revert', $done, sprintf(__('Restore all converted (%d)', 'starterwp-blocks'), count($done))); // phpcs:ignore
    }
    echo '</p><table class="widefat striped"><thead><tr><th>' . esc_html__('Title', 'starterwp-blocks') . '</th><th>' . esc_html__('Type', 'starterwp-blocks') . '</th><th>' . esc_html__('Status', 'starterwp-blocks') . '</th><th>' . esc_html__('Actions', 'starterwp-blocks') . '</th></tr></thead><tbody>';
    foreach ($posts as $p) {
        $isDone = (bool)get_post_meta($p->ID, SWP_BB_Converter::META_CONVERTED, true);
        echo '<tr data-id="' . (int)$p->ID . '"><td><a href="' . esc_url(get_permalink($p)) . '" target="_blank">' . esc_html($p->post_title ?: '#' . $p->ID) . '</a></td><td>' . esc_html($p->post_type) . '</td><td class="swp-status">' . ($isDone ? '✓ ' . esc_html__('Converted', 'starterwp-blocks') : esc_html__('Beaver Builder', 'starterwp-blocks')) . '</td><td>';
        echo '<a class="button" href="' . esc_url(add_query_arg(['page' => 'swp-bb-to-blocks', 'preview' => $p->ID], admin_url('tools.php'))) . '">' . esc_html__('Preview', 'starterwp-blocks') . '</a> ';
        echo $isDone ? $form('revert', [$p->ID], __('Restore', 'starterwp-blocks')) . '<a class="button" href="' . esc_url(get_edit_post_link($p->ID)) . '">' . esc_html__('Edit', 'starterwp-blocks') . '</a>' : $form('convert', [$p->ID], __('Convert', 'starterwp-blocks')); // phpcs:ignore
        echo '</td></tr>';
    }
    echo '</tbody></table>';

    $layouts = SWP_BB_Converter::themer_layouts();
    if ($layouts) {
        echo '<h2>' . esc_html__('Beaver Themer layouts', 'starterwp-blocks') . '</h2><p>' . esc_html__('Headers and footers become template parts of the active block theme (editable in Appearance → Editor). Menus are copied into navigation blocks.', 'starterwp-blocks') . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Layout', 'starterwp-blocks') . '</th><th>' . esc_html__('Type', 'starterwp-blocks') . '</th><th>' . esc_html__('Locations', 'starterwp-blocks') . '</th><th>' . esc_html__('Actions', 'starterwp-blocks') . '</th></tr></thead><tbody>';
        foreach ($layouts as $l) {
            $type = (string)get_post_meta($l->ID, '_fl_theme_layout_type', true);
            $loc = implode(', ', array_map('strval', (array)get_post_meta($l->ID, '_fl_theme_builder_locations', true)));
            $part = (int)get_post_meta($l->ID, '_swp_bb_template_part', true);
            echo '<tr><td>' . esc_html($l->post_title) . '</td><td>' . esc_html($type) . '</td><td>' . esc_html($loc) . '</td><td>';
            echo '<a class="button" href="' . esc_url(add_query_arg(['page' => 'swp-bb-to-blocks', 'preview' => $l->ID], admin_url('tools.php'))) . '">' . esc_html__('Preview', 'starterwp-blocks') . '</a> ';
            if (in_array($type, ['header', 'footer', 'part'], true)) {
                echo $form('themer', [$l->ID], $part ? __('Re-create template part', 'starterwp-blocks') : __('Create template part', 'starterwp-blocks'), $isBlockTheme ? 'button' : 'button disabled'); // phpcs:ignore
            } else {
                echo '<em>' . esc_html__('Rebuild as a block template', 'starterwp-blocks') . '</em>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
