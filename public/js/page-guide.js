// الشرح الحي للصفحة: صوت، ومؤشر وإطار يتحركان على عناصر الصفحة نفسها. لا يضغط على شيء ولا يغير أي بيانات.
(function () {
    document.querySelectorAll('[data-page-guide]').forEach(function (root) {
        var $ = function (name) { return root.querySelector('[data-guide-' + name + ']'); };
        var steps = JSON.parse($('steps').textContent);
        var openBtn = $('open'), bar = $('bar'), text = $('text'), ring = $('ring'), cursor = $('cursor');
        var soundBtn = $('sound'), pauseBtn = $('pause'), closeBtn = $('close');
        var key = root.dataset.key;
        var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var audio = new Audio();
        var loaded = null;
        var running = false, paused = false, silent = false;
        var clock = 0, lastFrame = 0;          // silent mode keeps its own time
        var target = null, pointKey = null, movedAt = 0, settled = false;

        // Fixed marks must not live inside a transformed or clipped parent
        [ring, cursor, bar].forEach(function (el) {
            var holder = document.querySelector('.page-guide.page-guide-layer') || document.body.appendChild(Object.assign(document.createElement('div'), { className: 'page-guide page-guide-layer' }));
            holder.appendChild(el);
        });

        function seen() { try { return localStorage.getItem(key) === '1'; } catch (e) { return false; } }
        function markSeen() { try { localStorage.setItem(key, '1'); } catch (e) {} }

        // Fields inside a closed <details> still have a box, so the box alone is not enough
        function shown(el) { return el.getClientRects().length > 0 && (!el.checkVisibility || el.checkVisibility()); }
        function find(selectors) {
            var list = selectors.split(' || ');
            for (var i = 0; i < list.length; i++) {
                var all = document.querySelectorAll(list[i]);
                for (var j = 0; j < all.length; j++) if (shown(all[j])) return all[j];
            }
            return null;
        }

        // Load the whole file first: not every server supports jumping inside a file
        function load() {
            loaded = loaded || fetch(root.dataset.audio).then(function (r) {
                if (!r.ok) throw new Error('guide audio ' + r.status);
                return r.blob();
            }).then(function (blob) { audio.src = URL.createObjectURL(blob); });
            return loaded;
        }
        function now() { return silent ? clock : audio.currentTime; }
        function jump(time) { if (silent) clock = time; else audio.currentTime = time; }

        function start(withSound) {
            running = true; paused = false; silent = false; target = null; pointKey = null; settled = false;
            openBtn.disabled = true;
            pauseBtn.textContent = pauseBtn.dataset.pause;
            load().then(function () {
                if (!running) return;
                audio.currentTime = 0;
                return audio.play().catch(function (error) {
                    if (error.name !== 'NotAllowedError' || withSound) throw error;
                    // The browser blocks sound until the visitor touches the site: show the guide with text and offer the sound
                    silent = true; clock = 0; lastFrame = performance.now();
                });
            }).then(function () {
                if (!running) return;
                soundBtn.hidden = !silent;
                bar.hidden = false;
                document.body.style.paddingBottom = (bar.offsetHeight + 60) + 'px';   // room to scroll the last element above the bar
                requestAnimationFrame(frame);
            }).catch(function () { loaded = null; stop(); });
        }
        function stop() {
            running = false;
            audio.pause();
            openBtn.disabled = false;
            document.body.style.paddingBottom = '';
            [bar, ring, cursor].forEach(function (el) { el.hidden = true; });
        }

        // Turn the sound on while the silent guide is running, from the start of the sentence on screen
        function speak() {
            if (!running || !silent) return;
            var from = 0;
            steps.forEach(function (s) { if (clock >= s.at) from = s.at; });
            audio.currentTime = from;
            audio.play().then(function () {
                if (!running) { audio.pause(); return; }
                silent = false;
                soundBtn.hidden = true;
                if (paused) audio.pause();
            }).catch(function () {});   // still blocked: stay silent and try at the next touch
        }

        function aim(selectors) {
            var next = find(selectors);
            if (!next) return;   // not shown on this screen size: stay on the previous element
            target = next;
            movedAt = performance.now();
            reveal();
        }
        function reveal() {
            var r = target.getBoundingClientRect();
            var limit = window.innerHeight - bar.offsetHeight - 30;
            if (r.top < 80 || r.bottom > limit) {
                // Tall elements are shown from their top, others in the middle of the screen
                target.scrollIntoView({ block: r.height > limit - 100 ? 'start' : 'center', behavior: calm ? 'auto' : 'smooth' });
            }
        }
        function place() {
            if (!target || !target.isConnected) { ring.hidden = cursor.hidden = true; return; }
            // Some pages scroll by themselves right after opening: bring the first element back once
            if (!settled && performance.now() - movedAt > 700) { settled = true; reveal(); }
            var r = target.getBoundingClientRect();
            var stuck = performance.now() - movedAt > 600;
            var pad = 6;
            [ring, cursor].forEach(function (el) { el.classList.toggle('is-stuck', stuck && !el.hidden); el.hidden = false; });
            ring.style.left = (r.left - pad) + 'px';
            ring.style.top = (r.top - pad) + 'px';
            ring.style.width = (r.width + pad * 2) + 'px';
            ring.style.height = (r.height + pad * 2) + 'px';
            cursor.style.left = (r.left + r.width / 2) + 'px';
            cursor.style.top = (r.top + Math.min(r.height * 0.6, 120)) + 'px';
        }

        function frame(time) {
            if (!running) return;
            if (silent && !paused) clock += Math.min(0.25, (time - lastFrame) / 1000);
            lastFrame = time;
            var t = now();
            var last = steps[steps.length - 1];
            if (t >= last.end || audio.ended) { markSeen(); stop(); return; }

            var index = 0;
            steps.forEach(function (s, i) { if (t >= s.at) index = i; });
            var step = steps[index];
            if (step.only && !find(step.only)) {
                if (index === steps.length - 1) { markSeen(); stop(); return; }
                jump(steps[index + 1].at + 0.01);
                requestAnimationFrame(frame);
                return;
            }
            if (text.textContent !== step.text) text.textContent = step.text;
            var point = 0;
            step.point.forEach(function (p, i) { if (t >= p[0]) point = i; });
            if (pointKey !== index + ':' + point) { pointKey = index + ':' + point; aim(step.point[point][1]); }
            place();
            requestAnimationFrame(frame);
        }

        function finish() { markSeen(); stop(); openBtn.focus({ preventScroll: true }); }
        openBtn.addEventListener('click', function () { start(true); });
        closeBtn.addEventListener('click', finish);
        soundBtn.addEventListener('click', speak);
        pauseBtn.addEventListener('click', function () {
            paused = !paused;
            pauseBtn.textContent = paused ? pauseBtn.dataset.resume : pauseBtn.dataset.pause;
            if (silent) { if (!paused) speak(); }
            else if (paused) audio.pause(); else audio.play();
        });
        // Browsers allow sound only after the visitor's first touch: start it with that touch, wherever it is
        ['pointerup', 'keydown'].forEach(function (type) {
            document.addEventListener(type, function (e) {
                if (paused || e.key === 'Escape' || (e.target.closest && e.target.closest('[data-guide-bar]'))) return;
                speak();
            });
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && running) finish(); });

        if (root.dataset.autoplay === '1' && !seen()) start(false);
    });
})();
