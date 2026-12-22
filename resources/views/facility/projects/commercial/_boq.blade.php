{{-- جدول الكميات: البنود الأصلية + بنود أوامر التغيير المعتمدة، مع المنفذ المستخلص لكل بند --}}
@php $mainLines = $boq->whereNull('variation_order_id'); $voLines = $boq->whereNotNull('variation_order_id')->filter(fn ($i) => $i->variationOrder?->status === 'approved'); @endphp
@if(($sourceQuote ?? null) && $canEdit)
    <div class="rounded-2xl tone-soft p-5 mb-6 flex items-center justify-between flex-wrap gap-3">
        <p class="text-sm"><i class="fas fa-wand-magic-sparkles ml-1"></i>{{ __('هذا المشروع جاي من عرض السعر') }} <b>{{ $sourceQuote->quote_number }}</b> — {{ __('انقل بنوده لجدول الكميات بضغطة بدل ما تكتبها من جديد.') }}</p>
        <form method="POST" action="{{ route('facility.projects.boq.import-quote', $project) }}">
            @csrf
            <button class="btn btn-primary btn-sm"><i class="fas fa-file-import me-1"></i>{{ __('نقل بنود عرض السعر') }} ({{ $sourceQuote->items->count() }})</button>
        </form>
    </div>
@endif
@if($canEdit)
{{-- Import from the consultant's Excel sheet: preview with per-row errors, then import --}}
<div class="bg-white rounded-lg shadow-sm p-5 mb-6" id="boq-import">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
        <h2 class="text-sm font-semibold"><i class="fas fa-file-excel ml-1 tone-text"></i>{{ __('استيراد جدول الكميات من Excel') }}</h2>
        <a href="{{ route('facility.projects.boq.import.template', $project) }}" class="text-xs"><i class="fas fa-download me-1"></i>{{ __('نموذج فارغ') }}</a>
    </div>
    @error('file')<div class="p-2 mb-3 rounded border border-red-300 text-red-700 text-sm">{{ $message }}</div>@enderror
    @if(!$importPreview)
        <form method="POST" action="{{ route('facility.projects.boq.import.preview', $project) }}" enctype="multipart/form-data" class="grid md:grid-cols-2 gap-3 items-start">
            @csrf
            <div>
                <label>{{ __('ملف Excel أو CSV') }}</label>
                <input type="file" name="file" accept=".xlsx,.xls,.csv,.txt" class="w-full">
                <p class="text-xs tone-muted mt-1">{{ __('الأعمدة تعرف من عناوينها: رقم البند، الوصف، الوحدة، الكمية، سعر الوحدة. عناوين الأقسام تتجاوز تلقائيا.') }}</p>
            </div>
            <div>
                <label>{{ __('أو الصق الخلايا من Excel هنا') }}</label>
                <textarea name="paste" rows="3" class="w-full" dir="auto" placeholder="1.1	خرسانة مسلحة	م3	120	950"></textarea>
            </div>
            <div class="md:col-span-2"><button class="btn btn-outline-primary"><i class="fas fa-magnifying-glass me-1"></i>{{ __('معاينة قبل الاستيراد') }}</button></div>
        </form>
    @else
        <p class="text-sm mb-3">
            <span class="badge bg-success">{{ __('سليمة') }}: {{ $importPreview['valid'] }}</span>
            <span class="badge {{ $importPreview['invalid'] ? 'bg-danger' : 'bg-secondary' }}">{{ __('فيها أخطاء') }}: {{ $importPreview['invalid'] }}</span>
            <span class="badge bg-secondary">{{ __('عناوين أقسام متجاوزة') }}: {{ $importPreview['skipped'] }}</span>
        </p>
        <div class="overflow-x-auto mb-3" style="max-height:420px">
            <table class="w-full text-sm" data-boq-preview>
                <thead><tr><th>{{ __('سطر') }}</th><th>{{ __('الرقم') }}</th><th>{{ __('الوصف') }}</th><th>{{ __('الوحدة') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('الملاحظة') }}</th></tr></thead>
                <tbody>
                @foreach($importPreview['rows'] as $r)
                    <tr class="{{ $r['errors'] ? 'bg-red-50' : ($r['skipped'] ? 'tone-muted' : '') }}">
                        <td>{{ $r['line'] }}</td>
                        <td>{{ $r['code'] }}</td>
                        <td class="{{ $r['skipped'] ? 'font-semibold' : '' }}">{{ \Illuminate\Support\Str::limit($r['description'], 90) }}</td>
                        <td>{{ $r['unit'] ? ($unitLabels[$r['unit']] ?? $r['unit']) : $r['unit_raw'] }}</td>
                        <td>{{ $r['quantity'] !== null ? rtrim(rtrim(number_format($r['quantity'], 3), '0'), '.') : '' }}</td>
                        <td>{{ $r['unit_rate'] !== null ? $fmt($r['unit_rate'], 2) : '' }}</td>
                        <td>{{ $r['quantity'] !== null && $r['unit_rate'] !== null ? $fmt($r['quantity'] * $r['unit_rate'], 2) : '' }}</td>
                        <td class="text-xs">@if($r['skipped']){{ __('عنوان قسم') }}@elseif($r['errors'])<span class="text-red-700">{{ implode(' · ', $r['errors']) }}</span>@else<i class="fas fa-check text-green-600"></i>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-3 items-center">
            <form method="POST" action="{{ route('facility.projects.boq.import.confirm', $project) }}" class="flex flex-wrap gap-3 items-center">
                @csrf
                <input type="hidden" name="token" value="{{ $importToken }}">
                @if($importPreview['invalid'])
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="only_valid" value="1" required> {{ __('أستورد الأسطر السليمة فقط وأترك الأسطر التي فيها أخطاء') }}</label>
                @endif
                <button class="btn btn-primary" @disabled(!$importPreview['valid'])><i class="fas fa-file-import me-1"></i>{{ __('استيراد') }} ({{ $importPreview['valid'] }})</button>
            </form>
            <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'boq']) }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
        </div>
    @endif
