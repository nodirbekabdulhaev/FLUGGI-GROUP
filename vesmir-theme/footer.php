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
<?php
$fl = (string) vz_o('float_show');
if ($fl !== 'off' && ($fl === 'all' || is_front_page())) :
	$wa = preg_replace('/\D/', '', (string) vz_o('float_wa'));
	$tg = ltrim(trim((string) vz_o('float_tg')), '@');
	if ($wa || $tg) : ?>
<div class="float-msg">
	<?php if ($tg) : ?><a class="float-msg__btn float-msg__btn--tg" href="<?php echo esc_url('https://t.me/' . $tg); ?>" target="_blank" rel="noopener" aria-label="Telegram"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M21.9 4.3 18.7 19.4c-.2 1-.8 1.2-1.6.8l-4.6-3.4-2.2 2.2c-.3.3-.5.5-1 .5l.3-4.8 8.7-7.9c.4-.3-.1-.5-.6-.2L6.9 13 2.3 11.6c-1-.3-1-1 .2-1.5L20.4 3.2c.8-.3 1.6.2 1.5 1.1z"/></svg></a><?php endif; ?>
	<?php if ($wa) : ?><a class="float-msg__btn float-msg__btn--wa" href="<?php echo esc_url('https://wa.me/' . $wa); ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg></a><?php endif; ?>
</div>
<?php endif; endif; ?>
<?php wp_footer(); ?>
</body>
</html>
