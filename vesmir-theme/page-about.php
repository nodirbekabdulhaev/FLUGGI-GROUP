<?php
/**
 * Template Name: О нас
 * Страница «О нас»: о компании, миссия, цели и ценности, контакты.
 */
defined('ABSPATH') || exit;
get_header();
?>
<?php
foreach (['about', 'mission', 'contact'] as $section) {
	if ($section === 'mission' || vz_show('show_' . $section)) get_template_part('template-parts/section', $section);
}
get_footer();
