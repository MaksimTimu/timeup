/* TimeUp: меню, подтверждения действий, обратный отсчёт, форма публикации окна, опрос уведомлений */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // Мобильное меню
  const burger = $('.burger'), nav = $('#nav');
  if (burger && nav) burger.addEventListener('click', () => {
    const open = nav.classList.toggle('open');
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  // Подтверждение необратимых действий (отмена записи)
  $$('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
    if (!window.confirm(f.dataset.confirm)) e.preventDefault();
  }));

  // Защита от двойной отправки форм
  $$('form[method="post"]').forEach(f => f.addEventListener('submit', () => {
    const b = f.querySelector('button[type="submit"], button:not([type])');
    if (b) setTimeout(() => { b.disabled = true; }, 0);
  }));

  // Фильтры каталога: смена списка сразу применяет фильтр
  $$('form[data-autosubmit] select').forEach(s => s.addEventListener('change', () => s.form.submit()));

  // Обратный отсчёт до начала окна
  const cd = $('[data-countdown]');
  if (cd) {
    const end = new Date(cd.dataset.countdown).getTime();
    const tick = () => {
      let s = Math.max(0, Math.floor((end - Date.now()) / 1000));
      const d = Math.floor(s / 86400); s %= 86400;
      const h = Math.floor(s / 3600); s %= 3600;
      const m = Math.floor(s / 60);
      cd.textContent = (d ? d + ' д ' : '') + h + ' ч ' + String(m).padStart(2, '0') + ' мин';
    };
    tick(); setInterval(tick, 30000);
  }

  // Форма публикации окна: быстрые скидки и минимальная цена
  const form = $('[data-slot-form]');
  if (form) {
    const svc = $('[data-service]', form), price = $('[data-price-input]', form);
    const base = () => parseFloat(svc.selectedOptions[0].dataset.price || '0');
    const setDisc = p => { price.value = Math.round(base() * (1 - p / 100) / 50) * 50; };
    $$('[data-discount]', form).forEach(b => b.addEventListener('click', () => setDisc(+b.dataset.discount)));
    svc.addEventListener('change', () => setDisc(20));
    if (!price.value) setDisc(20);
    const drop = $('[data-drop]', form), minBox = $('[data-min]', form);
    drop.addEventListener('change', () => {
      minBox.hidden = !drop.checked;
      const inp = minBox.querySelector('input');
      inp.required = drop.checked;
      if (drop.checked && !inp.value) inp.value = Math.round(price.value * 0.8 / 50) * 50;
    });
  }

  // Счётчик непрочитанных уведомлений — опрос раз в минуту
  const bell = $('[data-bell]');
  if (bell) {
    const api = (document.querySelector('.logo').getAttribute('href') || './') + 'api/notifications.php';
    setInterval(() => {
      fetch(api, { credentials: 'same-origin' }).then(r => r.json()).then(j => {
        let b = bell.querySelector('.badge');
        if (j.unread && !b) { b = document.createElement('i'); b.className = 'badge'; bell.append(' ', b); }
        if (b) { if (j.unread) b.textContent = j.unread; else b.remove(); }
      }).catch(() => {});
    }, 60000);
  }
})();
