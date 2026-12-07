<?php defined('ABSPATH') || exit;
$items = function_exists('get_field') ? vz_f('mission_items') : [];
if (!$items) return;
?>
<section class="section" id="mission">
	<div class="container">
		<h2 class="section__title"><?php echo esc_html(vz_f('mission_title')); ?></h2>
		<div class="mission">
			<?php foreach ($items as $i => $m) : ?>
				<article class="mission__card<?php echo $i % 2 === 0 ? ' is-dark' : ''; ?>">
					<span class="mission__label"><?php echo esc_html(vz_row($m, 'label')); ?></span>
					<p><?php echo esc_html(vz_row($m, 'text')); ?></p>
				</article>
			<?php endforeach; ?>
		</div>
	</div>
</section>
