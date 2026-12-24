<?php
/* footer.php - bottom of every page: closes the layout and holds the page scripts. */
if (($page_mode ?? 'app') === 'login'): ?>
  <script>
// Show / hide password on the login form
(function () {
  var btn = document.getElementById('pwToggle');
  var input = document.getElementById('password');
  if (!btn || !input) return;
  btn.addEventListener('click', function () {
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
})();

  </script>
<?php else: ?>
    </main>
  </div>
</div>
<script>
/* App pages: sidebar toggle, dialogs, delete confirm, search and filter */
(function () {
  // Sidebar toggle: on big screens it hides / shows the sidebar (and remembers it),
  // on phones the sidebar starts hidden and slides over the page
  var toggle = document.getElementById('sideToggle'), side = document.getElementById('sidebar');
  var phone = window.matchMedia('(max-width: 900px)');
  function sideShown() { return phone.matches ? document.body.classList.contains('side-open') : !document.body.classList.contains('side-closed'); }
  function syncToggle() {
    var shown = sideShown();
    toggle.setAttribute('aria-expanded', shown ? 'true' : 'false');
    toggle.setAttribute('aria-label', shown ? 'Hide menu' : 'Show menu');
  }
  if (toggle && side) {
    toggle.addEventListener('click', function () {
      if (phone.matches) {
        document.body.classList.toggle('side-open');
      } else {
        var closed = document.body.classList.toggle('side-closed');
        try { localStorage.setItem('ck_side', closed ? 'closed' : 'open'); } catch (e) {}
      }
      syncToggle();
    });
    // On phones, tapping the page closes the open sidebar
    document.addEventListener('click', function (e) {
      if (phone.matches && document.body.classList.contains('side-open') && !side.contains(e.target) && !toggle.contains(e.target)) {
        document.body.classList.remove('side-open'); syncToggle();
      }
    });
    if (phone.addEventListener) phone.addEventListener('change', syncToggle);
    syncToggle();
  }

  // Open a dialog; "add" starts with an empty form, "edit" fills it from the row's data-item JSON
  document.querySelectorAll('[data-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var dlg = document.getElementById(btn.dataset.open);
      var form = dlg.querySelector('form');
      var item = btn.dataset.item ? JSON.parse(btn.dataset.item) : null;
      var mode = btn.dataset.mode;
      form.reset();
      if (btn.dataset.open === 'itemDialog') {
        var title = dlg.querySelector('[data-title]');
        form.elements.action.value = mode === 'edit' ? 'update' : 'add';
        form.elements.id.value = item ? item.id : '';
        if (title) title.textContent = (mode === 'edit' ? 'Edit ' : 'Add ') + (title.textContent.split(' ').slice(1).join(' '));
        if (item) Object.keys(item).forEach(function (k) {
          if (form.elements[k] && k !== 'id' && k !== 'action') form.elements[k].value = item[k] === null ? '' : item[k];
        });
        // Parts marked data-only="add" / "edit" show only in that mode
        var editing = mode === 'edit';
        dlg.querySelectorAll('[data-only]').forEach(function (el) {
          var on = el.dataset.only === (editing ? 'edit' : 'add');
          el.hidden = !on;
          el.querySelectorAll('input, select, textarea').forEach(function (f) { f.disabled = !on; });
        });
        var sumI = dlg.querySelector('[data-summary]');
        if (sumI && item && item.name) sumI.textContent = item.name + ' currently has ' + item.quantity + (item.unit ? ' ' + item.unit : '') + ' in stock.';
        var unitI = dlg.querySelector('[data-unit]');
        if (unitI) unitI.textContent = item && item.unit ? '(' + item.unit + ')' : '';
        // An amount is needed only when a stock change is picked
        if (form.elements.kind && form.elements.amount) {
          var needAmt = function () { form.elements.amount.required = form.elements.kind.value !== ''; };
          form.elements.kind.onchange = needAmt; needAmt();
        }
      } else if (item) {
        // Other dialogs (order details, shipping): fill the fields from data-item
        if (form.elements.id) form.elements.id.value = item.id !== undefined ? item.id : '';
        Object.keys(item).forEach(function (k) {
          if (form.elements[k] && ['id', 'action', 'csrf'].indexOf(k) < 0) form.elements[k].value = item[k] === null ? '' : item[k];
        });
      }
      dlg.showModal();
    });
  });
  document.querySelectorAll('dialog').forEach(function (dlg) {
    dlg.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  });

  // Confirm before delete
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
  });

  // Search + status filter
  var box = document.getElementById('searchBox'), status = document.getElementById('statusFilter');
  function apply() {
    var q = box ? box.value.toLowerCase().trim() : '', s = status ? status.value : '';
    document.querySelectorAll('#stockTable tbody tr').forEach(function (tr) {
      var ok = (!q || tr.textContent.toLowerCase().indexOf(q) > -1) && (!s || tr.dataset.status === s);
      tr.style.display = ok ? '' : 'none';
    });
  }
  if (box) box.addEventListener('input', apply);
  if (status) status.addEventListener('change', apply);
})();
</script>
<?php endif; ?>
</body>
</html>
