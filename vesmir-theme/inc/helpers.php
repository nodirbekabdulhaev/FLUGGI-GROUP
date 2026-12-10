<?php
defined('ABSPATH') || exit;

function vz_empty($v) { return $v === null || $v === '' || $v === false || $v === []; }

/** Значение поля с учётом языка: ACF (_uz/_en) → ACF (рус.) → значения по умолчанию. */
function vz_get($name, $post_id) {
	$l = vz_lang();
	if (function_exists('get_field')) {
		if ($l !== 'ru') {
			$u = get_field($name . '_' . $l, $post_id);
			if (!vz_empty($u)) return $u;
		}
		$v = get_field($name, $post_id);
		if (!vz_empty($v)) return $v;
	}
	if ($l !== 'ru') {
		$d = $l === 'uz' ? vz_defaults_uz() : vz_defaults_en();
		if (isset($d[$name])) return $d[$name];
	}
	return vz_defaults()[$name] ?? null;
}

/** Поле главной страницы. */
function vz_f($name) {
	$id = (int) get_option('page_on_front') ?: get_queried_object_id();
	return vz_get($name, $id ?: false);
}

/** Поле страницы «О нас» (миссия и ценности). */
function vz_a($name) {
	$id = get_queried_object_id() ?: vz_about_id();
	return vz_get($name, $id ?: false);
}

/** ID страницы с шаблоном «О нас» (0, если её нет). */
function vz_about_id() {
	static $id = null;
	if ($id === null) {
		$q = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => '_wp_page_template', 'meta_value' => 'page-about.php']);
		$id = $q ? (int) $q[0] : 0;
	}
	return $id;
}

function vz_about_url() {
	$id = vz_about_id();
	return $id ? get_permalink($id) : '';
}

/** Видео первого экрана: файлы из ACF или видео темы по умолчанию. ['desktop','mobile','poster_desktop','poster_mobile'] или null. */
function vz_hero_video() {
	if (function_exists('get_field') && vz_f('hero_video_off')) return null;
	$d = vz_file(vz_f('hero_video_desktop')) ?: get_theme_file_uri('assets/video/hero-desktop.mp4');
	$m = vz_file(vz_f('hero_video_mobile')) ?: get_theme_file_uri('assets/video/hero-mobile.mp4');
	return ['desktop' => $d, 'mobile' => $m,
		'poster_desktop' => vz_img(vz_f('hero_video_poster'), 'large') ?: get_theme_file_uri('assets/video/hero-desktop.jpg'),
		'poster_mobile' => vz_img(vz_f('hero_video_poster'), 'large') ?: get_theme_file_uri('assets/video/hero-mobile.jpg')];
}

/** Глобальная опция («Настройки сайта»). */
function vz_o($name) {
	return vz_get($name, 'option');
}

/** Ячейка строки повторителя с учётом языка. */
function vz_row($row, $key) {
	if (vz_lang() !== 'ru' && !empty($row[$key . '_' . vz_lang()])) return $row[$key . '_' . vz_lang()];
	return $row[$key] ?? '';
}

