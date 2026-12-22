(function(){
  var root = document.documentElement;
  var key = 'theme';

  function getStored(){
    try {
      var v = localStorage.getItem(key);
      if(v === 'dark' || v === 'light') return v;
    } catch(e) {}
    return null;
  }

  function prefersDark(){
    return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  }

  function setTheme(v){
    var mode = v === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme', mode);
    root.classList.toggle('dark', mode === 'dark');
    if (document.body) {
      document.body.classList.toggle('dark-mode', mode === 'dark');
    }
    try { localStorage.setItem(key, mode); } catch(e) {}
    updateButtons(mode);
  }

  function updateButtons(mode){
    var btns = Array.prototype.slice.call(document.querySelectorAll('[data-theme-toggle], #themeToggle, #admin-theme-toggle, #theme-toggle'));
    btns.forEach(function(btn){
      if(!btn) return;

      btn.setAttribute('aria-pressed', mode === 'dark' ? 'true' : 'false');

      var sun = btn.querySelector('[data-icon="sun"]');
      var moon = btn.querySelector('[data-icon="moon"]');
      if(sun && moon){
        sun.classList.toggle('hidden', mode !== 'dark');
        moon.classList.toggle('hidden', mode === 'dark');
      } else {
        btn.innerHTML = mode === 'dark' ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
      }
    });
  }

  function toggle(){
    var cur = root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    setTheme(cur === 'dark' ? 'light' : 'dark');
  }

  var initial = getStored();
  if(!initial) {
    var def = root.getAttribute('data-theme-default');
    if(def === 'dark' || def === 'light') initial = def;
    else initial = prefersDark() ? 'dark' : 'light';
  }
  setTheme(initial);

  document.addEventListener('click', function(e){
    var el = e.target;
    if(!el) return;
    var btn = el.closest ? el.closest('[data-theme-toggle], #themeToggle, #admin-theme-toggle, #theme-toggle') : null;
    if(btn){
      e.preventDefault();
      toggle();
    }
  });

  window.setTheme = setTheme;
  window.toggleTheme = toggle;

  // Wide tables that are not already inside a horizontal scroller push the whole
  // dashboard sideways on phones. Wrap them so only the table scrolls.
  function wrapWideTables(){
    var scope = document.querySelector('.dash-content') || document.body;
    var tables = scope.querySelectorAll('table');
    for(var i = 0; i < tables.length; i++){
      var t = tables[i], p = t.parentElement, scrolls = false;
      while(p && p !== scope.parentElement){
        var ox = getComputedStyle(p).overflowX;
        if(ox === 'auto' || ox === 'scroll'){ scrolls = true; break; }
        p = p.parentElement;
      }
      if(scrolls) continue;
      var w = document.createElement('div');
      w.className = 'table-scroll-wrap';
      w.style.overflowX = 'auto';
      w.style.maxWidth = '100%';
      w.style.webkitOverflowScrolling = 'touch';
      t.parentNode.insertBefore(w, t);
      w.appendChild(t);
    }
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wrapWideTables);
  else wrapWideTables();

  // One look for the buttons that end a form (save / cancel / delete), whatever
  // classes each view used. Row-level mini forms inside tables and icon-only
  // buttons are left alone.
  function unifyFormActions(){
    var scope = document.querySelector('.dash-content');
    if(!scope) return;
    var dangerRe = /(حذف|إلغاء العقد|delete|remove|حذف)/i;
    var cancelRe = /(إلغاء|الغاء|رجوع|العودة|عودة|cancel|back)/i;
    var hasText = function(el){ return (el.textContent || '').replace(/\s+/g, '').length > 0; };
    var forms = scope.querySelectorAll('form');
    for(var i = 0; i < forms.length; i++){
      var form = forms[i];
      if(form.closest('td, th, .dropdown-menu, nav')) continue;
      var submits = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
      if(!submits.length) continue;
      var main = submits[submits.length - 1];
      if(!hasText(main) && main.tagName !== 'INPUT') continue;
      var row = main.parentElement;
      if(!row || row === form && form.children.length > 6) { row = null; }
      var siblings = row ? row.querySelectorAll(':scope > a, :scope > button, :scope > input[type="submit"]') : [main];
      if(row && siblings.length > 5) siblings = [main];
      if(row && siblings.length > 1) row.classList.add('form-actions-row');
      for(var j = 0; j < siblings.length; j++){
        var b = siblings[j];
        if(!hasText(b) && b.tagName !== 'INPUT') continue;
        var label = (b.textContent || b.value || '');
        var isSubmit = b.tagName !== 'A' && (b.type === 'submit' || !b.getAttribute('type'));
        b.classList.add('form-btn');
        if(dangerRe.test(label) && !cancelRe.test(label)) b.classList.add('form-btn-danger');
        else if(b === main || (isSubmit && !cancelRe.test(label))) b.classList.add('form-btn-primary');
        else b.classList.add('form-btn-secondary');
      }
    }
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', unifyFormActions);
  else unifyFormActions();

  // Every other button on the inner pages gets the same look as the form buttons:
  // solid brand for the main action, outline for the rest, a compact size inside
  // tables, and a square icon button when there is no text. Navigation links,
  // cards, tabs, pagination and calendar widgets are left as they are.
  function unifyAllButtons(){
    var scope = document.querySelector('.dash-content');
    if(!scope) return;
    var solidRe = /\b(btn-(primary|success|info|warning|danger|dark)|tone-solid)\b|\bbg-(blue|indigo|teal|green|emerald|primary|amber|cyan|red|rose|purple|sky|orange|yellow|violet|lime|fuchsia|pink)-(500|600|700|800)\b/;
    var buttonishRe = /\b(btn|rounded|rounded-md|rounded-lg|rounded-xl|rounded-full|px-[2-9]|py-[1-4]|p-1|p-2|inline-flex)\b|\bbg-[a-z]+-\d{2,3}\b/;
    var smallRe = /\b(btn-sm|text-xs|p-1|py-1|py-1\.5|px-2)\b/;
    var skip = '.form-btn, .btn-close, .page-link, .nav-link, .list-group-item, .dropdown-item, .card, .fc *, [role="tab"], [data-bs-toggle="dropdown"], [data-bs-toggle="tab"], [data-bs-toggle="pill"], .pagination *, label, summary';
    var els = scope.querySelectorAll('button, a, input[type="submit"], input[type="button"]');
    for(var i = 0; i < els.length; i++){
      var el = els[i];
      if(el.matches(skip) || el.closest('.fc, .pagination, nav[role="navigation"], .dropdown-menu, .nav-tabs, .nav-pills, [data-no-unify]')) continue;
      var cls = typeof el.className === 'string' ? el.className : '';
      var inTable = !!el.closest('td, th');
      var isRealButton = el.tagName !== 'A';
      // An <a> is a button only if styled like one (or it is a row action in a table's last cell)
      if(!isRealButton){
        if(/\b(block|shadow|shadow-sm|shadow-md|shadow-lg)\b/.test(cls) && el.querySelector('div, h2, h3, h4, p')) continue; // clickable card
        var lastCell = inTable && el.closest('td') && el.closest('td') === el.closest('tr').lastElementChild;
        if(!buttonishRe.test(cls) && !lastCell) continue;
        if(el.querySelector('img, div, h2, h3, h4, p, table')) continue;
      } else {
        if(el.type === 'checkbox') continue;
        if(el.closest('[data-tr-repeater]') && !/\b(btn|bg-|px-)/.test(cls)) { /* repeater add/remove still unified below */ }
      }
      var text = (el.textContent || el.value || '').replace(/\s+/g, '');
      var iconOnly = text.length === 0;
      el.classList.add('form-btn');
      if(iconOnly) el.classList.add('form-btn-icon');
      if(inTable || smallRe.test(cls)) el.classList.add('form-btn-sm');
      el.classList.add(solidRe.test(cls) && !inTable ? 'form-btn-primary' : 'form-btn-secondary');
    }
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', unifyAllButtons);
  else unifyAllButtons();

  // Row actions in every table: one column titled "Actions" with icon-only
  // buttons (the word moves into the tooltip and aria-label).
  function iconizeTableActions(){
    var scope = document.querySelector('.dash-content');
    if(!scope) return;
    var lang = (document.documentElement.lang || 'ar').slice(0, 2);
    var title = {ar: 'الإجراءات', en: 'Actions', ur: 'اقدامات', zh: '操作'}[lang] || 'الإجراءات';
    var iconFor = [
      [/(حذف|delete|remove|حذف)/i, 'fa-trash'],
      [/(تعديل|edit)/i, 'fa-pen'],
      [/(عرض|view|show|تفاصيل|details)/i, 'fa-eye'],
      [/(إصدار|اصدار|issue)/i, 'fa-paper-plane'],
      [/(دفعة|payment|سداد)/i, 'fa-hand-holding-dollar'],
      [/(تمت|done|complete|إنهاء)/i, 'fa-check'],
      [/(تحويل|مشروع|convert)/i, 'fa-helmet-safety'],
      [/(تحميل|pdf|download)/i, 'fa-download'],
      [/(طباعة|print)/i, 'fa-print'],
      [/(نسخ|copy)/i, 'fa-copy'],
      [/(اعتماد|قبول|approve|accept)/i, 'fa-circle-check'],
      [/(رفض|reject)/i, 'fa-circle-xmark'],
      [/(تذكير|remind)/i, 'fa-bell'],
      [/(إرسال|ارسال|send)/i, 'fa-paper-plane']
    ];
    var tables = scope.querySelectorAll('table');
    for(var i = 0; i < tables.length; i++){
      var t = tables[i];
      if(t.closest('.fc') || !t.tHead || !t.tBodies.length) continue;
      var headRow = t.tHead.rows[t.tHead.rows.length - 1];
      if(!headRow || !headRow.cells.length) continue;
      var rows = [];
      for(var b = 0; b < t.tBodies.length; b++){ for(var r = 0; r < t.tBodies[b].rows.length; r++){ var row = t.tBodies[b].rows[r]; if(row.cells.length === headRow.cells.length) rows.push(row); } }
      if(!rows.length) continue;
      // The actions column = last column whose cells hold only buttons
      var isActions = rows.every(function(row){
        var cell = row.cells[row.cells.length - 1];
        var btns = cell.querySelectorAll('.form-btn');
        if(!btns.length) return (cell.textContent || '').trim() === '';
        var clone = cell.cloneNode(true);
        clone.querySelectorAll('.form-btn, form, input').forEach(function(n){ n.remove(); });
        return (clone.textContent || '').trim() === '';
      }) && rows.some(function(row){ return row.cells[row.cells.length - 1].querySelector('.form-btn'); });
      if(!isActions) continue;
      headRow.cells[headRow.cells.length - 1].textContent = title;
      rows.forEach(function(row){
        row.cells[row.cells.length - 1].querySelectorAll('.form-btn').forEach(function(btn){
          var label = (btn.getAttribute('title') || btn.textContent || btn.value || '').replace(/\s+/g, ' ').trim();
          var icon = btn.querySelector('i.fas, i.fa, i.far, i.fa-solid');
          if(!icon){
            var cls = 'fa-arrow-left';
            for(var k = 0; k < iconFor.length; k++){ if(iconFor[k][0].test(label)){ cls = iconFor[k][1]; break; } }
            icon = document.createElement('i');
            icon.className = 'fas ' + cls;
          }
          if(label){ btn.setAttribute('title', label); btn.setAttribute('aria-label', label); }
          if(btn.tagName === 'INPUT') return;
          btn.textContent = '';
          btn.appendChild(icon);
          btn.classList.add('form-btn-icon', 'form-btn-sm');
          btn.classList.remove('form-btn-primary');
          btn.classList.add('form-btn-secondary');
        });
      });
      t.classList.add('has-actions');
    }
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iconizeTableActions);
  else iconizeTableActions();

  // On phones, data tables read better as one card per row: give every cell
  // its column title (data-label) so CSS can show "title: value" lines.
  function labelTableCells(){
    var scope = document.querySelector('.dash-content');
    if(!scope) return;
    var tables = scope.querySelectorAll('table');
    for(var i = 0; i < tables.length; i++){
      var t = tables[i];
      if(t.closest('.fc, .ui-datepicker') || !t.tHead) continue;
      var heads = t.tHead.rows[t.tHead.rows.length - 1];
      if(!heads || heads.cells.length < 3) continue;
      var labels = [];
      for(var h = 0; h < heads.cells.length; h++){
        var span = heads.cells[h].colSpan || 1;
        for(var s = 0; s < span; s++) labels.push((heads.cells[h].textContent || '').trim());
      }
      for(var b = 0; b < t.tBodies.length; b++){
        var rows = t.tBodies[b].rows;
        for(var r = 0; r < rows.length; r++){
          var col = 0;
          for(var c = 0; c < rows[r].cells.length; c++){
            var cell = rows[r].cells[c];
            if(cell.colSpan > 1 && rows[r].cells.length === 1){ cell.setAttribute('data-full', '1'); }
            else if(labels[col]) cell.setAttribute('data-label', labels[col]);
            col += cell.colSpan || 1;
          }
        }
      }
      t.classList.add('table-cards');
    }
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', labelTableCells);
  else labelTableCells();
})();
