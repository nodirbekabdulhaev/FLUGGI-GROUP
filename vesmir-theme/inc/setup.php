<?php
/**
 * Первичная сборка сайта: страницы, меню, постоянные ссылки + импорт картинок по умолчанию.
 * Ничего не перезаписывает, если оно уже настроено.
 */
defined('ABSPATH') || exit;

function vz_front_id() {
	return (int) get_option('page_on_front');
}

/** Страница «О нас» с шаблоном page-about.php: создаётся, если её ещё нет. */
function vz_ensure_about_page() {
	if (vz_about_id()) return;
	$id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'О нас', 'post_name' => 'about', 'meta_input' => ['_wp_page_template' => 'page-about.php']]);
	return $id && !is_wp_error($id) ? $id : 0;
}
add_action('admin_init', function () { // для сайтов, где тема уже была активна
	if (get_option('vz_about_v1') || !current_user_can('manage_options')) return;
	update_option('vz_about_v1', 1, false);
	vz_ensure_about_page();
});

function vz_setup_site() {
	// Постоянные ссылки
	if (!get_option('permalink_structure')) {
		update_option('permalink_structure', '/%year%/%monthnum%/%day%/%postname%/');
	}

	// Главная и страница блога
	if (!vz_front_id()) {
		$id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Главная', 'post_name' => 'home']);
		if ($id && !is_wp_error($id)) {
			update_option('show_on_front', 'page');
			update_option('page_on_front', $id);
		}
	}

	vz_ensure_about_page();

	// Меню
	$loc = get_theme_mod('nav_menu_locations', []);
	if (empty($loc['primary'])) {
		$items = [
			['Продукция', get_post_type_archive_link('product') ?: home_url('/products/')],
			['О нас', home_url('/#about')],
			['Для кого?', home_url('/#segment')],
		];
		$loc['primary'] = vz_make_menu('Главное меню', $items);
	}
	if (empty($loc['footer'])) {
		$loc['footer'] = vz_make_menu('Меню в футере', [
			['Продукция', get_post_type_archive_link('product') ?: home_url('/products/')],
			['О нас', home_url('/#about')],
			['Контакты', home_url('/#contacts')],
		]);
	}
	set_theme_mod('nav_menu_locations', $loc);

	flush_rewrite_rules();
}
// after_switch_theme срабатывает после init, типы записей уже зарегистрированы
add_action('after_switch_theme', 'vz_setup_site');

function vz_make_menu($name, $items) {
	$exists = wp_get_nav_menu_object($name);
	if ($exists) return (int) $exists->term_id;
	$menu = wp_create_nav_menu($name);
	if (is_wp_error($menu)) return 0;
	foreach ($items as $i => $it) {
		wp_update_nav_menu_item($menu, 0, [
			'menu-item-title' => $it[0], 'menu-item-url' => $it[1], 'menu-item-type' => 'custom',
			'menu-item-status' => 'publish', 'menu-item-position' => $i + 1,
		]);
	}
	return (int) $menu;
}

/* ---------- Импорт картинок с vesmir.uz в медиабиблиотеку ---------- */

function vz_import_list() {
	$d = vz_defaults();
	// Адрес картинки первого экрана приблизительный: импортёр сначала ищет файл photo_5… в медиабиблиотеке.
	return [['hero_image', home_url('/wp-content/uploads/2025/05/photo_5_2025-05-28_18-04-30-819x1024.jpg')], ['about_image', $d['about_image']], ['hero_file', $d['hero_file']], ['partners', '']];
}

add_action('admin_menu', function () {
	add_management_page('Импорт Vesmir', 'Импорт Vesmir', 'manage_options', 'vz-import', function () {
		$total = count(vz_import_list());
		$nonce = wp_create_nonce('vz_import');
		?>
		<div class="wrap">
			<h1>Импорт картинок и файлов</h1>
			<p>Загрузит в вашу медиабиблиотеку картинки первого экрана и «О компании» и PDF коммерческого предложения с текущего vesmir.uz (всего <?php echo (int) $total; ?> файла) и сразу подставит их в поля главной страницы. Запускайте, пока старый сайт доступен. Повторный запуск пропускает уже загруженное.</p>
			<p><button class="button button-primary" id="vz-go">Импортировать</button></p>
			<pre id="vz-log" style="background:#fff;padding:12px;max-height:340px;overflow:auto"></pre>
		</div>
		<script>
		(function(){
			var i=0,total=<?php echo (int) $total; ?>,log=document.getElementById('vz-log'),btn=document.getElementById('vz-go');
			function step(){
				var f=new FormData();f.append('action','vz_import_step');f.append('i',i);f.append('_n','<?php echo esc_js($nonce); ?>');
				fetch(ajaxurl,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
					log.textContent+=(j.data&&j.data.msg||'ошибка')+"\n";
					i+=(j.data&&j.data.n)||1;
					if(j.success&&i<total){step()}else{btn.disabled=false;log.textContent+="Готово.\n"}
				}).catch(function(){log.textContent+="Сбой сети на шаге "+i+"\n";btn.disabled=false});
			}
			btn.addEventListener('click',function(){btn.disabled=true;i=0;log.textContent='';step()});
		})();
		</script>
		<?php
	});
});

