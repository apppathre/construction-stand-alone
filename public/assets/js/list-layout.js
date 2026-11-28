/**
 * Stamp thead labels onto body cells so list-mobile.css can render rows as cards.
 * Targets table.ml-table and table.list-cardable.
 */
(function () {
  function headerLabels(table) {
    var ths = table.querySelectorAll('thead th');
    var labels = [];
    ths.forEach(function (th) {
      var t = (th.textContent || '').replace(/\s+/g, ' ').trim();
      if (th.classList.contains('ml-num') || th.classList.contains('th-actions') || t === '#' || /^action/i.test(t)) {
        labels.push('');
      } else {
        labels.push(t);
      }
    });
    return labels;
  }

  function stampTable(table) {
    if (!table || table.dataset.listLabeled === '1') {
      // Still refresh rows that lack labels (dynamic appends)
    }
    var labels = headerLabels(table);
    if (!labels.length) return;
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      if (tr.querySelector('td.cell-empty') || tr.classList.contains('list-card-skip')) return;
      var cells = tr.children;
      for (var i = 0; i < cells.length; i++) {
        var td = cells[i];
        if (td.tagName !== 'TD') continue;
        if (td.classList.contains('ml-num')) {
          td.setAttribute('data-label', '');
          continue;
        }
        var isActions = td.classList.contains('row-actions')
          || td.classList.contains('td-nowrap')
          || (!labels[i] && td.querySelector('button, a.btn, a.ui-kit-icon-btn, .btn-icon'));
        if (isActions) {
          td.setAttribute('data-label', '');
          td.setAttribute('data-card-actions', '1');
          continue;
        }
        var label = labels[i] || '';
        td.setAttribute('data-label', label);
      }
    });
    table.dataset.listLabeled = '1';
  }

  function stampAll(root) {
    (root || document).querySelectorAll('table.ml-table, table.list-cardable').forEach(stampTable);
  }

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  ready(function () {
    stampAll();
    if (typeof MutationObserver === 'undefined') return;
    var timer = null;
    var obs = new MutationObserver(function (mutations) {
      var need = false;
      for (var i = 0; i < mutations.length; i++) {
        var nodes = mutations[i].addedNodes;
        if (!nodes || !nodes.length) continue;
        for (var j = 0; j < nodes.length; j++) {
          var n = nodes[j];
          if (n.nodeType === 1 && (n.matches?.('tr,tbody,table') || n.querySelector?.('tr'))) {
            need = true;
            break;
          }
        }
        if (need) break;
      }
      if (!need) return;
      if (timer) clearTimeout(timer);
      timer = setTimeout(function () { stampAll(); }, 50);
    });
    document.querySelectorAll('.table-wrap').forEach(function (wrap) {
      obs.observe(wrap, { childList: true, subtree: true });
    });
  });

  window.ListLayout = { stamp: stampAll, stampTable: stampTable };
})();
