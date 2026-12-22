@props(['model'])
{{-- "Change history" link to the audit trail of one document (owner and audit.view only) --}}
@if($model && \App\Support\FacilityAccess::canOpen('facility.audit.index'))
    <a href="{{ route('facility.audit.index', ['type' => class_basename($model), 'id' => $model->getKey()]) }}" {{ $attributes->merge(['class' => 'text-xs tone-muted']) }} title="{{ __('من عدل ماذا ومتى') }}"><i class="fas fa-clock-rotate-left ml-1"></i>{{ __('سجل التغييرات') }}</a>
@endif
