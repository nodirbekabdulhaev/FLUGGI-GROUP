<?php defined('ABSPATH') || exit;
$phone = vz_o('phone'); $email = vz_o('email');
?>
<span id="sorov" class="anchor"></span>
<section class="section contact" id="contacts">
	<div class="container contact__in">
		<div class="contact__info">
			<h2><?php echo esc_html(vz_f('contact_title')); ?></h2>
			<h3><?php echo esc_html(vz_f('contact_address_label')); ?></h3>
			<p><a href="<?php echo esc_url(vz_o('map_url')); ?>" target="_blank" rel="noopener"><?php echo esc_html(vz_o('address')); ?></a></p>
			<h3><?php echo esc_html(vz_f('contact_phone_label')); ?></h3>
			<p>
				<a href="<?php echo esc_attr(vz_tel($phone)); ?>"><?php echo esc_html($phone); ?></a><br>
				<a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>
			</p>
		</div>

		<form class="form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<h3><?php echo esc_html(vz_f('form_title')); ?></h3>
			<?php vz_form_notice(); ?>
			<input type="hidden" name="action" value="vz_lead">
			<input type="hidden" name="lang" value="<?php echo esc_attr(vz_lang()); ?>">
			<input class="hp" type="text" name="vz_website" tabindex="-1" autocomplete="off" aria-hidden="true">
			<input type="text" name="name" placeholder="* <?php echo esc_attr(vz_f('form_ph_name')); ?>" aria-label="<?php echo esc_attr(vz_t('Имя')); ?>" autocomplete="name" required>
			<div class="form__row">
				<input type="tel" name="phone" placeholder="* <?php echo esc_attr(vz_f('form_ph_phone')); ?>" aria-label="<?php echo esc_attr(vz_t('Телефон')); ?>" autocomplete="tel" required>
				<input type="email" name="email" placeholder="<?php echo esc_attr(vz_f('form_ph_email')); ?>" aria-label="Email" autocomplete="email">
			</div>
			<textarea name="message" rows="4" placeholder="<?php echo esc_attr(vz_f('form_ph_msg')); ?>" aria-label="<?php echo esc_attr(vz_t('Сообщение')); ?>"></textarea>
			<button class="btn btn--block" type="submit"><?php echo esc_html(vz_f('form_btn')); ?></button>
		</form>
	</div>
</section>
