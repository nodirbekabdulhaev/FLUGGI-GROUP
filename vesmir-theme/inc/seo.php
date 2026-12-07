<?php
/**
 * SEO средствами темы, без плагинов: title, description, canonical, robots, hreflang,
 * Open Graph / Twitter, JSON-LD (Organization, WebSite, Product, BreadcrumbList, ItemList),
 * sitemap.xml с языковыми версиями, robots.txt, аналитика и коды верификации.
 * Если стоит Yoast / Rank Math / AIOSEO — тема не дублирует их теги, карту сайта и разметку.
 */
defined('ABSPATH') || exit;

function vz_seo_external() {
	return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION');
}

/* ---------- Вспомогательные функции ---------- */

function vz_brand() {
	return trim((string) vz_o('brand_name')) ?: get_bloginfo('name');
}

/** Адрес относительного пути в нужном языке. */
function vz_url_lang($url, $lang) {
	$root = untrailingslashit(get_option('home'));
	$rel = strpos($url, $root) === 0 ? substr($url, strlen($root)) : '/';
	if ($rel === '' || $rel[0] !== '/') $rel = '/' . ltrim($rel, '/');
	return $root . ($lang === 'ru' ? '' : '/' . $lang) . $rel;
}

function vz_seo_is_filtered() {
	foreach (['season', 'age', 'gender', 'product_cat'] as $q) {
		if (isset($_GET[$q]) && $_GET[$q] !== '') return true;
	}
	return false;
}

function vz_seo_noindex() {
	if (vz_o('noindex_all')) return true;
	if (is_404() || is_search()) return true;
	if (is_singular() && function_exists('get_field') && get_field('seo_noindex', get_queried_object_id())) return true;
	if (is_post_type_archive('product') && vz_seo_is_filtered()) return true;
	return false;
}

function vz_seo_title_text() {
	if (is_front_page()) return trim((string) vz_o('seo_title'));
	if (is_singular() && function_exists('get_field')) {
		$t = trim((string) vz_fl('seo_t', get_queried_object_id()));
		if ($t !== '') return $t;
	}
	if (is_post_type_archive('product')) return vz_t('Продукция') . ' — ' . vz_brand();
	return '';
}

function vz_seo_desc_text() {
	$d = '';
	if (is_front_page() || is_post_type_archive('product')) {
		$d = (string) vz_o('seo_description');
	} elseif (is_singular()) {
		$id = get_queried_object_id();
		$d = (string) vz_fl('seo_d', $id);
		if ($d === '' && get_post_type($id) === 'product') $d = (string) vz_product_short($id);
		if ($d === '') $d = (string) get_the_excerpt($id);
		if ($d === '') $d = (string) get_post_field('post_content', $id);
	} elseif (is_tax()) {
		$d = term_description();
		if ($d === '') $d = single_term_title('', false) . ' — ' . vz_brand();
	}
	$d = wp_strip_all_tags(strip_shortcodes((string) $d));
	$d = trim(preg_replace('/\s+/u', ' ', $d));
	return wp_trim_words($d, 28, '…');
}

function vz_seo_image() {
	$img = '';
	if (is_singular()) {
		$id = get_queried_object_id();
		if (function_exists('get_field')) $img = vz_img(get_field('seo_img', $id), 'large');
		if (!$img) $img = get_post_type($id) === 'product' ? vz_product_image($id, 'large') : (get_the_post_thumbnail_url($id, 'large') ?: '');
	}
	if (!$img && function_exists('get_field')) {
		$img = vz_img(get_field('og_image', 'option'), 'large') ?: vz_img(get_field('logo', 'option'), 'large');
	}
	return $img;
}

function vz_seo_canonical() {
	$url = vz_switch_url(vz_lang());
	return is_front_page() ? trailingslashit($url) : $url;
}

/* ---------- Title ---------- */
add_filter('pre_get_document_title', function ($t) {
	if (vz_seo_external()) return $t;
	$mine = vz_seo_title_text();
	return $mine !== '' ? $mine : $t;
});
add_filter('document_title_separator', function () { return '—'; });

/* ---------- robots / canonical ---------- */
add_action('wp', function () {
	if (!vz_seo_external()) remove_action('wp_head', 'rel_canonical');
});
add_filter('wp_robots', function ($r) {
	if (vz_seo_external()) return $r;
	if (vz_seo_noindex()) {
		$r['noindex'] = true;
		$r['follow'] = true;
		unset($r['max-image-preview']);
	} else {
		$r['max-image-preview'] = 'large';
		$r['max-snippet'] = '-1';
	}
	return $r;
});

