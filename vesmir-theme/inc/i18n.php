<?php
/**
 * Языки средствами темы: русский (корень), узбекский (/uz/), английский (/en/).
 * Язык определяется по адресу, поэтому страницы нормально кэшируются.
 */
defined('ABSPATH') || exit;

const VZ_LANGS = ['ru', 'uz', 'en'];

$GLOBALS['vz_lang'] = 'ru';
$GLOBALS['vz_rel']  = '/';

function vz_lang() { return $GLOBALS['vz_lang']; }
/** Суффикс полей ACF для текущего языка: '' | '_uz' | '_en'. */
function vz_sfx() { return vz_lang() === 'ru' ? '' : '_' . vz_lang(); }
function vz_set_lang($l) { if (in_array($l, VZ_LANGS, true)) $GLOBALS['vz_lang'] = $l; }

function vz_translation_plugin() {
	return defined('TRP_PLUGIN_VERSION') || class_exists('TRP_Translate_Press') || defined('POLYLANG_VERSION') || defined('ICL_SITEPRESS_VERSION');
}

add_action('admin_notices', function () {
	if (vz_translation_plugin() && current_user_can('activate_plugins')) {
		echo '<div class="notice notice-warning"><p><b>Vesmir:</b> активен плагин перевода (TranslatePress / Polylang / WPML). Пока он включён, встроенные языки темы (RU / UZ / EN) отключены. Деактивируйте плагин в разделе «Плагины».</p></div>';
	}
});

/** Разбор адреса: /uz/… и /en/… включают язык и «прячут» префикс от WordPress. */
function vz_boot_lang() {
	if (is_admin() || (defined('WP_CLI') && WP_CLI) || vz_translation_plugin()) return;
	$uri = $_SERVER['REQUEST_URI'] ?? '/';
	$path = (string) parse_url($uri, PHP_URL_PATH);
	$qs = (string) parse_url($uri, PHP_URL_QUERY);
	$base = rtrim((string) parse_url(get_option('home'), PHP_URL_PATH), '/');
	if ($base !== '' && strpos($path, $base) === 0) $path = substr($path, strlen($base));
	if ($path === '') $path = '/';

	if (preg_match('#^/ru_ru(/.*)?$#', $path, $m)) { // старые адреса -> без префикса
		wp_redirect(rtrim(get_option('home'), '/') . ($m[1] ?? '/') . ($qs ? '?' . $qs : ''), 301);
		exit;
	}
	if (preg_match('#^/(uz|en)(/.*)?$#', $path, $m)) {
		vz_set_lang($m[1]);
		$path = $m[2] ?? '/';
		$_SERVER['REQUEST_URI'] = $base . $path . ($qs ? '?' . $qs : '');
	}
	$GLOBALS['vz_rel'] = $path;
}
vz_boot_lang();

add_filter('redirect_canonical', function ($r) { return vz_lang() !== 'ru' ? false : $r; });
add_filter('language_attributes', function ($o) {
	$map = ['ru' => 'ru-RU', 'uz' => 'uz-UZ', 'en' => 'en-US'];
	return preg_replace('/lang="[^"]*"/', 'lang="' . $map[vz_lang()] . '"', $o);
});
add_filter('body_class', function ($c) { $c[] = 'lang-' . vz_lang(); return $c; });

/** Ссылки сайта в нерусской версии получают префикс /uz или /en. */
function vz_localize_url($url) {
	if (vz_lang() === 'ru' || !is_string($url) || $url === '') return $url;
	$root = untrailingslashit(get_option('home'));
	if (strpos($url, $root) !== 0) return $url;
	$rest = substr($url, strlen($root));
	if (preg_match('#^/((uz|en)(/|$)|wp-|xmlrpc|feed)#', $rest)) return $url;
	if ($rest === '' || $rest[0] === '#' || $rest[0] === '?') $rest = '/' . $rest;
	return $root . '/' . vz_lang() . $rest;
}
add_filter('home_url', function ($url) { return is_admin() ? $url : vz_localize_url($url); }, 10, 1);
add_filter('nav_menu_link_attributes', function ($atts) {
	if (!empty($atts['href'])) $atts['href'] = vz_localize_url($atts['href']);
	return $atts;
});

