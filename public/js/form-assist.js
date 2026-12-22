/*
 * Help inside every form, the way the property form works:
 *  - one voice panel per form (closed until opened): speak, then "analyse and fill" puts what was said into the form's fields,
 *    with undo of the last fill (staff, when AI is set up);
 *  - "write with AI" on description fields of the translations component;
 *  - "translate from Arabic" on every other-language card of the translations component.
 * Texts and links come from window.FormAssist (partials/form-assist.blade.php), so nothing here is hard-coded.
 * A form or field opts out with data-no-assist.
 */
(function () {
    'use strict';
    var FA = window.FormAssist || {};
    var t = FA.t || {};
    var Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    var speechLangs = { ar: 'ar-SA', en: 'en-US', ur: 'ur-PK', zh: 'zh-CN' };
    var aiKeys = /\[(description|desc|details|scope|summary|content|body|notes?)\]$/;

    function itemOf(el) { return el.closest('[data-tr-item]'); }
    function localeOf(el) {
        var item = itemOf(el);
        var sel = item && item.querySelector('select[name$="[locale]"]');
        return (sel && sel.value) || document.documentElement.lang || 'ar';
    }
    function keyOf(el) { var m = (el.name || '').match(/\[([^\[\]]+)\]$/); return m ? m[1] : el.name; }
    function labelOf(el) {
        var l = el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]');
        if (!l) { var box = el.closest('.col-12, .col-md-6, .col-md-4, .col-md-3, .mb-3, div'); l = box && box.querySelector('label'); }
        return l ? l.textContent.replace('*', '').trim() : (el.placeholder || el.name || '');
    }
    function valueOf(el) {
        if (el.tagName === 'SELECT') { return el.value ? (el.options[el.selectedIndex].text || '').trim() : ''; }
        if (el.type === 'checkbox' || el.type === 'radio') { return el.checked ? labelOf(el) : ''; }
        return (el.value || '').trim();
    }
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': FA.csrf || (document.querySelector('meta[name="csrf-token"]') || {}).content || '' },
            body: JSON.stringify(body)
        }).then(function (r) { return r.json().catch(function () { return {}; }); });
    }
    function busy(btn, on) {
        if (on) { btn.dataset.html = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + (t.working || ''); }
        else { btn.disabled = false; btn.innerHTML = btn.dataset.html || btn.innerHTML; }
    }
    function button(icon, text, title) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-link btn-sm p-0 me-3 text-decoration-none fa-assist-btn';
        b.innerHTML = '<i class="' + icon + '"></i> ' + text;
        if (title) b.title = title;
        return b;
    }
    function toolsFor(el) {
        var next = el.nextElementSibling;
        if (next && next.classList.contains('fa-assist')) return next;
        var bar = document.createElement('div');
        bar.className = 'fa-assist small mt-1';
        el.insertAdjacentElement('afterend', bar);
        return bar;
    }

    /* ---- one voice panel per form: speak, then fill the fields from what was said ---- */
    var skipTypes = ['hidden', 'password', 'file', 'submit', 'button', 'image', 'reset'];
    function fillable(form) {
        var list = [];
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || /^(_token|_method)$/.test(el.name) || skipTypes.indexOf(el.type) !== -1) return;
            if (el.disabled || el.readOnly || el.closest('template') || el.closest('.fa-voice') || el.closest('[data-no-assist]')) return;
            if (/\[locale\]$/.test(el.name)) return;
            list.push(el);
        });
        return list;
    }
    function describe(el) {
        var d = { name: el.name, label: labelOf(el).slice(0, 190), type: el.tagName === 'SELECT' ? 'select' : (el.tagName === 'TEXTAREA' ? 'textarea' : (el.type || 'text')) };
        var item = itemOf(el);
        if (item) d.label += ' (' + localeOf(el) + ')';
        if (el.tagName === 'SELECT') {
            d.options = Array.prototype.slice.call(el.options, 0, 100).filter(function (o) { return o.value !== ''; })
                .map(function (o) { return { value: o.value.slice(0, 190), label: (o.text || '').trim().slice(0, 190) }; });
        }
        return d;
    }
    function setValue(el, v) {
        v = String(v);
        if (el.tagName === 'SELECT') {
            var opt = Array.prototype.find.call(el.options, function (o) { return o.value === v; })
                || Array.prototype.find.call(el.options, function (o) { return (o.text || '').trim() === v.trim(); });
            if (!opt) return false;
            el.value = opt.value;
        } else if (el.type === 'checkbox') {
            el.checked = /^(1|true|yes|نعم)$/i.test(v);
        } else if (el.type === 'radio') {
            if (el.value !== v) return false;
            el.checked = true;
        } else {
            el.value = v;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        el.classList.add('fa-filled');
        setTimeout(function () { el.classList.remove('fa-filled'); }, 2500);
        return true;
    }
    function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
    function text(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    function addPanel(form) {
        if (!Speech || !FA.fill || form.dataset.faPanel || form.closest('[data-no-assist], .modal, [role="dialog"], table, .dropdown-menu') || document.getElementById('voice-assist')) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        if (fillable(form).filter(function (f) { return f.type !== 'checkbox' && f.type !== 'radio'; }).length < 3) return;
        form.dataset.faPanel = '1';

        var box = el('details', 'fa-voice');
        box.innerHTML =
            '<summary><i class="fas fa-microphone"></i> <span>' + text(t.voiceTitle) + '</span><small>' + text(t.voiceHint) + '</small></summary>' +
            '<div class="fa-voice-body">' +
            '<div class="fa-row"><button type="button" class="fa-btn fa-start">' + text(t.start) + '</button>' +
            '<button type="button" class="fa-btn fa-stop" disabled>' + text(t.stop) + '</button><span class="fa-status"></span></div>' +
            '<label class="fa-label">' + text(t.transcript) + '</label>' +
            '<textarea rows="3" class="fa-transcript" data-no-assist placeholder="' + text(t.transcriptPh) + '"></textarea>' +
            '<div class="fa-row"><button type="button" class="fa-btn fa-primary fa-analyze">' + text(t.analyze) + '</button>' +
            '<button type="button" class="fa-btn fa-clear">' + text(t.clear) + '</button>' +
            '<button type="button" class="fa-btn fa-undo" hidden>' + text(t.undo) + '</button></div>' +
            '</div>';
        var q = function (c) { return box.querySelector(c); };
        var area = q('.fa-transcript'), status = q('.fa-status'), startB = q('.fa-start'), stopB = q('.fa-stop'), analyzeB = q('.fa-analyze'), undoB = q('.fa-undo');
        var rec = null, snapshot = null;
        function say(msg, bad) { status.textContent = msg || ''; status.classList.toggle('fa-bad', !!bad); }

        startB.addEventListener('click', function () {
            if (rec) return;
            rec = new Speech();
            rec.lang = speechLangs[document.documentElement.lang] || 'ar-SA';
            rec.interimResults = true;
            rec.continuous = true;
            var base = area.value ? area.value.replace(/\s*$/, ' ') : '';
            rec.onresult = function (e) {
                var said = '';
                for (var i = 0; i < e.results.length; i++) said += e.results[i][0].transcript;
                area.value = base + said;
            };
            rec.onerror = function () { say(t.micError, true); };
            rec.onend = function () { rec = null; startB.disabled = false; stopB.disabled = true; if (!status.classList.contains('fa-bad')) say(''); };
            startB.disabled = true; stopB.disabled = false; say(t.listening);
            try { rec.start(); } catch (e) { rec = null; startB.disabled = false; stopB.disabled = true; say(t.micError, true); }
        });
        stopB.addEventListener('click', function () { if (rec) rec.stop(); });
        q('.fa-clear').addEventListener('click', function () { area.value = ''; say(''); });

        analyzeB.addEventListener('click', function () {
            if (rec) rec.stop();
            if (!area.value.trim()) { say(t.needText, true); return; }
            var fields = fillable(form);
            say(t.analyzing); analyzeB.disabled = true;
            post(FA.fill, { transcript: area.value.trim(), fields: fields.slice(0, 100).map(describe) }).then(function (res) {
                if (!res.success) { say(res.message || t.failed, true); return; }
                snapshot = fields.map(function (f) { return { el: f, value: f.value, checked: f.checked }; });
                var n = 0;
                Object.keys(res.values || {}).forEach(function (name) {
                    fields.filter(function (f) { return f.name === name; }).forEach(function (f) { if (setValue(f, res.values[name])) n++; });
                });
                undoB.hidden = !n;
                say(n ? (t.filled || '').replace(':count', n) : t.nothing, !n);
            }).catch(function () { say(t.failed, true); }).finally(function () { analyzeB.disabled = false; });
        });
        undoB.addEventListener('click', function () {
            (snapshot || []).forEach(function (s) {
                s.el.value = s.value; s.el.checked = s.checked;
                s.el.dispatchEvent(new Event('change', { bubbles: true }));
            });
            snapshot = null; undoB.hidden = true; say('');
        });

        form.insertBefore(box, form.firstElementChild ? Array.prototype.find.call(form.children, function (c) { return c.tagName !== 'INPUT'; }) || null : null);
    }
    /* ---- write with AI ---- */
    function addWrite(el) {
        if (!FA.write || el.dataset.faWrite || !aiKeys.test(el.name || '')) return;
        el.dataset.faWrite = '1';
        var b = button('fas fa-wand-magic-sparkles', t.write || '', t.writeHint || '');
        b.addEventListener('click', function () {
            var form = el.form || el.closest('form') || document;
            var values = {}, n = 0;
            form.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (f) {
                if (f === el || n >= 60 || /^(_token|_method)$/.test(f.name) || ['hidden', 'password', 'file', 'submit'].indexOf(f.type) !== -1) return;
                if (f.closest('template')) return;
                var v = valueOf(f);
                if (!v) return;
                var k = labelOf(f) || f.name;
                values[values[k] === undefined ? k : k + ' ' + (++n)] = v.slice(0, 1000);
                n++;
            });
            busy(b, true);
            post(FA.write, { field: labelOf(el), form: document.title, language: localeOf(el), values: values }).then(function (res) {
                if (res.success) { el.value = res.text; el.dispatchEvent(new Event('input', { bubbles: true })); }
                else alert(res.message || t.failed || '');
            }).catch(function () { alert(t.failed || ''); }).finally(function () { busy(b, false); });
        });
        toolsFor(el).appendChild(b);
    }

    /* ---- translate an other-language card from the Arabic one ---- */
    function addTranslate(item) {
        if (!FA.translate || item.dataset.faTranslate) return;
        var sel = item.querySelector('select[name$="[locale]"]');
        if (!sel) return;
        item.dataset.faTranslate = '1';
        var b = button('fas fa-language', t.translate || '', t.translateHint || '');
        b.classList.add('d-inline-block', 'mt-2');
        function sync() { b.hidden = !sel.value || sel.value === 'ar'; }
        sel.addEventListener('change', sync); sync();
        b.addEventListener('click', function () {
            var rep = item.closest('[data-tr-repeater]');
            var source = null;
            rep.querySelectorAll('[data-tr-item]').forEach(function (it) {
                var s = it.querySelector('select[name$="[locale]"]');
                if (!source && s && s.value === 'ar') source = it;
            });
            if (!source) { alert(t.needArabic || ''); return; }
            var fields = {};
            source.querySelectorAll('input[name], textarea[name]').forEach(function (f) { if (f.type !== 'hidden' && f.value.trim()) fields[keyOf(f)] = f.value; });
            if (!Object.keys(fields).length) { alert(t.needArabic || ''); return; }
            busy(b, true);
            post(FA.translate, { language: sel.value, fields: fields }).then(function (res) {
                if (!res.success) { alert(res.message || t.failed || ''); return; }
                item.querySelectorAll('input[name], textarea[name]').forEach(function (f) {
                    var v = res.fields[keyOf(f)];
                    if (v) { f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); }
                });
            }).catch(function () { alert(t.failed || ''); }).finally(function () { busy(b, false); });
        });
        sel.closest('div').appendChild(b);
    }

    function enhance(root) {
        if (!root || !root.querySelectorAll) return;
        root.querySelectorAll('[data-tr-item] textarea[name]:not([data-no-assist]), [data-tr-item] input[name]:not([type]):not([data-no-assist]), [data-tr-item] input[type="text"][name]:not([data-no-assist])').forEach(function (el) {
            if (el.closest('template') || el.closest('[data-no-assist]')) return;
            addWrite(el);
        });
        if (root.tagName === 'FORM') addPanel(root);
        root.querySelectorAll('form').forEach(addPanel);
        root.querySelectorAll('[data-tr-repeater] [data-tr-item]').forEach(addTranslate);
        if (root.matches && root.matches('[data-tr-item]')) addTranslate(root);
    }

    function start() {
        enhance(document);
        new MutationObserver(function (list) {
            list.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1 && !n.classList.contains('fa-assist') && !n.classList.contains('fa-voice')) enhance(n.closest('form') || n); }); });
        }).observe(document.body, { childList: true, subtree: true });
    }
    window.FormAssist = Object.assign(FA, { enhance: enhance });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
