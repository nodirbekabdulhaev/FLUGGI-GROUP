<?php
/**
 * Регистрация ACF-полей кодом: после активации темы всё появляется в админке само.
 * Работает с бесплатным ACF; повторители (repeater) и опции — ACF PRO.
 */
defined('ABSPATH') || exit;

add_action('acf/init', function () {
	if (!function_exists('acf_add_local_field_group')) return;

	if (function_exists('acf_add_options_page')) {
		acf_add_options_page([
			'page_title' => 'Настройки сайта',
			'menu_title' => 'Настройки сайта',
			'menu_slug'  => 'vesmir-settings',
			'capability' => 'edit_posts',
			'icon_url'   => 'dashicons-admin-generic',
			'position'   => 3,
		]);
	}

	$t = function ($key, $label, $name, $extra = []) {
		return array_merge(['key' => $key, 'label' => $label, 'name' => $name, 'type' => 'text'], $extra);
	};
	$tab = function ($key, $label) {
		return ['key' => $key, 'label' => $label, 'name' => '', 'type' => 'tab', 'placement' => 'top'];
	};
	$icon = function ($key) {
		return ['key' => $key, 'label' => 'Иконка', 'name' => 'icon', 'type' => 'select', 'choices' => ['flag' => 'Флаг', 'target' => 'Цель', 'shield' => 'Щит', 'heart' => 'Сердце', 'bulb' => 'Лампочка', 'star' => 'Звезда', 'check' => 'Галочка'], 'default_value' => 'star'];
	};
	$show = function ($key, $name) {
		return ['key' => $key, 'label' => 'Показывать секцию', 'name' => $name, 'type' => 'true_false', 'ui' => 1, 'default_value' => 1];
	};

	/* ---------- Главная страница ---------- */
	acf_add_local_field_group([
		'key' => 'group_vz_front',
		'title' => 'Главная страница',
		'fields' => vz_with_uz([
			$tab('f_tab_hero', 'Первый экран'),
			$show('f_hero_show', 'show_hero'),
			$t('f_hero_title', 'Заголовок', 'hero_title'),
			['key' => 'f_hero_text', 'label' => 'Текст', 'name' => 'hero_text', 'type' => 'wysiwyg', 'media_upload' => 0, 'toolbar' => 'basic'],
			['key' => 'f_hero_image', 'label' => 'Картинка', 'name' => 'hero_image', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium'],
			['key' => 'f_hero_video_off', 'label' => 'Не показывать видео (вместо него — картинка)', 'name' => 'hero_video_off', 'type' => 'true_false', 'ui' => 1],
			['key' => 'f_hero_video_d', 'label' => 'Видео для компьютера (MP4, 4:5, до 3 МБ)', 'name' => 'hero_video_desktop', 'type' => 'file', 'return_format' => 'array', 'mime_types' => 'mp4,webm', 'instructions' => 'Пусто — видео из темы.'],
			['key' => 'f_hero_video_m', 'label' => 'Видео для телефона (MP4, вертикальное 9:16, до 3 МБ)', 'name' => 'hero_video_mobile', 'type' => 'file', 'return_format' => 'array', 'mime_types' => 'mp4,webm', 'instructions' => 'Пусто — видео из темы.'],
			['key' => 'f_hero_video_p', 'label' => 'Картинка до загрузки видео (постер)', 'name' => 'hero_video_poster', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'thumbnail', 'instructions' => 'Пусто — кадр из видео темы.'],
			['key' => 'f_hero_file', 'label' => 'Коммерческое предложение (PDF): русская версия', 'name' => 'hero_file', 'type' => 'file', 'return_format' => 'array', 'instructions' => 'Показывается на русском сайте. Для узбекской и английской версий загрузите свои файлы ниже: если поле пустое, на этих языках откроется русский файл.'],
			['key' => 'f_hero_file_uz', 'label' => 'Коммерческое предложение (PDF): узбекская версия', 'name' => 'hero_file_uz', 'type' => 'file', 'return_format' => 'array'],
			['key' => 'f_hero_file_en', 'label' => 'Коммерческое предложение (PDF): английская версия', 'name' => 'hero_file_en', 'type' => 'file', 'return_format' => 'array'],
			$t('f_hero_file_text', 'Текст кнопки скачивания', 'hero_file_text'),
			$t('f_hero_btn_text', 'Текст кнопки «Связаться»', 'hero_btn_text'),
			$t('f_hero_btn_url', 'Ссылка кнопки «Связаться»', 'hero_btn_url'),
			['key' => 'f_hero_stats', 'label' => 'Цифры под текстом', 'name' => 'hero_stats', 'type' => 'repeater', 'layout' => 'table', 'button_label' => 'Добавить', 'sub_fields' => [
				$t('f_hs_value', 'Значение', 'value'),
				$t('f_hs_label', 'Подпись', 'label'),
			]],

			$tab('f_tab_partners', 'Нам доверяют'),
			$show('f_partners_show', 'show_partners'),
			$t('f_partners_title', 'Заголовок', 'partners_title'),
			['key' => 'f_partners_logos', 'label' => 'Логотипы клиентов: выберите сразу несколько', 'name' => 'partners_logos', 'type' => 'gallery', 'return_format' => 'array', 'preview_size' => 'thumbnail', 'insert' => 'append', 'instructions' => 'Нажмите «Добавить в галерею», загрузите или выберите логотипы (можно все сразу, мышью или перетаскиванием). Порядок меняется перетаскиванием. Название под логотипом берётся из поля «Название» картинки в медиафайлах, ссылка — из «Подписи» (если она начинается с http). Если здесь есть картинки, список ниже не используется.'],
			['key' => 'f_partners', 'label' => 'Партнёры (вариант со списком, если нет логотипов выше)', 'name' => 'partners', 'type' => 'repeater', 'layout' => 'table', 'button_label' => 'Добавить партнёра', 'sub_fields' => [
				['key' => 'f_pa_logo', 'label' => 'Логотип', 'name' => 'logo', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'thumbnail'],
				$t('f_pa_name', 'Название (если нет логотипа)', 'name'),
				['key' => 'f_pa_url', 'label' => 'Ссылка', 'name' => 'url', 'type' => 'url'],
			]],

			$tab('f_tab_about', 'О компании'),
			$show('f_about_show', 'show_about'),
			$t('f_about_title', 'Заголовок', 'about_title'),
			['key' => 'f_about_image', 'label' => 'Картинка', 'name' => 'about_image', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium'],
			['key' => 'f_about_items', 'label' => 'Блоки', 'name' => 'about_items', 'type' => 'repeater', 'layout' => 'block', 'button_label' => 'Добавить блок', 'sub_fields' => [
				$t('f_ai_icon', 'Иконка (эмодзи)', 'icon'),
				['key' => 'f_ai_icon_img', 'label' => 'Иконка-картинка (вместо эмодзи)', 'name' => 'icon_image', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'thumbnail'],
				$t('f_ai_title', 'Заголовок', 'title'),
				['key' => 'f_ai_text', 'label' => 'Текст', 'name' => 'text', 'type' => 'textarea', 'rows' => 5],
			]],

			$tab('f_tab_segments', 'Для кого'),
			$show('f_segments_show', 'show_segments'),
			$t('f_segments_title', 'Заголовок', 'segments_title'),
			$t('f_segments_btn_text', 'Текст кнопки в карточках', 'segments_btn_text'),
			['key' => 'f_segments', 'label' => 'Карточки', 'name' => 'segments', 'type' => 'repeater', 'layout' => 'block', 'button_label' => 'Добавить карточку', 'sub_fields' => [
				$t('f_sg_title', 'Заголовок', 'title'),
				['key' => 'f_sg_text', 'label' => 'Текст', 'name' => 'text', 'type' => 'textarea', 'rows' => 4],
				$t('f_sg_url', 'Ссылка кнопки', 'btn_url', ['default_value' => '#sorov']),
			]],

			$tab('f_tab_products', 'Продукция'),
			$show('f_products_show', 'show_products'),
			$t('f_products_title', 'Заголовок', 'products_title'),
			['key' => 'f_products_count', 'label' => 'Сколько товаров в слайдере', 'name' => 'products_count', 'type' => 'number', 'min' => 1, 'max' => 24],
			$t('f_products_all', 'Текст кнопки «Посмотреть больше»', 'products_all'),

			$tab('f_tab_contact', 'Контакты и форма'),
			$show('f_contact_show', 'show_contact'),
			$t('f_contact_title', 'Заголовок', 'contact_title'),
			$t('f_contact_address_label', 'Подпись «Адрес»', 'contact_address_label'),
			$t('f_contact_phone_label', 'Подпись «Контакты»', 'contact_phone_label'),
			$t('f_form_title', 'Заголовок формы', 'form_title'),
			$t('f_form_btn', 'Текст кнопки формы', 'form_btn'),
			$t('f_ph_name', 'Подсказка: имя', 'form_ph_name'),
			$t('f_ph_phone', 'Подсказка: телефон', 'form_ph_phone'),
			$t('f_ph_email', 'Подсказка: e-mail', 'form_ph_email'),
			$t('f_ph_msg', 'Подсказка: сообщение', 'form_ph_msg'),
		]),
		'location' => [[['param' => 'page_type', 'operator' => '==', 'value' => 'front_page']]],
		'menu_order' => 0,
		'style' => 'seamless',
		'label_placement' => 'top',
	]);

	/* ---------- Страница «О нас»: миссия, цели и ценности ---------- */
	acf_add_local_field_group([
		'key' => 'group_vz_about_page',
		'title' => 'Страница «О нас»: миссия, цели и ценности',
		'fields' => vz_with_uz([
			$t('f_mission_title', 'Заголовок блока «Миссия, цели и ценности»', 'mission_title'),
			['key' => 'f_mission_items', 'label' => 'Карточки (Миссия, Цель…)', 'name' => 'mission_items', 'type' => 'repeater', 'layout' => 'block', 'button_label' => 'Добавить карточку', 'sub_fields' => [
				$icon('f_mi_icon'),
				$t('f_mi_label', 'Метка (например, «Миссия»)', 'label'),
				['key' => 'f_mi_text', 'label' => 'Текст', 'name' => 'text', 'type' => 'textarea', 'rows' => 4],
			]],
			$t('f_values_label', 'Подпись блока ценностей', 'values_label'),
			['key' => 'f_values', 'label' => 'Ценности', 'name' => 'values', 'type' => 'repeater', 'layout' => 'block', 'button_label' => 'Добавить ценность', 'sub_fields' => [
				$icon('f_va_icon'),
				$t('f_va_title', 'Заголовок', 'title'),
				['key' => 'f_va_text', 'label' => 'Текст', 'name' => 'text', 'type' => 'textarea', 'rows' => 3],
			]],
		]),
		'location' => [[['param' => 'page_template', 'operator' => '==', 'value' => 'page-about.php']]],
		'menu_order' => 0,
		'style' => 'seamless',
		'label_placement' => 'top',
	]);

	/* ---------- Настройки сайта ---------- */
	acf_add_local_field_group([
		'key' => 'group_vz_options',
		'title' => 'Настройки сайта',
		'fields' => vz_with_uz([
			$tab('o_tab_brand', 'Бренд'),
			$t('o_brand', 'Название бренда (если нет логотипа)', 'brand_name'),
			['key' => 'o_logo', 'label' => 'Логотип (шапка)', 'name' => 'logo', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium'],
			['key' => 'o_logo_light', 'label' => 'Логотип (футер, светлый)', 'name' => 'logo_light', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium'],
			['key' => 'o_color_primary', 'label' => 'Основной цвет', 'name' => 'color_primary', 'type' => 'color_picker', 'default_value' => '#0b1f5c'],
			['key' => 'o_color_accent', 'label' => 'Акцентный цвет (кнопка подписки, наведение)', 'name' => 'color_accent', 'type' => 'color_picker', 'default_value' => '#0f7a37'],
			['key' => 'o_color_dark', 'label' => 'Тёмный цвет (футер, заголовки)', 'name' => 'color_dark', 'type' => 'color_picker', 'default_value' => '#0b1f5c'],

			$tab('o_tab_header', 'Шапка'),
			$t('o_header_cta_text', 'Текст кнопки', 'header_cta_text'),
			$t('o_header_cta_url', 'Ссылка кнопки', 'header_cta_url'),

			$tab('o_tab_contacts', 'Контакты'),
			$t('o_phone', 'Телефон', 'phone'),
			['key' => 'o_email', 'label' => 'E-mail', 'name' => 'email', 'type' => 'email'],
			$t('o_address', 'Адрес', 'address'),
			['key' => 'o_float_show', 'label' => 'Плавающие кнопки WhatsApp и Telegram', 'name' => 'float_show', 'type' => 'select', 'choices' => ['home' => 'Только на главной', 'all' => 'На всех страницах', 'off' => 'Не показывать'], 'default_value' => 'home'],
			['key' => 'o_float_wa', 'label' => 'WhatsApp: номер', 'name' => 'float_wa', 'type' => 'text', 'instructions' => 'В международном формате, например +998944805450.'],
			['key' => 'o_float_tg', 'label' => 'Telegram: имя пользователя', 'name' => 'float_tg', 'type' => 'text', 'instructions' => 'Например @vesmir_textile.'],
			['key' => 'o_map_url', 'label' => 'Ссылка на карту', 'name' => 'map_url', 'type' => 'url'],
			['key' => 'o_socials', 'label' => 'Соцсети', 'name' => 'socials', 'type' => 'repeater', 'layout' => 'table', 'button_label' => 'Добавить', 'sub_fields' => [
				$t('o_so_name', 'Название', 'name'),
				['key' => 'o_so_url', 'label' => 'Ссылка', 'name' => 'url', 'type' => 'url'],
			]],

			$tab('o_tab_forms', 'Формы'),
			['key' => 'o_form_to', 'label' => 'Куда отправлять заявки (e-mail)', 'name' => 'form_recipient', 'type' => 'email', 'instructions' => 'Если пусто — на e-mail администратора WordPress.'],
			['key' => 'o_tg_token', 'label' => 'Telegram: токен бота', 'name' => 'tg_token', 'type' => 'password', 'instructions' => 'Создайте бота у @BotFather и вставьте токен. Пусто — Telegram отключён.'],
			$t('o_tg_chats', 'Telegram: Chat ID', 'tg_chat_ids', ['instructions' => 'ID личного чата или группы, куда слать заявки. Несколько — через запятую. Бота нужно добавить в группу / написать ему /start.']),
			$t('o_subscribe_title', 'Кнопка подписки в футере', 'subscribe_title'),
			['key' => 'o_form_ok', 'label' => 'Сообщение после отправки', 'name' => 'form_success', 'type' => 'text', 'default_value' => 'Спасибо! Мы свяжемся с вами в ближайшее время.'],

			$tab('o_tab_footer', 'Футер'),
			$t('o_copyright', 'Копирайт', 'copyright'),
			$t('o_dev_text', 'Текст «Разработка»', 'dev_text'),
			['key' => 'o_dev_url', 'label' => 'Ссылка «Разработка»', 'name' => 'dev_url', 'type' => 'url'],

			$tab('o_tab_seo', 'SEO (главная)'),
			$t('o_seo_title', 'Заголовок страницы (title)', 'seo_title'),
			['key' => 'o_seo_desc', 'label' => 'Описание (description)', 'name' => 'seo_description', 'type' => 'textarea', 'rows' => 3],
			['key' => 'o_og_image', 'label' => 'Картинка для соцсетей (og:image)', 'name' => 'og_image', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium'],

			['key' => 'o_org_pr', 'label' => 'Организация (schema.org): диапазон цен', 'name' => 'org_price_range', 'type' => 'text', 'instructions' => 'Необязательно, например «$$». Название, телефон, e-mail, адрес и соцсети берутся из вкладок «Бренд» и «Контакты».'],
			['key' => 'o_noindex_all', 'label' => 'Закрыть сайт от индексации', 'name' => 'noindex_all', 'type' => 'true_false', 'ui' => 1, 'instructions' => 'Включайте только на время разработки.'],
			['key' => 'o_robots_extra', 'label' => 'robots.txt: дополнительные строки', 'name' => 'robots_extra', 'type' => 'textarea', 'rows' => 3, 'instructions' => 'Добавляются в конец автоматического robots.txt (Sitemap подставляется сам). Если в корне лежит физический robots.txt, он главнее.'],

			$tab('o_tab_analytics', 'Аналитика и верификация'),
			['key' => 'o_ga', 'label' => 'Google Analytics 4: ID', 'name' => 'ga_id', 'type' => 'text', 'instructions' => 'Вида G-XXXXXXXXXX. Не вставляйте одновременно с GTM.'],
			['key' => 'o_gtm', 'label' => 'Google Tag Manager: ID', 'name' => 'gtm_id', 'type' => 'text', 'instructions' => 'Вида GTM-XXXXXXX'],
			['key' => 'o_ym', 'label' => 'Яндекс.Метрика: номер счётчика', 'name' => 'ym_id', 'type' => 'text'],
			['key' => 'o_fb', 'label' => 'Meta (Facebook) Pixel: ID', 'name' => 'fb_pixel', 'type' => 'text'],
			['key' => 'o_v_google', 'label' => 'Google Search Console: код подтверждения', 'name' => 'verify_google', 'type' => 'text', 'instructions' => 'Только значение content из meta-тега.'],
			['key' => 'o_v_yandex', 'label' => 'Яндекс.Вебмастер: код подтверждения', 'name' => 'verify_yandex', 'type' => 'text'],
			['key' => 'o_v_bing', 'label' => 'Bing Webmaster: код подтверждения', 'name' => 'verify_bing', 'type' => 'text'],

			$tab('o_tab_code', 'Код / аналитика'),
			['key' => 'o_head_code', 'label' => 'Код в <head> (метрика, пиксели)', 'name' => 'head_code', 'type' => 'textarea', 'rows' => 4],
			['key' => 'o_body_code', 'label' => 'Код перед </body>', 'name' => 'body_code', 'type' => 'textarea', 'rows' => 4],
		]),
		'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'vesmir-settings']]],
	]);

	/* ---------- SEO записи / страницы / товара ---------- */
	acf_add_local_field_group([
		'key' => 'group_vz_seo_post',
		'title' => 'SEO',
		'fields' => vz_with_uz([
			['key' => 'sp_t', 'label' => 'SEO-заголовок (title)', 'name' => 'seo_t', 'type' => 'text', 'instructions' => 'До ~60 символов. Пусто — берётся название.'],
			['key' => 'sp_d', 'label' => 'SEO-описание (description)', 'name' => 'seo_d', 'type' => 'textarea', 'rows' => 3, 'instructions' => 'До ~160 символов. Пусто — краткое описание или начало текста.'],
			['key' => 'sp_img', 'label' => 'Картинка для соцсетей', 'name' => 'seo_img', 'type' => 'image', 'return_format' => 'array', 'preview_size' => 'medium', 'instructions' => 'Пусто — главное фото.'],
			['key' => 'sp_noindex', 'label' => 'Скрыть от поисковиков (noindex)', 'name' => 'seo_noindex', 'type' => 'true_false', 'ui' => 1],
		]),
		'location' => [
			[['param' => 'post_type', 'operator' => '==', 'value' => 'product']],
			[['param' => 'post_type', 'operator' => '==', 'value' => 'page']],
			[['param' => 'post_type', 'operator' => '==', 'value' => 'post']],
		],
		'position' => 'normal',
	]);

	/* ---------- Версии на узбекском и английском: записи, страницы, товары, категории, меню ---------- */
	$lf = [];
	foreach (['uz' => 'UZ', 'en' => 'EN'] as $l => $L) {
		$lf[] = ['key' => $l . '_title_f', 'label' => 'Заголовок (' . $L . ')', 'name' => $l . '_title', 'type' => 'text'];
		$lf[] = ['key' => $l . '_excerpt_f', 'label' => 'Краткое описание (' . $L . ')', 'name' => $l . '_excerpt', 'type' => 'textarea', 'rows' => 3];
		$lf[] = ['key' => $l . '_content_f', 'label' => 'Текст (' . $L . ')', 'name' => $l . '_content', 'type' => 'wysiwyg', 'media_upload' => 1];
	}
	acf_add_local_field_group([
		'key' => 'group_vz_lang_content',
		'title' => 'Переводы: узбекский и английский',
		'fields' => $lf,
		'location' => [
			[['param' => 'post_type', 'operator' => '==', 'value' => 'post']],
			[['param' => 'post_type', 'operator' => '==', 'value' => 'page']],
			[['param' => 'post_type', 'operator' => '==', 'value' => 'product']],
		],
		'menu_order' => 20,
	]);
	acf_add_local_field_group([
		'key' => 'group_vz_lang_term',
		'title' => 'Переводы названия',
		'fields' => [
			['key' => 'term_name_uz', 'label' => 'Название (UZ)', 'name' => 'name_uz', 'type' => 'text'],
			['key' => 'term_name_en', 'label' => 'Название (EN)', 'name' => 'name_en', 'type' => 'text'],
		],
		'location' => [
			[['param' => 'taxonomy', 'operator' => '==', 'value' => 'product_cat']],
			[['param' => 'taxonomy', 'operator' => '==', 'value' => 'product_season']],
			[['param' => 'taxonomy', 'operator' => '==', 'value' => 'product_age']],
			[['param' => 'taxonomy', 'operator' => '==', 'value' => 'product_gender']],
			[['param' => 'taxonomy', 'operator' => '==', 'value' => 'category']],
		],
	]);
	acf_add_local_field_group([
		'key' => 'group_vz_lang_menu',
		'title' => 'Переводы пункта меню',
		'fields' => [
			['key' => 'menu_title_uz', 'label' => 'Название (UZ)', 'name' => 'title_uz', 'type' => 'text'],
			['key' => 'menu_title_en', 'label' => 'Название (EN)', 'name' => 'title_en', 'type' => 'text'],
		],
		'location' => [[['param' => 'nav_menu_item', 'operator' => '==', 'value' => 'all']]],
	]);
});

/** Подсказка, если стоит бесплатный ACF без повторителей/галереи/страницы настроек. */
add_action('admin_notices', function () {
	if (!current_user_can('manage_options')) return;
	$missing = !function_exists('acf_add_local_field_group') ? 'не установлен ACF' : (!function_exists('acf_add_options_page') ? 'в установленной версии ACF нет страницы «Настройки сайта», повторителей и галереи (они есть только в ACF PRO)' : '');
	if (!$missing) return;
	echo '<div class="notice notice-error"><p><strong>Тема Vesmir:</strong> ' . esc_html($missing) . '. Установите <b>ACF PRO</b> или бесплатный <b>Secure Custom Fields</b> (там эти функции включены), а обычный ACF отключите.</p></div>';
});
