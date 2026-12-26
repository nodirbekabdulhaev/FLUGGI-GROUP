import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import meetingPlanner from './meeting-planner';
import registerNotify from './notify';
import registerHscroll from './hscroll';
import pipelineBoard from './kanban';
import registerCharts from './charts';
import agenda from './agenda';

/**
 * Общие помощники интерфейса. Страницы — серверные (Blade), Alpine добавляет интерактивность:
 * меню, модальные окна, Kanban, подтверждения, автообновление счётчиков.
 */

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** fetch с CSRF и JSON; ошибка сервера → исключение с текстом ответа. */
window.api = async (url, { method = 'GET', body, headers = {} } = {}) => {
    // FormData и двоичные данные (часть файла при загрузке частями) уходят как есть
    const raw = body instanceof FormData || body instanceof Blob || body instanceof ArrayBuffer;
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf(),
            ...(body && !raw ? { 'Content-Type': 'application/json' } : {}),
            ...headers,
        },
        body: body && !raw ? JSON.stringify(body) : body,
    });
    if (res.status === 401) {
        window.location.href = '/login';
        throw new Error('401');
    }
    const data = res.headers.get('content-type')?.includes('json') ? await res.json() : null;
    if (!res.ok) {
        const message = data?.message ?? `HTTP ${res.status}`;
        const error = new Error(message);
        error.status = res.status;
        error.errors = data?.errors ?? {};
        throw error;
    }
    return data;
};

/** Всплывающее сообщение: window.toast('Сохранено') / window.toast('Ошибка', 'error'). */
window.toast = (text, type = 'ok') => window.dispatchEvent(new CustomEvent('toast', { detail: { text, type } }));

document.addEventListener('alpine:init', () => {
    Alpine.data('toasts', () => ({
        items: [],
        push({ text, type }) {
            const id = Date.now() + Math.random();
            this.items.push({ id, text, type });
            setTimeout(() => (this.items = this.items.filter((i) => i.id !== id)), 4000);
        },
    }));
});

// Подтверждение опасных действий: <form data-confirm="Удалить?">
document.addEventListener('submit', (e) => {
    const message = e.target.dataset?.confirm;
    if (message && !window.confirm(message)) e.preventDefault();
});

// Повторная отправка формы двойным кликом: блокируем кнопку после первой отправки
document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    e.target.querySelectorAll('button[type="submit"]').forEach((b) => {
        setTimeout(() => (b.disabled = true), 0);
    });
});

/**
 * Поля сумм: <input data-money> (и для совместимости — все input[inputmode="decimal"]).
 * Пока вводят, целая часть делится пробелами по 3 цифры («10 000 000»), дробная — через точку
 * (запятая превращается в точку), не больше data-decimals знаков (по умолчанию 2). Минус — только
 * с data-allow-negative. На сервер уходит число без пробелов (событие formdata); сервер тоже
 * принимает «10 000 000,50» — на случай выключенного JavaScript.
 */
const MONEY_SELECTOR = 'input[data-money], input[inputmode="decimal"]';
const SPACES = /[\s   ]/g;
const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

const moneyOptions = (el) => {
    const d = parseInt(el.dataset.decimals ?? '', 10);
    return { decimals: Number.isFinite(d) && d >= 0 ? d : 2, negative: el.hasAttribute('data-allow-negative') };
};

/** «10000000,5» → «10 000 000.5». typing=false (значение с сервера/из JS): лишние знаки после точки не обрезаются, кроме нулей. */
const formatMoney = (raw, { decimals = 2, negative = false } = {}, typing = true) => {
    let s = String(raw ?? '').replace(SPACES, '').replace(/,/g, '.');
    if (s === '') return '';
    const neg = negative && s.startsWith('-');
    s = s.replace(/[^\d.]/g, '');
    const dot = s.indexOf('.');
    let int = dot === -1 ? s : s.slice(0, dot);
    let frac = dot === -1 || decimals === 0 ? null : s.slice(dot + 1).replace(/\./g, '');
    if (frac !== null && frac.length > decimals) {
        frac = typing ? frac.slice(0, decimals) : frac.replace(/0+$/, '').padEnd(decimals, '0');
    }
    int = int.replace(/^0+(?=\d)/, '');
    if (int === '' && frac !== null) int = '0';
    int = int.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

    return (neg ? '-' : '') + int + (frac !== null ? '.' + frac : '');
};

/** «10 000 000.50» → «10000000.50» (для собственных JSON-запросов из полей сумм). */
window.formatMoney = formatMoney;
window.unformatMoney = (v) => String(v ?? '').replace(SPACES, '').replace(/,/g, '.');

