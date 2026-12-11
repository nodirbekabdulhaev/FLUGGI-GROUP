<?php
defined('ABSPATH') || exit;

define('VZ_VERSION', '1.0.0');

require_once __DIR__ . '/inc/defaults.php';
require_once __DIR__ . '/inc/defaults-uz.php';
require_once __DIR__ . '/inc/defaults-en.php';
require_once __DIR__ . '/inc/i18n.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/acf-fields.php';
require_once __DIR__ . '/inc/products.php';
require_once __DIR__ . '/inc/leads.php';
require_once __DIR__ . '/inc/setup.php';
require_once __DIR__ . '/inc/seo.php';

add_action('after_setup_theme', function () {
	load_theme_textdomain('vesmir', get_template_directory() . '/languages');
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
	add_theme_support('custom-logo', ['height' => 60, 'width' => 220, 'flex-width' => true, 'flex-height' => true]);
	register_nav_menus([
		'primary' => 'Главное меню',
		'footer'  => 'Меню в футере',
	]);
});

add_action('wp_enqueue_scripts', function () {
	wp_enqueue_style('vz-fonts', 'https://fonts.googleapis.com/css2?family=Unbounded:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700&display=swap', [], null);
	wp_enqueue_style('vz-main', get_template_directory_uri() . '/assets/css/main.css', ['vz-fonts'], VZ_VERSION);
	wp_enqueue_script('vz-main', get_template_directory_uri() . '/assets/js/main.js', [], VZ_VERSION, ['in_footer' => true, 'strategy' => 'defer']);

	$old = ['#1f4fd8', '#ff8a4c', '#0f1b3d', '#159a45']; // прежняя палитра темы — подменяем новой
	$col = function ($k) use ($old) {
		$v = strtolower((string) vz_o($k));
		return in_array($v, $old, true) ? vz_defaults()[$k] : $v;
	};
	$css = sprintf(':root{--primary:%s;--accent:%s;--dark:%s}', esc_attr($col('color_primary')), esc_attr($col('color_accent')), esc_attr($col('color_dark')));
	wp_add_inline_style('vz-main', $css);
	wp_localize_script('vz-main', 'vzData', ['ajax' => admin_url('admin-ajax.php'), 'lang' => vz_lang(), 'net' => vz_t('Ошибка сети. Повторите позже.')]);
});

/* ---------- Скорость: меньше лишнего в <head>, шрифты не блокируют показ, постер видео грузится первым ---------- */
add_action('init', function () {
	remove_action('wp_head', 'print_emoji_detection_script', 7);
	remove_action('wp_print_styles', 'print_emoji_styles');
	remove_action('wp_head', 'rsd_link');
	remove_action('wp_head', 'wlwmanifest_link');
	remove_action('wp_head', 'wp_generator');
	remove_action('wp_head', 'wp_shortlink_wp_head', 10);
	remove_action('wp_head', 'rest_output_link_wp_head', 10);
	remove_action('wp_head', 'wp_oembed_add_discovery_links');
	remove_action('wp_head', 'feed_links_extra', 3);
});
add_action('wp_enqueue_scripts', function () {
	// Стили блоков редактора нужны только обычным текстовым страницам и записям
	if (is_front_page() || is_singular('product') || is_post_type_archive('product') || is_tax() || is_page_template('page-about.php')) {
		wp_dequeue_style('wp-block-library');
		wp_dequeue_style('wp-block-library-theme');
		wp_dequeue_style('classic-theme-styles');
		wp_dequeue_style('global-styles');
	}
}, 100);
add_action('wp_head', function () {
	echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n" . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
	if (is_front_page() && ($v = vz_hero_video())) {
		printf('<link rel="preload" as="image" href="%s" media="(max-width:900px)" fetchpriority="high">' . "\n", esc_url($v['poster_mobile']));
		printf('<link rel="preload" as="image" href="%s" media="(min-width:901px)" fetchpriority="high">' . "\n", esc_url($v['poster_desktop']));
	}
}, 1);
// Google Fonts подгружаются без блокировки первого показа страницы
add_filter('style_loader_tag', function ($tag, $handle) {
	if ($handle !== 'vz-fonts') return $tag;
	$async = str_replace("rel='stylesheet'", "rel='stylesheet' media='print' onload=\"this.media='all'\"", $tag);
	return $async . '<noscript>' . $tag . '</noscript>';
}, 10, 2);

/* ---------- Тема не зависит от Elementor и не пускает его стили/шаблоны ---------- */
add_filter('template_include', function ($tpl) {
	// Elementor подменяет шаблон страницы (header-footer / canvas) — возвращаем наши.
	if (is_front_page() && !is_home() && file_exists(get_theme_file_path('front-page.php'))) {
		return get_theme_file_path('front-page.php');
	}
	if (is_page() && strpos((string) get_page_template_slug(), 'elementor') !== false) {
		return get_theme_file_path('page.php');
	}
	return $tpl;
}, 9999);

add_action('wp_enqueue_scripts', function () {
	foreach ([wp_styles(), wp_scripts()] as $dep) {
		foreach (array_keys($dep->registered) as $h) {
			if (preg_match('/^(elementor|hello-elementor|e-|swiper|font-awesome)/', $h)) {
				$dep instanceof WP_Styles ? wp_dequeue_style($h) : wp_dequeue_script($h);
			}
		}
	}
}, 9999);

add_filter('body_class', function ($c) {
	return array_values(array_filter($c, function ($x) { return !preg_match('/^(elementor|e--ua|wp-theme-hello)/', $x); }));
}, 99);

add_action('wp_head', function () {
	$code = function_exists('get_field') ? get_field('head_code', 'option') : '';
	if ($code) echo $code . "\n"; // phpcs:ignore -- намеренно: код счётчиков из админки
}, 99);

add_action('wp_footer', function () {
	$code = function_exists('get_field') ? get_field('body_code', 'option') : '';
	if ($code) echo $code . "\n"; // phpcs:ignore
}, 99);

/** Меню по умолчанию, пока в админке не собрано своё. */
function vz_menu_fallback() {
	$items = [
		'__products' => 'Продукция',
		'#about'     => 'О нас',
		'#segment'   => 'Для кого?',
	];
	echo '<ul class="nav__list">';
	foreach ($items as $hash => $label) {
		$url = $hash === '__products' ? get_post_type_archive_link('product') : ($hash === '#about' && vz_about_url() ? vz_about_url() : vz_anchor($hash));
		printf('<li><a href="%s">%s</a></li>', esc_url($url), esc_html(vz_t($label)));
	}
	echo '</ul>';
}

function vz_menu($location, $class = 'nav__list') {
	wp_nav_menu([
		'theme_location' => $location,
		'container'      => false,
		'menu_class'     => $class,
		'fallback_cb'    => 'vz_menu_fallback',
		'depth'          => 1,
	]);
}

function vz_form_notice() {
	if (isset($_GET['sent'])) {
		echo '<p class="notice notice--ok">' . esc_html(vz_o('form_success')) . '</p>';
	} elseif (isset($_GET['err'])) {
		echo '<p class="notice notice--err">' . esc_html(vz_t('Не удалось отправить. Проверьте поля и повторите.')) . '</p>';
	}
}
