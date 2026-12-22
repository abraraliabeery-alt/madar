(() => {
    const alert = document.getElementById('employee-live-alert');
    if (!alert) return;
    const link = alert.querySelector('[data-alert-link]');
    const storageKey = 'employee-notifications-seen:' + alert.dataset.owner;
    let initial = JSON.parse(alert.dataset.initial);
    try {
        initial = JSON.parse(sessionStorage.getItem(storageKey)) ?? initial;
        sessionStorage.setItem(storageKey, JSON.stringify(initial));
    } catch {}
    const seen = new Set(initial);
    alert.querySelector('[data-dismiss-alert]').onclick = () => { alert.hidden = true; alert.style.display = 'none'; };
    alert.style.display = 'none';
    const audioKey = 'employee-urgent-sound:' + alert.dataset.owner;
    const soundButton = document.getElementById('employee-urgent-sound');
    const Audio = window.AudioContext || window.webkitAudioContext;
    let speaker;
    let enabled = false;
    try { enabled = localStorage.getItem(audioKey) === '1'; } catch {}
    function unlockSound() {
        if (!Audio || !enabled) return;
        speaker ||= new Audio();
        if (speaker.state === 'suspended') speaker.resume().catch(() => {});
    }
    function ring() {
        if (!enabled || speaker?.state !== 'running') return;
        const tone = speaker.createOscillator();
        const gain = speaker.createGain();
        const start = speaker.currentTime;
        tone.frequency.setValueAtTime(660, start);
        tone.frequency.setValueAtTime(880, start + 0.12);
        gain.gain.setValueAtTime(0.045, start);
        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.32);
        tone.connect(gain).connect(speaker.destination);
        tone.start(start);
        tone.stop(start + 0.33);
    }
    if (Audio) {
        document.addEventListener('pointerdown', unlockSound);
        document.addEventListener('keydown', unlockSound);
        if (soundButton) {
            const label = () => {
                soundButton.setAttribute('aria-pressed', String(enabled));
                soundButton.textContent = enabled ? 'إيقاف صوت التنبيه العاجل' : 'تشغيل صوت التنبيه العاجل';
            };
            soundButton.hidden = false;
            label();
            soundButton.onclick = () => {
                enabled = !enabled;
                try { localStorage.setItem(audioKey, enabled ? '1' : '0'); } catch {}
                unlockSound();
                label();
            };
        }
    }
    let busy = false;
    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(alert.dataset.feed, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (!response.ok) return;
            const {count, items} = await response.json();
            for (const badge of document.querySelectorAll('.notif-count')) {
                badge.textContent = count > 99 ? '99+' : count;
                badge.classList.toggle('d-none', !count);
            }
            const list = document.querySelector('.notif-count')?.closest('.dropdown')?.querySelector('.list-group');
            if (list) {
                const links = items.map(item => {
                    const entry = document.createElement('a');
                    entry.className = 'list-group-item list-group-item-action';
                    entry.textContent = item.urgent ? 'عاجل · ' + item.message : item.message;
                    entry.href = destination(item.url);
                    return entry;
                });
                list.replaceChildren(...links);
                if (!links.length) list.textContent = 'لا توجد تنبيهات جديدة';
            }
            const fresh = items.filter(item => !seen.has(item.id));
            items.forEach(item => seen.add(item.id));
            while (seen.size > 100) seen.delete(seen.values().next().value);
            try { sessionStorage.setItem(storageKey, JSON.stringify([...seen])); } catch {}
            if (fresh.length) {
                const urgent = fresh.find(item => item.urgent);
                alert.classList.toggle('border-danger', Boolean(urgent));
                if (urgent) ring();
                link.textContent = urgent ? 'عاجل · ' + urgent.message :
                    (fresh.length === 1 ? fresh[0].message : 'لديك تنبيهات جديدة (' + fresh.length + ')');
                link.href = urgent ? destination(urgent.url) : (fresh.length === 1 ? destination(fresh[0].url) : alert.dataset.inbox);
                alert.hidden = false;
                alert.style.display = 'block';
            }
        } catch { /* Poll again when connectivity returns. */ }
        finally { busy = false; }
    }
    function destination(value) {
        try {
            const target = new URL(value || alert.dataset.inbox, location.href);
            if (target.origin === location.origin) return target.href;
        } catch {}
        return alert.dataset.inbox;
    }
    refresh();
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
    // Signing out stops this device's notifications for this account (the next person on it must opt in again)
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.pushCleared) return;
        let path = '';
        try { path = new URL(form.action, location.href).pathname; } catch {}
        if (!/\/logout\/?$/.test(path)) return;
        let owner = null;
        try { owner = localStorage.getItem('employee-device-owner'); } catch {}
        if (owner !== alert.dataset.owner || !('serviceWorker' in navigator) || !alert.dataset.deviceUrl) return;
        event.preventDefault();
        form.dataset.pushCleared = '1';
        try {
            const registration = await navigator.serviceWorker.getRegistration();
            const subscription = await registration?.pushManager.getSubscription();
            if (subscription) {
                const token = form.querySelector('input[name="_token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.content;
                await Promise.race([
                    fetch(alert.dataset.deviceUrl, {method: 'DELETE', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify({endpoint: subscription.endpoint})}),
                    new Promise(resolve => setTimeout(resolve, 3000)),
                ]);
                await subscription.unsubscribe();
            }
            localStorage.removeItem('employee-device-owner');
        } catch {}
        form.submit();
    });
    const button = document.getElementById('employee-device-toggle');
    if (!button) return;
    const status = document.getElementById('employee-device-status');
    if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        status.textContent = 'إشعارات الجهاز تحتاج متصفحا يدعمها واتصالا آمنا.';
        return;
    }
    if (!button.dataset.key) { status.textContent = 'إشعارات الجهاز بانتظار إعداد الخادم.'; return; }
    const options = {headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}};
    async function save(subscription, method) {
        const response = await fetch(button.dataset.url, {...options, method, body: JSON.stringify({endpoint: subscription.endpoint})});
        if (!response.ok) throw Error();
    }
    async function setup() {
        await navigator.serviceWorker.register(button.dataset.worker);
        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();
        const ownerKey = 'employee-device-owner';
        const owner = button.dataset.owner;
        function label() {
            button.textContent = subscription && localStorage.getItem(ownerKey) === owner ? 'إيقاف إشعارات هذا الجهاز' : 'تفعيل إشعارات هذا الجهاز';
            button.disabled = false;
        }
        label();
        button.onclick = async () => {
            button.disabled = true;
            try {
                if (subscription && localStorage.getItem(ownerKey) === owner) {
                    await save(subscription, 'DELETE');
                    await subscription.unsubscribe();
                    subscription = null;
                    localStorage.removeItem(ownerKey);
                    status.textContent = 'توقفت إشعارات هذا الجهاز.';
                } else {
                    if (await Notification.requestPermission() !== 'granted') {
                        status.textContent = 'اسمح بالإشعارات من إعدادات المتصفح لتفعيلها.';
                        return;
                    }
                    const raw = atob(button.dataset.key.replace(/-/g, '+').replace(/_/g, '/'));
                    subscription ||= await registration.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, c => c.charCodeAt(0))});
                    await save(subscription, 'POST');
                    localStorage.setItem(ownerKey, owner);
                    status.textContent = 'فعلت إشعارات هذا الجهاز.';
                }
            } catch { status.textContent = 'تعذر تحديث الاشتراك. تحقق من الاتصال ثم أعد المحاولة.'; }
            finally { label(); }
        };
    }
    setup().catch(() => { status.textContent = 'تعذر تجهيز إشعارات الجهاز.'; });
})();
