/**
 * Shared auth helpers: password toggle, alert boxes, client validation.
 */
(function (window) {
  'use strict';

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
  }

  function hideAlert(el) {
    if (!el) return;
    el.hidden = true;
    el.classList.add('is-hidden');
    el.innerHTML = '';
  }

  function showAlert(el, html, ok) {
    if (!el) return;
    el.hidden = false;
    el.classList.remove('is-hidden');
    el.innerHTML = html;
    if (ok === true) {
      el.classList.remove('error');
      el.classList.add('flash');
    }
  }

  function bindPasswordToggles(root) {
    (root || document).querySelectorAll('[data-toggle-password]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.querySelector(btn.getAttribute('data-toggle-password'));
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        var icon = btn.querySelector('i');
        if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    });
  }

  function markInvalid(input, on) {
    if (!input) return;
    if (on) input.classList.add('is-invalid');
    else input.classList.remove('is-invalid');
  }

  function isEmail(v) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v || '').trim());
  }

  function postForm(url, form, headers) {
    var fd = form instanceof FormData ? form : new FormData(form);
    var h = Object.assign({
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': csrfToken()
    }, headers || {});
    return fetch(url, { method: 'POST', body: fd, headers: h, credentials: 'same-origin' })
      .then(function (r) {
        return r.json().catch(function () {
          return { status: 0, msg: 'Unexpected server response (' + r.status + ').' };
        });
      });
  }

  window.AuthUI = {
    csrfToken: csrfToken,
    hideAlert: hideAlert,
    showAlert: showAlert,
    bindPasswordToggles: bindPasswordToggles,
    markInvalid: markInvalid,
    isEmail: isEmail,
    postForm: postForm
  };

  document.addEventListener('DOMContentLoaded', function () {
    bindPasswordToggles(document);
  });
})(window);
