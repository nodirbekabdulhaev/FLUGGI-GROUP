<?php
/** Заявки: e-mail + Telegram. Принимает обычную отправку и AJAX (попап). */
defined('ABSPATH') || exit;

add_action('init', function () {
	register_post_type('vz_lead', [
		'labels' => ['name' => 'Заявки', 'singular_name' => 'Заявка', 'menu_name' => 'Заявки', 'all_items' => 'Все заявки', 'search_items' => 'Найти заявку', 'not_found' => 'Заявок пока нет', 'edit_item' => 'Заявка'],
		'public' => false, 'show_ui' => true, 'show_in_menu' => true, 'menu_icon' => 'dashicons-email-alt', 'menu_position' => 6,
		'supports' => ['title'], 'capability_type' => 'post', 'map_meta_cap' => true,
		'capabilities' => ['create_posts' => 'do_not_allow'],
	]);
});
add_action('add_meta_boxes', function () {
	add_meta_box('vz_lead', 'Данные заявки', function ($post) {
		$rows = ['product' => 'Товар', 'name' => 'Имя', 'phone' => 'Телефон', 'email' => 'E-mail', 'message' => 'Сообщение', 'page' => 'Страница', 'mail' => 'Письмо на почту', 'tg' => 'Telegram'];
		echo '<table class="form-table"><tbody>';
		foreach ($rows as $k => $label) {
			$v = get_post_meta($post->ID, '_vz_' . $k, true);
			echo '<tr><th>' . esc_html($label) . '</th><td>' . nl2br(esc_html((string) $v)) . '</td></tr>';
		}
		echo '</tbody></table>';
	}, 'vz_lead', 'normal', 'high');
});
add_filter('manage_vz_lead_posts_columns', function () {
	return ['cb' => '<input type="checkbox">', 'title' => 'Заявка', 'vz_phone' => 'Телефон', 'vz_product' => 'Товар', 'vz_mail' => 'Почта', 'vz_tg' => 'Telegram', 'date' => 'Дата'];
});
add_action('manage_vz_lead_posts_custom_column', function ($col, $id) {
	$map = ['vz_phone' => '_vz_phone', 'vz_product' => '_vz_product', 'vz_mail' => '_vz_mail', 'vz_tg' => '_vz_tg'];
	if (isset($map[$col])) echo esc_html((string) get_post_meta($id, $map[$col], true));
}, 10, 2);

/** Отправка в Telegram: [успех, текст ошибки]. */
function vz_telegram_send($text) {
	$token = function_exists('get_field') ? trim((string) get_field('tg_token', 'option')) : '';
	$chats = function_exists('get_field') ? (string) get_field('tg_chat_ids', 'option') : '';
	if ($token === '' || trim($chats) === '') return [null, 'не настроен'];

	$ok = false; $err = '';
	foreach (array_filter(array_map('trim', explode(',', $chats))) as $chat) {
		$res = wp_remote_post('https://api.telegram.org/bot' . $token . '/sendMessage', [
			'timeout' => 10,
			'body' => ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true'],
		]);
		if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) { $ok = true; continue; }
		$err = is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_body($res);
		$err = str_replace($token, '***', $err);
	}
	return [$ok, $ok ? '' : $err];
}

/** Заявка сохраняется в базе всегда; почта и Telegram — дополнительно. true = заявка принята. */
function vz_process_lead() {
	if (in_array($_POST['lang'] ?? '', VZ_LANGS, true)) vz_set_lang($_POST['lang']);
	if (!empty($_POST['vz_website'])) return true; // honeypot: боту отвечаем «успехом»

	$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
	$key = 'vz_rl_' . md5($ip);
	$n = (int) get_transient($key);
	if ($n >= 8) return false;
	set_transient($key, $n + 1, 10 * MINUTE_IN_SECONDS);

	$type    = (isset($_POST['vz_type']) && $_POST['vz_type'] === 'subscribe') ? 'subscribe' : 'lead';
	$name    = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
	$phone   = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
	$email   = sanitize_email(wp_unslash($_POST['email'] ?? ''));
	$msg     = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
	$product = sanitize_text_field(wp_unslash($_POST['product'] ?? ''));
	$page    = esc_url_raw(wp_unslash($_POST['page_url'] ?? ''));

	if (($type === 'subscribe' && !is_email($email)) || ($type === 'lead' && $phone === '' && !is_email($email))) return false;

	$title = $type === 'subscribe' ? 'Подписка на новости' : ($product ? 'Заявка на товар' : 'Новая заявка');

	// 1) База данных
	$id = wp_insert_post(['post_type' => 'vz_lead', 'post_status' => 'publish', 'post_title' => trim($title . ': ' . ($name ?: ($phone ?: $email)))], true);
	$saved = $id && !is_wp_error($id);
	if ($saved) foreach (['product' => $product, 'name' => $name, 'phone' => $phone, 'email' => $email, 'message' => $msg, 'page' => $page] as $k => $v) update_post_meta($id, '_vz_' . $k, $v);

	// 2) E-mail
	$to = function_exists('get_field') ? get_field('form_recipient', 'option') : '';
	$to = is_email($to) ? $to : get_option('admin_email');
	$body = "$title\n\nТовар: $product\nИмя: $name\nТелефон: $phone\nE-mail: $email\n\nСообщение:\n$msg\n\nСтраница: $page";
	$mail_ok = (bool) wp_mail($to, $title . ' — ' . get_bloginfo('name'), $body, is_email($email) ? ['Reply-To: ' . $email] : []);

	// 3) Telegram
	$h = function ($s) { return esc_html($s); };
	$tg = '<b>' . $h($title) . '</b>' . "\n";
	if ($product) $tg .= "\n📦 " . $h($product);
	if ($name)    $tg .= "\n👤 " . $h($name);
	if ($phone)   $tg .= "\n📞 " . $h($phone);
	if ($email)   $tg .= "\n✉️ " . $h($email);
	if ($msg)     $tg .= "\n\n💬 " . $h($msg);
	if ($page)    $tg .= "\n\n" . $h($page);
	[$tg_ok, $tg_err] = vz_telegram_send($tg);

	if ($saved) {
		update_post_meta($id, '_vz_mail', $mail_ok ? 'отправлено' : 'ОШИБКА: сервер не отправил письмо (нужен SMTP-плагин)');
		update_post_meta($id, '_vz_tg', $tg_ok === null ? 'не настроен' : ($tg_ok ? 'отправлено' : 'ОШИБКА: ' . $tg_err));
	}
	return $saved || $mail_ok || $tg_ok;
}

function vz_lead_ajax() { // попап и формы через fetch
	if (vz_process_lead()) wp_send_json_success(['message' => vz_o('form_success')]);
	wp_send_json_error(['message' => vz_t('Не удалось отправить. Проверьте поля и повторите.')], 400);
}
add_action('wp_ajax_nopriv_vz_lead', 'vz_lead_ajax');
add_action('wp_ajax_vz_lead', 'vz_lead_ajax');

function vz_lead_post() { // обычная отправка (без JS)
	if (in_array($_POST['lang'] ?? '', VZ_LANGS, true)) vz_set_lang($_POST['lang']);
	$back = remove_query_arg(['sent', 'err'], wp_get_referer() ?: home_url('/'));
	wp_safe_redirect(add_query_arg(vz_process_lead() ? 'sent' : 'err', 1, $back) . '#sorov');
	exit;
}
add_action('admin_post_nopriv_vz_lead', 'vz_lead_post');
add_action('admin_post_vz_lead', 'vz_lead_post');

