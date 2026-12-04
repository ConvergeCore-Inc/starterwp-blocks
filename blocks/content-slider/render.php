<?php
/**
 * Content slider front end.
 *
 * Each slide: { id, url, alt, title, titleTag, text, link, linkTarget, textColor, position }.
 *
 * @var array $attributes
 */

defined('ABSPATH') || exit;

$slides = array_values(array_filter((array)($attributes['slides'] ?? []), static fn($s) => is_array($s) && (!empty($s['url']) || !empty($s['id']))));
if (!$slides) {
    return;
}
$height = max(150, (int)($attributes['height'] ?? 600));
$overlay = max(0, min(100, (int)($attributes['overlayOpacity'] ?? 0)));
$count = count($slides);
$id = wp_unique_id('swp-slider-');

$wrapper = get_block_wrapper_attributes([
    'class' => 'swp-slider swp-slider--' . (($attributes['transition'] ?? 'slide') === 'fade' ? 'fade' : 'slide'),
    'id' => $id,
    'role' => 'region',
    'aria-roledescription' => 'carousel',
    'aria-label' => __('Slideshow', 'starterwp-blocks'),
    'style' => sprintf('--swp-slider-height:%dpx;--swp-slider-speed:%sms;--swp-slider-overlay:%s;', $height, (int)round(1000 * (float)($attributes['speed'] ?? 0.5)), $overlay / 100),
    'data-autoplay' => !empty($attributes['autoplay']) && $count > 1 ? '1' : '0',
    'data-delay' => (string)max(1, (float)($attributes['delay'] ?? 5)),
    'data-loop' => !empty($attributes['loop']) ? '1' : '0',
]);
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<div class="swp-slider__track" aria-live="off">
		<?php foreach ($slides as $i => $s) :
		    $img = '';
		    if (!empty($s['id']) && wp_attachment_is_image((int)$s['id'])) {
		        $img = wp_get_attachment_image((int)$s['id'], 'full', false, [
		            'class' => 'swp-slider__image',
		            'alt' => (string)($s['alt'] ?? ''),
		            'loading' => $i === 0 ? 'eager' : 'lazy',
		            'fetchpriority' => $i === 0 ? 'high' : 'auto',
		            'sizes' => '100vw',
		        ]);
		    }
		    if ($img === '' && !empty($s['url'])) {
		        $img = sprintf('<img class="swp-slider__image" src="%s" alt="%s" loading="%s" />', esc_url($s['url']), esc_attr((string)($s['alt'] ?? '')), $i === 0 ? 'eager' : 'lazy');
		    }
		    $tag = in_array($s['titleTag'] ?? 'h2', ['h1', 'h2', 'h3', 'h4', 'p'], true) ? ($s['titleTag'] ?? 'h2') : 'h2';
		    $color = !empty($s['textColor']) ? sprintf(' style="color:%s"', esc_attr($s['textColor'])) : '';
		    $pos = in_array($s['position'] ?? 'left', ['left', 'center', 'right'], true) ? $s['position'] : 'left';
		    $hasText = trim((string)($s['title'] ?? '')) !== '' || trim((string)($s['text'] ?? '')) !== '';
		    $link = trim((string)($s['link'] ?? ''));
		    ?>
			<div class="swp-slider__slide<?php echo $i === 0 ? ' is-active' : ''; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo esc_attr(sprintf(__('%1$d of %2$d', 'starterwp-blocks'), $i + 1, $count)); ?>"<?php echo $i === 0 ? '' : ' aria-hidden="true"'; ?>>
				<?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="swp-slider__overlay" aria-hidden="true"></span>
				<?php if ($link !== '') : ?>
					<a class="swp-slider__link" href="<?php echo esc_url($link); ?>"<?php echo !empty($s['linkTarget']) ? ' target="_blank" rel="noopener"' : ''; ?><?php echo $i === 0 ? '' : ' tabindex="-1"'; ?>><span class="screen-reader-text"><?php echo esc_html(wp_strip_all_tags((string)($s['title'] ?? '')) ?: ($s['label'] ?? __('Learn more', 'starterwp-blocks'))); ?></span></a>
				<?php endif; ?>
				<?php if ($hasText) : ?>
					<div class="swp-slider__content swp-slider__content--<?php echo esc_attr($pos); ?>"<?php echo $color; ?>>
						<?php if (trim((string)($s['title'] ?? '')) !== '') : ?>
							<<?php echo $tag; ?> class="swp-slider__title"<?php echo $color; ?>><?php echo wp_kses_post($s['title']); ?></<?php echo $tag; ?>>
						<?php endif; ?>
						<?php if (trim((string)($s['text'] ?? '')) !== '') : ?>
							<div class="swp-slider__text"><?php echo wp_kses_post(wpautop($s['text'])); ?></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ($count > 1 && !empty($attributes['arrows'])) : ?>
		<button type="button" class="swp-slider__arrow swp-slider__arrow--prev" aria-controls="<?php echo esc_attr($id); ?>" aria-label="<?php esc_attr_e('Previous slide', 'starterwp-blocks'); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15.5 4.5 8 12l7.5 7.5" fill="none" stroke="currentColor" stroke-width="2.5"/></svg></button>
		<button type="button" class="swp-slider__arrow swp-slider__arrow--next" aria-controls="<?php echo esc_attr($id); ?>" aria-label="<?php esc_attr_e('Next slide', 'starterwp-blocks'); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m8.5 4.5 7.5 7.5-7.5 7.5" fill="none" stroke="currentColor" stroke-width="2.5"/></svg></button>
	<?php endif; ?>
	<?php if ($count > 1 && !empty($attributes['dots'])) : ?>
		<div class="swp-slider__dots">
			<?php for ($i = 0; $i < $count; $i++) : ?>
				<button type="button" class="swp-slider__dot<?php echo $i === 0 ? ' is-active' : ''; ?>" aria-label="<?php echo esc_attr(sprintf(__('Go to slide %d', 'starterwp-blocks'), $i + 1)); ?>"<?php echo $i === 0 ? ' aria-current="true"' : ''; ?>></button>
			<?php endfor; ?>
		</div>
	<?php endif; ?>
</div>
