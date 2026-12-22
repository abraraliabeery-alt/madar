{{-- المشروع اللي تتبع له المهمة (اختياري) --}}
@php $selectedProject = old('product_id', isset($task) && $task->exists ? $task->product_id : request('product_id')); @endphp
<div class="mb-4">
    <label class="block mb-1">{{ __('المشروع') }}</label>
    <select name="product_id" class="w-full border rounded px-3 py-2">
        <option value="">{{ __('بدون مشروع') }}</option>
        @foreach($projects ?? [] as $p)
            <option value="{{ $p->id }}" @selected((string) $selectedProject === (string) $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id) }}</option>
        @endforeach
    </select>
</div>