/** Добавляет к текстовым ACF-полям пары «(UZ)» и «(EN)». */
function vz_with_uz(array $fields, $top = true) {
	$skip = ['phone', 'tg_chat_ids', 'head_code', 'body_code', 'hero_btn_url', 'btn_url', 'header_cta_url', 'dev_url', 'map_url', 'email', 'form_recipient', 'tg_token', 'brand_name', 'url', 'float_wa', 'float_tg', 'ga_id', 'gtm_id', 'ym_id', 'fb_pixel', 'verify_google', 'verify_yandex', 'verify_bing', 'org_founded', 'org_price_range', 'robots_extra', 'seo_t_dummy'];
	$generic = ['Заголовок', 'Текст', 'Описание', 'Подзаголовок'];
	$dd = ['ru' => vz_defaults(), 'uz' => vz_defaults_uz(), 'en' => vz_defaults_en()];
	$tab = '';
	$out = [];
	foreach ($fields as $f) {
		if (!empty($f['sub_fields'])) $f['sub_fields'] = vz_with_uz($f['sub_fields'], false);
		if ($top && $f['type'] === 'tab') $tab = $f['label'];
		// Одинаковые подписи «Заголовок» в разных вкладках путают: добавляем название раздела.
		if ($top && $tab !== '' && in_array($f['label'], $generic, true)) $f['label'] = $tab . ': ' . $f['label'];
		// Текст по умолчанию показываем серой подсказкой, чтобы было видно, что сейчас на сайте.
		if ($top && in_array($f['type'], ['text', 'textarea'], true) && !isset($f['placeholder']) && isset($dd['ru'][$f['name']]) && is_string($dd['ru'][$f['name']]) && !in_array($f['name'], $skip, true)) {
			$f['placeholder'] = wp_strip_all_tags($dd['ru'][$f['name']]);
		}
		$out[] = $f;
		if (in_array($f['type'], ['text', 'textarea', 'wysiwyg'], true) && !in_array($f['name'], $skip, true)) {
			foreach (['uz', 'en'] as $l) {
				$u = $f;
				$u['key'] .= '_' . $l; $u['name'] .= '_' . $l; $u['label'] .= ' (' . strtoupper($l) . ')'; $u['required'] = 0;
				unset($u['default_value'], $u['instructions'], $u['placeholder']);
				if ($top && in_array($f['type'], ['text', 'textarea'], true) && isset($dd[$l][$f['name']]) && is_string($dd[$l][$f['name']])) {
					$u['placeholder'] = wp_strip_all_tags($dd[$l][$f['name']]);
				}
				$out[] = $u;
			}
		}
	}
	return $out;
}

/** Включена ли секция (ACF-переключатель, по умолчанию включена). */
function vz_show($name) {
	if (!function_exists('get_field')) return true;
	$id = (int) get_option('page_on_front') ?: get_queried_object_id();
	$v = get_field($name, $id ?: false);
	return $v === null || $v === '' ? true : (bool) $v;
}

/** URL картинки из значения ACF (массив / ID / строка). */
function vz_img($v, $size = 'large') {
	if (is_array($v)) return $v['sizes'][$size] ?? $v['url'] ?? '';
	if (is_numeric($v)) return wp_get_attachment_image_url((int) $v, $size) ?: '';
	return (string) $v;
}

function vz_img_full($v) {
	return is_array($v) ? ($v['url'] ?? '') : vz_img($v, 'full');
}

/** URL файла из значения ACF. */
function vz_file($v) {
	if (is_array($v)) return $v['url'] ?? '';
	if (is_numeric($v)) return wp_get_attachment_url((int) $v) ?: '';
	return (string) $v;
}

/** Ссылка из ACF-поля типа link или строки. */
function vz_link($v, $fallback = '#') {
	if (is_array($v)) return $v['url'] ?? $fallback;
	return $v ?: $fallback;
}

/** Ссылка tel: из номера. */
function vz_tel($phone) {
	return 'tel:' . preg_replace('/[^\d+]/', '', (string) $phone);
}

/** Якорные ссылки ведут на главную с любой страницы. */
function vz_anchor($hash) {
	return (is_front_page() ? '' : home_url('/')) . $hash;
}

/** Линейные иконки (inline SVG). */
function vz_icon($name) {
	$p = [
		'flag' => '<path d="M5 21V4"/><path d="M5 4h13l-2.5 4L18 12H5"/>',
		'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
		'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
		'heart' => '<path d="M12 20s-7-4.5-7-10a4 4 0 017-2.5A4 4 0 0119 10c0 5.5-7 10-7 10z"/>',
		'bulb' => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 00-4 10c1 1 1 2 1 3h6c0-1 0-2 1-3a6 6 0 00-4-10z"/>',
		'star' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
		'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
	];
	return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? $p['star']) . '</svg>';
}
