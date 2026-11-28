<?= $this->extend('layouts/portal') ?>
<?= $this->section('content') ?>
<div class="page-panel">
  <div class="page-panel__body">
    <form id="bulk-form" class="v-form">
      <div class="form-grid">
        <div class="field">
          <label>Date *</label>
          <input type="date" name="voucher_date" value="<?= esc(date('Y-m-d')) ?>" required>
        </div>
        <div class="field">
          <label>Cash / bank *</label>
          <select name="cash_ledger_id" required>
            <option value="">Select…</option>
            <?php foreach ($cashBank as $l): ?>
              <option value="<?= (int) $l['id'] ?>"><?= esc($l['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <h4 class="v-lines-title">Party rows</h4>
      <div class="table-wrap">
        <table class="data" id="bulk-rows">
          <thead><tr><th>Party ledger</th><th>Amount</th><th>Narration</th><th></th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <button type="button" class="btn btn-ghost" id="bulk-add"><i class="bi bi-plus"></i> Add row</button>
      <?php if ($canWrite): ?>
        <div class="v-form-foot" style="margin-top:1rem">
          <button type="submit" class="btn-gold"><i class="bi bi-save"></i> Post all</button>
        </div>
      <?php endif; ?>
    </form>
  </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
(function(){
  var base = <?= json_encode($base) ?>;
  var ledgers = <?= json_encode($ledgers) ?>;
  var tbody = document.querySelector('#bulk-rows tbody');
  function opts(sel){
    var h='<option value="">Select…</option>';
    ledgers.forEach(function(l){ if(+l.is_cash_bank) return; h+='<option value="'+l.id+'"'+(String(sel)===String(l.id)?' selected':'')+'>'+esc(l.name)+'</option>'; });
    return h;
  }
  function addRow(){
    var tr=document.createElement('tr');
    tr.innerHTML='<td><select data-k="party_ledger_id">'+opts()+'</select></td>'+
      '<td><input type="number" data-k="amount" min="0" step="0.01" style="width:110px"></td>'+
      '<td><input type="text" data-k="narration" style="min-width:160px"></td>'+
      '<td><button type="button" class="btn btn-ghost" data-rm><i class="bi bi-trash"></i></button></td>';
    tbody.appendChild(tr);
    tr.querySelector('[data-rm]').onclick=function(){tr.remove();};
  }
  document.getElementById('bulk-add').onclick=addRow;
  addRow(); addRow();
  document.getElementById('bulk-form').onsubmit=async function(e){
    e.preventDefault();
    var rows=[];
    tbody.querySelectorAll('tr').forEach(function(tr){
      rows.push({
        party_ledger_id: tr.querySelector('[data-k="party_ledger_id"]').value,
        amount: tr.querySelector('[data-k="amount"]').value,
        narration: tr.querySelector('[data-k="narration"]').value
      });
    });
    var fd=new FormData(this);
    fd.set('rows', JSON.stringify(rows));
    var res=await apiPost(base+'/save', fd);
    toast(res.message||'', !!res.ok);
  };
})();
</script>
<?= $this->endSection() ?>
