<?php
/**
 * Template Name: О нас
 * Страница «О нас»: о компании, миссия, цели и ценности, контакты.
 */
defined('ABSPATH') || exit;
get_header();
$title = get_the_title(get_queried_object_id());
?>
<section class="page-head">
	<div class="container">
		<h1 class="section__title"><?php echo esc_html(vz_lang() === 'ru' ? $title : vz_t($title)); ?></h1>
	</div>
</section>
<?php
foreach (['about', 'mission', 'contact'] as $section) {
	if ($section === 'mission' || vz_show('show_' . $section)) get_template_part('template-parts/section', $section);
}
get_footer();
