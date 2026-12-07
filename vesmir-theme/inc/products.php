<?php
/** Продукция: тип записи «Товары» + рубрики + поля ACF. */
defined('ABSPATH') || exit;

add_action('init', function () {
	register_post_type('product', [
		'labels' => [
			'name' => 'Продукция', 'singular_name' => 'Товар', 'add_new' => 'Добавить товар',
			'add_new_item' => 'Новый товар', 'edit_item' => 'Редактировать товар', 'all_items' => 'Все товары',
			'menu_name' => 'Продукция', 'search_items' => 'Найти товар', 'not_found' => 'Товаров нет',
		],
		'public' => true,
		'has_archive' => 'products',
		'rewrite' => ['slug' => 'products', 'with_front' => false],
		'menu_icon' => 'dashicons-products',
		'menu_position' => 5,
		'show_in_rest' => true,
		'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'page-attributes'],
	]);
	$tax = function ($name, $label, $qv, $slug) {
		register_taxonomy($name, 'product', [
			'labels' => ['name' => $label, 'singular_name' => $label],
			'hierarchical' => true, 'public' => true, 'query_var' => $qv,
			'rewrite' => ['slug' => 'products/' . $slug, 'with_front' => false],
			'show_in_rest' => true, 'show_admin_column' => true,
		]);
	};
	$tax('product_season', 'Сезоны', 'season', 'season');
	$tax('product_age', 'Возраст', 'age', 'age');
	$tax('product_gender', 'Пол', 'gender', 'gender');
	register_taxonomy('product_cat', 'product', [
		'labels' => ['name' => 'Категории товаров', 'singular_name' => 'Категория'],
		'hierarchical' => true,
		'rewrite' => ['slug' => 'products/category', 'with_front' => false],
		'show_in_rest' => true,
		'show_admin_column' => true,
	]);
});

add_action('after_switch_theme', function () {
	flush_rewrite_rules();
});

/** Стартовые значения фильтров (один раз). Можно менять и добавлять в админке. */
add_action('init', function () {
	if (get_option('vz_terms_v1') || !taxonomy_exists('product_gender')) return;
	$sets = [
		'product_season' => ['summer' => 'Лето', 'winter' => 'Зима', 'demi' => 'Демисезон', 'all-season' => 'Всесезонный'],
		'product_age' => ['0-1' => '0–1 год', '1-3' => '1–3 года', '3-7' => '3–7 лет', '7-14' => '7–14 лет'],
		'product_gender' => ['girls' => 'Девочки', 'boys' => 'Мальчики', 'unisex' => 'Унисекс'],
	];
	foreach ($sets as $tax => $terms) {
		foreach ($terms as $slug => $name) {
			if (!term_exists($slug, $tax)) wp_insert_term($name, $tax, ['slug' => $slug]);
		}
	}
	update_option('vz_terms_v1', 1, false);
	flush_rewrite_rules();
}, 30);

/** Ссылка фильтра: меняет один параметр, остальные сохраняет. */
function vz_filter_url($qv, $slug) {
	$keep = [];
	foreach (['product_cat', 'season', 'age', 'gender'] as $k) {
		if (!empty($_GET[$k]) && $k !== $qv) $keep[$k] = sanitize_title(wp_unslash($_GET[$k]));
	}
	if ($slug !== '') $keep[$qv] = $slug;
	return add_query_arg($keep, get_post_type_archive_link('product'));
}

add_action('pre_get_posts', function ($q) {
	if (!is_admin() && $q->is_main_query() && ($q->is_post_type_archive('product') || $q->is_tax('product_cat'))) {
		$q->set('posts_per_page', 12);
		$q->set('orderby', ['menu_order' => 'ASC', 'date' => 'DESC']);
	}
});

add_action('acf/init', function () {
	if (!function_exists('acf_add_local_field_group')) return;
	$t = function ($key, $label, $name, $extra = []) {
		return array_merge(['key' => $key, 'label' => $label, 'name' => $name, 'type' => 'text'], $extra);
	};
	acf_add_local_field_group([
		'key' => 'group_vz_product',
		'title' => 'Информация о товаре',
		'fields' => vz_with_uz([
			['key' => 'p_gallery', 'label' => 'Фотографии (первая — главная)', 'name' => 'p_gallery', 'type' => 'gallery', 'return_format' => 'array', 'preview_size' => 'medium', 'insert' => 'append', 'instructions' => 'Если пусто — берётся изображение записи.'],
			['key' => 'p_short', 'label' => 'Краткое описание (для каталога)', 'name' => 'p_short', 'type' => 'textarea', 'rows' => 3, 'instructions' => 'Если пусто — берётся цитата записи.'],
			$t('p_price', 'Цена', 'p_price', ['instructions' => 'Например: «от 45 000 сум» или «по запросу». Пусто — не показывать.']),
			$t('p_min', 'Минимальный заказ', 'p_min', ['instructions' => 'Например: «от 100 шт.»']),
			$t('p_age', 'Возраст', 'p_age', ['instructions' => 'Например: «0–12 лет»']),
			$t('p_fabric', 'Состав / ткань', 'p_fabric'),
			$t('p_sizes', 'Размеры', 'p_sizes'),
			['key' => 'p_specs', 'label' => 'Характеристики', 'name' => 'p_specs', 'type' => 'repeater', 'layout' => 'table', 'button_label' => 'Добавить характеристику', 'sub_fields' => [
				$t('p_sp_name', 'Название', 'name'),
				$t('p_sp_value', 'Значение', 'value'),
			]],
			$t('p_btn', 'Текст кнопки заявки', 'p_btn', ['instructions' => 'Пусто — «Заполнить заявку».']),
		]),
		'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'product']]],
		'position' => 'acf_after_title',
	]);
});

/** Фото товара: первое из галереи или изображение записи. */
function vz_product_image($id, $size = 'medium_large') {
	$g = function_exists('get_field') ? get_field('p_gallery', $id) : null;
	if (!empty($g[0])) return vz_img($g[0], $size);
	return get_the_post_thumbnail_url($id, $size) ?: '';
}

function vz_product_short($id) {
	$s = vz_fl('p_short', $id);
	return $s ?: get_the_excerpt($id);
}
