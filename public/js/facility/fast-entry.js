/*
 * Fast data entry helpers for busy site engineers and accountants. Opt-in by markup, nothing changes on a page that
 * does not ask for it, and nothing here replaces a server-side check:
 *   <table data-grid="lines">        Enter / Shift+Enter move down / up the same column (a new row is added at the end);
 *                                     pasting cells copied from Excel fills the grid across columns and rows.
 *   <form data-autosave="key">        unsent input is kept in this browser and offered back after a crash or a lost signal.
 *   <input data-remember="key">       an empty field starts with the value this user entered last time.
 *   Ctrl+K                            command palette: every screen of the menu plus the company's records.
 */
(function () {
    'use strict';
    var T = window.FastEntry || {};
    var userKey = 'fe:' + (T.user || '0') + ':';
    var txt = function (k, d) { return (T.text && T.text[k]) || d; };

    // ───────────── keyboard grids with paste ─────────────
    function rowsOf(tbody) { return Array.prototype.filter.call(tbody.rows, function (r) { return r.querySelector('[name]'); }); }
    function cellsOf(tr) { return Array.prototype.slice.call(tr.querySelectorAll('input:not([type=hidden]),select,textarea')); }
    function renumber(tbody, prefix) {
        var re = new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\[\\d+\\]');
        rowsOf(tbody).forEach(function (tr, i) {
            tr.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(re, prefix + '[' + i + ']'); });
        });
    }
    function addRow(tbody, prefix) {
        var rows = rowsOf(tbody);
        var tr = rows[rows.length - 1].cloneNode(true);
        tr.querySelectorAll('input,textarea').forEach(function (i) { if (i.type === 'checkbox' || i.type === 'radio') { i.checked = false; } else if (i.type !== 'hidden') { i.value = ''; } });
        tr.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
        tr.querySelectorAll('[data-row-text]').forEach(function (c) { c.textContent = ''; });
        tbody.appendChild(tr);
        renumber(tbody, prefix);
        return tr;
    }
    var arabicDigits = '٠١٢٣٤٥٦٧٨٩';
    function normaliseNumber(v) {
        return v.replace(/[٠-٩]/g, function (d) { return String(arabicDigits.indexOf(d)); }).replace(/٫/g, '.').replace(/[,،\s]/g, '');
    }
    function setValue(el, v) {
        v = (v == null ? '' : String(v)).trim();
        if (el.tagName === 'SELECT') {
            var opts = Array.prototype.slice.call(el.options), lv = v.toLowerCase();
            var o = opts.find(function (o) { return o.value === v; })
                || opts.find(function (o) { return o.text.trim().toLowerCase() === lv; })
                || (v && opts.find(function (o) { return o.text.trim().toLowerCase().indexOf(lv + ' ') === 0; }))
                || (v && opts.find(function (o) { return o.text.toLowerCase().indexOf(lv) !== -1; }));
            if (o) { el.value = o.value; }
        } else if (el.type === 'checkbox') {
            el.checked = /^(1|y|yes|true|نعم|✓)$/i.test(v);
        } else {
            el.value = el.type === 'number' ? normaliseNumber(v) : v;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function initGrid(table) {
        var tbody = table.tBodies[0], prefix = table.getAttribute('data-grid');
        if (!tbody || !prefix) { return; }
        table._addRow = function () { return addRow(tbody, prefix); };
        tbody.addEventListener('keydown', function (e) {
            var el = e.target;
            if (e.key !== 'Enter' || e.ctrlKey || e.metaKey || el.tagName === 'TEXTAREA' || !el.matches('input,select')) { return; }
            e.preventDefault();
            var tr = el.closest('tr'), col = cellsOf(tr).indexOf(el), rows = rowsOf(tbody), i = rows.indexOf(tr);
            var next = e.shiftKey ? rows[i - 1] : (rows[i + 1] || addRow(tbody, prefix));
            if (next && cellsOf(next)[col]) { cellsOf(next)[col].focus(); if (cellsOf(next)[col].select) { cellsOf(next)[col].select(); } }
        });
        tbody.addEventListener('paste', function (e) {
            var el = e.target;
            if (!el.matches('input,select,textarea')) { return; }
            var text = (e.clipboardData || window.clipboardData).getData('text');
            if (!text || (text.indexOf('\t') === -1 && text.replace(/\r?\n$/, '').indexOf('\n') === -1)) { return; }
            e.preventDefault();
            var lines = text.replace(/\r/g, '').replace(/\n$/, '').split('\n');
            var tr = el.closest('tr'), col = cellsOf(tr).indexOf(el);
            lines.forEach(function (line, li) {
                if (li > 0) { var rows = rowsOf(tbody); tr = rows[rows.indexOf(tr) + 1] || addRow(tbody, prefix); }
                var cells = cellsOf(tr);
                line.split('\t').forEach(function (v, ci) { if (cells[col + ci]) { setValue(cells[col + ci], v); } });
            });
            table.dispatchEvent(new CustomEvent('grid:pasted', { bubbles: true, detail: { rows: lines.length } }));
        });
    }

    // ───────────── autosaved drafts ─────────────
    function fieldsOf(form) {
        return Array.prototype.filter.call(form.elements, function (e) {
            return e.name && e.name !== '_token' && e.name !== '_method' && ['file', 'password', 'submit', 'button', 'reset'].indexOf(e.type) === -1;
        });
    }
    function snapshot(form) {
        var d = {};
        fieldsOf(form).forEach(function (e) {
            if (e.type === 'checkbox' || e.type === 'radio') { if (!e.checked) { return; } }
            (d[e.name] = d[e.name] || []).push(e.value);
        });
        return d;
    }
    function restore(form, data) {
        // grow keyboard grids so that every saved row has a place
        form.querySelectorAll('table[data-grid]').forEach(function (table) {
            var prefix = table.getAttribute('data-grid'), max = -1;
            Object.keys(data).forEach(function (n) {
                if (n.indexOf(prefix + '[') === 0) { var m = n.slice(prefix.length).match(/^\[(\d+)\]/); if (m) { max = Math.max(max, +m[1]); } }
            });
            while (table._addRow && rowsOf(table.tBodies[0]).length <= max) { table._addRow(); }
        });
        var seen = {};
        fieldsOf(form).forEach(function (e) {
            var vals = data[e.name] || [];
            if (e.type === 'checkbox' || e.type === 'radio') { e.checked = vals.indexOf(e.value) !== -1; }
            else { var i = seen[e.name] = (seen[e.name] || 0); e.value = vals[i] != null ? vals[i] : ''; seen[e.name]++; }
            e.dispatchEvent(new Event('input', { bubbles: true }));
            e.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
    function initAutosave(form) {
        var key = userKey + 'draft:' + form.getAttribute('data-autosave');
        var initial = JSON.stringify(snapshot(form)), saved = null, timer;
        try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (_) { saved = null; }
        var status = document.createElement('div');
        status.className = 'text-xs tone-muted mt-2';
        status.setAttribute('data-autosave-status', '');
        form.appendChild(status);
        if (saved && saved.data && JSON.stringify(saved.data) !== initial) {
            var bar = document.createElement('div');
            bar.className = 'p-3 mb-3 rounded border flex flex-wrap items-center gap-2';
            bar.style.borderColor = 'var(--brand-border, #f59e0b)';
            bar.setAttribute('data-autosave-banner', '');
            bar.innerHTML = '<span>' + txt('draftFound', 'فيه مسودة لم تحفظ من') + ' ' + new Date(saved.at).toLocaleString() + '</span>';
            var yes = document.createElement('button'); yes.type = 'button'; yes.className = 'btn btn-primary btn-sm'; yes.textContent = txt('restore', 'استرجاع المسودة');
            var no = document.createElement('button'); no.type = 'button'; no.className = 'btn btn-outline-secondary btn-sm'; no.textContent = txt('discard', 'تجاهل');
            yes.onclick = function () { restore(form, saved.data); bar.remove(); };
            no.onclick = function () { localStorage.removeItem(key); bar.remove(); };
            bar.appendChild(yes); bar.appendChild(no);
            form.insertBefore(bar, form.firstChild);
        }
        var save = function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var d = snapshot(form);
                try {
                    if (JSON.stringify(d) === initial) { localStorage.removeItem(key); status.textContent = ''; }
                    else { localStorage.setItem(key, JSON.stringify({ at: Date.now(), data: d })); status.textContent = txt('draftSaved', 'حفظت مسودة على هذا الجهاز') + ' ' + new Date().toLocaleTimeString(); }
                } catch (_) { /* storage full or disabled: nothing to do */ }
            }, 500);
        };
        form.addEventListener('input', save);
        form.addEventListener('change', save);
        form.addEventListener('submit', function () { try { localStorage.removeItem(key); } catch (_) {} });
    }

    // ───────────── remembered defaults ─────────────
    function initRemember(el) {
        var key = userKey + 'last:' + el.getAttribute('data-remember');
        var empty = el.tagName === 'SELECT' ? el.selectedIndex <= 0 && !el.querySelector('option[selected]') : !el.value;
        var last = null;
        try { last = localStorage.getItem(key); } catch (_) {}
        if (empty && last !== null && last !== '') {
            if (el.tagName !== 'SELECT' || el.querySelector('option[value="' + CSS.escape(last) + '"]')) { el.value = last; el.dispatchEvent(new Event('change', { bubbles: true })); }
        }
        el.addEventListener('change', function () { try { localStorage.setItem(key, el.value); } catch (_) {} });
    }

    // ───────────── command palette (Ctrl+K) ─────────────
    function initPalette() {
        var overlay = document.getElementById('globalSearchOverlay');
        var input = document.getElementById('globalSearchInput');
        var box = document.getElementById('globalSearchResults');
        if (!overlay || !input || !box) { return; }
        var url = overlay.getAttribute('data-url'), timer = null, items = [], active = 0, seq = 0, loading = false;
        var commands = Array.prototype.map.call(document.querySelectorAll('.sidebar-group a.nav-link[href], aside a.nav-link[href]'), function (a) {
            return { label: a.textContent.replace(/\s+/g, ' ').trim(), url: a.href, icon: 'fa-arrow-left', type: txt('screen', 'شاشة') };
        }).filter(function (c, i, all) { return c.label && c.url.indexOf('#') === -1 && all.findIndex(function (x) { return x.url === c.url; }) === i; });
        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
        function render() {
            if (!items.length) { box.innerHTML = '<div class="text-muted small text-center py-4">' + esc(input.value.trim().length < 2 ? txt('hint', 'اكتب اسم شاشة أو رقم مستند أو اسم') : (loading ? txt('searching', 'جار البحث…') : txt('none', 'لا نتائج'))) + '</div>'; return; }
            box.innerHTML = items.map(function (i, n) {
                return '<a href="' + esc(i.url) + '" data-i="' + n + '" class="d-flex align-items-center gap-3 px-3 py-2 rounded text-decoration-none text-dark"' + (n === active ? ' style="background:var(--bs-light,#f1f5f9)"' : '') + '>'
                    + '<i class="fas ' + esc(i.icon) + ' text-muted"></i><span class="flex-grow-1">' + esc(i.label) + (i.sub ? ' <small class="text-muted">' + esc(i.sub) + '</small>' : '') + '</span>'
                    + '<span class="badge bg-light text-muted border">' + esc(i.type) + '</span></a>';
            }).join('') + (loading ? '<div class="text-muted small text-center py-2">' + esc(txt('searching', 'جار البحث…')) + '</div>' : '');
        }
        function localMatches(q) {
            var words = q.toLowerCase().split(/\s+/).filter(Boolean);
            return commands.filter(function (c) { var l = c.label.toLowerCase(); return words.every(function (w) { return l.indexOf(w) !== -1; }); }).slice(0, 6);
        }
        function open() { overlay.classList.remove('d-none'); input.value = ''; items = commands.slice(0, 0); active = 0; render(); input.focus(); }
        function close() { overlay.classList.add('d-none'); }
        document.getElementById('globalSearchBtn') && document.getElementById('globalSearchBtn').addEventListener('click', open);
        overlay.addEventListener('click', function (e) { if (e.target === overlay) { close(); } });
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); overlay.classList.contains('d-none') ? open() : close(); return; }
            if (overlay.classList.contains('d-none')) { return; }
            if (e.key === 'Escape') { close(); }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); active = (active + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % Math.max(1, items.length); render(); }
            if (e.key === 'Enter' && items[active]) { e.preventDefault(); window.location.href = items[active].url; }
        });
        input.addEventListener('input', function () {
            var q = input.value.trim(), mine = ++seq;
            // a server search is coming: say so instead of flashing "no results"
            loading = q.length >= 2 && !!url;
            items = q ? localMatches(q) : []; active = 0; render();
            clearTimeout(timer);
            if (!loading) { return; }
            timer = setTimeout(function () {
                fetch(url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : { results: [] }; })
                    .then(function (data) { if (mine !== seq) { return; } loading = false; items = localMatches(q).concat(data.results || []); render(); })
                    .catch(function () { if (mine === seq) { loading = false; render(); } });
            }, 250);
        });
    }

    function boot() {
        document.querySelectorAll('table[data-grid]').forEach(initGrid);
        document.querySelectorAll('form[data-autosave]').forEach(initAutosave);
        document.querySelectorAll('[data-remember]').forEach(initRemember);
        initPalette();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
    window.FastEntry = Object.assign(T, { setValue: setValue, addRow: function (table) { return table._addRow && table._addRow(); } });
})();
