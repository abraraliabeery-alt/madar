{{-- Project fields shared by create and edit, modelled on the admin product page, keeping what fits a contracting project.
     $project is null when creating. --}}
@php
    $project = $project ?? null;
    // Arabic first: its row shows with no language picker, other languages are optional and added from the button
    $nameItems = collect($items ?? [])->sortBy(fn ($r) => ($r['locale'] ?? '') === 'ar' ? 0 : 1)->values();
    if (($nameItems->first()['locale'] ?? null) !== 'ar') {
        $nameItems->prepend(['locale' => 'ar']);
    }
    $startDate = old('start_date', optional($project?->available_from)->format('Y-m-d') ?? ($project ? '' : now()->toDateString()));
    // Values for the category fields: what was just typed (after a validation error), else what the project holds
    $attrValues = collect(old('attributes', []))->mapWithKeys(fn ($r, $k) => [($r['attribute_id'] ?? $k) => $r['value'] ?? ''])->all();
    if (!old('attributes') && $project) {
        $attrValues = \App\Support\ProductAttributes::formValues($project);
    }
    $featureIds = collect(old('features', $project ? $project->features->pluck('id')->all() : []))->map(fn ($v) => (int) $v)->all();
    $imageUrl = $project?->main_image ? asset($project->main_image) : null;
    // The project's level in the company's tree: its fields show with the category's
    $projectLevelId = $project?->level_id ?? \App\Support\NodeLevels::projectLevel(auth()->user()->mainFacility()?->id ?? 0)?->id;
@endphp
<style>
    #projectNames [data-tr-items] > [data-tr-item]:first-child > .card-body > .d-flex:first-child { display: none !important; }
    #projectNames [data-tr-items] > [data-tr-item]:first-child { border: 0; box-shadow: none !important; }
    #projectNames [data-tr-items] > [data-tr-item]:first-child > .card-body { padding: 0; }
    #projectNames [data-tr-items] > [data-tr-item]:first-child > .card-body > .row { margin-top: 0 !important; }
    .pj-section { border-top: 1px solid rgba(0,0,0,.08); padding-top: 1rem; }
    .pj-section > h6 { font-weight: 700; margin-bottom: .75rem; }
    #projectMap { height: 300px; border-radius: .5rem; overflow: hidden; background: #eef2ff; direction: ltr; }
    #projectImagePreview img { max-height: 180px; border-radius: .5rem; object-fit: cover; }
</style>

{{-- 1. Name and description --}}
<div id="projectNames">
    @include('components.translations-repeater', [
        'locales' => config('locales.available', []),
        'namePrefix' => 'translations',
        'items' => $nameItems->all(),
        'addLabel' => __('إضافة الاسم بلغة أخرى (اختياري)'),
        'fields' => [
            ['key' => 'title', 'label' => __('اسم المشروع'), 'requiredFirst' => true],
            ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3],
        ],
    ])
    @error('translations') <div class="text-danger small">{{ $message }}</div> @enderror
    <button type="button" id="projectAiDescription" class="btn btn-sm btn-outline-primary mt-n2">
        <i class="fas fa-wand-magic-sparkles ms-1"></i>{{ __('اكتب الوصف بالذكاء الاصطناعي') }}
    </button>
    <div class="small text-muted mt-1">{{ __('يكتب وصفا من الاسم والفئة والموقع والخصائص المعبأة، ويمكنك تعديله بعدها.') }}</div>
</div>

