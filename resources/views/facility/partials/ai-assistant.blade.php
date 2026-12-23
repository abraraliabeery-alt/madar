{{-- المساعد الذكي: يظهر فقط إذا فعله الأدمن لهذه المنشأة. أي خطأ = لا يظهر ولا يعطل الصفحة. --}}
@php
    $aiAssistantVisible = false;
    try {
        $aiAssistantVisible = \App\Support\FacilityAiAssistant::visibleFor($facility ?? null)
            && \Illuminate\Support\Facades\Route::has('facility.ai-assistant.ask');
    } catch (\Throwable $e) {
        $aiAssistantVisible = false;
    }
@endphp
@if($aiAssistantVisible)
@push('scripts')
<style>
    #aiAssistFab{position:fixed;bottom:22px;left:22px;z-index:1070;width:56px;height:56px;border-radius:50%;border:0;background:linear-gradient(135deg,var(--brand-solid, var(--brand-brown)),var(--brand-solid, var(--brand-brown)));color:#fff;box-shadow:0 6px 18px rgba(0,0,0,.25);font-size:22px;cursor:pointer}
    #aiAssistFab:hover{transform:scale(1.05)}
    /* On phones the button is smaller, sits in the corner, and the page gets bottom room so it covers no field */
    @media (max-width: 767.98px){
        #aiAssistFab{width:44px;height:44px;font-size:18px;bottom:12px;left:12px;opacity:.92}
        body{padding-bottom:64px}
    }
    #aiAssistPanel{position:fixed;bottom:88px;left:22px;z-index:1071;width:380px;max-width:calc(100vw - 32px);height:540px;max-height:calc(100vh - 120px);background:#fff;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.25);display:flex;flex-direction:column;overflow:hidden;direction:rtl}
    #aiAssistPanel.d-none{display:none}
    #aiAssistPanel .ai-head{background:linear-gradient(135deg,var(--brand-solid, var(--brand-brown)),var(--brand-solid, var(--brand-brown)));color:#fff;padding:10px 14px;display:flex;align-items:center;gap:8px}
    #aiAssistPanel .ai-head small{opacity:.85;display:block;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:240px}
    #aiAssistPanel .ai-body{flex:1;overflow-y:auto;padding:12px;background:#f8fafc}
    #aiAssistPanel .ai-msg{max-width:88%;padding:8px 12px;border-radius:12px;margin-bottom:8px;white-space:pre-wrap;word-wrap:break-word;font-size:14px;line-height:1.6}
    #aiAssistPanel .ai-msg.user{background:var(--brand-solid, var(--brand-brown));color:#fff;margin-right:auto;margin-left:0;border-bottom-left-radius:4px}
    #aiAssistPanel .ai-msg.assistant{background:#fff;border:1px solid #e2e8f0;margin-left:auto;border-bottom-right-radius:4px}
    #aiAssistPanel .ai-msg.error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c}
    #aiAssistPanel .ai-chips{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px 0}
    #aiAssistPanel .ai-chips button{font-size:12px;border:1px solid color-mix(in srgb, var(--brand-brown) 14%, var(--brand-bg));background:color-mix(in srgb, var(--brand-brown) 14%, var(--brand-bg));color:var(--brand-brown);border-radius:999px;padding:3px 10px}
    #aiAssistPanel .ai-foot{display:flex;gap:6px;padding:10px;border-top:1px solid #e2e8f0}
    #aiAssistPanel .ai-foot textarea{flex:1;resize:none;height:42px;border:1px solid #cbd5e1;border-radius:10px;padding:8px;font-size:14px}
    #aiAssistPanel .ai-foot button{border:0;background:var(--brand-solid, var(--brand-brown));color:#fff;border-radius:10px;padding:0 14px}
    #aiAssistPanel .ai-foot button:disabled{opacity:.5}
    @media print{#aiAssistFab,#aiAssistPanel{display:none!important}}
</style>
<script>
(function () {
    if (window.__aiAssistLoaded) return;
    window.__aiAssistLoaded = true;

    var cfg = {
        url: @json(route('facility.ai-assistant.ask')),
        csrf: @json(csrf_token()),
        route: @json(request()->route()?->getName() ?? ''),
        storeKey: 'aiAssist:' + @json(($facility->id ?? 0) . ':' . (auth()->id() ?? 0)),
        t: {
            title: @json(__('المساعد الذكي')),
            placeholder: @json(__('اسأل عن هذه الصفحة...')),
            send: @json(__('إرسال')),
            thinking: @json(__('جاري التفكير...')),
            clear: @json(__('محادثة جديدة')),
            hello: @json(__('مرحبا! أنا مساعدك في هذه الصفحة. اسألني عن البيانات المعروضة، أو اطلب تلخيصا أو تنبيها على المخاطر.')),
            fail: @json(__('تعذر الوصول للمساعد الآن، حاول بعد قليل.')),
            chips: [@json(__('لخص لي هذه الصفحة')), @json(__('ما الذي يحتاج انتباهي هنا؟')), @json(__('ما الخطوة التالية المقترحة؟'))]
        }
    };

    function pageHeading() {
        var root = document.querySelector('.dash-content') || document.body;
        var h = root.querySelector('h1, h2, h3, .page-title');
        return h ? h.innerText.trim().slice(0, 280) : '';
    }
    function pageText() {
        var root = document.querySelector('.dash-content');
        if (!root) return '';
        var txt = (root.innerText || '').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
        return txt.slice(0, 15000);
    }

    var history = [];
    try { history = JSON.parse(sessionStorage.getItem(cfg.storeKey) || '[]') || []; } catch (e) { history = []; }
    function save() { try { sessionStorage.setItem(cfg.storeKey, JSON.stringify(history.slice(-20))); } catch (e) {} }

    function build() {
        var fab = document.createElement('button');
        fab.id = 'aiAssistFab'; fab.type = 'button'; fab.title = cfg.t.title;
        fab.innerHTML = '<i class="fas fa-robot"></i>';

        var panel = document.createElement('div');
        panel.id = 'aiAssistPanel'; panel.className = 'd-none';
        panel.innerHTML =
            '<div class="ai-head"><i class="fas fa-robot"></i><div class="flex-grow-1"><strong></strong><small></small></div>' +
            '<button type="button" class="btn btn-sm text-white" data-ai="clear" title=""><i class="fas fa-rotate-right"></i></button>' +
            '<button type="button" class="btn btn-sm text-white" data-ai="close"><i class="fas fa-xmark"></i></button></div>' +
            '<div class="ai-body"></div><div class="ai-chips"></div>' +
            '<form class="ai-foot"><textarea maxlength="2000"></textarea><button type="submit"><i class="fas fa-paper-plane"></i></button></form>';
        document.body.appendChild(panel);
        document.body.appendChild(fab);

        panel.querySelector('.ai-head strong').textContent = cfg.t.title;
        panel.querySelector('[data-ai="clear"]').title = cfg.t.clear;
        var body = panel.querySelector('.ai-body');
        var chips = panel.querySelector('.ai-chips');
        var form = panel.querySelector('form');
        var input = form.querySelector('textarea');
        var sendBtn = form.querySelector('button');
        input.placeholder = cfg.t.placeholder;
        sendBtn.title = cfg.t.send;

        function fmt(el, text) {
            var esc = String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            el.innerHTML = esc.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/^#{1,4}\s*(.+)$/gm, '<strong>$1</strong>');
        }
        function add(role, text) {
            var d = document.createElement('div');
            d.className = 'ai-msg ' + role;
            if (role === 'assistant') fmt(d, text); else d.textContent = text;
            body.appendChild(d);
            body.scrollTop = body.scrollHeight;
            return d;
        }
        function render() {
            body.innerHTML = '';
            add('assistant', cfg.t.hello);
            history.forEach(function (m) { add(m.role, m.content); });
            chips.style.display = history.length ? 'none' : 'flex';
        }
        cfg.t.chips.forEach(function (c) {
            var b = document.createElement('button');
            b.type = 'button'; b.textContent = c;
            b.onclick = function () { send(c); };
            chips.appendChild(b);
        });

        var busy = false;
        function send(text) {
            text = (text || '').trim();
            if (!text || busy) return;
            busy = true; sendBtn.disabled = true; chips.style.display = 'none';
            add('user', text);
            var wait = add('assistant', cfg.t.thinking);
            var prior = history.slice(-10);
            fetch(cfg.url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest'},
                body: JSON.stringify({
                    message: text,
                    history: prior,
                    page: {title: document.title.slice(0, 280), heading: pageHeading(), url: location.pathname + location.search, route: cfg.route, text: pageText()}
                })
            }).then(function (r) { return r.json().catch(function () { return {ok: false}; }); })
              .then(function (res) {
                  if (res && res.ok) {
                      fmt(wait, res.reply);
                      history.push({role: 'user', content: text}, {role: 'assistant', content: res.reply});
                      save();
                  } else {
                      wait.className = 'ai-msg error';
                      wait.textContent = (res && (res.error || res.message)) || cfg.t.fail;
                  }
              })
              .catch(function () { wait.className = 'ai-msg error'; wait.textContent = cfg.t.fail; })
              .finally(function () { busy = false; sendBtn.disabled = false; body.scrollTop = body.scrollHeight; });
        }

        form.addEventListener('submit', function (e) { e.preventDefault(); var v = input.value; input.value = ''; send(v); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit')); } });
        fab.addEventListener('click', function () {
            panel.classList.toggle('d-none');
            if (!panel.classList.contains('d-none')) {
                panel.querySelector('.ai-head small').textContent = pageHeading() || document.title;
                input.focus();
            }
        });
        panel.querySelector('[data-ai="close"]').onclick = function () { panel.classList.add('d-none'); };
        panel.querySelector('[data-ai="clear"]').onclick = function () { history = []; save(); render(); };
        render();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', build); else build();
})();
</script>
@endpush
@endif
