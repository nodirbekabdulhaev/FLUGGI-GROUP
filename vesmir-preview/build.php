<?php
// Рендерит тему в статичные index.html (ru) и uz/index.html с заглушками WP. Запуск: php build.php
define('ABSPATH', 1);
$lang = $argv[1] ?? 'ru';
$_SERVER['REQUEST_URI'] = $lang === 'ru' ? '/' : "/$lang/";
$T = dirname(__DIR__) . '/vesmir-theme';
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);} function wp_kses_post($s){return $s;}
function get_option($k){return $k==='home'?'https://vesmir.uz':0;} function get_queried_object_id(){return 0;} function get_queried_object(){return null;}
function get_field($n,$id=null){return null;} function is_admin(){return false;} function add_filter(){} function add_action(){}
function untrailingslashit($s){return rtrim($s,'/');} function wp_redirect(){} function parse_url_x(){}
function is_front_page(){return true;} function is_404(){return false;} function is_search(){return false;} function is_singular(){return false;}
function home_url($p=''){return './';} function admin_url($p=''){return '#';} function get_post_type_archive_link(){return '#products';}
function bloginfo($k){echo $k==='name'?'Vesmir':($k==='charset'?'UTF-8':'');}
function language_attributes(){echo 'lang="'.(['ru'=>'ru-RU','uz'=>'uz-UZ','en'=>'en-US'][$GLOBALS['vz_lang']]).'"';} function body_class(){echo 'class="home"';}
function vz_front_id(){return 0;}
function is_page_template($t=""){return false;}
function get_theme_file_uri($p=''){return ($GLOBALS['vz_lang']==='ru'?'':'../').$p;}
function wp_head(){echo '<title>Vesmir</title><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Unbounded:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700&display=swap"><link rel="stylesheet" href="'.($GLOBALS['vz_lang']==='ru'?'':'../').'assets/css/main.css">';}
function wp_footer(){echo '<script>window.vzData={ajax:"#",lang:"'.$GLOBALS['vz_lang'].'",net:"x"}</script><script src="'.($GLOBALS['vz_lang']==='ru'?'':'../').'assets/js/main.js" defer></script>';} function wp_body_open(){}
function has_custom_logo(){return false;} function wp_nonce_field(){}
function get_template_part($s,$n=null){global $T; include "$T/$s-$n.php";}
function get_header(){global $T; include "$T/header.php";} function get_footer(){global $T; include "$T/footer.php";}
function wp_trim_words($s){return $s;} function wp_get_attachment_image_url(){return '';}
function is_home(){return false;} function current_user_can(){return false;} function wp_reset_postdata(){}
class WP_Query{function have_posts(){return false;}}
require "$T/inc/defaults.php"; require "$T/inc/defaults-uz.php"; require "$T/inc/defaults-en.php"; require "$T/inc/i18n.php"; require "$T/inc/helpers.php";
function vz_form_notice(){}
function vz_menu($l,$c='nav__list'){vz_menu_fallback();}
function vz_menu_fallback(){echo '<ul class="nav__list">';foreach(['#about'=>'О нас','#segment'=>'Для кого?'] as $h=>$l)echo '<li><a href="'.$h.'">'.vz_t($l).'</a></li>';echo '</ul>';}
ob_start(); include "$T/front-page.php"; $html = ob_get_clean();
$out = $lang === 'ru' ? __DIR__.'/index.html' : __DIR__."/$lang/index.html";
@mkdir(dirname($out)); file_put_contents($out,$html); echo "$lang: ".strlen($html)." bytes\n";