{{-- 2. Category and place --}}
<div class="pj-section">
    <h6>{{ __('الفئة والموقع') }}</h6>
    <div class="row g-3">
        <div class="col-12 col-md-6">
            <label for="category_id" class="form-label">{{ __('الفئة') }} <span class="text-danger">*</span></label>
            <select id="category_id" name="category_id" class="form-select" required @unless($project) data-remember="project-category" @endunless>
                <option value="">{{ __('اختر الفئة...') }}</option>
                @foreach($categories as $cat)
                    @php $ct = $cat->translations->firstWhere('locale', app()->getLocale()) ?? $cat->translations->first(); @endphp
                    <option value="{{ $cat->id }}" @selected(old('category_id', $project?->category_id) == $cat->id)>{{ $ct->name ?? $ct->title ?? (__('فئة #') . $cat->id) }}</option>
                @endforeach
            </select>
            @error('category_id') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-12 col-md-6">
            <label for="start_date" class="form-label">{{ __('تاريخ بداية المشروع') }}</label>
            <input id="start_date" type="date" name="start_date" value="{{ $startDate }}" class="form-control">
            @error('start_date') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-12 col-md-6">
            <label for="city_id" class="form-label">{{ __('المدينة') }} <span class="text-danger">*</span></label>
            <select id="city_id" name="city_id" class="form-select" required @unless($project) data-remember="project-city" @endunless>
                <option value="">{{ __('اختر المدينة...') }}</option>
                @foreach($cities as $city)
                    <option value="{{ $city->id }}" @selected(old('city_id', $project?->city_id) == $city->id)>{{ $city->localized_name ?: ('#'.$city->id) }}</option>
                @endforeach
            </select>
            @error('city_id') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-12 col-md-6">
            <label for="neighborhood_id" class="form-label">{{ __('الحي') }}</label>
            <select id="neighborhood_id" name="neighborhood_id" class="form-select">
                <option value="">{{ __('اختر الحي (اختياري)') }}</option>
                @foreach($neighborhoods as $n)
                    <option value="{{ $n->id }}" data-city="{{ $n->city_id }}" @selected(old('neighborhood_id', $project?->neighborhood_id) == $n->id)>{{ $n->name }}</option>
                @endforeach
            </select>
            <div class="small text-muted mt-1 d-none" id="noNeighborhoods">{{ __('لا توجد أحياء مسجلة لهذه المدينة، اكتب الحي في العنوان.') }}</div>
            @error('neighborhood_id') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-12">
            <label for="address" class="form-label">{{ __('العنوان') }}</label>
            <input id="address" type="text" name="address" value="{{ old('address', $project?->address) }}" class="form-control" placeholder="{{ __('الشارع أو أقرب معلم') }}">
            @error('address') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

{{-- 3. Map --}}
<div class="pj-section">
    <h6>{{ __('الموقع على الخريطة') }} <span class="text-muted fw-normal small">({{ __('اختياري') }})</span></h6>
    <p class="small text-muted mb-2">{{ __('اضغط على الخريطة أو اسحب العلامة لمكان المشروع.') }}</p>
    <div id="projectMap" class="mb-2"></div>
    <div class="row g-2">
        <div class="col-6 col-md-3">
            <label for="latitude" class="form-label small mb-1">{{ __('خط العرض') }}</label>
            <input id="latitude" type="number" step="any" name="latitude" value="{{ old('latitude', $project?->latitude) }}" class="form-control form-control-sm" dir="ltr">
        </div>
        <div class="col-6 col-md-3">
            <label for="longitude" class="form-label small mb-1">{{ __('خط الطول') }}</label>
            <input id="longitude" type="number" step="any" name="longitude" value="{{ old('longitude', $project?->longitude) }}" class="form-control form-control-sm" dir="ltr">
        </div>
        <div class="col-12 col-md-6">
            <label for="google_maps_url" class="form-label small mb-1">{{ __('رابط خرائط جوجل') }}</label>
            <input id="google_maps_url" type="url" name="google_maps_url" value="{{ old('google_maps_url', $project?->google_maps_url) }}" class="form-control form-control-sm" dir="ltr" placeholder="https://maps.google.com/...">
        </div>
    </div>
    @foreach(['latitude', 'longitude', 'google_maps_url'] as $f)
        @error($f) <div class="text-danger small">{{ $message }}</div> @enderror
    @endforeach
</div>

{{-- 4. Main image --}}
<div class="pj-section">
    <h6>{{ __('صورة المشروع') }} <span class="text-muted fw-normal small">({{ __('اختياري') }})</span></h6>
    <input id="main_image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp" class="form-control">
    <div class="small text-muted mt-1">{{ __('JPG أو PNG أو WEBP، حتى 5 ميجا.') }}</div>
    @error('main_image') <div class="text-danger small">{{ $message }}</div> @enderror
    <div id="projectImagePreview" class="mt-2 {{ $imageUrl ? '' : 'd-none' }}">
        <img src="{{ $imageUrl }}" alt="{{ __('صورة المشروع') }}" class="img-fluid">
    </div>
    @if($imageUrl)
        <label class="d-inline-flex align-items-center gap-1 small mt-2"><input type="checkbox" name="remove_image" value="1" id="removeProjectImage"> {{ __('حذف الصورة الحالية') }}</label>
    @endif
