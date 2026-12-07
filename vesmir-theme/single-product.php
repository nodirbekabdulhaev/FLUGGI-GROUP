<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) : the_post();
	$id = get_the_ID();
	$gal = function_exists('get_field') ? get_field('p_gallery', $id) : [];
	if (empty($gal) && has_post_thumbnail()) $gal = [get_post_thumbnail_id()];
	$f = function ($k) use ($id) { return vz_fl($k, $id); };
	$facts = array_filter([
		vz_t('Цена') => $f('p_price'), vz_t('Минимальный заказ') => $f('p_min'), vz_t('Возраст') => $f('p_age'),
		vz_t('Состав') => $f('p_fabric'), vz_t('Размеры') => $f('p_sizes'),
	]);
	foreach ((array) $f('p_specs') as $sp) {
		if (!empty($sp['name'])) $facts[vz_row($sp, 'name')] = vz_row($sp, 'value');
	}
	$btn = $f('p_btn') ?: vz_f('product_btn');
?>
<article class="section page product-page">
	<div class="container">
		<p class="crumbs"><a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html(vz_t('Главная')); ?></a> / <a href="<?php echo esc_url(get_post_type_archive_link('product')); ?>"><?php echo esc_html(vz_f('catalog_title')); ?></a></p>
		<div class="pp">
			<div class="pp__gallery">
				<?php if ($gal) : ?>
					<a class="pp__main gallery__item" href="<?php echo esc_url(vz_img_full($gal[0])); ?>"><img src="<?php echo esc_url(vz_img($gal[0], 'large')); ?>" alt="<?php the_title_attribute(); ?>"></a>
					<?php if (count($gal) > 1) : ?>
						<div class="pp__thumbs">
							<?php foreach (array_slice($gal, 1) as $g) : ?>
								<a class="gallery__item" href="<?php echo esc_url(vz_img_full($g)); ?>"><img src="<?php echo esc_url(vz_img($g, 'medium')); ?>" alt="" loading="lazy"></a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<div class="pp__info">
				<h1><?php the_title(); ?></h1>
				<?php if ($cats = get_the_terms($id, 'product_cat')) : if (!is_wp_error($cats)) : ?>
					<p class="post__cat"><?php echo esc_html(vz_term_name($cats[0])); ?></p>
				<?php endif; endif; ?>
				<?php if ($facts) : ?>
					<dl class="facts">
						<?php foreach ($facts as $k => $v) : ?>
							<div><dt><?php echo esc_html($k); ?></dt><dd><?php echo esc_html($v); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
				<button class="btn" type="button" data-popup="lead" data-product="<?php the_title_attribute(); ?>"><?php echo esc_html($btn); ?></button>
			</div>
		</div>
		<?php if (get_the_content()) : ?><div class="prose pp__desc"><?php the_content(); ?></div><?php endif; ?>
	</div>
</article>
<?php endwhile; get_footer();
