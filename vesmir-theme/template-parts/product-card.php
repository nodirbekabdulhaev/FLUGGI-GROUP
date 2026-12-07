<?php defined('ABSPATH') || exit;
$id = get_the_ID();
$img = vz_product_image($id);
$price = function_exists('get_field') ? get_field('p_price', $id) : '';
?>
<article class="product">
	<a class="product__img" href="<?php the_permalink(); ?>">
		<?php if ($img) : ?><img src="<?php echo esc_url($img); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy"><?php endif; ?>
	</a>
	<div class="product__body">
		<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
		<p><?php echo esc_html(wp_trim_words(vz_product_short($id), 18)); ?></p>
		<div class="product__foot">
			<?php if ($price) : ?><strong class="product__price"><?php echo esc_html($price); ?></strong><?php endif; ?>
			<a class="card__link" href="<?php the_permalink(); ?>">Подробнее →</a>
		</div>
	</div>
</article>
