(function () {
	var d = document, root = d.documentElement;
	root.classList.add('js');

	var header = d.querySelector('.header');
	var onScroll = function () { header && header.classList.toggle('is-stuck', window.scrollY > 8); };
	onScroll();
	window.addEventListener('scroll', onScroll, { passive: true });

	var burger = d.querySelector('.burger'), nav = d.getElementById('nav');
	if (burger && nav) {
		var set = function (open) {
			nav.classList.toggle('is-open', open);
			burger.setAttribute('aria-expanded', open ? 'true' : 'false');
		};
		burger.addEventListener('click', function () { set(!nav.classList.contains('is-open')); });
		nav.addEventListener('click', function (e) { if (e.target.closest('a')) set(false); });
	}

	// Лайтбокс галереи
	var box = d.querySelector('.lightbox');
	if (box) {
		var img = box.querySelector('img');
		var close = function () { box.hidden = true; img.removeAttribute('src'); };
		d.addEventListener('click', function (e) {
			var a = e.target.closest('.gallery__item');
			if (a) { e.preventDefault(); img.src = a.href; box.hidden = false; return; }
			if (!box.hidden && e.target !== img) close();
		});
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) close(); });
	}

	// Плавное появление блоков
	var targets = d.querySelectorAll('.section__title, .seg, .feature, .product, .partner, .mission__card, .value, .form');
	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (es) {
			es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
		}, { rootMargin: '0px 0px -8% 0px' });
		targets.forEach(function (t) { t.classList.add('reveal'); io.observe(t); });
	}
})();

// Попап заявки и отправка форм без перезагрузки
(function () {
	var d = document;
	var modal = d.getElementById('lead-modal');

	function open(product) {
		if (!modal) return;
		modal.querySelector('[name=product]').value = product || '';
		var tag = modal.querySelector('.modal__product');
		tag.textContent = product || '';
		tag.hidden = !product;
		modal.hidden = false;
		d.body.classList.add('modal-open');
		var first = modal.querySelector('input[name=name]');
		first && first.focus();
	}
	function close() { if (modal) { modal.hidden = true; d.body.classList.remove('modal-open'); } }

	d.addEventListener('click', function (e) {
		var t = e.target.closest('[data-popup="lead"]');
		if (t) { e.preventDefault(); open(t.getAttribute('data-product')); return; }
		if (modal && !modal.hidden && (e.target === modal || e.target.closest('[data-close]'))) close();
	});
	d.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

	d.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.matches || !form.querySelector('input[name=action][value=vz_lead]') || !window.fetch || !window.vzData) return;
		e.preventDefault();
		var data = new FormData(form);
		data.set('page_url', location.href.split('#')[0]);
		data.set('lang', vzData.lang);
		var btn = form.querySelector('button[type=submit]');
		var note = form.querySelector('.notice');
		if (!note) { note = d.createElement('p'); note.className = 'notice'; form.insertBefore(note, btn); }
		btn.disabled = true;
		fetch(vzData.ajax, { method: 'POST', body: data, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				note.hidden = false;
				note.className = 'notice ' + (j.success ? 'notice--ok' : 'notice--err');
				note.textContent = (j.data && j.data.message) || '';
				if (j.success) {
					form.reset();
					if (modal && modal.contains(form)) setTimeout(close, 2500);
				}
			})
			.catch(function () { form.submit(); })
			.then(function () { btn.disabled = false; });
	});
})();


// Слайдер продукции
(function () {
	var d = document;
	document.querySelectorAll('[data-slider]').forEach(function (box) {
		var track = box.querySelector('.slider__track');
		var prev = box.querySelector('.slider__btn--prev'), next = box.querySelector('.slider__btn--next');
		function upd() {
			prev.disabled = track.scrollLeft < 8;
			next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
		}
		function go(dir) { track.scrollBy({ left: dir * track.clientWidth * 0.85, behavior: 'smooth' }); }
		prev.addEventListener('click', function () { go(-1); });
		next.addEventListener('click', function () { go(1); });
		track.addEventListener('scroll', upd, { passive: true });
		window.addEventListener('resize', upd);
		upd();

		// Точки (для слайдера «Для кого»)
		var dots = box.querySelector('.slider__dots');
		if (dots && box.hasAttribute('data-dots')) {
			var slides = Array.prototype.slice.call(track.children);
			slides.forEach(function (sl, i) {
				var b = d.createElement('button');
				b.type = 'button'; b.setAttribute('aria-label', (i + 1) + '');
				b.addEventListener('click', function () { track.scrollTo({ left: sl.offsetLeft - track.offsetLeft, behavior: 'smooth' }); });
				dots.appendChild(b);
			});
			var mark = function () {
				var cur = 0, best = 1e9;
				slides.forEach(function (sl, i) {
					var dist = Math.abs(sl.offsetLeft - track.offsetLeft - track.scrollLeft);
					if (dist < best) { best = dist; cur = i; }
				});
				Array.prototype.forEach.call(dots.children, function (b, i) { b.classList.toggle('is-on', i === cur); });
			};
			track.addEventListener('scroll', mark, { passive: true });
			mark();
		}
	});

	// Видео первого экрана: постер (картинка) виден сразу, видео добавляется поверх после загрузки страницы
	var hm = d.querySelector('.hero__media--video');
	if (hm) {
		var mq = window.matchMedia('(max-width: 900px)');
		var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var hv = null;
		var setSrc = function () {
			if (still) return; // без анимации: остаётся постер
			var src = hm.getAttribute(mq.matches ? 'data-mobile' : 'data-desktop');
			if (!hv) {
				hv = d.createElement('video');
				hv.muted = true; hv.loop = true; hv.playsInline = true; hv.autoplay = true;
				hv.setAttribute('muted', ''); hv.setAttribute('playsinline', ''); hv.setAttribute('aria-hidden', 'true'); hv.tabIndex = -1;
				hv.addEventListener('playing', function () { hv.classList.add('is-on'); });
				hm.appendChild(hv);
			}
			if (hv.getAttribute('src') !== src) { hv.classList.remove('is-on'); hv.setAttribute('src', src); hv.load(); }
			var p = hv.play(); if (p && p.catch) p.catch(function () {});
		};
		var start = function () { (window.requestIdleCallback || function (f) { setTimeout(f, 200); })(setSrc); };
		if (d.readyState === 'complete') start(); else window.addEventListener('load', start);
		if (mq.addEventListener) mq.addEventListener('change', function () { if (hv) setSrc(); });
	}

	// Прилипание слайдеров: после загрузки (см. комментарий в CSS)
	var snapOn = function () { setTimeout(function () { root.classList.add('snap-ready'); }, 1500); };
	if (d.readyState === 'complete') snapOn(); else window.addEventListener('load', snapOn);
})();
