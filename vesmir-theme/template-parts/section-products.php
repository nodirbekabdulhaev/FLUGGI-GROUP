<?php defined('ABSPATH') || exit;
$q = new WP_Query(['post_type' => 'product', 'posts_per_page' => (int) vz_f('products_count') ?: 8, 'orderby' => ['menu_order' => 'ASC', 'date' => 'DESC']]);
$archive = get_post_type_archive_link('product');
?>
<section class="section" id="products">
	<div class="container">
		<h2 class="section__title"><?php echo esc_html(vz_f('products_title')); ?></h2>
		<?php if ($q->have_posts()) : ?>
			<div class="slider" data-slider>
				<button class="slider__btn slider__btn--prev" type="button" aria-label="<?php echo esc_attr(vz_t('Назад')); ?>">‹</button>
				<div class="slider__track">
					<?php while ($q->have_posts()) : $q->the_post(); get_template_part('template-parts/product-card'); endwhile; wp_reset_postdata(); ?>
				</div>
				<button class="slider__btn slider__btn--next" type="button" aria-label="<?php echo esc_attr(vz_t('Вперёд')); ?>">›</button>
			</div>
			<p class="section__more"><a class="btn" href="<?php echo esc_url($archive); ?>"><?php echo esc_html(vz_f('products_all')); ?></a></p>
		<?php elseif (current_user_can('edit_posts')) : ?>
			<p class="notice notice--ok"><?php echo esc_html(vz_t('Добавьте товары в разделе «Продукция» в админке.')); ?></p>
		<?php endif; ?>
	</div>
</section>
