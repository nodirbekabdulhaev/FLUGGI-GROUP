<?php
/** Заявки: e-mail + Telegram. Принимает обычную отправку и AJAX (попап). */
defined('ABSPATH') || exit;

function vz_telegram_send($text) {
	$token = function_exists('get_field') ? trim((string) get_field('tg_token', 'option')) : '';
	$chats = function_exists('get_field') ? (string) get_field('tg_chat_ids', 'option') : '';
	if ($token === '' || trim($chats) === '') return false;

	$ok = false;
	foreach (array_filter(array_map('trim', explode(',', $chats))) as $chat) {
		$res = wp_remote_post('https://api.telegram.org/bot' . $token . '/sendMessage', [
			'timeout' => 10,
			'body' => ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true'],
		]);
		if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) $ok = true;
		elseif (defined('WP_DEBUG') && WP_DEBUG) error_log('Vesmir Telegram: ' . (is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_body($res)));
	}
	return $ok;
}

/** Возвращает true, если заявка ушла хотя бы одним каналом. */
function vz_process_lead() {
	if (($_POST['lang'] ?? '') === 'uz') $GLOBALS['vz_lang'] = 'uz';
	// Honeypot: боту отвечаем «успехом», ничего не отправляя.
	if (!empty($_POST['vz_website'])) return true;

	$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
	$key = 'vz_rl_' . md5($ip);
	$n = (int) get_transient($key);
	if ($n >= 5) return false;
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

	// E-mail
	$to = function_exists('get_field') ? get_field('form_recipient', 'option') : '';
	$to = is_email($to) ? $to : get_option('admin_email');
	$body = "$title\n\nТовар: $product\nИмя: $name\nТелефон: $phone\nE-mail: $email\n\nСообщение:\n$msg\n\nСтраница: $page";
	$sent = wp_mail($to, $title . ' — ' . get_bloginfo('name'), $body, is_email($email) ? ['Reply-To: ' . $email] : []);

	// Telegram
	$h = function ($s) { return esc_html($s); };
	$tg = '<b>' . $h($title) . '</b> · ' . $h(get_bloginfo('name')) . "\n";
	if ($product) $tg .= "\n📦 " . $h($product);
	if ($name)    $tg .= "\n👤 " . $h($name);
	if ($phone)   $tg .= "\n📞 " . $h($phone);
	if ($email)   $tg .= "\n✉️ " . $h($email);
	if ($msg)     $tg .= "\n\n💬 " . $h($msg);
	if ($page)    $tg .= "\n\n" . $h($page);
	$tg_ok = vz_telegram_send($tg);

	return $sent || $tg_ok;
}

function vz_lead_post() { // обычная отправка (без JS)
	if (($_POST['lang'] ?? '') === 'uz') $GLOBALS['vz_lang'] = 'uz';
	$back = remove_query_arg(['sent', 'err'], wp_get_referer() ?: home_url('/'));
	wp_safe_redirect(add_query_arg(vz_process_lead() ? 'sent' : 'err', 1, $back) . '#sorov');
	exit;
}
add_action('admin_post_nopriv_vz_lead', 'vz_lead_post');
add_action('admin_post_vz_lead', 'vz_lead_post');

function vz_lead_ajax() { // попап и формы через fetch
	if (vz_process_lead()) {
		wp_send_json_success(['message' => vz_o('form_success')]);
	}
	wp_send_json_error(['message' => vz_t('Не удалось отправить. Проверьте поля и повторите.')], 400);
}
add_action('wp_ajax_nopriv_vz_lead', 'vz_lead_ajax');
add_action('wp_ajax_vz_lead', 'vz_lead_ajax');
