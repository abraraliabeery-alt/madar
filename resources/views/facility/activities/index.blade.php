@extends('facility.layouts.app')

@section('title', __('أنشطة الشركة'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('أنشطة الشركة') }}</h1>
        <p class="text-sm">{{ __('اختر الأنشطة التي تمارسها شركتك. يمكن تشغيل أكثر من نشاط معا، وتغييرها في أي وقت.') }}</p>
    </div>

    @if(session('success'))
        <div class="bg-green-50 text-green-700 rounded-lg p-3 mb-4 text-sm">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('facility.activities.update') }}">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($activities as $a)
                <label for="activity_{{ $a->id }}" class="bg-white rounded-lg shadow-sm p-5 flex items-start gap-4 cursor-pointer">
                    <input type="checkbox" id="activity_{{ $a->id }}" name="activities[]" value="{{ $a->id }}" class="mt-1" @checked(in_array($a->id, old('activities', $enabled)))>
                    <span class="flex-1">
                        <span class="flex items-center gap-2 font-semibold"><i class="fas {{ $a->icon ?: 'fa-puzzle-piece' }} tone-text"></i>{{ $a->name() }}</span>
                        @if($a->description())<span class="block text-sm tone-muted mt-1">{{ $a->description() }}</span>@endif
                    </span>
                </label>
            @endforeach
        </div>
        <p class="text-xs tone-muted mt-4">{{ __('تفعيل النشاط يظهر قوائمه وشاشاته فور توفرها، ولا يغير بياناتك الحالية.') }}</p>
        <button type="submit" class="btn btn-primary mt-4"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ') }}</button>
    </form>
</div>
@endsection
