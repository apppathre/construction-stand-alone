/**
 * Shell navigation — mobile drawer + menu groups + topbar search toggle.
 */
(function (global) {
  function qs(sel, root) {
    return (root || document).querySelector(sel);
  }
  function qsa(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }

  function init(options) {
    var opts = options || {};
    var shell = typeof opts.shell === 'string' ? qs(opts.shell) : opts.shell;
    if (!shell) return null;

    var openClass = opts.openClass || 'nav-open';
    var toggles = opts.toggle
      ? (typeof opts.toggle === 'string' ? qsa(opts.toggle) : [opts.toggle].filter(Boolean))
      : qsa('[data-shell-nav-toggle]');
    toggles = toggles.filter(function (el, i, arr) { return arr.indexOf(el) === i; });
    var backdrops = opts.backdrop
      ? (typeof opts.backdrop === 'string' ? qsa(opts.backdrop) : [opts.backdrop].filter(Boolean))
      : qsa('[data-shell-nav-backdrop]');

    function isOpen() {
      return shell.classList.contains(openClass);
    }

    function setSearchOpen(bar, open) {
      if (!bar) return;
      bar.classList.toggle('search-open', !!open);
      qsa('[data-topbar-search-toggle]', bar).forEach(function (b) {
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      if (open) {
        document.querySelectorAll('.topbar-panel').forEach(function (p) { p.hidden = true; });
        document.querySelectorAll('.topbar-trigger').forEach(function (b) {
          b.setAttribute('aria-expanded', 'false');
        });
        var input = qs('#topbarSearchInput');
        if (input) setTimeout(function () { input.focus(); }, 40);
      } else {
        var results = qs('#topbarSearchResults');
        var shellEl = qs('#topbarSearchShell');
        if (results) { results.hidden = true; results.innerHTML = ''; }
        if (shellEl) shellEl.classList.remove('is-open');
      }
    }

    function closeSearch() {
      setSearchOpen(qs('#page-topbar') || qs('.page-topbar'), false);
    }

    function setOpen(open) {
      if (open) closeSearch();
      shell.classList.toggle(openClass, !!open);
      document.documentElement.classList.toggle('shell-nav-open', !!open);
      document.body.classList.toggle('shell-nav-open', !!open);
      toggles.forEach(function (btn) {
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      backdrops.forEach(function (bd) {
        if (open) {
          bd.hidden = false;
          bd.setAttribute('aria-hidden', 'false');
        } else {
          bd.hidden = true;
          bd.setAttribute('aria-hidden', 'true');
        }
      });
    }

    function open() { setOpen(true); }
    function close() { setOpen(false); }
    function toggle() { setOpen(!isOpen()); }

    toggles.forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        toggle();
      });
    });

    backdrops.forEach(function (bd) {
      bd.addEventListener('click', function () { close(); });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        if (isOpen()) close();
        closeSearch();
      }
    });

    if (opts.closeOnNavigate !== false) {
      shell.querySelectorAll('.side-nav a, .side-sub a').forEach(function (link) {
        link.addEventListener('click', function () {
          if (window.matchMedia('(max-width: 1024px)').matches) close();
        });
      });
    }

    qsa('[data-side-toggle]', shell).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var group = btn.closest('.side-group');
        if (group) group.classList.toggle('is-open');
      });
    });

    var mini = opts.mini
      ? (typeof opts.mini === 'string' ? qs(opts.mini) : opts.mini)
      : qs('[data-shell-nav-mini]', shell);
    if (mini && opts.storageKey) {
      if (localStorage.getItem(opts.storageKey) === '1') shell.classList.add('is-mini');
      mini.addEventListener('click', function () {
        if (window.matchMedia('(max-width: 1024px)').matches) {
          toggle();
          return;
        }
        shell.classList.toggle('is-mini');
        localStorage.setItem(opts.storageKey, shell.classList.contains('is-mini') ? '1' : '0');
      });
    }

    var mq = window.matchMedia('(max-width: 1024px)');
    function onBp() {
      if (!mq.matches) {
        close();
        closeSearch();
      }
    }
    if (mq.addEventListener) mq.addEventListener('change', onBp);
    else if (mq.addListener) mq.addListener(onBp);

    qsa('[data-topbar-search-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var bar = qs('#page-topbar') || qs('.page-topbar');
        if (!bar) return;
        if (!window.matchMedia('(max-width: 1024px)').matches) {
          var input = qs('#topbarSearchInput');
          if (input) input.focus();
          return;
        }
        setSearchOpen(bar, !bar.classList.contains('search-open'));
      });
    });

    qsa('[data-topbar-search-close]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeSearch();
      });
    });

    document.addEventListener('click', function (e) {
      var bar = qs('#page-topbar') || qs('.page-topbar');
      if (!bar || !bar.classList.contains('search-open')) return;
      if (e.target.closest('.topbar-search-wrap') || e.target.closest('#topbar-search') || e.target.closest('.topbar-search')) return;
      closeSearch();
    });

    setOpen(false);

    return { open: open, close: close, toggle: toggle, isOpen: isOpen, setSearchOpen: setSearchOpen };
  }

  global.ShellNav = { init: init };
})(window);
