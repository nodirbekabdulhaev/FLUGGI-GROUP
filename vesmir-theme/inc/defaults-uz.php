<?php
/** Узбекские значения по умолчанию (латиница). Перед запуском стоит показать носителю языка. */
defined('ABSPATH') || exit;

function vz_defaults_uz() {
	return [
		'hero_title' => 'Bolalar trikotaj kiyimlarini ishlab chiqarish',
		'hero_text' => '<p>Bizning kompaniya yangi tug‘ilgan chaqaloqlardan o‘smirlargacha bo‘lgan bolalar uchun yuqori sifatli trikotaj kiyimlar ishlab chiqarishga ixtisoslashgan.</p><p>Biz tabiiy matolardan tayyorlangan, sifat va qulaylikning barcha standartlariga javob beradigan qulay, xavfsiz va zamonaviy kiyimlarni taklif qilamiz. Ishlab chiqarish har bir bosqichda nazorat qilinadigan zamonaviy uskunalarda amalga oshiriladi.</p><p>Biz O‘zbekiston va MDH bo‘ylab brendlar, distribyutorlar va ulgurji xaridorlar bilan ishlaymiz.</p>',
		'hero_file_text' => 'Tijoriy taklifni yuklab olish',
		'hero_btn_text' => 'Bog‘lanish',
		'hero_stats' => [
			['value' => '0–12', 'label' => 'yosh — xaridorlarimiz yoshi'],
			['value' => '80–95%', 'label' => 'matodagi paxta ulushi'],
			['value' => '100%', 'label' => 'to‘liq ishlab chiqarish sikli'],
		],
		'partners_title' => 'Bizga ishonishadi',
		'mission_title' => 'Missiya, maqsadlar va qadriyatlar',
		'about_title' => 'Kompaniya haqida:',
		'about_items' => [
			['icon' => '👶', 'title' => 'Bolalar trikotaj kiyimlarini ulgurji ishlab chiqarish', 'text' => 'Bizning kompaniya — O‘zbekiston va MDH mamlakatlari bozorida faoliyat yuritayotgan bolalar trikotaj kiyimlarining ishonchli ishlab chiqaruvchisi. Biz 0 yoshdan 12 yoshgacha bo‘lgan bolalar uchun qulay, amaliy va sifatli kiyimlar yaratishga ixtisoslashganmiz. Asosiy ustuvorlik — bolaning xavfsizligi va qulayligi, shuning uchun faqat sinovdan o‘tgan, asosan paxta ulushi yuqori (80–95%) matolardan hamda gipoallergen furnituradan foydalanamiz.'],
			['icon' => '🧵', 'title' => 'To‘liq ishlab chiqarish sikli', 'text' => 'Biz butun jarayonni nazorat qilamiz — dizayn ishlab chiqish va xomashyo xarididan tortib tikish va tayyor mahsulotni qadoqlashgacha. Ishlab chiqarish sexlari sifatni yo‘qotmasdan katta hajmlarda mahsulot chiqarish imkonini beradigan zamonaviy uskunalar bilan jihozlangan. O‘z fabrikalarimiz va tajribali mutaxassislar jamoasi tufayli barqaror muddatlar, moslashuvchan shartlar va raqobatbardosh narxlarni taklif qilamiz.'],
		],
		'segments_title' => 'Ishlab chiqarishimiz kimlarga mos:',
		'segments_btn_text' => 'Bugun boshlash',
		'segments' => [
			['title' => 'Beqaror hududlardagi ishlab chiqaruvchilar uchun', 'text' => 'Agar kompaniyangiz logistikasi buzilgan yoki siyosiy beqaror hududda joylashgan bo‘lsa va barqaror ishlab chiqarishni ta’minlay olmasangiz — biz O‘zbekistondagi ishonchli ishlab chiqarish bazangiz bo‘lishga tayyormiz.', 'btn_url' => '#sorov'],
			['title' => 'O‘z brendini yaratmoqchi bo‘lganlar uchun', 'text' => 'G‘oyadan tayyor mahsulotgacha bo‘lgan yo‘lni birga o‘tishda yordam beramiz. Sifatli va raqobatbardosh mahsulot yaratmoqchi bo‘lgan tadbirkorlar bilan ishlaymiz.', 'btn_url' => '#sorov'],
			['title' => 'Davlat muassasalari uchun korporativ tikuv', 'text' => 'Bolalar kiyimlarini ommaviy tikish zarur bo‘lgan maktablar, bolalar bog‘chalari va O‘zbekistondagi boshqa davlat muassasalariga hamkorlik taklif qilamiz.', 'btn_url' => '#sorov'],
			['title' => 'O‘zbekistonlik ishlab chiqaruvchilar', 'text' => 'Agar buyurtmalaringiz juda ko‘p bo‘lib, ularni o‘z vaqtida bajara olmayotgan bo‘lsangiz — biz ishonchli hamkor bo‘lishga tayyormiz.', 'btn_url' => '#sorov'],
			['title' => 'Bolalar sport maktablari', 'text' => 'Bolalar sport maktablari va to‘garaklari uchun trikotaj sport kiyimlari ishlab chiqarishni taklif qilamiz.', 'btn_url' => '#sorov'],
			['title' => 'Wildberries va Ozon sotuvchilari', 'text' => 'Biz marketplace talablarini hisobga olgan holda sifatli kiyimlarni qulay narxlarda ishlab chiqaramiz: birkalar, qadoq, shtrix-kodlar va seriyalilik — hammasi kalit topshirish asosida.', 'btn_url' => '#sorov'],
			['title' => 'Uzum Market sotuvchilari', 'text' => 'Uzum Market’da sotish uchun juda mos — bolalar trikotajini sizning brendingiz ostida yoki markasiz ommaviy tikishni taklif qilamiz.', 'btn_url' => '#sorov'],
			['title' => 'Importyorlar uchun ulgurji', 'text' => 'Mahalliy ishlab chiqarish cheklangan yoki mavjud bo‘lmagan mamlakatlardagi importyorlar uchun bolalar trikotaj kiyimlarini ishonchli va barqaror ishlab chiqarishni taklif qilamiz.', 'btn_url' => '#sorov'],
		],
		'products_title' => 'Mahsulotlarimiz:', 'products_all' => 'Ko‘proq ko‘rish', 'products_empty' => 'Mahsulotlar tez orada paydo bo‘ladi.',
		'popup_title' => 'Ariza qoldirish', 'popup_text' => 'Aloqa ma’lumotlaringizni qoldiring — biz siz bilan bog‘lanib, shartlarni muhokama qilamiz.',
		'product_btn' => 'Ariza to‘ldirish', 'catalog_title' => 'Mahsulotlar', 'catalog_all' => 'Barchasi',
		'blog_title' => 'Blogimiz:', 'blog_more' => 'Batafsil',
		'contact_title' => 'Biz bilan bog‘laning:', 'contact_address_label' => 'Manzilimiz:', 'contact_phone_label' => 'Aloqa:',
		'form_title' => 'Eng yaxshi taklifni olish uchun bugun bog‘laning!', 'form_btn' => 'Yuborish',
		'form_success' => 'Rahmat! Tez orada siz bilan bog‘lanamiz.',
		'address' => 'Qo‘qon sh., Navbahor ko‘chasi, 11-d',
		'header_cta_text' => 'Ariza qoldirish', 'subscribe_title' => 'Yangiliklarga obuna bo‘lish',
		'copyright' => '© 2025 — «DDD KIDS» MChJ. Barcha huquqlar himoyalangan.',
		'dev_text' => 'Veb-saytlar ishlab chiqish: Fluggi Group',
		'seo_title' => 'Bolalar trikotaj kiyimlarini ulgurji ishlab chiqarish — O‘zbekiston | Vesmir',
		'seo_description' => 'Yangi tug‘ilgan chaqaloqlardan o‘smirlargacha bo‘lgan bolalar uchun yuqori sifatli trikotaj kiyimlar ishlab chiqarish. O‘zbekiston va MDH bo‘ylab ulgurji ta’minot. Qo‘qon.',
	];
}
