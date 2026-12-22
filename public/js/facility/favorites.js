// مفضلة صفحات لوحة المنشأة — نجمة بجانب كل رابط، تحفظ في المتصفح لكل مستخدم
// ملاحظة: قسم السايدبار يرندر مرتين (ديسكتوب + offcanvas) فيتكرر تحميل الملف — لازم نتأكد إنه يشتغل مرة وحدة
(function () {
    if (window.__facilityFavInit) return;
    window.__facilityFavInit = true;

    var KEY = 'facility_favorites_' + (window.FastEntry && window.FastEntry.user ? window.FastEntry.user : 'guest');
    var MAX = 12;

    function load() {
        try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; }
    }
    function save(favs) { localStorage.setItem(KEY, JSON.stringify(favs)); }
    function norm(href) {
        try { var u = new URL(href, location.origin); return u.pathname + u.search; }
        catch (e) { return href; }
    }

    document.addEventListener('DOMContentLoaded', function () {
        // السايدبار مكرر في الصفحة (ديسكتوب + offcanvas) — نتعامل مع كل النسخ
        var sections = document.querySelectorAll('#favSection');
        var lists = document.querySelectorAll('#favList');
        if (!sections.length || !lists.length) return;

        var titleAdd = sections[0].dataset.add || 'تثبيت في المفضلة';
        var titleRemove = sections[0].dataset.remove || 'إزالة من المفضلة';
        var favs = load();
        var favHrefs = {};
        favs.forEach(function (f) { favHrefs[norm(f.href)] = true; });

        // نجمة لكل رابط في القائمة الرئيسية (باستثناء تذييل القائمة)
        var links = document.querySelectorAll('.nav-scroll .nav a.nav-link');
        links.forEach(function (a) {
            if (a.closest('.sidebar-foot') || a.closest('#favSection')) return;
            var star = document.createElement('i');
            star.className = 'nav-fav-star ' + (favHrefs[norm(a.getAttribute('href') || '')] ? 'fas' : 'far') + ' fa-star ms-auto';
            star.setAttribute('role', 'button');
            a.appendChild(star);
            star.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggle(a);
            });
        });
        syncTitles();
        render();

        function toggle(a) {
            var href = norm(a.getAttribute('href') || '');
            var idx = favs.findIndex(function (f) { return norm(f.href) === href; });
            if (idx > -1) {
                favs.splice(idx, 1);
            } else {
                if (favs.length >= MAX) favs.shift();
                var label = (a.querySelector('span') || {}).textContent || a.textContent;
                var iconEl = a.querySelector('i:not(.nav-fav-star)');
                favs.push({ href: a.href, label: label.trim(), icon: iconEl ? iconEl.className : 'fas fa-circle' });
            }
            favHrefs = {};
            favs.forEach(function (f) { favHrefs[norm(f.href)] = true; });
            save(favs);
            syncStars();
            render();
        }

        function syncStars() {
            links.forEach(function (a) {
                var star = a.querySelector('.nav-fav-star');
                if (!star) return;
                var isFav = !!favHrefs[norm(a.getAttribute('href') || '')];
                star.classList.toggle('fas', isFav);
                star.classList.toggle('far', !isFav);
            });
            syncTitles();
        }

        function syncTitles() {
            document.querySelectorAll('.nav-fav-star').forEach(function (s) {
                s.title = s.classList.contains('fas') ? titleRemove : titleAdd;
            });
        }

        function render() {
            lists.forEach(function (list) {
                list.innerHTML = '';
                if (!favs.length) return;
                favs.forEach(function (f) {
                    var a = document.createElement('a');
                    a.href = f.href;
                    a.className = 'nav-link';
                    var i = document.createElement('i');
                    i.className = f.icon || 'fas fa-circle';
                    var span = document.createElement('span');
                    span.textContent = f.label;
                    a.appendChild(i);
                    a.appendChild(span);
                    list.appendChild(a);
                });
            });
            sections.forEach(function (s) { s.classList.toggle('d-none', !favs.length); });
        }
    });
})();