const enhanceMoney = (el) => {
    if (el._fluggiMoney || el.type === 'hidden') return;
    el._fluggiMoney = true;
    // Значение, которое ставит Alpine (x-model) или скрипт страницы, тоже показывается с пробелами
    Object.defineProperty(el, 'value', {
        configurable: true,
        get() {
            return nativeValue.get.call(this);
        },
        set(v) {
            nativeValue.set.call(this, formatMoney(v, moneyOptions(this), false));
        },
    });
    nativeValue.set.call(el, formatMoney(nativeValue.get.call(el), moneyOptions(el), false));
};

const enhanceMoneyIn = (root) => {
    if (root.nodeType !== 1) return;
    if (root.matches(MONEY_SELECTOR)) enhanceMoney(root);
    root.querySelectorAll(MONEY_SELECTOR).forEach(enhanceMoney);
};

// Перехват в фазе погружения — раньше x-model, чтобы модель получила уже отформатированное значение
document.addEventListener(
    'input',
    (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement) || !el.matches(MONEY_SELECTOR)) return;
        enhanceMoney(el);
        const before = nativeValue.get.call(el);
        const caret = el.selectionStart ?? before.length;
        // Сколько значимых символов (цифры, точка, минус) стояло до курсора
        const significant = before.slice(0, caret).replace(el.hasAttribute('data-allow-negative') ? /[^\d.,-]/g : /[^\d.,]/g, '').length;
        const after = formatMoney(before, moneyOptions(el), true);
        if (after === before) return;
        nativeValue.set.call(el, after);
        let pos = 0;
        for (let seen = 0; pos < after.length && seen < significant; pos++) {
            if (after[pos] !== ' ') seen++;
        }
        try {
            el.setSelectionRange(pos, pos);
        } catch (err) {
            // поле не поддерживает выделение — ничего не делаем
        }
    },
    true,
);

// При отправке формы (в том числе form.submit() и new FormData(form)) — числа без пробелов
document.addEventListener('formdata', (e) => {
    const names = new Set();
    for (const el of e.target.elements ?? []) {
        if (el instanceof HTMLInputElement && el.name && el.matches(MONEY_SELECTOR)) names.add(el.name);
    }
    names.forEach((name) => {
        const values = e.formData.getAll(name);
        e.formData.delete(name);
        values.forEach((v) => e.formData.append(name, typeof v === 'string' ? window.unformatMoney(v) : v));
    });
});

// Поля на странице, в модальных окнах и в строках, которые Alpine добавляет позже
const startMoney = () => {
    enhanceMoneyIn(document.body);
    new MutationObserver((mutations) => mutations.forEach((m) => m.addedNodes.forEach(enhanceMoneyIn))).observe(document.body, {
        childList: true,
        subtree: true,
    });
};
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', startMoney) : startMoney();
// Возврат «Назад» из кэша браузера — значения могли остаться без пробелов
window.addEventListener('pageshow', () => document.querySelectorAll(MONEY_SELECTOR).forEach((el) => (el.value = nativeValue.get.call(el))));

// PWA: service worker (кэширует только статику и офлайн-страницу)
if ('serviceWorker' in navigator && window.location.protocol === 'https:') {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// После действия (форма POST/PATCH/DELETE → возврат на ту же страницу) остаёмся там, где были, а не в начале страницы
const SCROLL_KEY = 'fluggi.scroll';
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || (form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
    // Открытая вкладка (#payments, #contracts…) живёт в адресе: добавляем её к action, браузер перенесёт её и на страницу после редиректа
    if (location.hash.length > 1 && form.action && !form.action.includes('#') && new URL(form.action, location.href).origin === location.origin) {
        form.action += location.hash;
    }
    try {
        sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ u: location.pathname + location.search, y: window.scrollY, t: Date.now() }));
    } catch (err) {
        // хранилище недоступно — страница просто откроется сверху
    }
});
(() => {
    try {
        const saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null');
        sessionStorage.removeItem(SCROLL_KEY);
        if (saved && saved.u === location.pathname + location.search && Date.now() - saved.t < 20000) {
            const go = () => window.scrollTo(0, saved.y);
            history.scrollRestoration = 'manual';
            go();
            window.addEventListener('load', go, { once: true });
            requestAnimationFrame(() => requestAnimationFrame(go));
        }
    } catch (err) {
        // ничего не восстанавливаем
    }
})();