</div>
@endif
@if($canEdit)
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-4"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('إضافة بند') }}</h2>
    <form method="POST" action="{{ route('facility.projects.boq.store', $project) }}" data-autosave="boq-line-{{ $project->id }}" class="grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
        @csrf
        <div><label>{{ __('الرقم') }}</label><input name="code" class="w-full" placeholder="1.1"></div>
        <div class="col-span-2 md:col-span-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('وصف البند'), 'requiredFirst' => true, 'placeholder' => __('مثال: خرسانة مسلحة للقواعد')]]])</div>
        <div>
            <label>{{ __('الوحدة') }}</label>
            <select name="unit" class="w-full" data-remember="boq-unit">@foreach($unitLabels as $u => $l)<option value="{{ $u }}">{{ $l }}</option>@endforeach</select>
        </div>
        <div><label>{{ __('الكمية') }}</label><input type="number" step="0.001" min="0" name="quantity" required class="w-full"></div>
        <div><label>{{ __('سعر الوحدة') }}</label><input type="number" step="0.01" min="0" name="unit_rate" required class="w-full"></div>
        <div class="col-span-2 md:col-span-6"><button class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
    </form>
</div>
@endif

<div class="bg-white rounded-lg shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr>
                <th>{{ __('الرقم') }}</th>
                <th>{{ __('البند') }}</th>
                <th>{{ __('الوحدة') }}</th>
                <th>{{ __('الكمية') }}</th>
                <th>{{ __('سعر الوحدة') }}</th>
                <th>{{ __('الإجمالي') }}</th>
                <th>{{ __('المنفذ المستخلص') }}</th>
                <th>{{ __('الإجراءات') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($mainLines->concat($voLines) as $item)
                @php $done = $certifiedQty[$item->id] ?? 0; $pct = (float) $item->quantity > 0 ? min(100, round($done / (float) $item->quantity * 100)) : 0; @endphp
                <tr>
                    <td class="whitespace-nowrap">{{ $item->code ?: '—' }}</td>
                    <td>
                        {{ $item->tr('description') }}
                        @if($item->variation_order_id)<span class="block text-xs tone-text">{{ __('أمر تغيير') }} #{{ $item->variationOrder?->number }}</span>@endif
                    </td>
                    <td>{{ $unitLabels[$item->unit] ?? $item->unit }}</td>
                    <td>{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
                    <td>{{ $fmt($item->unit_rate, 2) }}</td>
                    <td class="font-semibold">{{ $fmt($item->total, 2) }}</td>
                    <td class="whitespace-nowrap">
                        {{ rtrim(rtrim(number_format($done, 3), '0'), '.') ?: 0 }} <span class="tone-muted text-xs">({{ $pct }}%)</span>
                        <div class="h-1.5 rounded-full tone-track mt-1" style="min-width:5rem"><div class="h-1.5 rounded-full tone-bar" style="width:{{ $pct }}%"></div></div>
                    </td>
                    <td>
                        @if(!$done && $canEdit)
                            <form method="POST" action="{{ route('facility.projects.boq.destroy', [$project, $item]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف البند؟')) }})">
                                @csrf @method('DELETE')
                                <button title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center tone-muted py-6">{{ __('ابدأ بإضافة بنود جدول الكميات — هي أساس المستخلصات.') }}</td></tr>
            @endforelse
        </tbody>
        @if($boq->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5">{{ __('إجمالي جدول الكميات (شامل أوامر التغيير المعتمدة)') }}</td>
                    <td>{{ $fmt($summary['revised'], 2) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
