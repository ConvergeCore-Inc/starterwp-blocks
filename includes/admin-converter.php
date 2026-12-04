<?php
/**
 * Tools → Beaver Builder to Blocks.
 */

defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    // The page exists only while the site still holds Beaver Builder data.
    if (!SWP_BB_Cleanup::has_data()) {
        return;
    }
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
                if (!in_array($type, ['header', 'footer', 'part'], true)) {
                    $r = $converter->apply_themer_template($id);
                    $msgs[] = sprintf('%s → template "%s": %s', get_the_title($id), $r['slug'] ?? '', $r['ok'] ? 'saved. ' . implode(' ', $r['report']['notes']) . ($r['report']['unconverted'] ? ' Not converted: ' . implode(', ', array_unique($r['report']['unconverted'])) : '') : 'FAILED — ' . ($r['error'] ?? ''));
                    continue;
                }
                $r = $converter->apply_themer_part($id, $slug, $area);
                $msgs[] = sprintf('%s → template part "%s": %s', get_the_title($id), $slug, $r['ok'] ? 'saved' : 'FAILED — ' . ($r['error'] ?? ''));
            }
            break;
    }
    set_transient('swp_bb_msgs_' . get_current_user_id(), $msgs, 300);
    wp_safe_redirect(add_query_arg(['page' => 'swp-bb-to-blocks', 'done' => 1], admin_url('tools.php')));
    exit;
});

// Download a backup of all Beaver Builder data. Streamed to the browser; nothing is stored on the server.
add_action('admin_post_swp_bb_backup', static function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Not allowed.', 'starterwp-blocks'));
    }
    check_admin_referer('swp_bb_backup');
    if (!function_exists('deflate_init')) {
        wp_die(esc_html__('PHP on this server has no zlib support, so a backup file cannot be made here. Take a database backup instead.', 'starterwp-blocks'));
    }
    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    }
    nocache_headers();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="beaver-builder-backup-' . gmdate('Y-m-d-His') . '.jsonl.gz"');
    header('X-Content-Type-Options: nosniff');
    SWP_BB_Cleanup::export('php://output');
    update_user_meta(get_current_user_id(), '_swp_bb_backup_downloaded', time());
    exit;
});

// Leave Beaver Builder: permanently remove its data.
add_action('admin_post_swp_bb_finalize', static function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Not allowed.', 'starterwp-blocks'));
    }
    check_admin_referer('swp_bb_finalize');
    $back = add_query_arg(['page' => 'swp-bb-to-blocks'], admin_url('tools.php')) . '#swp-bb-finish';
    $phrase = trim((string)wp_unslash($_POST['confirm_phrase'] ?? ''));
    if ($phrase !== SWP_BB_Cleanup::CONFIRM_PHRASE || empty($_POST['have_backup'])) {
        set_transient('swp_bb_msgs_' . get_current_user_id(), [sprintf('Nothing was removed. Tick the backup box and type %s exactly to confirm.', SWP_BB_Cleanup::CONFIRM_PHRASE)], 300);
        wp_safe_redirect($back);
        exit;
    }
    $status = SWP_BB_Cleanup::status();
    $result = SWP_BB_Cleanup::finalize(['templates' => !empty($_POST['templates']), 'settings' => !empty($_POST['settings']), 'force' => !empty($_POST['force'])]);
    if (is_wp_error($result)) {
        set_transient('swp_bb_msgs_' . get_current_user_id(), ['Nothing was removed. ' . $result->get_error_message()], 300);
        wp_safe_redirect($back);
        exit;
    }
    delete_user_meta(get_current_user_id(), '_swp_bb_backup_downloaded');
    set_transient('swp_bb_finished_' . get_current_user_id(), ['removed' => $result, 'plugins' => $status['plugins']], 600);
    // The Tools page is gone once the data is, so land on the Plugins screen, where the next step is.
    wp_safe_redirect(admin_url('plugins.php'));
    exit;
});