window.Alpine = Alpine;
Alpine.plugin(collapse);
// Окно связи «счёт-фактура ↔ оплата»: открывается событием open-link {mode: 'tx'|'inv', id}; подгружает данные и подходящие варианты
Alpine.data('invLinker', () => ({
    d: null,
    loading: false,
    err: '',
    amounts: {},
    all: false,
    get shown() {
        return this.d ? this.d.candidates.filter((c) => this.all || c.match) : [];
    },
    get hidden() {
        return this.d ? this.d.candidates.length - this.d.candidates.filter((c) => c.match).length : 0;
    },
    async open({ mode, id }) {
        this.d = null;
        this.all = false;
        this.err = '';
        this.amounts = {};
        this.loading = true;
        this.$dispatch('open-modal', 'acc-link');
        try {
            const d = await window.api(mode === 'tx' ? `/accounting/operations/${id}/invoice-panel` : `/accounting/invoices/${id}/panel`);
            const best = d.candidates.find((c) => c.match);
            if (best) this.amounts[best.id] = String(Math.min(Number(best.left), Number(d.left)).toFixed(2));
            this.d = d;
        } catch (e) {
            this.err = e.message;
        }
        this.loading = false;
    },
    fmt(v) {
        return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(Number(v));
    },
}));
// Вкладки: стрелки «влево/вправо», когда не все помещаются; активная вкладка всегда видна
Alpine.data('tabsNav', () => ({
    left: false,
    right: false,
    init() {
        const nav = this.$refs.nav;
        const update = () => {
            this.left = nav.scrollLeft > 2;
            this.right = nav.scrollLeft < nav.scrollWidth - nav.clientWidth - 2;
        };
        nav.addEventListener('scroll', update, { passive: true });
        new ResizeObserver(update).observe(nav);
        const active = nav.querySelector('[aria-current="page"]');
        if (active) nav.scrollLeft = Math.max(0, active.offsetLeft - nav.clientWidth / 2 + active.offsetWidth / 2);
        update();
    },
    go(dir) {
        this.$refs.nav.scrollBy({ left: dir * Math.max(160, this.$refs.nav.clientWidth * 0.6), behavior: 'smooth' });
    },
}));
// Выпадающее меню («⋯»): если при открытии выходит за край экрана (на телефоне кнопка у левого края), сдвигается внутрь
Alpine.directive('clamp', (el, _, { cleanup }) => {
    let was = false;
    const fix = () => {
        const vis = getComputedStyle(el).display !== 'none';
        if (vis && !was) {
            el.style.transform = '';
            const r = el.getBoundingClientRect();
            const vw = document.documentElement.clientWidth;
            const dx = r.left < 8 ? 8 - r.left : r.right > vw - 8 ? vw - 8 - r.right : 0;
            if (dx) el.style.transform = `translateX(${dx}px)`;
        }
        was = vis;
    };
    const mo = new MutationObserver(fix);
    mo.observe(el, { attributes: true, attributeFilter: ['style'] });
    cleanup(() => mo.disconnect());
});
Alpine.data('meetingPlanner', meetingPlanner);
window.pipelineBoard = pipelineBoard;
registerNotify(Alpine);
registerHscroll(Alpine);
registerCharts(Alpine);
Alpine.data('agenda', agenda);
Alpine.start();

/*
 * Маска телефона для всех <input type="tel">: +998 90 750 75 07.
 * Номер без «+» считается узбекским (код 998 подставляется сам); иностранный вводится с «+» и не меняется.
 */
const PHONE_SELECTOR = 'input[type="tel"], input[data-phone]';
const formatPhone = (raw, erasing = false) => {
    const v = String(raw ?? '').trim();
    if (v === '') return '';
    if (v.startsWith('+') && !v.replace(/\D/g, '').startsWith('998') && !'998'.startsWith(v.replace(/\D/g, ''))) return v; // иностранный номер
    let d = v.replace(/\D/g, '');
    if (!d.startsWith('998')) {
        if ('998'.startsWith(d)) return v; // «9», «99»: пока неясно, код страны это или начало местного номера
        d = '998' + d;
    }
    if (erasing && d.length <= 3) return '';
    d = d.slice(0, 12);
    const p = [d.slice(0, 3), d.slice(3, 5), d.slice(5, 8), d.slice(8, 10), d.slice(10, 12)].filter(Boolean);
    return '+' + p.join(' ');
};
const applyPhone = (el, erasing = false) => {
    const f = formatPhone(el.value, erasing);
    if (f !== el.value) {
        el.value = f;
        try { el.setSelectionRange(f.length, f.length); } catch (e) { /* поле не поддерживает выделение */ }
    }
};
document.addEventListener('input', (e) => {
    const el = e.target;
    if (el instanceof HTMLInputElement && el.matches(PHONE_SELECTOR)) applyPhone(el, String(e.inputType || '').startsWith('delete'));
});
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(PHONE_SELECTOR).forEach((el) => { if (el.value) applyPhone(el); }));