/** Адрес этой же страницы на другом языке. */
function vz_switch_url($lang) {
	$root = untrailingslashit(get_option('home'));
	$rel = $GLOBALS['vz_rel'] ?: '/';
	return $root . ($lang === 'ru' ? '' : '/' . $lang) . $rel;
}

/* ---------- Подмена контента записей/страниц/товаров ---------- */
add_filter('the_title', function ($t, $id = 0) {
	if (vz_lang() === 'ru' || is_admin() || !$id || !function_exists('get_field')) return $t;
	if (get_post_type($id) === 'nav_menu_item') return $t;
	return get_field(vz_lang() . '_title', $id) ?: $t;
}, 10, 2);
add_filter('the_content', function ($c) {
	if (vz_lang() === 'ru' || is_admin() || !function_exists('get_field') || !in_the_loop()) return $c;
	$u = get_field(vz_lang() . '_content', get_the_ID());
	return $u ? apply_filters('acf_the_content', $u) : $c;
}, 9);
add_filter('get_the_excerpt', function ($e, $post = null) {
	if (vz_lang() === 'ru' || is_admin() || !function_exists('get_field') || !$post) return $e;
	return get_field(vz_lang() . '_excerpt', $post->ID) ?: $e;
}, 10, 2);
add_filter('document_title_parts', function ($p) {
	if (vz_lang() !== 'ru' && is_singular() && function_exists('get_field') && ($u = get_field(vz_lang() . '_title', get_queried_object_id()))) $p['title'] = $u;
	return $p;
});
add_filter('nav_menu_item_title', function ($title, $item) {
	if (vz_lang() === 'ru') return $title;
	$u = function_exists('get_field') ? get_field('title' . vz_sfx(), $item->ID) : '';
	return $u ?: vz_t($title);
}, 10, 2);
// Пункты, ведущие на удалённую галерею, не показываем
add_filter('wp_nav_menu_objects', function ($items) {
	// «О нас» ведёт на отдельную страницу «О нас», а не на якорь главной
	// Якорные пункты меню (#contacts и т.п.) работают с любой страницы
	foreach ($items as $i) {
		if (preg_match('~^#.+~', (string) $i->url) && !is_front_page() && !is_page_template('page-about.php')) $i->url = home_url('/') . $i->url;
	}
	if ($about = vz_about_url()) foreach ($items as $i) if (preg_match('~#about$~', (string) $i->url)) $i->url = $about;
	return array_filter($items, function ($i) {
		$t = mb_strtolower(trim(wp_strip_all_tags((string) $i->title)));
		return !preg_match('~(#(gallery|blog)$|/(blog|gallery)/?$)~', (string) $i->url) && !in_array($t, ['наш блог', 'блог', 'галерея', 'галерея работ', 'blog', 'gallery'], true);
	});
});

/** Значение поля с учётом языка (без значений по умолчанию). */
function vz_fl($name, $id) {
	if (!function_exists('get_field')) return '';
	if (vz_lang() !== 'ru') {
		$u = get_field($name . vz_sfx(), $id);
		if ($u !== null && $u !== '' && $u !== false) return $u;
	}
	return get_field($name, $id);
}

function vz_term_name($t) {
	if (!$t || is_wp_error($t)) return '';
	if (vz_lang() !== 'ru') {
		if (function_exists('get_field') && ($u = get_field('name' . vz_sfx(), $t))) return $u;
		return vz_t($t->name);
	}
	return $t->name;
}

