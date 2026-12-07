<?php
/** Базовое SEO средствами темы: title, description, Open Graph, hreflang. Если стоит Yoast/RankMath — тема не вмешивается. */
defined('ABSPATH') || exit;

function vz_seo_external() {
	return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION');
}

add_filter('pre_get_document_title', function ($t) {
	if (vz_seo_external() || !is_front_page()) return $t;
	return vz_o('seo_title') ?: $t;
});

add_action('wp_head', function () {
	if (is_404() || is_search()) return;

	// hreflang
	foreach (['ru' => 'ru', 'uz' => 'uz'] as $code => $l) {
		printf('<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr($code), esc_url(vz_switch_url($l)));
	}
	printf('<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url(vz_switch_url('ru')));

	if (vz_seo_external()) return;

	$title = wp_get_document_title();
	$desc = '';
	$img = '';
	if (is_front_page()) {
		$desc = vz_o('seo_description');
		$img = vz_img(function_exists('get_field') ? get_field('og_image', 'option') : '', 'large');
	} elseif (is_singular()) {
		$desc = wp_strip_all_tags(get_the_excerpt(get_queried_object_id()));
		$img = get_the_post_thumbnail_url(get_queried_object_id(), 'large') ?: '';
	}
	$desc = wp_trim_words((string) $desc, 30, '…');
	$url = vz_is_uz() ? vz_switch_url('uz') : vz_switch_url('ru');

	if ($desc) printf('<meta name="description" content="%s">' . "\n", esc_attr($desc));
	printf('<meta property="og:type" content="%s">' . "\n", is_singular() && !is_front_page() ? 'article' : 'website');
	printf('<meta property="og:title" content="%s">' . "\n", esc_attr($title));
	if ($desc) printf('<meta property="og:description" content="%s">' . "\n", esc_attr($desc));
	printf('<meta property="og:url" content="%s">' . "\n", esc_url($url));
	printf('<meta property="og:locale" content="%s">' . "\n", vz_is_uz() ? 'uz_UZ' : 'ru_RU');
	if ($img) printf('<meta property="og:image" content="%s">' . "\n", esc_url($img));
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}, 5);
