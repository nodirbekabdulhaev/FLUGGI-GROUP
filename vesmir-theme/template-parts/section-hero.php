<?php defined('ABSPATH') || exit;
$file = vz_file(vz_f('hero_file'));
$btn = vz_f('hero_btn_text');
?>
<section class="hero">
	<div class="container hero__in">
		<div class="hero__text">
			<h1><?php echo esc_html(vz_f('hero_title')); ?></h1>
			<div class="prose"><?php echo wp_kses_post(vz_f('hero_text')); ?></div>
			<div class="hero__actions">
				<?php if ($file) : ?>
					<a class="btn" href="<?php echo esc_url($file); ?>" target="_blank" rel="noopener"><?php echo esc_html(vz_f('hero_file_text')); ?></a>
				<?php endif; ?>
				<?php if ($btn) : ?>
					<a class="btn btn--ghost" href="<?php echo esc_url(vz_f('hero_btn_url')); ?>"><?php echo esc_html($btn); ?></a>
				<?php endif; ?>
			</div>
			<?php if ($stats = vz_f('hero_stats')) : ?>
				<dl class="stats">
					<?php foreach ($stats as $s) : ?>
						<div><dt><?php echo esc_html(vz_row($s, 'value')); ?></dt><dd><?php echo esc_html(vz_row($s, 'label')); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>
		<?php if ($vid = vz_hero_video()) : ?>
			<div class="hero__media hero__media--video">
				<video autoplay muted loop playsinline preload="metadata" aria-hidden="true" tabindex="-1"
					poster="<?php echo esc_url($vid['poster_desktop']); ?>"
					data-desktop="<?php echo esc_url($vid['desktop']); ?>" data-mobile="<?php echo esc_url($vid['mobile']); ?>"
					data-poster-desktop="<?php echo esc_url($vid['poster_desktop']); ?>" data-poster-mobile="<?php echo esc_url($vid['poster_mobile']); ?>"></video>
			</div>
		<?php elseif ($img = vz_img(vz_f('hero_image'), 'large')) : ?>
			<div class="hero__media"><img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr(vz_f('hero_title')); ?>" fetchpriority="high"></div>
		<?php endif; ?>
	</div>
</section>
