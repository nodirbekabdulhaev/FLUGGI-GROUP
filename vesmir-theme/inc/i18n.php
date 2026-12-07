<?php
/**
 * Двуязычность средствами темы: русский (корень сайта) и узбекский (/uz/).
 * Язык определяется по адресу; страницы кэшируются как обычно.
 */
defined('ABSPATH') || exit;

$GLOBALS['vz_lang'] = 'ru';
$GLOBALS['vz_rel']  = '/';

function vz_lang() { return $GLOBALS['vz_lang']; }
function vz_is_uz() { return $GLOBALS['vz_lang'] === 'uz'; }

/** Разбор адреса: /uz/... включает узбекский и «прячет» префикс от WordPress. */
function vz_boot_lang() {
	if (is_admin() || (defined('WP_CLI') && WP_CLI)) return;
	// Пока активен TranslatePress / Polylang / WPML, языком управляют они (иначе будет петля редиректов).
	if (defined('TRP_PLUGIN_VERSION') || class_exists('TRP_Translate_Press') || defined('POLYLANG_VERSION') || defined('ICL_SITEPRESS_VERSION')) return;
	$uri = $_SERVER['REQUEST_URI'] ?? '/';
	$path = (string) parse_url($uri, PHP_URL_PATH);
	$qs = (string) parse_url($uri, PHP_URL_QUERY);
	$base = rtrim((string) parse_url(get_option('home'), PHP_URL_PATH), '/');
	if ($base !== '' && strpos($path, $base) === 0) $path = substr($path, strlen($base));
	if ($path === '') $path = '/';

	// Старые адреса /ru_ru/... -> без префикса (301)
	if (preg_match('#^/ru_ru(/.*)?$#', $path, $m)) {
		wp_redirect(rtrim(get_option('home'), '/') . ($m[1] ?? '/') . ($qs ? '?' . $qs : ''), 301);
		exit;
	}
	if (preg_match('#^/uz(/.*)?$#', $path, $m)) {
		$GLOBALS['vz_lang'] = 'uz';
		$path = $m[1] ?? '/';
		$_SERVER['REQUEST_URI'] = $base . $path . ($qs ? '?' . $qs : '');
	}
	$GLOBALS['vz_rel'] = $path;
}
vz_boot_lang();

add_filter('redirect_canonical', function ($r) { return vz_is_uz() ? false : $r; });
add_filter('language_attributes', function ($o) {
	return preg_replace('/lang="[^"]*"/', 'lang="' . (vz_is_uz() ? 'uz-UZ' : 'ru-RU') . '"', $o);
});
add_filter('body_class', function ($c) { $c[] = 'lang-' . vz_lang(); return $c; });

/** Ссылки сайта в узбекской версии получают префикс /uz. */
function vz_localize_url($url) {
	if (!vz_is_uz() || !is_string($url) || $url === '') return $url;
	$root = untrailingslashit(get_option('home'));
	if (strpos($url, $root) !== 0) return $url;
	$rest = substr($url, strlen($root));
	if (preg_match('#^/(uz(/|$)|wp-|xmlrpc|feed)#', $rest)) return $url;
	if ($rest === '' || $rest[0] === '#' || $rest[0] === '?') $rest = '/' . $rest;
	return $root . '/uz' . $rest;
}
add_filter('home_url', function ($url) {
	if (is_admin()) return $url;
	return vz_localize_url($url);
}, 10, 1);
add_filter('nav_menu_link_attributes', function ($atts) {
	if (!empty($atts['href'])) $atts['href'] = vz_localize_url($atts['href']);
	return $atts;
});

/** Адрес этой же страницы на другом языке. */
function vz_switch_url($lang) {
	$root = untrailingslashit(get_option('home'));
	$rel = $GLOBALS['vz_rel'] ?: '/';
	return $root . ($lang === 'uz' ? '/uz' : '') . $rel;
}