add_action('wp_ajax_vz_import_step', function () {
	if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_n'] ?? '', 'vz_import')) wp_send_json_error(['msg' => 'Нет прав']);
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	set_time_limit(120);

	$list = vz_import_list();
	$i = (int) ($_POST['i'] ?? 0);
	if (!isset($list[$i])) wp_send_json_success(['msg' => 'Конец списка', 'n' => 1]);
	[$field, $url] = $list[$i];

	if ($field === 'partners') { // логотипы партнёров: ищем в медиабиблиотеке по названию
		global $wpdb;
		$front = vz_front_id();
		$rows = []; $log = [];
		foreach (['Mittivoy' => 'mittivoy', 'Leylek Kids' => 'leylek', 'Koz Times In' => 'koz', 'Arzon Trikotaj' => 'arzon'] as $name => $needle) {
			$like = '%' . $wpdb->esc_like($needle) . '%';
			$aid = (int) $wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attached_file' WHERE p.post_type='attachment' AND p.post_mime_type LIKE 'image/%%' AND (m.meta_value LIKE %s OR p.post_title LIKE %s) ORDER BY p.ID DESC LIMIT 1", $like, $like));
			$rows[] = ['logo' => $aid ?: '', 'name' => $name, 'url' => ''];
			$log[] = $aid ? "✓ $name → #$aid" : "✗ $name: логотип не найден";
		}
		if ($front && function_exists('update_field')) {
			update_field('f_partners', $rows, $front);
			$ids = array_values(array_filter(array_column($rows, 'logo')));
			if ($ids) update_field('f_partners_logos', $ids, $front);
		}
		wp_send_json_success(['msg' => "Партнёры:\n  " . implode("\n  ", $log) . "\n  Где логотипа нет — загрузите его вручную: Страницы → Главная → «Нам доверяют».", 'n' => 1]);
	}

	// уже загружали этот URL?
	$found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_vz_src', 'meta_value' => $url]);
	// уже есть в медиабиблиотеке под тем же именем файла (старый сайт — тот же WordPress)?
	if (!$found) {
		global $wpdb;
		$base = preg_replace('/-\d+x\d+(?=\.\w+$)/', '', basename(parse_url($url, PHP_URL_PATH)));
		$stem = pathinfo($base, PATHINFO_FILENAME);
		$stem = preg_replace('/_\d{4}-\d{2}-\d{2}.*$/', '', $stem); // photo_5_2025-05-28_18-04-30 -> photo_5
		$like = '%' . $wpdb->esc_like($stem) . '%';
		$row = $wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attached_file' WHERE p.post_type='attachment' AND m.meta_value LIKE %s ORDER BY p.ID DESC LIMIT 1", $like));
		if ($row) $found = [(int) $row];
	}
	if ($found) {
		$aid = (int) $found[0]; $msg = "= найдено в медиафайлах (#$aid): " . basename($url);
	} else {
		$tmp = download_url($url, 60);
		if (is_wp_error($tmp)) wp_send_json_success(['msg' => "✗ не нашлось ни в медиафайлах, ни по адресу ($url): " . $tmp->get_error_message() . ". Выберите картинку вручную: Страницы → Главная → вкладка «Первый экран» / «О компании».", 'n' => 1]);
		$aid = media_handle_sideload(['name' => basename(parse_url($url, PHP_URL_PATH)), 'tmp_name' => $tmp], 0);
		if (is_wp_error($aid)) { @unlink($tmp); wp_send_json_success(['msg' => "✗ ошибка ($url): " . $aid->get_error_message(), 'n' => 1]); }
		update_post_meta($aid, '_vz_src', $url);
		$msg = "✓ загружено: $url";
	}

	// сохранить в ACF-поля главной
	$front = vz_front_id();
	if ($front && function_exists('update_field')) {
		if ($field === 'gallery') {
			$ids = array_map('intval', (array) get_option('vz_import_gallery', []));
			if (!in_array($aid, $ids, true)) $ids[] = $aid;
			update_option('vz_import_gallery', $ids, false);
			update_field('f_gallery', $ids, $front);
		} else {
			$key = ['hero_image' => 'f_hero_image', 'about_image' => 'f_about_image', 'hero_file' => 'f_hero_file'][$field];
			update_field($key, $aid, $front);
		}
	}
	wp_send_json_success(['msg' => $msg, 'n' => 1]);
});
