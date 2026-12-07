<?php
defined('ABSPATH') || exit;
$logo  = function_exists('get_field') ? get_field('logo_light', 'option') : null;
$phone = vz_o('phone');
$email = vz_o('email');
?>
</main>

<footer class="footer">
	<div class="footer__panel">
		<div class="container">
			<div class="footer__top">
				<a class="logo logo--light" href="<?php echo esc_url(home_url('/')); ?>">
					<?php if ($logo) : ?>
						<img src="<?php echo esc_url(vz_img($logo, 'medium')); ?>" alt="<?php echo esc_attr(vz_o('brand_name')); ?>" height="36">
					<?php else : ?>
						<span class="logo__text"><?php echo esc_html(vz_o('brand_name')); ?></span>
					<?php endif; ?>
				</a>
				<nav aria-label="<?php echo esc_attr(vz_t('Меню в футере')); ?>"><?php vz_menu('footer', 'footer__menu'); ?></nav>
				<div class="lang lang--light">
					<?php foreach (VZ_LANGS as $l) : if ($l === vz_lang()) continue; ?>
						<a href="<?php echo esc_url(vz_switch_url($l)); ?>" hreflang="<?php echo esc_attr($l); ?>" lang="<?php echo esc_attr($l); ?>"><?php echo esc_html(strtoupper($l)); ?></a>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="footer__grid">
				<div class="footer__contacts">
					<span class="pill"><?php echo esc_html(vz_f('contact_title')); ?></span>
					<ul>
						<?php if ($email) : ?><li><a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></li><?php endif; ?>
						<?php if ($phone) : ?><li><a href="<?php echo esc_attr(vz_tel($phone)); ?>"><?php echo esc_html($phone); ?></a></li><?php endif; ?>
						<?php if ($a = vz_o('address')) : ?><li><a href="<?php echo esc_url(vz_o('map_url')); ?>" target="_blank" rel="noopener"><?php echo esc_html($a); ?> →</a></li><?php endif; ?>
					</ul>
					<?php if ($s = vz_o('socials')) : ?>
						<ul class="socials">
							<?php foreach ($s as $item) : if (empty($item['name'])) continue; ?>
								<li><a href="<?php echo esc_url($item['url'] ?? '#'); ?>" target="_blank" rel="noopener"><?php echo esc_html($item['name']); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>

				<form class="subscribe" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<input type="hidden" name="action" value="vz_lead">
					<input type="hidden" name="lang" value="<?php echo esc_attr(vz_lang()); ?>">
					<input type="hidden" name="vz_type" value="subscribe">
					<input class="hp" type="text" name="vz_website" tabindex="-1" autocomplete="off" aria-hidden="true">
					<label class="sr" for="sub-email">Email</label>
					<input id="sub-email" type="email" name="email" placeholder="Email" required>
					<button class="btn btn--accent" type="submit"><?php echo esc_html(vz_o('subscribe_title')); ?></button>
				</form>
			</div>

			<div class="footer__bottom">
				<p><?php echo esc_html(vz_o('copyright')); ?></p>
				<p><a href="<?php echo esc_url(vz_o('dev_url')); ?>" target="_blank" rel="noopener"><?php echo esc_html(vz_o('dev_text')); ?></a></p>
			</div>
		</div>
	</div>
</footer>

<div class="modal" id="lead-modal" role="dialog" aria-modal="true" aria-labelledby="lead-title" hidden>
	<div class="modal__box">
		<button class="modal__close" type="button" aria-label="<?php echo esc_attr(vz_t('Закрыть')); ?>" data-close>×</button>
		<h3 id="lead-title"><?php echo esc_html(vz_f('popup_title')); ?></h3>
		<p class="modal__product" hidden></p>
		<p><?php echo esc_html(vz_f('popup_text')); ?></p>
		<form class="form form--modal" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="vz_lead">
			<input type="hidden" name="lang" value="<?php echo esc_attr(vz_lang()); ?>">
			<input type="hidden" name="product" value="">
			<input type="hidden" name="page_url" value="">
			<input class="hp" type="text" name="vz_website" tabindex="-1" autocomplete="off" aria-hidden="true">
			<input type="text" name="name" placeholder="* <?php echo esc_attr(vz_f('form_ph_name')); ?>" autocomplete="name" required>
			<input type="tel" name="phone" placeholder="* <?php echo esc_attr(vz_f('form_ph_phone')); ?>" autocomplete="tel" required>
			<textarea name="message" rows="3" placeholder="<?php echo esc_attr(vz_f('form_ph_msg')); ?>"></textarea>
			<p class="notice" hidden></p>
			<button class="btn btn--block" type="submit"><?php echo esc_html(vz_f('form_btn')); ?></button>
		</form>
	</div>
</div>
<div class="lightbox" hidden><button class="lightbox__close" aria-label="<?php echo esc_attr(vz_t('Закрыть')); ?>">×</button><img alt=""></div>
<?php wp_footer(); ?>
</body>
</html>
