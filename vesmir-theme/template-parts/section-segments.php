<?php defined('ABSPATH') || exit; ?>
<section class="section" id="segment">
	<div class="container">
		<h2 class="section__title"><?php echo esc_html(vz_f('segments_title')); ?></h2>
		<div class="slider slider--cards" data-slider data-dots>
			<button class="slider__btn slider__btn--prev" type="button" aria-label="<?php echo esc_attr(vz_t('Назад')); ?>">‹</button>
			<div class="slider__track">
				<?php foreach ((array) vz_f('segments') as $n => $c) : ?>
					<article class="seg<?php echo $n % 2 === 0 ? ' is-dark' : ''; ?>">
						<h3><?php echo esc_html(vz_row($c, 'title')); ?></h3>
						<p><?php echo esc_html(vz_row($c, 'text')); ?></p>
						<a class="btn" href="<?php echo esc_url($c['btn_url'] ?? '#sorov'); ?>"><?php echo esc_html(vz_f('segments_btn_text')); ?></a>
					</article>
				<?php endforeach; ?>
			</div>
			<button class="slider__btn slider__btn--next" type="button" aria-label="<?php echo esc_attr(vz_t('Вперёд')); ?>">›</button>
			<div class="slider__dots" aria-hidden="true"></div>
		</div>
	</div>
</section>
