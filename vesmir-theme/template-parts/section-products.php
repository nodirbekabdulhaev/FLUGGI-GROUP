<?php defined('ABSPATH') || exit;
$q = new WP_Query(['post_type' => 'product', 'posts_per_page' => (int) vz_f('products_count') ?: 6, 'orderby' => ['menu_order' => 'ASC', 'date' => 'DESC']]);
if (!$q->have_posts()) return;
?>
<section class="section" id="products">
	<div class="container">
		<div class="section__head">
			<h2 class="section__title"><?php echo esc_html(vz_f('products_title')); ?></h2>
			<a class="btn btn--ghost btn--sm" href="<?php echo esc_url(get_post_type_archive_link('product')); ?>"><?php echo esc_html(vz_f('products_all')); ?></a>
		</div>
		<div class="products">
			<?php while ($q->have_posts()) : $q->the_post(); get_template_part('template-parts/product-card'); endwhile; wp_reset_postdata(); ?>
		</div>
	</div>
</section>
