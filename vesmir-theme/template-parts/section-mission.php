<?php defined('ABSPATH') || exit;
$items = vz_a('mission_items');
$values = vz_a('values');
if (!$items && !$values) return;
?>
<section class="section" id="mission">
	<div class="container">
		<h2 class="section__title"><?php echo esc_html(vz_a('mission_title')); ?></h2>
		<?php if ($items) : ?>
			<div class="mission">
				<?php foreach ($items as $i => $m) : ?>
					<article class="mission__card<?php echo $i === 0 ? ' is-dark' : ''; ?>">
						<span class="mission__icon"><?php echo vz_icon($m['icon'] ?? 'star'); // phpcs:ignore ?></span>
						<span class="mission__label"><?php echo esc_html(vz_row($m, 'label')); ?></span>
						<p><?php echo esc_html(vz_row($m, 'text')); ?></p>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ($values) : ?>
			<div class="values">
				<span class="mission__label"><?php echo esc_html(vz_a('values_label')); ?></span>
				<div class="values__grid">
					<?php foreach ($values as $v) : ?>
						<div class="value">
							<span class="value__icon"><?php echo vz_icon($v['icon'] ?? 'star'); // phpcs:ignore ?></span>
							<div><h3><?php echo esc_html(vz_row($v, 'title')); ?></h3><p><?php echo esc_html(vz_row($v, 'text')); ?></p></div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</section>
