<?php
defined('ABSPATH') || exit;
get_header();

$groups = [
	'product_cat'    => ['product_cat', 'Категория'],
	'season'         => ['product_season', 'Сезон'],
	'age'            => ['product_age', 'Возраст'],
	'gender'         => ['product_gender', 'Пол'],
];
$active = false;
foreach (array_keys($groups) as $qv) if (!empty($_GET[$qv]) || get_query_var($qv)) $active = true;
?>
<section class="section page">
	<div class="container">
		<h1 class="section__title"><?php echo esc_html(vz_f('catalog_title')); ?></h1>

		<div class="filters">
			<?php foreach ($groups as $qv => [$tax, $label]) :
				$terms = get_terms(['taxonomy' => $tax, 'hide_empty' => true]);
				if (!$terms || is_wp_error($terms)) continue;
				$cur = sanitize_title(wp_unslash($_GET[$qv] ?? ''));
			?>
				<div class="filters__row">
					<span class="filters__label"><?php echo esc_html(vz_t($label)); ?></span>
					<div class="chips">
						<a class="chip<?php echo $cur === '' ? ' is-active' : ''; ?>" href="<?php echo esc_url(vz_filter_url($qv, '')); ?>"><?php echo esc_html(vz_t('Все')); ?></a>
						<?php foreach ($terms as $t) : ?>
							<a class="chip<?php echo $cur === $t->slug ? ' is-active' : ''; ?>" href="<?php echo esc_url(vz_filter_url($qv, $t->slug)); ?>"><?php echo esc_html(vz_term_name($t)); ?></a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
			<?php if ($active) : ?>
				<a class="filters__reset" href="<?php echo esc_url(get_post_type_archive_link('product')); ?>">× <?php echo esc_html(vz_t('Сбросить фильтры')); ?></a>
			<?php endif; ?>
		</div>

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
