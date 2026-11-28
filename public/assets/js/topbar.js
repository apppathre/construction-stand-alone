/**
 * Topbar: Profile Center panel + menu search + density + fullscreen.
 * Profile panel rises into place (connected nub) — does not drop from above.
 */
(function () {
  function qs(id) { return document.getElementById(id); }

  function togglePanel(btn, panel) {
    if (!btn || !panel) return;
    var open = panel.hidden === false;
    document.querySelectorAll('.topbar-panel').forEach(function (p) { p.hidden = true; });
    document.querySelectorAll('.topbar-trigger').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    if (!open) {
      panel.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      panel.classList.remove('is-rising');
      // Force reflow so rise animation restarts each open.
      void panel.offsetWidth;
      panel.classList.add('is-rising');
    }
  }

  document.addEventListener('click', function (e) {
    var profileBtn = qs('topbar-profile-btn');
    var profilePanel = qs('topbar-profile-panel');

    if (profileBtn && profileBtn.contains(e.target)) {
      e.preventDefault();
      e.stopPropagation();
      togglePanel(profileBtn, profilePanel);
      return;
    }
    if (e.target.closest('.topbar-panel')) {
      return;
    }
    if (!e.target.closest('.topbar-menu-item')) {
      document.querySelectorAll('.topbar-panel').forEach(function (p) { p.hidden = true; });
      document.querySelectorAll('.topbar-trigger').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    }
  });

  var fs = qs('topbar-fullscreen');
  if (fs) {
    fs.addEventListener('click', function () {
      if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.();
      } else {
        document.exitFullscreen?.();
      }
    });
  }

  var densityKey = 'construction.shell.density';
  var densitySteps = ['compact', 'comfortable', 'large'];
  function applyDensity(mode) {
    if (densitySteps.indexOf(mode) === -1) mode = 'comfortable';
    document.documentElement.setAttribute('data-density', mode);
    try { localStorage.setItem(densityKey, mode); } catch (e) {}
    var btn = qs('topbar-density');
    if (btn) {
      var label = mode === 'compact' ? 'Compact text' : (mode === 'large' ? 'Large text' : 'Comfortable text');
      btn.title = label + ' (click to change)';
      btn.setAttribute('aria-label', label);
    }
  }
  applyDensity((function () {
    try { return localStorage.getItem(densityKey) || 'comfortable'; } catch (e) { return 'comfortable'; }
  })());
  var densityBtn = qs('topbar-density');
  if (densityBtn) {
    densityBtn.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-density') || 'comfortable';
      var i = densitySteps.indexOf(cur);
      applyDensity(densitySteps[(i + 1) % densitySteps.length]);
    });
  }

  // List layout: auto | cards | table (mobile card vs force table)
  var listLayoutKey = 'construction.shell.listLayout';
  var listLayoutSteps = ['auto', 'cards', 'table'];
  function applyListLayout(mode) {
    if (listLayoutSteps.indexOf(mode) === -1) mode = 'auto';
    document.documentElement.setAttribute('data-list-layout', mode);
    try { localStorage.setItem(listLayoutKey, mode); } catch (e) {}
    var btn = qs('topbar-list-layout');
    if (btn) {
      var icon = btn.querySelector('i');
      var label = 'List layout: Auto (cards on phone)';
      var ico = 'bi bi-grid-3x3-gap';
      if (mode === 'cards') {
        label = 'List layout: Cards on phone';
        ico = 'bi bi-grid-3x3-gap-fill';
      } else if (mode === 'table') {
        label = 'List layout: Table only (no mobile cards)';
        ico = 'bi bi-table';
      }
      if (icon) icon.className = ico;
      btn.title = label + ' (click to change)';
      btn.setAttribute('aria-label', label);
    }
  }
  applyListLayout((function () {
    try { return localStorage.getItem(listLayoutKey) || 'auto'; } catch (e) { return 'auto'; }
  })());
  var listLayoutBtn = qs('topbar-list-layout');
  if (listLayoutBtn) {
    listLayoutBtn.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-list-layout') || 'auto';
      var i = listLayoutSteps.indexOf(cur);
      applyListLayout(listLayoutSteps[(i + 1) % listLayoutSteps.length]);
    });
  }

  // Day / night theme (same idea as CSO)
  var themeKey = 'construction.shell.theme';
  function applyTheme(mode) {
    mode = mode === 'dark' ? 'dark' : 'light';
    var dark = mode === 'dark';
    document.documentElement.classList.toggle('dark-only', dark);
    document.body.classList.toggle('dark-only', dark);
    document.documentElement.setAttribute('data-theme', mode);
    document.documentElement.style.colorScheme = mode;
    try { localStorage.setItem(themeKey, mode); } catch (e) {}
    var btn = qs('topbar-theme');
    if (btn) {
      var icon = btn.querySelector('i');
      if (icon) {
        icon.className = dark ? 'bi bi-brightness-high' : 'bi bi-moon-stars';
      }
      btn.title = dark ? 'Switch to light (day) mode' : 'Switch to dark (night) mode';
      btn.setAttribute('aria-label', btn.title);
    }
  }
  applyTheme((function () {
    try { return localStorage.getItem(themeKey) || 'light'; } catch (e) { return 'light'; }
  })());
  var themeBtn = qs('topbar-theme');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme') || 'light';
      applyTheme(cur === 'dark' ? 'light' : 'dark');
    });
  }

  var input = qs('topbarSearchInput');
  var results = qs('topbarSearchResults');
  var shell = qs('topbarSearchShell');
  var clearBtn = qs('topbarSearchClear');
  var menuIndex = window.__topbarMenuIndex || window.__TOPBAR_MENUS__ || [];

  function setClearVisible(on) {
    if (clearBtn) clearBtn.hidden = !on;
  }

  function clearSearch() {
    if (!input) return;
    input.value = '';
    renderSearch('');
    setClearVisible(false);
    input.focus();
  }

  function renderSearch(q) {
    if (!results) return;
    q = (q || '').trim().toLowerCase();
    setClearVisible(!!q);
    if (!q) {
      results.hidden = true;
      results.innerHTML = '';
      shell && shell.classList.remove('is-open');
      return;
    }
    var hits = menuIndex.filter(function (m) {
      var blob = ((m.keywords || '') + ' ' + (m.name || '') + ' ' + (m.controller || '') + ' ' + (m.path || '')).toLowerCase();
      return blob.indexOf(q) !== -1;
    }).slice(0, 10);
    if (!hits.length) {
      results.innerHTML = '<div class="topbar-search__empty">No menus match</div>';
    } else {
      results.innerHTML = hits.map(function (m) {
        var ico = (m.icon || 'bi-circle').replace(/[^a-z0-9\- ]/gi, '');
        var sub = (m.path && m.path !== m.name) ? ('<em>' + String(m.path).replace(/</g, '&lt;') + '</em>') : '';
        return '<a class="topbar-search__result" href="' + m.url + '"><i class="bi ' + ico + '"></i><span>' +
          String(m.name || '').replace(/</g, '&lt;') + sub + '</span></a>';
      }).join('');
    }
    results.hidden = false;
    shell && shell.classList.add('is-open');
  }

  if (input) {
    input.addEventListener('input', function () { renderSearch(input.value); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        clearSearch();
        input.blur();
      }
    });
  }
  if (clearBtn) clearBtn.addEventListener('click', function (e) {
    e.preventDefault();
    clearSearch();
  });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
      e.preventDefault();
      var bar = qs('page-topbar') || document.querySelector('.page-topbar');
      if (bar && window.matchMedia('(max-width: 1024px)').matches) {
        bar.classList.add('search-open');
        document.querySelectorAll('[data-topbar-search-toggle]').forEach(function (b) {
          b.setAttribute('aria-expanded', 'true');
        });
      }
      if (input) { input.focus(); input.select(); }
    }
  });
})();
