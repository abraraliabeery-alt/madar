@extends('facility.layouts.app')

@section('title', __('تعديل المشروع'))

@section('content')
<div class="container-fluid py-4" style="max-width: 860px">
    <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('تعديل المشروع') }}</h1>
            <p class="text-muted mb-0">{{ $project->title ?: (__('مشروع #') . $project->id) }}</p>
        </div>
        <a href="{{ route('facility.projects.show', $project) }}" class="btn btn-outline-secondary btn-sm text-nowrap">{{ __('عودة للمشروع') }}</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('facility.projects.update', $project) }}" class="vstack gap-3" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                @include('facility.projects._form', ['project' => $project, 'items' => $items])

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('facility.projects.show', $project) }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save ms-2"></i>{{ __('حفظ التعديلات') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
