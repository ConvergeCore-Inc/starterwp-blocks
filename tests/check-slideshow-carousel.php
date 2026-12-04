<?php
/**
 * Checks two things Beaver Builder can do that have no core block: a row with a slideshow as its background
 * (with the Ken Burns zoom), and testimonials shown as a slider.
 *
 *   wp eval-file tests/check-slideshow-carousel.php <output-dir>
 *   node tests/validate-blocks.cjs --wp=/path/to/wordpress <output-dir>
 *
 * Creates two images and one page and removes them at the end. Beaver Builder does not need to be active.
 */

defined('ABSPATH') || exit;

$out = rtrim($args[0] ?? '', '/');
if ($out === '' || !wp_mkdir_p($out)) {
    WP_CLI::error('Usage: wp eval-file tests/check-slideshow-carousel.php <output-dir>');
}
$images = [];
foreach (['one', 'two'] as $name) {
    $upload = wp_upload_bits('swp-slideshow-test-' . $name . '.gif', null, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
    $images[] = wp_insert_attachment(['post_mime_type' => 'image/gif', 'post_title' => $name, 'post_status' => 'inherit'], $upload['file']);
}
$nodes = [];
$add = static function (string $type, ?string $parent, int $position, array $settings) use (&$nodes): string {
    $id = 'n' . count($nodes) . wp_rand();
    $nodes[$id] = (object)['node' => $id, 'type' => $type, 'parent' => $parent, 'position' => $position, 'settings' => (object)$settings];
    return $id;
};
$row = $add('row', null, 0, ['width' => 'full', 'full_height' => 'custom', 'min_height' => '500', 'min_height_unit' => 'px', 'bg_type' => 'slideshow', 'ss_source' => 'wordpress',
    'ss_photos' => $images, 'ss_speed' => '5', 'ss_transition' => 'kenBurns', 'ss_transitionDuration' => '2', 'ss_randomize' => 'true', 'bg_overlay_type' => 'color', 'bg_overlay_color' => 'rgba(0,0,0,0.6)']);
$column = $add('column', $add('column-group', $row, 0, []), 0, ['size' => 100]);
$add('module', $column, 0, ['type' => 'heading', 'heading' => 'Over the slideshow', 'tag' => 'h1']);
$row = $add('row', null, 1, ['bg_type' => 'slideshow', 'ss_source' => 'wordpress', 'ss_photos' => $images, 'ss_transition' => 'blinds']);
$column = $add('column', $add('column-group', $row, 0, []), 0, ['size' => 100]);
$add('module', $column, 0, ['type' => 'adv-testimonials', 'tetimonial_layout' => 'slider', 'testimonial_image_position' => 'top', 'auto_play' => '1', 'auto_hover' => '1', 'pause' => '8',
    'transition' => 'fade', 'speed' => '1', 'navigation' => 'compact-wide', 'testimonials' => [
        (object)['testimonial_author' => 'Ann Author', 'testimonial_designation' => 'Chief', 'testimonial' => '<p>First testimonial</p>'],
        (object)['testimonial_author' => 'Bob Author', 'testimonial_designation' => '', 'testimonial' => '<p>Second testimonial</p>'],
    ]]);
$add('module', $column, 1, ['type' => 'testimonials', 'heading' => 'What people say', 'layout' => 'compact', 'auto_play' => '0', 'pause' => '4', 'transition' => 'slide', 'speed' => '0.5', 'arrows' => '1',
    'testimonials' => [(object)['testimonial' => '<p>Quote one</p>'], (object)['testimonial' => '<p>Quote two</p>']]]);
$add('module', $column, 2, ['type' => 'adv-testimonials', 'tetimonial_layout' => 'slider', 'testimonials' => [(object)['testimonial_author' => 'Only One', 'testimonial' => '<p>A single testimonial</p>']]]);
// Incomplete data, as a damaged copy of a site can have: a row with nothing in it, and a module whose column is gone.
$emptyRow = $add('row', null, 2, []);
$add('module', 'missing-column', 0, ['type' => 'heading', 'heading' => 'Stranded heading']);
$page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'SWP slideshow test', 'post_content' => '']);
update_post_meta($page, '_fl_builder_data', $nodes);
$before = md5(serialize(get_post_meta($page, '_fl_builder_data', true)));

$result = (new SWP_BB_Converter())->convert_post($page);
$markup = (string)$result['markup'];
file_put_contents($out . '/slideshow-carousel.html', $markup);
$rendered = do_blocks($markup);
$ejected = (new SWP_Eject())->convert_content($markup);
file_put_contents($out . '/slideshow-carousel-ejected.html', $ejected['content']);
$tree = json_decode(wp_json_encode((new SWP_Portable())->blocks($markup)), true);
$url = wp_get_attachment_url($images[0]);

