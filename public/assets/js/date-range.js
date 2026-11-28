/*
 * Shared from/to date range (CSO / TMS pattern).
 * Visible: DD-MM-YYYY — DD-MM-YYYY  |  Stored: hidden YYYY-MM-DD fields.
 * Markup: <input data-date-range data-from="#from" data-to="#to">
 * Requires: jQuery, moment, daterangepicker.
 */
(function (window, $) {
  'use strict';
  if (!$ || !window.moment) { return; }

  var DISPLAY = 'DD-MM-YYYY';
  var ISO = 'YYYY-MM-DD';

  function fyStart() {
    var m = moment();
    // India FY: Apr–Mar
    return m.month() >= 3 ? moment([m.year(), 3, 1]) : moment([m.year() - 1, 3, 1]);
  }

  function fyEnd() {
    var s = fyStart();
    return s.clone().add(1, 'year').subtract(1, 'day');
  }

  function syncHidden($from, $to, start, end) {
    if ($from && $from.length) { $from.val(start.format(ISO)).trigger('change'); }
    if ($to && $to.length) { $to.val(end.format(ISO)).trigger('change'); }
  }

  /**
   * @param {string|Element|jQuery} sel
   * @param {{start?:string,end?:string,from?:jQuery|string,to?:jQuery|string,parentEl?:string|Element,onApply?:Function}} opts
   */
  function bind(sel, opts) {
    opts = opts || {};
    var $el = $(sel);
    if (!$el.length || typeof $el.daterangepicker !== 'function') { return null; }
    if ($el.data('daterangepicker')) { return $el.data('daterangepicker'); }

    var $from = opts.from ? $(opts.from) : ($el.attr('data-from') ? $($el.attr('data-from')) : $());
    var $to = opts.to ? $(opts.to) : ($el.attr('data-to') ? $($el.attr('data-to')) : $());
    var startIso = opts.start || ($from.length && $from.val()) || $el.attr('data-start') || moment().startOf('month').format(ISO);
    var endIso = opts.end || ($to.length && $to.val()) || $el.attr('data-end') || moment().format(ISO);
    var start = moment(startIso, ISO, true).isValid() ? moment(startIso, ISO) : moment().startOf('month');
    var end = moment(endIso, ISO, true).isValid() ? moment(endIso, ISO) : moment();

    var $dlg = $el.closest('dialog');
    var parentEl = opts.parentEl || ($dlg.length ? $dlg[0] : 'body');
    var single = opts.single === true
      || $el.attr('data-single') === '1'
      || ($from.length && $to.length && $from[0] === $to[0]);

    var cfg = {
      parentEl: parentEl,
      startDate: start,
      endDate: single ? start : end,
      singleDatePicker: !!single,
      autoApply: !!single,
      alwaysShowCalendars: true,
      opens: $el.attr('data-opens') || 'left',
      locale: {
        format: DISPLAY,
        separator: ' — ',
        applyLabel: 'Apply',
        cancelLabel: 'Cancel',
        daysOfWeek: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        monthNames: moment.monthsShort()
      }
    };
    if (!single) {
      cfg.ranges = {
        'Today': [moment(), moment()],
        'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
        'Last 7 Days': [moment().subtract(6, 'days'), moment()],
        'Last 30 Days': [moment().subtract(29, 'days'), moment()],
        'This Month': [moment().startOf('month'), moment().endOf('month')],
        'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
        'This FY': [fyStart(), moment().isBefore(fyEnd()) ? moment() : fyEnd()]
      };
    }

    $el.daterangepicker(cfg, function (s, e) {
      var endM = single ? s : e;
      syncHidden($from, $to, s, endM);
      if (typeof opts.onApply === 'function') { opts.onApply(s.format(ISO), endM.format(ISO)); }
      $el.trigger('daterange:apply', [s.format(ISO), endM.format(ISO)]);
    });

    syncHidden($from, $to, start, single ? start : end);
    $el.val(single ? start.format(DISPLAY) : (start.format(DISPLAY) + ' — ' + end.format(DISPLAY)));

    $el.on('apply.daterangepicker', function (ev, picker) {
      var endM = single ? picker.startDate : picker.endDate;
      syncHidden($from, $to, picker.startDate, endM);
      if (typeof opts.onApply === 'function') {
        opts.onApply(picker.startDate.format(ISO), endM.format(ISO));
      }
      $el.trigger('daterange:apply', [picker.startDate.format(ISO), endM.format(ISO)]);
      if (single) {
        $el.val(picker.startDate.format(DISPLAY));
      }
    });

    return $el.data('daterangepicker');
  }

  function bindAll(root) {
    $(root || document).find('[data-date-range]').each(function () {
      bind(this);
    });
  }

  function values(sel) {
    var $el = $(sel);
    var drp = $el.data('daterangepicker');
    if (drp && drp.startDate && drp.endDate) {
      return { from: drp.startDate.format(ISO), to: drp.endDate.format(ISO) };
    }
    var $from = $el.attr('data-from') ? $($el.attr('data-from')) : $();
    var $to = $el.attr('data-to') ? $($el.attr('data-to')) : $();
    return { from: $from.val() || '', to: $to.val() || '' };
  }

  window.DateRangeUi = {
    bind: bind,
    bindAll: bindAll,
    values: values,
    displayFormat: DISPLAY,
    isoFormat: ISO
  };

  $(function () { bindAll(document); });
})(window, window.jQuery);
