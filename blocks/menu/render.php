<?php
/**
 * Menu front end.
 *
 * While the menu plugin is active, the menu is rendered by that plugin, exactly as its shortcode would, so the site
 * keeps the design it had. Without the plugin, the same links are shown by the core Navigation block from the
 * Navigation menu in "navigationRef". Either way the links are in the HTML.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$provider = ($attributes['provider'] ?? 'ubermenu') === 'maxmegamenu' ? 'maxmegamenu' : 'ubermenu';
$menu = (int)($attributes['menu'] ?? 0);
$location = sanitize_key((string)($attributes['location'] ?? ''));
$html = '';
if ($provider === 'ubermenu' && shortcode_exists('ubermenu') && ($menu || $location !== '')) {
    $html = do_shortcode(sprintf('[ubermenu config_id="%s"%s%s]', sanitize_key((string)($attributes['config'] ?? 'main')) ?: 'main',
        $menu ? ' menu="' . $menu . '"' : '', $location !== '' ? ' theme_location="' . $location . '"' : ''));
} elseif ($provider === 'maxmegamenu' && shortcode_exists('maxmegamenu') && $location !== '') {
    $html = do_shortcode('[maxmegamenu location=' . $location . ']');
}
$class = 'swp-menu is-provider-' . $provider;
if (trim(wp_strip_all_tags((string)$html)) === '') {
    $ref = (int)($attributes['navigationRef'] ?? 0);
    if (!$ref || get_post_type($ref) !== 'wp_navigation') {
        return;
    }
    $html = render_block(['blockName' => 'core/navigation', 'attrs' => ['ref' => $ref, 'overlayMenu' => 'mobile'], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);
    $class = 'swp-menu is-fallback';
}
printf('<div %s>%s</div>', get_block_wrapper_attributes(['class' => $class]), $html); // phpcs:ignore WordPress.Security.EscapeOutput -- menu markup from the menu plugin or core