</div>

{{-- 5. Category fields and features, loaded when a category is chosen --}}
<div class="pj-section" id="projectAttributesSection">
    <h6>{{ __('خصائص المشروع') }}</h6>
    <div id="projectAttributes"><p class="text-muted small mb-0">{{ __('اختر الفئة لعرض خصائصها.') }}</p></div>
</div>
<div class="pj-section d-none" id="projectFeaturesSection">
    <h6>{{ __('المميزات') }}</h6>
    <div id="projectFeatures" class="row g-2"></div>
</div>
@if($errors->has('attributes.*'))
    @foreach($errors->get('attributes.*') as $msgs)
        @foreach($msgs as $m) <div class="text-danger small">{{ $m }}</div> @endforeach
    @endforeach
@endif

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
@endpush
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    var attrValues = @json((object) $attrValues);
    var projectLevelId = @json($projectLevelId);
    var featureIds = @json($featureIds);
    var t = {
        none: @json(__('لا توجد خصائص لهذه الفئة بعد. يمكنك إضافة خصائص شركتك من')) + ' <a href="' + @json(\Illuminate\Support\Facades\Route::has('facility.attributes.index') ? route('facility.attributes.index') : '#') + '">' + @json(__('حقول مخصصة')) + '</a>.',
        pick: @json(__('اختر الفئة لعرض خصائصها.')),
        failed: @json(__('تعذر تحميل الخصائص، حدث الصفحة.')),
        yes: @json(__('نعم')), no: @json(__('لا')),
        writing: @json(__('جاري الكتابة...')),
        needTitle: @json(__('اكتب اسم المشروع أولا')),
        aiFailed: @json(__('تعذر كتابة الوصف الآن، حاول بعد قليل'))
    };
    var esc = function (v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); };
    var cat = document.getElementById('category_id');

    // Category fields: same source as the product page (global fields of the category + the company's own fields)
    function loadAttributes(id) {
        var box = document.getElementById('projectAttributes');
        if (!id) { box.innerHTML = '<p class="text-muted small mb-0">' + t.pick + '</p>'; return; }
        // The controls come from the shared fields partial (same as the tree and product forms)
        var q = new URLSearchParams({ category_id: id, format: 'html' });
        if (projectLevelId) q.append('level_id', projectLevelId);
        Object.keys(attrValues).forEach(function (k) { q.append('values[' + k + ']', attrValues[k] == null ? '' : attrValues[k]); });
        fetch(@json(route('facility.attributes.by-category')) + '?' + q.toString(), { headers: { 'Accept': 'text/html' } })
            .then(function (r) { if (!r.ok) throw r; return r.text(); })
            .then(function (html) { box.innerHTML = html; })
            .catch(function () { box.innerHTML = '<p class="text-danger small mb-0">' + t.failed + '</p>'; });
    }

    // Features: shown only when the category has some
    function loadFeatures(id) {
        var sec = document.getElementById('projectFeaturesSection'), box = document.getElementById('projectFeatures');
        box.innerHTML = ''; sec.classList.add('d-none');
        if (!id) return;
        fetch('/api/v1/features/by-category?category_id=' + encodeURIComponent(id) + '&locale=' + @json(app()->getLocale() === 'en' ? 'en' : 'ar'), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success || !res.data.length) return;
                box.innerHTML = res.data.map(function (f) {
                    return '<div class="col-6 col-md-4"><label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="features[]" value="' + f.id + '"' + (featureIds.indexOf(f.id) > -1 ? ' checked' : '') + '> ' + esc(f.name) + '</label></div>';
                }).join('');
                sec.classList.remove('d-none');
            }).catch(function () {});
    }

    if (cat) {
        cat.addEventListener('change', function () {
            // keep what was typed when switching back and forth
            document.querySelectorAll('#projectAttributes [name$="[value]"]').forEach(function (el) { var m = el.name.match(/attributes\[(\d+)\]/); if (m) attrValues[m[1]] = el.value; });
            document.querySelectorAll('#projectFeatures input:checked').forEach(function (el) { if (featureIds.indexOf(+el.value) < 0) featureIds.push(+el.value); });
            loadAttributes(cat.value); loadFeatures(cat.value);
        });
        // the remembered category may be filled in after load
        setTimeout(function () { loadAttributes(cat.value); loadFeatures(cat.value); }, 150);
    }

    // Neighbourhoods follow the chosen city
    var city = document.getElementById('city_id'), nb = document.getElementById('neighborhood_id');
    function syncNeighborhoods() {
        var any = false;
        Array.prototype.forEach.call(nb.options, function (o) {
            if (!o.value) return;
            var show = city.value && o.dataset.city === city.value;
            o.hidden = !show; o.disabled = !show; any = any || show;
            if (!show && o.selected) nb.value = '';
        });
        document.getElementById('noNeighborhoods').classList.toggle('d-none', any || !city.value);
    }
    if (city && nb) { city.addEventListener('change', syncNeighborhoods); setTimeout(syncNeighborhoods, 150); }

    // Image preview
    var img = document.getElementById('main_image');
    if (img) img.addEventListener('change', function () {
        var box = document.getElementById('projectImagePreview'), f = img.files && img.files[0];
        if (!f) return;
        box.querySelector('img').src = URL.createObjectURL(f);
        box.classList.remove('d-none');
        var rm = document.getElementById('removeProjectImage'); if (rm) rm.checked = false;
    });

    // Map picker (Riyadh until a point is chosen)
    (function () {
        var el = document.getElementById('projectMap');
        if (!el || typeof L === 'undefined') { if (el) el.classList.add('d-none'); return; }
        var lat = document.getElementById('latitude'), lng = document.getElementById('longitude');
        var has = lat.value && lng.value;
        var start = has ? [parseFloat(lat.value), parseFloat(lng.value)] : [24.7136, 46.6753];
        var map = L.map(el).setView(start, has ? 15 : 11);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
        var marker = null;
        function put(p) {
            if (!marker) { marker = L.marker(p, { draggable: true }).addTo(map); marker.on('dragend', function (e) { var q = e.target.getLatLng(); set(q.lat, q.lng); }); }
            marker.setLatLng(p);
        }
        function set(a, b) { lat.value = a.toFixed(6); lng.value = b.toFixed(6); }
        if (has) put(start);
        map.on('click', function (e) { put(e.latlng); set(e.latlng.lat, e.latlng.lng); });
        [lat, lng].forEach(function (i) { i.addEventListener('change', function () { var a = parseFloat(lat.value), b = parseFloat(lng.value); if (!isNaN(a) && !isNaN(b)) { put([a, b]); map.setView([a, b], 15); } }); });
        setTimeout(function () { map.invalidateSize(); }, 300);
    })();

    // AI description into the Arabic description box
    var ai = document.getElementById('projectAiDescription');
    if (ai) ai.addEventListener('click', function () {
        var first = document.querySelector('#projectNames [data-tr-item]');
        var title = first && first.querySelector('[name$="[title]"]'), desc = first && first.querySelector('[name$="[description]"]');
        if (!title || !title.value.trim()) { alert(t.needTitle); title && title.focus(); return; }
        var label = function (s) { return s && s.value ? s.options[s.selectedIndex].text.trim() : ''; };
        var attrs = [];
        document.querySelectorAll('#projectAttributes [name$="[value]"]').forEach(function (i) {
            if (!i.value) return;
            var l = document.querySelector('label[for="' + i.id + '"]');
            attrs.push({ name: l ? l.textContent.replace('*', '').trim() : '', value: i.tagName === 'SELECT' ? label(i) : i.value });
        });
        var feats = [];
        document.querySelectorAll('#projectFeatures input:checked').forEach(function (c) { feats.push(c.parentElement.textContent.trim()); });
        var old = ai.innerHTML; ai.disabled = true; ai.innerHTML = '<i class="fas fa-spinner fa-spin ms-1"></i>' + t.writing;
        fetch(@json(route('facility.projects.ai-description')), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: JSON.stringify({ title: title.value, category: label(cat), city: label(city), neighborhood: label(nb), address: document.getElementById('address').value, start_date: document.getElementById('start_date').value, attributes: attrs, features: feats })
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.success && desc) desc.value = res.description; else alert(res.message || t.aiFailed);
        }).catch(function () { alert(t.aiFailed); }).finally(function () { ai.disabled = false; ai.innerHTML = old; });
    });
})();
</script>
@endpush
