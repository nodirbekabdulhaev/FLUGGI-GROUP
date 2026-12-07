<?php
defined('ABSPATH') || exit;
get_header();
$terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true]);
?>
<section class="section page">
	<div class="container">
		<h1 class="section__title"><?php echo is_tax() ? esc_html(vz_term_name(get_queried_object())) : esc_html(vz_f('catalog_title')); ?></h1>
		<?php if ($terms && !is_wp_error($terms)) : ?>
			<nav class="chips" aria-label="<?php echo esc_attr(vz_t('Категории')); ?>">
				<a class="chip<?php echo is_post_type_archive('product') ? ' is-active' : ''; ?>" href="<?php echo esc_url(get_post_type_archive_link('product')); ?>"><?php echo esc_html(vz_f('catalog_all')); ?></a>
				<?php foreach ($terms as $t) : ?>
					<a class="chip<?php echo is_tax('product_cat', $t->term_id) ? ' is-active' : ''; ?>" href="<?php echo esc_url(get_term_link($t)); ?>"><?php echo esc_html(vz_term_name($t)); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php if (have_posts()) : ?>
			<div class="products">
				<?php while (have_posts()) : the_post(); get_template_part('template-parts/product-card'); endwhile; ?>
			</div>
			<div class="pagination"><?php the_posts_pagination(['prev_text' => '←', 'next_text' => '→']); ?></div>
		<?php else : ?>
			<p><?php echo esc_html(vz_f('products_empty')); ?></p>
		<?php endif; ?>
	</div>
</section>
<?php get_footer();