/* ---------- Словарь статичных надписей ---------- */
function vz_t($s) {
	$l = vz_lang();
	if ($l === 'ru') return $s;
	static $d = null;
	if ($d === null) $d = [
		'uz' => [
			'Перейти к содержимому' => 'Mazmunga o‘tish', 'Главное меню' => 'Asosiy menyu', 'Меню' => 'Menyu', 'Меню в футере' => 'Pastki menyu',
			'Закрыть' => 'Yopish', 'Имя' => 'Ism', 'Телефон' => 'Telefon', 'Email' => 'Email', 'Сообщение' => 'Xabar', 'Подробнее' => 'Batafsil',
			'Главная' => 'Bosh sahifa', 'Цена' => 'Narxi', 'Минимальный заказ' => 'Minimal buyurtma', 'Возраст' => 'Yoshi', 'Состав' => 'Tarkibi',
			'Размеры' => 'O‘lchamlari', 'Ничего не найдено.' => 'Hech narsa topilmadi.', 'Наш блог' => 'Blogimiz',
			'404 — страница не найдена' => '404 — sahifa topilmadi', 'На главную' => 'Bosh sahifaga', 'Категории' => 'Kategoriyalar',
			'Продукция' => 'Mahsulotlar', 'Галерея работ' => 'Ishlar galereyasi', 'О нас' => 'Biz haqimizda', 'Для кого?' => 'Kimlar uchun?',
			'Контакты' => 'Aloqa', 'Блог' => 'Blog', 'Язык' => 'Til', 'Сезон' => 'Fasl', 'Пол' => 'Jinsi', 'Категория' => 'Kategoriya',
			'Все' => 'Barchasi', 'Лето' => 'Yoz', 'Зима' => 'Qish', 'Демисезон' => 'Kuz-bahor', 'Всесезонный' => 'Barcha fasllar',
			'Девочки' => 'Qizlar', 'Мальчики' => 'O‘g‘il bolalar', 'Унисекс' => 'Uniseks', '0–1 год' => '0–1 yosh', '1–3 года' => '1–3 yosh',
			'3–7 лет' => '3–7 yosh', '7–14 лет' => '7–14 yosh', 'Сбросить фильтры' => 'Filtrlarni tozalash', 'Посмотреть больше' => 'Ko‘proq ko‘rish',
			'Назад' => 'Orqaga', 'Вперёд' => 'Oldinga', 'Добавьте товары в разделе «Продукция» в админке.' => 'Admin panelidagi «Mahsulotlar» bo‘limiga mahsulot qo‘shing.',
			'Ошибка сети. Повторите позже.' => 'Tarmoq xatosi. Keyinroq urinib ko‘ring.',
			'Не удалось отправить. Проверьте поля и повторите.' => 'Yuborib bo‘lmadi. Maydonlarni tekshirib, qayta urinib ko‘ring.',
			'Спасибо! Мы свяжемся с вами в ближайшее время.' => 'Rahmat! Tez orada siz bilan bog‘lanamiz.',
		],
		'en' => [
			'Перейти к содержимому' => 'Skip to content', 'Главное меню' => 'Main menu', 'Меню' => 'Menu', 'Меню в футере' => 'Footer menu',
			'Закрыть' => 'Close', 'Имя' => 'Name', 'Телефон' => 'Phone', 'Email' => 'Email', 'Сообщение' => 'Message', 'Подробнее' => 'Details',
			'Главная' => 'Home', 'Цена' => 'Price', 'Минимальный заказ' => 'Minimum order', 'Возраст' => 'Age', 'Состав' => 'Composition',
			'Размеры' => 'Sizes', 'Ничего не найдено.' => 'Nothing found.', 'Наш блог' => 'Our blog',
			'404 — страница не найдена' => '404 — page not found', 'На главную' => 'Back to home', 'Категории' => 'Categories',
			'Продукция' => 'Products', 'Галерея работ' => 'Gallery', 'О нас' => 'About us', 'Для кого?' => 'Who is it for?',
			'Контакты' => 'Contacts', 'Блог' => 'Blog', 'Язык' => 'Language', 'Сезон' => 'Season', 'Пол' => 'Gender', 'Категория' => 'Category',
			'Все' => 'All', 'Лето' => 'Summer', 'Зима' => 'Winter', 'Демисезон' => 'Demi-season', 'Всесезонный' => 'All-season',
			'Девочки' => 'Girls', 'Мальчики' => 'Boys', 'Унисекс' => 'Unisex', '0–1 год' => '0–1 year', '1–3 года' => '1–3 years',
			'3–7 лет' => '3–7 years', '7–14 лет' => '7–14 years', 'Сбросить фильтры' => 'Reset filters', 'Посмотреть больше' => 'See more',
			'Назад' => 'Previous', 'Вперёд' => 'Next', 'Добавьте товары в разделе «Продукция» в админке.' => 'Add products in the “Products” section of the admin panel.',
			'Ошибка сети. Повторите позже.' => 'Network error. Please try again later.',
			'Не удалось отправить. Проверьте поля и повторите.' => 'Could not send. Please check the fields and try again.',
			'Спасибо! Мы свяжемся с вами в ближайшее время.' => 'Thank you! We will contact you shortly.',
		],
	];
	return $d[$l][$s] ?? $s;
}
