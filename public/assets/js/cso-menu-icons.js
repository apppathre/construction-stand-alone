/**
 * Curated Bootstrap Icons for CSO menus / shortcuts.
 * Keep the list focused (ERP nav) so the picker stays fast.
 */
(function (global) {
  'use strict';

  var ICONS = [
    // Nav / structure
    'bi-house', 'bi-house-door', 'bi-grid', 'bi-grid-3x3-gap', 'bi-list-ul', 'bi-list-check',
    'bi-menu-button-wide', 'bi-diagram-3', 'bi-collection', 'bi-layers', 'bi-folder', 'bi-folder2',
    'bi-folder-symlink', 'bi-bookmarks', 'bi-bookmark', 'bi-pin-angle', 'bi-layout-wtf', 'bi-columns-gap',
    // People / ACL
    'bi-person', 'bi-person-circle', 'bi-person-badge', 'bi-person-check', 'bi-people', 'bi-people-fill',
    'bi-shield-lock', 'bi-shield-check', 'bi-key', 'bi-lock', 'bi-unlock',
    // Admin / settings
    'bi-gear', 'bi-gear-wide-connected', 'bi-sliders', 'bi-tools', 'bi-wrench', 'bi-cpu',
    'bi-database', 'bi-database-gear', 'bi-hdd', 'bi-server', 'bi-cloud', 'bi-cloud-check',
    // Dashboard / analytics
    'bi-speedometer2', 'bi-bar-chart', 'bi-bar-chart-line', 'bi-pie-chart', 'bi-graph-up',
    'bi-activity', 'bi-clipboard-data', 'bi-kanban',
    // Commerce / ledgers
    'bi-journal-text', 'bi-journal-bookmark', 'bi-journal-check', 'bi-cash', 'bi-cash-stack',
    'bi-wallet2', 'bi-credit-card', 'bi-receipt', 'bi-calculator', 'bi-bank', 'bi-currency-rupee',
    // Parties / logistics
    'bi-building', 'bi-shop', 'bi-shop-window', 'bi-truck', 'bi-truck-front', 'bi-box-seam',
    'bi-boxes', 'bi-cart3', 'bi-bag-check', 'bi-geo-alt', 'bi-map', 'bi-signpost-2',
    // Comms
    'bi-bell', 'bi-bell-fill', 'bi-envelope', 'bi-envelope-gear', 'bi-envelope-open', 'bi-send',
    'bi-chat-dots', 'bi-telephone', 'bi-printer',
    // Files / docs
    'bi-file-earmark', 'bi-file-earmark-text', 'bi-file-earmark-pdf', 'bi-file-earmark-spreadsheet',
    'bi-files', 'bi-clipboard', 'bi-clipboard-check', 'bi-card-checklist', 'bi-archive',
    // Plant / oil / industry cues
    'bi-droplet', 'bi-droplet-half', 'bi-moisture', 'bi-fire', 'bi-thermometer-half',
    'bi-lightning', 'bi-recycle', 'bi-tree', 'bi-flower1',
    // Status / misc
    'bi-circle', 'bi-circle-fill', 'bi-check2-circle', 'bi-x-circle', 'bi-exclamation-triangle',
    'bi-info-circle', 'bi-question-circle', 'bi-star', 'bi-heart', 'bi-eye', 'bi-calendar3',
    'bi-clock-history', 'bi-hourglass-split', 'bi-tag', 'bi-tags', 'bi-link-45deg', 'bi-box-arrow-up-right'
  ];

  function uniq(list) {
    var seen = {};
    return list.filter(function (name) {
      if (!name || seen[name]) return false;
      seen[name] = true;
      return true;
    });
  }

  function normalize(value) {
    var v = String(value || '').trim();
    if (!v) return 'bi-circle';
    v = v.replace(/^bi\s+bi-/, 'bi-').replace(/^bi\s+/, 'bi-');
    if (v.indexOf('bi-') !== 0) v = 'bi-' + v.replace(/^bi-?/, '');
    return v;
  }

  function labelOf(name) {
    return String(name || '').replace(/^bi-/, '').replace(/-/g, ' ');
  }

  /**
   * Mount a searchable icon grid.
   * opts: { root, input, preview, search, value }
   */
  function mount(opts) {
    var root = typeof opts.root === 'string' ? document.querySelector(opts.root) : opts.root;
    if (!root) return null;

    var input = opts.input
      ? (typeof opts.input === 'string' ? document.querySelector(opts.input) : opts.input)
      : root.querySelector('[data-icon-input]');
    var preview = opts.preview
      ? (typeof opts.preview === 'string' ? document.querySelector(opts.preview) : opts.preview)
      : root.querySelector('[data-icon-preview]');
    var search = opts.search
      ? (typeof opts.search === 'string' ? document.querySelector(opts.search) : opts.search)
      : root.querySelector('[data-icon-search]');
    var grid = root.querySelector('[data-icon-grid]');
    if (!input || !grid) return null;

    var extra = Array.isArray(opts.extra) ? opts.extra : [];
    var catalog = uniq(ICONS.concat(extra).map(normalize));
    var current = normalize(opts.value != null ? opts.value : input.value);

    function paintPreview(name) {
      if (!preview) return;
      preview.className = 'bi ' + name;
      preview.setAttribute('title', name);
    }

    function setValue(name, scrollIntoView) {
      current = normalize(name);
      input.value = current;
      paintPreview(current);
      grid.querySelectorAll('.icon-pick__btn').forEach(function (btn) {
        var on = btn.getAttribute('data-icon') === current;
        btn.classList.toggle('is-on', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (on && scrollIntoView) {
          try { btn.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (e) {}
        }
      });
    }

    function render(filter) {
      var q = String(filter || '').trim().toLowerCase();
      var list = catalog.filter(function (name) {
        if (!q) return true;
        return name.indexOf(q) >= 0 || labelOf(name).indexOf(q) >= 0;
      });
      if (!list.length) {
        grid.innerHTML = '<p class="icon-pick__empty muted">No icons match.</p>';
        return;
      }
      grid.innerHTML = list.map(function (name) {
        var on = name === current ? ' is-on' : '';
        return '<button type="button" class="icon-pick__btn' + on + '" data-icon="' + name
          + '" title="' + name + '" aria-pressed="' + (name === current ? 'true' : 'false') + '">'
          + '<i class="bi ' + name + '" aria-hidden="true"></i>'
          + '<span>' + labelOf(name) + '</span></button>';
      }).join('');
    }

    grid.addEventListener('click', function (e) {
      var btn = e.target.closest('.icon-pick__btn');
      if (!btn) return;
      setValue(btn.getAttribute('data-icon'), false);
    });

    if (search) {
      var timer = null;
      search.addEventListener('input', function () {
        clearTimeout(timer);
        var val = search.value;
        timer = setTimeout(function () { render(val); }, 80);
      });
    }

    setValue(current, false);
    render(search ? search.value : '');

    return {
      set: function (name) {
        setValue(name, true);
        if (search) {
          search.value = '';
          render('');
          setValue(name, true);
        }
      },
      get: function () { return current; },
      refresh: function () { render(search ? search.value : ''); }
    };
  }

  global.CsoMenuIcons = {
    list: ICONS.slice(),
    normalize: normalize,
    mount: mount
  };
})(window);