/* ---------- Головные теги ---------- */
add_action('wp_head', function () {
	if (is_404() || is_search()) return;

	// Верификация поисковиков
	foreach (['verify_google' => 'google-site-verification', 'verify_yandex' => 'yandex-verification', 'verify_bing' => 'msvalidate.01'] as $k => $name) {
		$v = trim((string) vz_o($k));
		if ($v !== '' && is_front_page()) printf('<meta name="%s" content="%s">' . "\n", esc_attr($name), esc_attr($v));
	}

	// hreflang и canonical
	if (!vz_seo_noindex()) {
		foreach (VZ_LANGS as $l) {
			printf('<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr($l), esc_url(vz_switch_url($l)));
		}
		printf('<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url(vz_switch_url('ru')));
	}

	if (vz_seo_external()) return;
	$url = vz_seo_canonical();
	printf('<link rel="canonical" href="%s">' . "\n", esc_url($url));

	$title = wp_get_document_title();
	$desc = vz_seo_desc_text();
	$img = vz_seo_image();
	$loc = ['ru' => 'ru_RU', 'uz' => 'uz_UZ', 'en' => 'en_US'];

	if ($desc) printf('<meta name="description" content="%s">' . "\n", esc_attr($desc));
	$type = is_front_page() ? 'website' : (is_singular('product') ? 'product' : (is_singular() ? 'article' : 'website'));
	printf('<meta property="og:type" content="%s">' . "\n", $type);
	printf('<meta property="og:site_name" content="%s">' . "\n", esc_attr(vz_brand()));
	printf('<meta property="og:title" content="%s">' . "\n", esc_attr($title));
	if ($desc) printf('<meta property="og:description" content="%s">' . "\n", esc_attr($desc));
	printf('<meta property="og:url" content="%s">' . "\n", esc_url($url));
	printf('<meta property="og:locale" content="%s">' . "\n", $loc[vz_lang()]);
	foreach (VZ_LANGS as $l) if ($l !== vz_lang()) printf('<meta property="og:locale:alternate" content="%s">' . "\n", $loc[$l]);
	if ($img) {
		printf('<meta property="og:image" content="%s">' . "\n", esc_url($img));
		printf('<meta name="twitter:image" content="%s">' . "\n", esc_url($img));
	}
	echo '<meta name="twitter:card" content="' . ($img ? 'summary_large_image' : 'summary') . '">' . "\n";
	printf('<meta name="twitter:title" content="%s">' . "\n", esc_attr($title));
	if ($desc) printf('<meta name="twitter:description" content="%s">' . "\n", esc_attr($desc));
}, 5);

/* ---------- JSON-LD ---------- */
function vz_ld($data) {
	echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
}

function vz_ld_org() {
	$home = trailingslashit(get_option('home'));
	$logo = function_exists('get_field') ? vz_img_full(get_field('logo', 'option')) : '';
	$org = ['@type' => 'Organization', '@id' => $home . '#organization', 'name' => vz_brand(), 'url' => $home];
	if ($logo) $org['logo'] = $logo;
	if ($tel = trim((string) vz_o('phone'))) $org['telephone'] = $tel;
	if ($mail = trim((string) vz_o('email'))) $org['email'] = $mail;
	if ($addr = trim((string) vz_o('address'))) $org['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $addr, 'addressCountry' => 'UZ'];
	if ($pr = trim((string) vz_o('org_price_range'))) $org['priceRange'] = $pr;
	$same = [];
	$soc = function_exists('get_field') ? get_field('socials', 'option') : [];
	if (is_array($soc)) foreach ($soc as $r) if (!empty($r['url'])) $same[] = $r['url'];
	if ($same) $org['sameAs'] = $same;
	return $org;
}

function vz_ld_breadcrumbs(array $items) {
	$list = [];
	foreach (array_values($items) as $i => $it) {
		$list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => wp_strip_all_tags($it[0]), 'item' => $it[1]];
	}
	return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

add_action('wp_head', function () {
	if (vz_seo_external() || is_404() || is_search() || vz_seo_noindex()) return;
	$home = trailingslashit(get_option('home'));
	$lang = vz_lang();
	$homeL = trailingslashit(vz_url_lang($home, $lang));
	$archive = get_post_type_archive_link('product');

	if (is_front_page()) {
		$org = vz_ld_org();
		$org['@context'] = 'https://schema.org';
		vz_ld($org);
		vz_ld(['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $home . '#website', 'url' => $homeL, 'name' => vz_brand(),
			'inLanguage' => ['ru-RU', 'uz-UZ', 'en-US'], 'publisher' => ['@id' => $home . '#organization']]);
		return;
	}

	$crumbs = [[vz_t('Главная'), $homeL]];

	if (is_post_type_archive('product') || is_tax()) {
		$crumbs[] = [vz_t('Продукция'), $archive];
		if (is_tax()) $crumbs[] = [single_term_title('', false), vz_seo_canonical()];
		vz_ld(vz_ld_breadcrumbs($crumbs));
		global $wp_query;
		$els = []; $i = 0;
		foreach ((array) $wp_query->posts as $p) {
			$els[] = ['@type' => 'ListItem', 'position' => ++$i, 'url' => get_permalink($p), 'name' => get_the_title($p)];
		}
		if ($els) vz_ld(['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => wp_get_document_title(), 'url' => vz_seo_canonical(),
			'inLanguage' => $lang, 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $els]]);
		return;
	}

	if (is_singular('product')) {
		$id = get_queried_object_id();
		$name = get_the_title($id);
		$crumbs[] = [vz_t('Продукция'), $archive];
		$terms = get_the_terms($id, 'product_cat');
		if ($terms && !is_wp_error($terms)) $crumbs[] = [vz_term_name($terms[0]), vz_url_lang(get_term_link($terms[0]), $lang)];
		$crumbs[] = [$name, vz_seo_canonical()];
		vz_ld(vz_ld_breadcrumbs($crumbs));

		$imgs = [];
		$g = function_exists('get_field') ? get_field('p_gallery', $id) : [];
		if (is_array($g)) foreach ($g as $im) if ($u = vz_img_full($im)) $imgs[] = $u;
		if (!$imgs && ($u = vz_product_image($id, 'full'))) $imgs[] = $u;

		$p = ['@context' => 'https://schema.org', '@type' => 'Product', '@id' => vz_seo_canonical() . '#product', 'name' => $name,
			'url' => vz_seo_canonical(), 'inLanguage' => $lang, 'brand' => ['@type' => 'Brand', 'name' => vz_brand()],
			'manufacturer' => ['@id' => $home . '#organization']];
		if ($d = vz_seo_desc_text()) $p['description'] = $d;
		if ($imgs) $p['image'] = $imgs;
		if ($terms && !is_wp_error($terms)) $p['category'] = vz_term_name($terms[0]);
		if ($fab = trim((string) vz_fl('p_fabric', $id))) $p['material'] = $fab;
		if ($age = trim((string) vz_fl('p_age', $id))) $p['audience'] = ['@type' => 'PeopleAudience', 'suggestedAge' => ['@type' => 'QuantitativeValue', 'name' => $age]];
		$props = [];
		$specs = function_exists('get_field') ? get_field('p_specs', $id) : [];
		if (is_array($specs)) foreach ($specs as $r) {
			$n = vz_row($r, 'name'); $v = vz_row($r, 'value');
			if ($n !== '' && $v !== '') $props[] = ['@type' => 'PropertyValue', 'name' => $n, 'value' => $v];
		}
		if ($props) $p['additionalProperty'] = $props;
		// Цена — только если в поле есть число; иначе предложение без цены невалидно, его опускаем.
		$price = (string) vz_fl('p_price', $id);
		if ($price !== '' && preg_match('/\d[\d\s.,]*/u', $price, $m) && ($num = (float) str_replace([' ', ','], ['', '.'], trim($m[0]))) > 0) {
			$p['offers'] = ['@type' => 'Offer', 'price' => $num, 'priceCurrency' => 'UZS', 'availability' => 'https://schema.org/InStock', 'url' => vz_seo_canonical(),
				'seller' => ['@id' => $home . '#organization']];
		}
		vz_ld($p);
		return;
	}

	if (is_singular()) {
		$id = get_queried_object_id();
		$crumbs[] = [get_the_title($id), vz_seo_canonical()];
		vz_ld(vz_ld_breadcrumbs($crumbs));
	}
}, 20);

/* ---------- Аналитика ---------- */
function vz_track_on() {
	return !(is_user_logged_in() && current_user_can('edit_posts')) && !is_preview();
}

add_action('wp_head', function () {
	if (!vz_track_on()) return;
	$gtm = preg_replace('/[^A-Za-z0-9-]/', '', (string) vz_o('gtm_id'));
	$ga = preg_replace('/[^A-Za-z0-9-]/', '', (string) vz_o('ga_id'));
	$ym = preg_replace('/\D/', '', (string) vz_o('ym_id'));
	$fb = preg_replace('/\D/', '', (string) vz_o('fb_pixel'));

	if ($gtm) {
		echo "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . esc_js($gtm) . "');</script>\n";
	} elseif ($ga) {
		echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr($ga) . '"></script>' . "\n";
		echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . esc_js($ga) . "');</script>\n";
	}
	if ($ym) {
		echo "<script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,'script','https://mc.yandex.ru/metrika/tag.js','ym');ym(" . (int) $ym . ",'init',{clickmap:true,trackLinks:true,accurateTrackBounce:true,webvisor:true});</script>\n";
	}
	if ($fb) {
		echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . esc_js($fb) . "');fbq('track','PageView');</script>\n";
	}
}, 6);

add_action('wp_body_open', function () {
	if (!vz_track_on()) return;
	$gtm = preg_replace('/[^A-Za-z0-9-]/', '', (string) vz_o('gtm_id'));
	if ($gtm) echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr($gtm) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	$ym = preg_replace('/\D/', '', (string) vz_o('ym_id'));
	if ($ym) echo '<noscript><div><img src="https://mc.yandex.ru/watch/' . (int) $ym . '" style="position:absolute;left:-9999px" alt=""></div></noscript>' . "\n";
});

/* ---------- Карта сайта /sitemap.xml (все языки + xhtml:link) ---------- */
add_filter('wp_sitemaps_enabled', function ($on) { return vz_seo_external() ? $on : false; });

function vz_sitemap_xml() {
	$cached = get_transient('vz_sitemap_v1');
	if ($cached) return $cached;

	$home = untrailingslashit(get_option('home'));
	$entries = []; // [relative path, lastmod, changefreq, priority]
	$entries[] = ['/', current_time('Y-m-d'), 'weekly', '1.0'];
	$entries[] = [str_replace($home, '', get_post_type_archive_link('product')), current_time('Y-m-d'), 'weekly', '0.9'];

	$front = (int) get_option('page_on_front');
	$q = get_posts(['post_type' => ['product', 'page'], 'post_status' => 'publish', 'posts_per_page' => 5000, 'no_found_rows' => true,
		'orderby' => 'modified', 'order' => 'DESC', 'post__not_in' => $front ? [$front] : []]);
	foreach ($q as $p) {
		if (function_exists('get_field') && get_field('seo_noindex', $p->ID)) continue;
		$entries[] = [str_replace($home, '', get_permalink($p)), mysql2date('Y-m-d', $p->post_modified_gmt, false), $p->post_type === 'product' ? 'monthly' : 'yearly', $p->post_type === 'product' ? '0.8' : '0.5'];
	}
	foreach (['product_cat', 'product_season', 'product_age', 'product_gender'] as $tax) {
		$terms = get_terms(['taxonomy' => $tax, 'hide_empty' => true]);
		if (is_wp_error($terms)) continue;
		foreach ($terms as $t) {
			$l = get_term_link($t);
			if (!is_wp_error($l)) $entries[] = [str_replace($home, '', $l), current_time('Y-m-d'), 'weekly', '0.6'];
		}
	}

	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
	foreach ($entries as $e) {
		$rel = $e[0] === '' ? '/' : $e[0];
		foreach (VZ_LANGS as $l) {
			$loc = $home . ($l === 'ru' ? '' : '/' . $l) . $rel;
			$xml .= "<url><loc>" . esc_url($loc) . "</loc><lastmod>" . esc_html($e[1]) . "</lastmod><changefreq>{$e[2]}</changefreq><priority>{$e[3]}</priority>";
			foreach (VZ_LANGS as $a) {
				$xml .= '<xhtml:link rel="alternate" hreflang="' . $a . '" href="' . esc_url($home . ($a === 'ru' ? '' : '/' . $a) . $rel) . '"/>';
			}
			$xml .= '<xhtml:link rel="alternate" hreflang="x-default" href="' . esc_url($home . $rel) . '"/>';
			$xml .= "</url>\n";
		}
	}
	$xml .= '</urlset>';
	set_transient('vz_sitemap_v1', $xml, 12 * HOUR_IN_SECONDS);
	return $xml;
}

add_action('init', function () {
	if (vz_seo_external() || vz_o('noindex_all')) return;
	$rel = $GLOBALS['vz_rel'] ?? '';
	if ($rel === '/wp-sitemap.xml') { wp_redirect(home_url('/sitemap.xml'), 301); exit; }
	if ($rel !== '/sitemap.xml') return;
	status_header(200);
	header('Content-Type: application/xml; charset=UTF-8');
	header('X-Robots-Tag: noindex, follow');
	echo vz_sitemap_xml(); // phpcs:ignore -- XML собран с экранированием
	exit;
}, 99);

foreach (['save_post', 'deleted_post', 'edited_term', 'created_term', 'delete_term', 'switch_theme'] as $h) {
	add_action($h, function () { delete_transient('vz_sitemap_v1'); });
}

/* ---------- robots.txt ---------- */
add_filter('robots_txt', function ($out, $public) {
	if (vz_seo_external()) return $out;
	if (!$public || vz_o('noindex_all')) return "User-agent: *\nDisallow: /\n";
	$home = untrailingslashit(get_option('home'));
	$out = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /?s=\nDisallow: /*?s=\nDisallow: /search/\n";
	if ($extra = trim((string) vz_o('robots_extra'))) $out .= $extra . "\n";
	return $out . "\nSitemap: " . $home . "/sitemap.xml\n";
}, 99, 2);