/* ---------- Подмена контента записей/страниц/товаров ---------- */
add_filter('the_title', function ($t, $id = 0) {
	if (!vz_is_uz() || is_admin() || !$id || !function_exists('get_field')) return $t;
	if (get_post_type($id) === 'nav_menu_item') return $t;
	$u = get_field('uz_title', $id);
	return $u ?: $t;
}, 10, 2);
add_filter('the_content', function ($c) {
	if (!vz_is_uz() || is_admin() || !function_exists('get_field') || !in_the_loop()) return $c;
	$u = get_field('uz_content', get_the_ID());
	return $u ? apply_filters('acf_the_content', $u) : $c;
}, 9);
add_filter('get_the_excerpt', function ($e, $post = null) {
	if (!vz_is_uz() || is_admin() || !function_exists('get_field') || !$post) return $e;
	$u = get_field('uz_excerpt', $post->ID);
	return $u ?: $e;
}, 10, 2);
add_filter('document_title_parts', function ($p) {
	if (vz_is_uz() && is_singular() && function_exists('get_field') && ($u = get_field('uz_title', get_queried_object_id()))) $p['title'] = $u;
	return $p;
});
add_filter('nav_menu_item_title', function ($title, $item) {
	if (!vz_is_uz()) return $title;
	$u = function_exists('get_field') ? get_field('title_uz', $item->ID) : '';
	return $u ?: vz_t($title);
}, 10, 2);

/** Значение поля с учётом языка (без значений по умолчанию). */
function vz_fl($name, $id) {
	if (!function_exists('get_field')) return '';
	if (vz_is_uz()) {
		$u = get_field($name . '_uz', $id);
		if ($u !== null && $u !== '' && $u !== false) return $u;
	}
	return get_field($name, $id);
}

function vz_term_name($t) {
	if (!$t || is_wp_error($t)) return '';
	if (vz_is_uz() && function_exists('get_field') && ($u = get_field('name_uz', $t))) return $u;
	return $t->name;
}

/* ---------- Словарь статичных надписей ---------- */
function vz_t($s) {
	if (!vz_is_uz()) return $s;
	static $d = null;
	if ($d === null) $d = [
		'Перейти к содержимому' => 'Mazmunga o‘tish', 'Главное меню' => 'Asosiy menyu', 'Меню' => 'Menyu',
		'Меню в футере' => 'Pastki menyu', 'Закрыть' => 'Yopish', 'Имя' => 'Ism', 'Телефон' => 'Telefon',
		'Email' => 'Email', 'Сообщение' => 'Xabar', 'Подробнее' => 'Batafsil', 'Главная' => 'Bosh sahifa',
		'Цена' => 'Narxi', 'Минимальный заказ' => 'Minimal buyurtma', 'Возраст' => 'Yoshi', 'Состав' => 'Tarkibi',
		'Размеры' => 'O‘lchamlari', 'Ничего не найдено.' => 'Hech narsa topilmadi.', 'Наш блог' => 'Blogimiz',
		'404 — страница не найдена' => '404 — sahifa topilmadi', 'На главную' => 'Bosh sahifaga', 'Категории' => 'Kategoriyalar',
		'Продукция' => 'Mahsulotlar', 'Галерея работ' => 'Ishlar galereyasi', 'О нас' => 'Biz haqimizda',
		'Для кого?' => 'Kimlar uchun?', 'Контакты' => 'Aloqa', 'Блог' => 'Blog', 'Язык' => 'Til',
		'Ошибка сети. Повторите позже.' => 'Tarmoq xatosi. Keyinroq urinib ko‘ring.',
		'Не удалось отправить. Проверьте поля и повторите.' => 'Yuborib bo‘lmadi. Maydonlarni tekshirib, qayta urinib ko‘ring.',
		'Спасибо! Мы свяжемся с вами в ближайшее время.' => 'Rahmat! Tez orada siz bilan bog‘lanamiz.',
	];
	return $d[$s] ?? $s;
}