$checks = [
    'a slideshow row became the Slideshow Background block with its photos and settings' => strpos($markup, '<!-- wp:starterwp/slideshow {"images":[{"id":' . $images[0] . ',"url":' . wp_json_encode($url, JSON_UNESCAPED_SLASHES) . '},{"id":' . $images[1]) === 0
        && strpos($markup, '"effect":"zoom","seconds":5,"fadeSeconds":2,"random":true,"overlayColor":"#000000","overlayOpacity":60,"minHeight":"500px","align":"full"}') !== false,
    'the row\'s content sits inside it, in a Group' => (bool)preg_match('/wp:starterwp\/slideshow [^>]*-->\s*<!-- wp:group .*Over the slideshow.*<!-- \/wp:group -->\s*<!-- \/wp:starterwp\/slideshow -->/s', $markup),
    'a transition other than fade or Ken Burns fades, and says so' => substr_count($markup, '<!-- wp:starterwp/slideshow ') === 2 && count(preg_grep('/"blinds" transition; it now fades/', $result['report']['notes'])) === 1,
    'no background is reported as lost' => !preg_grep('/converted without it/', $result['report']['notes']),
    'an empty row and a module with no column are named in the notes, not dropped silently' => !$result['report']['unconverted'] && count(preg_grep('/row with nothing in it was left out \(Beaver Builder row ' . $emptyRow . '\)/', $result['report']['notes'])) === 1
        && count(preg_grep('/^1 items are not attached to any row \(heading\)/', $result['report']['notes'])) === 1 && strpos($markup, 'Stranded heading') === false,
    'it renders every image, the overlay and the content, with no script' => substr_count($rendered, '<img class="swp-slideshow__slide') === 4 && strpos($rendered, 'is-effect-zoom') !== false
        && strpos($rendered, '--swp-slideshow-seconds:5s;--swp-slideshow-fade:2s;min-height:500px') !== false && strpos($rendered, 'background-color:#000000;opacity:0.6') !== false
        && strpos($rendered, 'Over the slideshow') !== false && !preg_match('/<script\b/i', $rendered),
    'an Ultimate Addons testimonial slider became a Carousel with its settings' => strpos($markup, '<!-- wp:starterwp/carousel {"label":"Testimonials","effect":"fade","seconds":8,"moveSeconds":1,"arrows":true} -->') !== false,
    'with the name above the text when the module showed it on top' => (bool)preg_match('/>Ann Author<\/h3>.*?>Chief<\/p>.*?First testimonial/s', $markup),
    'a Beaver Builder testimonial slider became a Carousel of quotes, heading outside' => (bool)preg_match('/What people say<\/h3>\s*<!-- \/wp:heading -->\s*<!-- wp:starterwp\/carousel \{"label":"Testimonials","autoplay":false,"seconds":4,"dots":false,"arrows":true\} -->\s*<!-- wp:quote -->/', $markup),
    'a single testimonial is not a carousel' => substr_count($markup, '<!-- wp:starterwp/carousel ') === 2 && strpos($markup, 'A single testimonial') !== false,
    'every slide is in the page without JavaScript' => !array_filter(['First testimonial', 'Second testimonial', 'Bob Author', 'Quote one', 'Quote two'], static fn($t) => strpos($rendered, $t) === false)
        && strpos($rendered, 'aria-roledescription="carousel"') !== false && strpos($rendered, 'data-seconds="8"') !== false,
    'the export has the images and the slides' => ($tree[0]['name'] ?? '') === 'starterwp/slideshow' && count($tree[0]['attrs']['images'] ?? []) === 2 && !empty($tree[0]['children'])
        && strpos(wp_json_encode($tree), 'Second testimonial') !== false,
    'eject gives a Cover with the first image and Groups of slides' => strpos($ejected['content'], 'wp:starterwp/') === false && strpos($ejected['content'], '<!-- wp:cover {"url":' . wp_json_encode($url, JSON_UNESCAPED_SLASHES)) === 0
        && strpos($ejected['content'], 'Second testimonial') !== false && strpos($ejected['content'], 'Over the slideshow') !== false,
    'Beaver Builder\'s data is untouched' => md5(serialize(get_post_meta($page, '_fl_builder_data', true))) === $before,
];
wp_delete_post($page, true);
foreach ($images as $id) {
    wp_delete_attachment($id, true);
}
$failed = 0;
foreach ($checks as $label => $ok) {
    WP_CLI::log(($ok ? 'ok    ' : 'FAIL  ') . $label);
    $failed += $ok ? 0 : 1;
}
$failed ? WP_CLI::error($failed . ' checks failed.') : WP_CLI::success(count($checks) . ' checks passed.');
