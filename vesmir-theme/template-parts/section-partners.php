<?php defined('ABSPATH') || exit;
$items = [];
$gal = function_exists('get_field') ? get_field('partners_logos', vz_front_id()) : [];
if (is_array($gal) && $gal) {
	foreach ($gal as $im) {
		$cap = is_array($im) ? trim((string) ($im['caption'] ?? '')) : '';
		$items[] = ['logo' => $im, 'name' => is_array($im) ? ($im['title'] ?? '') : '', 'url' => preg_match('~^https?://~', $cap) ? $cap : ''];
	}
} else {
	$items = vz_f('partners');
}
if (!$items) return;
?>
<section class="section section--tight" id="partners">
	<div class="container">
		<h2 class="section__title"><?php echo esc_html(vz_f('partners_title')); ?></h2>
		<ul class="partners">
			<?php foreach ($items as $p) :
				$logo = !empty($p['logo']) ? vz_img($p['logo'], 'medium') : '';
				$name = vz_row($p, 'name');
				$tag = !empty($p['url']) ? 'a' : 'span';
			?>
				<li>
					<<?php echo $tag; ?> class="partner"<?php if ($tag === 'a') : ?> href="<?php echo esc_url($p['url']); ?>" target="_blank" rel="noopener"<?php endif; ?>>
						<?php if ($logo) : ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr($name); ?>" loading="lazy"><?php else : ?><span class="partner__name"><?php echo esc_html($name); ?></span><?php endif; ?>
					</<?php echo $tag; ?>>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