// Shown once, after leaving Beaver Builder.
add_action('admin_notices', static function () {
    $key = 'swp_bb_finished_' . get_current_user_id();
    $done = get_transient($key);
    if (!is_array($done) || !current_user_can('manage_options')) {
        return;
    }
    delete_transient($key);
    $r = $done['removed'];
    echo '<div class="notice notice-success"><p><strong>' . esc_html__('This site has left Beaver Builder.', 'starterwp-blocks') . '</strong> ';
    echo esc_html(sprintf(__('Removed %1$d post meta rows, %2$d saved templates and Themer layouts, %3$d settings and %4$d cached files.', 'starterwp-blocks'), $r['meta'], $r['posts'], $r['options'], $r['files']));
    echo '</p>';
    if (!empty($done['plugins'])) {
        echo '<p>' . esc_html(sprintf(__('These plugins are no longer needed for your pages and can be deactivated and deleted once you have checked the site: %s.', 'starterwp-blocks'), implode(', ', (array)$done['plugins']))) . '</p>';
    }
    echo '</div>';
});

/** The "Finish" section of the Tools page: readiness, backup and the permanent removal form. */
function swp_bb_finish_section(): void
{
    $s = SWP_BB_Cleanup::status();
    $ok = '<span style="color:#00a32a">&#10003;</span> ';
    $warn = '<span style="color:#dba617">&#9888;</span> ';
    $stop = '<span style="color:#b32d2e">&#10007;</span> ';
    $names = static function (array $posts): string {
        $titles = array_map(static fn($p) => $p->post_title !== '' ? $p->post_title : '#' . $p->ID, array_slice($posts, 0, 8));
        return implode(', ', $titles) . (count($posts) > 8 ? sprintf(' and %d more', count($posts) - 8) : '');
    };
    echo '<h2 id="swp-bb-finish" style="margin-top:2.5em">' . esc_html__('Finish: leave Beaver Builder', 'starterwp-blocks') . '</h2>';
    echo '<p>' . esc_html__('When you are happy with the converted site, this removes the Beaver Builder data from the database for good. After that, pages can no longer be restored to Beaver Builder and this screen disappears.', 'starterwp-blocks') . '</p>';

    echo '<ul>';
    echo '<li>' . ($s['unconverted'] ? $stop . esc_html(sprintf(__('%1$d pages are not converted yet: %2$s', 'starterwp-blocks'), count($s['unconverted']), $names($s['unconverted']))) : $ok . esc_html(sprintf(__('All %d Beaver Builder pages are converted.', 'starterwp-blocks'), $s['counts']['converted']))) . '</li>'; // phpcs:ignore
    if ($s['placeholders']) {
        echo '<li>' . $warn . esc_html(sprintf(__('%1$d converted pages still show a "could not be converted" placeholder and need a manual fix: %2$s', 'starterwp-blocks'), count($s['placeholders']), $names($s['placeholders']))) . '</li>'; // phpcs:ignore
    } else {
        echo '<li>' . $ok . esc_html__('No "could not be converted" placeholders are left.', 'starterwp-blocks') . '</li>'; // phpcs:ignore
    }
    if ($s['parts_missing']) {
        echo '<li>' . $warn . esc_html(sprintf(__('Themer headers, footers or parts with no template part yet: %s', 'starterwp-blocks'), $names($s['parts_missing']))) . '</li>'; // phpcs:ignore
    }
    if ($s['layouts_other']) {
        echo '<li>' . $warn . esc_html(sprintf(__('Themer layouts with no block template yet: %s', 'starterwp-blocks'), $names($s['layouts_other']))) . '</li>'; // phpcs:ignore
    }
    if (!$s['block_theme']) {
        echo '<li>' . $warn . esc_html__('The active theme is not a block theme.', 'starterwp-blocks') . '</li>'; // phpcs:ignore
    }
    echo '</ul>';

    echo '<h3>' . esc_html__('1. Download a backup', 'starterwp-blocks') . '</h3>';
    echo '<p>' . esc_html__('The backup file holds everything that will be removed. It can be put back with: wp swp-bb restore <file>', 'starterwp-blocks') . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('swp_bb_backup', '_wpnonce', true, false) . '<input type="hidden" name="action" value="swp_bb_backup">'; // phpcs:ignore
    echo '<button type="submit" class="button">' . esc_html__('Download Beaver Builder backup', 'starterwp-blocks') . '</button>';
    $downloaded = (int)get_user_meta(get_current_user_id(), '_swp_bb_backup_downloaded', true);
    if ($downloaded) {
        echo ' <em>' . esc_html(sprintf(__('Last downloaded %s ago.', 'starterwp-blocks'), human_time_diff($downloaded))) . '</em>';
    }
    echo '</form>';

    echo '<h3>' . esc_html__('2. Remove the Beaver Builder data', 'starterwp-blocks') . '</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('swp_bb_finalize', '_wpnonce', true, false) . '<input type="hidden" name="action" value="swp_bb_finalize">'; // phpcs:ignore
    echo '<p>' . esc_html(sprintf(__('Always removed: the Beaver Builder layout data and the undo data on every page (%d rows).', 'starterwp-blocks'), $s['counts']['meta'])) . '</p>';
    echo '<p><label><input type="checkbox" name="templates" value="1" checked> ' . esc_html(sprintf(__('Also delete saved templates and Themer layouts (%d)', 'starterwp-blocks'), $s['counts']['posts'])) . '</label><br>';
    echo '<label><input type="checkbox" name="settings" value="1" checked> ' . esc_html(sprintf(__('Also delete Beaver Builder settings (%d) and its cached files in uploads', 'starterwp-blocks'), $s['counts']['options'])) . '</label></p>';
    if ($s['unconverted']) {
        echo '<p><label><input type="checkbox" name="force" value="1"> <strong>' . esc_html(sprintf(__('Discard the Beaver Builder layouts of the %d pages that are not converted. They will keep only the plain copy of their content.', 'starterwp-blocks'), count($s['unconverted']))) . '</strong></label></p>';
    }
    echo '<p><label><input type="checkbox" name="have_backup" value="1" required> ' . esc_html__('I have the backup file, or a database backup.', 'starterwp-blocks') . '</label></p>';
    echo '<p><label>' . esc_html(sprintf(__('Type %s to confirm:', 'starterwp-blocks'), SWP_BB_Cleanup::CONFIRM_PHRASE)) . '<br><input type="text" name="confirm_phrase" class="regular-text" autocomplete="off" required pattern="' . esc_attr(SWP_BB_Cleanup::CONFIRM_PHRASE) . '"></label></p>';
    echo '<p><button type="submit" class="button button-primary" style="background:#b32d2e;border-color:#b32d2e">' . esc_html__('Leave Beaver Builder', 'starterwp-blocks') . '</button></p></form>';
}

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
    echo '<p>' . esc_html__('Converts Beaver Builder layouts into core blocks. Beaver Builder data is kept, so any page can be restored, until you finish at the bottom of this page.', 'starterwp-blocks') . '</p>';
    echo '<p><a href="#swp-bb-finish">' . esc_html__('Finished converting? Leave Beaver Builder and remove its data', 'starterwp-blocks') . ' &darr;</a></p>';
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
                $template = (int)get_post_meta($l->ID, '_swp_bb_template', true);
                echo $form('themer', [$l->ID], $template ? __('Re-create block template', 'starterwp-blocks') : sprintf(__('Create block template "%s"', 'starterwp-blocks'), SWP_BB_Converter::themer_template_target($l->ID)['slug']), $isBlockTheme ? 'button' : 'button disabled'); // phpcs:ignore
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    swp_bb_finish_section();
    echo '</div>';
}
