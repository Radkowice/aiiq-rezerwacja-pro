(() => {
  'use strict';

  // Kalkulator operuje wyłącznie w pamięci strony; nie zapisuje ani nie wysyła danych.
  const defaults = Object.freeze({ contacts: 10, minutes: 4, days: 22, rate: 100, reduction: 50 });
  const bounds = Object.freeze({ contacts: [0, 60], minutes: [1, 20], days: [1, 31], rate: [0, 500] });
  const fields = Object.fromEntries(Object.keys(defaults).map(key => [key, document.getElementById(key)]));
  const outputs = Object.fromEntries(['monthly-time', 'yearly-time', 'saved-time', 'saved-value', 'calc-error'].map(key => [key, document.getElementById(key)]));
  const reset = document.getElementById('calc-reset');
  if (!reset || Object.values(fields).some(el => !el) || Object.values(outputs).some(el => !el)) return;

  // Akceptujemy tylko liczby całkowite w określonym zakresie. Stawka jest opcjonalna.
  function readInteger(key) {
    const field = fields[key];
    const value = field.value.trim();
    if (key === 'rate' && value === '' && !field.validity.badInput) return null;
    const [min, max] = bounds[key];
    const number = Number(value);
    if (value === '' || !field.validity.valid || !Number.isInteger(number) || number < min || number > max) return NaN;
    return number;
  }

  // Prezentujemy czas w pełnych godzinach i minutach, z zaokrągleniem do minuty.
  function formatTime(minutes) {
    const rounded = Math.round(minutes);
    const hours = Math.floor(rounded / 60);
    const rest = rounded % 60;
    const formattedHours = new Intl.NumberFormat('pl-PL').format(hours);
    return hours ? `${formattedHours} godz.${rest ? ` ${rest} min` : ''}` : `${rest} min`;
  }

  // Nie pozostawiamy starych wyników po wpisaniu błędnych danych.
  function render() {
    const contacts = readInteger('contacts');
    const minutes = readInteger('minutes');
    const days = readInteger('days');
    const rate = readInteger('rate');
    const reduction = Number(fields.reduction.value);
    const valid = [contacts, minutes, days].every(Number.isFinite)
      && (rate === null || Number.isFinite(rate)) && [25, 50, 75].includes(reduction);
    outputs['calc-error'].hidden = valid;
    if (!valid) {
      for (const key of ['monthly-time', 'yearly-time', 'saved-time']) outputs[key].textContent = '—';
      outputs['saved-value'].textContent = 'Uzupełnij poprawne dane, aby obliczyć wartość czasu.';
      return;
    }
    const monthly = contacts * minutes * days;
    const yearly = monthly * 12;
    const saved = yearly * reduction / 100;
    outputs['monthly-time'].textContent = formatTime(monthly);
    outputs['yearly-time'].textContent = formatTime(yearly);
    outputs['saved-time'].textContent = formatTime(saved);
    outputs['saved-value'].textContent = rate === null
      ? 'Podaj stawkę godzinową, jeśli chcesz oszacować wartość tego czasu.'
      : `Szacowana wartość tego czasu: ${new Intl.NumberFormat('pl-PL', { style: 'currency', currency: 'PLN', maximumFractionDigits: 2 }).format(saved / 60 * rate)} rocznie`;
  }

  // Przywrócenie przykładu nie odświeża strony i nie wykonuje żądań HTTP.
  function restoreDefaults() {
    for (const [key, value] of Object.entries(defaults)) fields[key].value = String(value);
    render();
  }

  for (const field of Object.values(fields)) field.addEventListener('input', render);
  reset.addEventListener('click', restoreDefaults);
  render();
})();

// K29 v1.7 — galeria z istniejących, statycznych zrzutów; bez sieciowych API i zapisu danych.
(() => {
  'use strict';
  const dialog = document.getElementById('lejek-gallery');
  const image = document.getElementById('gallery-image');
  const status = document.getElementById('gallery-status');
  const error = document.getElementById('gallery-error');
  const close = document.getElementById('gallery-close');
  const zoom = document.getElementById('gallery-zoom');
  const imageWrap = document.getElementById('gallery-image-wrap');
  const prev = document.getElementById('gallery-prev');
  const next = document.getElementById('gallery-next');
  const links = Array.from(document.querySelectorAll('figure.shot > a.gallery-link'));
  if (!dialog || typeof dialog.showModal !== 'function' || !image || !status || !error || !close || !zoom || !imageWrap || !prev || !next || !links.length) return;
  // Linki pozostają działające bez JS; galeria korzysta wyłącznie z istniejących obrazów.
  const entries = [];
  const indices = new Map();
  for (const link of links) {
    const thumbnail = link.querySelector('img');
    const caption = link.closest('figure').querySelector('figcaption');
    if (!thumbnail || !caption || link.getAttribute('href') !== thumbnail.getAttribute('src')) continue;
    const src = thumbnail.getAttribute('src');
    if (!indices.has(src)) {
      indices.set(src, entries.length);
      entries.push({src, alt: thumbnail.alt, caption: caption.textContent});
    }
  }
  let current = 0;
  let opener = null;
  // Powiększenie do rozmiaru źródłowego; przewijanie wyłącznie w obrębie zdjęcia.
  function setZoom(active) {
    imageWrap.classList.toggle('is-zoomed', active);
    zoom.setAttribute('aria-pressed', String(active));
    zoom.textContent = active ? 'Dopasuj zdjęcie' : 'Powiększ';
    if (active) imageWrap.setAttribute('tabindex', '0');
    else imageWrap.removeAttribute('tabindex');
    imageWrap.scrollLeft = 0;
    imageWrap.scrollTop = 0;
  }
  zoom.addEventListener('click', () => setZoom(!imageWrap.classList.contains('is-zoomed')));
  // Zmiana zdjęcia i dostępny opis; brak interpretacji danych jako HTML.
  function show(index) {
    current = (index + entries.length) % entries.length;
    const entry = entries[current];
    setZoom(false);
    error.hidden = true;
    image.alt = entry.alt;
    image.src = entry.src;
    status.textContent = `${current + 1} / ${entries.length} — ${entry.caption}`;
  }
  for (const link of links) {
    const index = indices.get(link.getAttribute('href'));
    if (index === undefined) continue;
    link.addEventListener('click', event => {
      if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      try { dialog.showModal(); } catch { return; }
      event.preventDefault();
      opener = link;
      show(index);
      close.focus();
    });
  }
  image.addEventListener('error', () => { if (dialog.open) error.hidden = false; });
  close.addEventListener('click', () => dialog.close());
  prev.addEventListener('click', () => show(current - 1));
  next.addEventListener('click', () => show(current + 1));
  dialog.addEventListener('keydown', event => {
    if (event.target === imageWrap && imageWrap.classList.contains('is-zoomed')) return;
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      show(current + (event.key === 'ArrowLeft' ? -1 : 1));
    }
  });
  // Natywny dialog zapewnia Esc i izolację fokusu; po zamknięciu wracamy do miniatury.
  dialog.addEventListener('close', () => {
    setZoom(false);
    image.removeAttribute('src');
    if (opener) opener.focus({preventScroll:true});
    opener = null;
  });
})();
