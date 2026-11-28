/**
 * Lazy KPI refresh for dashboard widgets (IntersectionObserver + apiGet).
 */
(function () {
  if (!window.IntersectionObserver || typeof apiGet !== 'function') {
    return;
  }
  function loadKpi(el) {
    if (el.getAttribute('data-loaded') === '1') return;
    var code = el.getAttribute('data-widget-code');
    var ep = el.getAttribute('data-endpoint') || 'dashboardWidgetKpi';
    if (!code || !ep) return;
    el.setAttribute('data-loaded', '1');
    var base = (document.body.getAttribute('data-site-url') || '').replace(/\/$/, '');
    var url = (base || '') + '/' + ep.replace(/^\//, '') + '?code=' + encodeURIComponent(code);
    apiGet(url).then(function (res) {
      if (!res || !res.ok) return;
      var v = el.querySelector('[data-kpi-value]');
      var h = el.querySelector('[data-kpi-hint]');
      if (v) v.textContent = res.value || '—';
      if (h) h.textContent = res.hint || '';
      if (res.url) el.setAttribute('href', res.url);
    });
  }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        loadKpi(entry.target);
        io.unobserve(entry.target);
      }
    });
  }, { rootMargin: '80px' });
  document.querySelectorAll('.dash-widget.is-lazy').forEach(function (el) { io.observe(el); });
})();
