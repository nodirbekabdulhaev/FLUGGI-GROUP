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
function vz_with_uz(array $fields) {
	$skip = ['phone', 'tg_chat_ids', 'head_code', 'body_code', 'hero_btn_url', 'btn_url', 'header_cta_url', 'dev_url', 'map_url', 'email', 'form_recipient', 'tg_token', 'brand_name', 'url'];
	$out = [];
	foreach ($fields as $f) {
		if (!empty($f['sub_fields'])) $f['sub_fields'] = vz_with_uz($f['sub_fields']);
		$out[] = $f;
		if (in_array($f['type'], ['text', 'textarea', 'wysiwyg'], true) && !in_array($f['name'], $skip, true)) {
			foreach (['uz', 'en'] as $l) {
				$u = $f;
				$u['key'] .= '_' . $l; $u['name'] .= '_' . $l; $u['label'] .= ' (' . strtoupper($l) . ')'; $u['required'] = 0;
				unset($u['default_value'], $u['instructions']);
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
