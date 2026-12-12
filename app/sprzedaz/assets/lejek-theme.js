(() => {
  'use strict';

  // Osobna, techniczna preferencja motywu; bez identyfikatorów i danych klientów.
  const cookieName = '__Host-rezerwia-lejek-theme';
  const root = document.documentElement;
  const isHttps = window.location.protocol === 'https:';

  // Akceptujemy wyłącznie dwie stałe wartości. Brak lub błąd oznacza motyw jasny.
  function readTheme() {
    if (!isHttps) return 'light';
    try {
      const entries = document.cookie.split(';').map(value => value.trim());
      const matches = entries.filter(value => value.startsWith(cookieName + '='));
      return matches.length === 1 && matches[0] === cookieName + '=dark' ? 'dark' : 'light';
    } catch {
      return 'light';
    }
  }

  // Ustawienie przed renderowaniem CSS, bez interpretacji dowolnego kodu z cookie.
  function applyTheme(theme) {
    root.dataset.lejekTheme = theme === 'dark' ? 'dark' : 'light';
  }

  // Ciasteczko host-only, HTTPS, 180 dni; zapis tylko po decyzji użytkownika.
  function saveTheme(theme) {
    if (!isHttps) return;
    try {
      document.cookie = cookieName + '=' + (theme === 'dark' ? 'dark' : 'light') +
        '; Path=/; Max-Age=15552000; Secure; SameSite=Lax';
    } catch {
      // Przy zablokowanych cookies motyw pozostaje aktywny w bieżącym dokumencie.
    }
  }

  // Synchronizacja przełącznika z motywem; natywny button obsługuje klawiaturę.
  function initSwitch() {
    const toggle = document.getElementById('lejek-theme-switch');
    if (!toggle) return;
    toggle.setAttribute('aria-checked', String(root.dataset.lejekTheme === 'dark'));
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
      const theme = root.dataset.lejekTheme === 'dark' ? 'light' : 'dark';
      applyTheme(theme);
      toggle.setAttribute('aria-checked', String(theme === 'dark'));
      saveTheme(theme);
    });
  }

  applyTheme(readTheme());
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSwitch, { once: true });
  } else {
    initSwitch();
  }
})();
