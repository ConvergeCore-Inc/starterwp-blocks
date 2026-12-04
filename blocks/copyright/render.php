<?php
/**
 * Copyright line front end.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$text = strtr((string)($attributes['format'] ?? '© {year} {site}. All Rights Reserved.'), [
    '{year}' => wp_date('Y'),
    '{site}' => get_bloginfo('name'),
]);
printf('<p %s>%s</p>', get_block_wrapper_attributes(['class' => 'swp-copyright']), wp_kses_post($text)); // phpcs:ignore WordPress.Security.EscapeOutput
