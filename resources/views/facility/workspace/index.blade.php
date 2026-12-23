@extends('facility.layouts.app')

@section('title', __('مساحات المشاريع المشتركة'))

@section('content')
<div class="container mx-auto px-4 py-6">

    {{-- رأس الصفحة --}}
    <div class="flex items-center gap-3 mb-6">
        <div class="rounded-xl p-3" style="background: rgba(var(--brand-brown-rgb), .12); color: var(--brand-brown);">
            <i class="fas fa-users text-2xl"></i>
        </div>
        <div>
            <h1 class="text-2xl font-bold mb-1">{{ __('مساحات المشاريع المشتركة') }}</h1>
            <p class="text-sm tone-muted mb-0">{{ __('مشروع واحد تعمل فيه عدة شركات: المقاول الرئيسي يدعو مقاولي الباطن والاستشاريين، وكل شركة تبقى دفاترها وأسعارها خاصة بها.') }}</p>
        </div>
    </div>

    {{-- دعوات معلقة --}}
    @if($invitations->isNotEmpty())
    <div class="rounded-lg shadow-sm p-5 mb-6 bg-white" style="border-inline-start: 4px solid #f59e0b;">
        <div class="flex items-center gap-2 mb-3">
            <i class="fas fa-envelope-open-text" style="color:#f59e0b;"></i>
            <h2 class="font-bold mb-0">{{ __('دعوات بانتظار ردك') }}</h2>
            <span class="badge" style="background:#f59e0b; color:#fff;">{{ $invitations->count() }}</span>
        </div>
        @foreach($invitations as $inv)
            <div class="flex items-center justify-between flex-wrap gap-2 py-3 {{ !$loop->last ? 'border-bottom' : '' }}">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <strong>{{ $inv->project?->title }}</strong>
                        <span class="badge bg-secondary">{{ \App\Models\ProjectMember::roleLabels()[$inv->role] ?? $inv->role }}</span>
                    </div>
                    <div class="text-xs tone-muted mt-1">
                        {{ __('من') }} {{ $inv->host?->name }}
                        @if($inv->message) · {{ $inv->message }} @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('facility.workspace.members.respond', $inv) }}" class="flex gap-2">
                    @csrf
                    <button name="decision" value="accept" class="btn btn-primary btn-sm"><i class="fas fa-check"></i> {{ __('قبول الانضمام') }}</button>
                    <button name="decision" value="decline" class="btn btn-outline-secondary btn-sm">{{ __('رفض') }}</button>
                </form>
            </div>
        @endforeach
    </div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6">

        {{-- مشاريعنا --}}
        <section>
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold mb-0"><i class="fas fa-building text-primary"></i> {{ __('مشاريعنا') }}</h2>
                <span class="text-xs tone-muted">{{ __('نحن المقاول الرئيسي') }} · {{ $ownProjects->count() }}</span>
            </div>
            <div class="grid gap-3">
                @forelse($ownProjects as $p)
                    @php $partners = (int) ($partnerCounts[$p->id] ?? 0); @endphp
                    <a href="{{ route('facility.workspace.show', $p) }}"
                       class="block bg-white rounded-lg shadow-sm p-4 border hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between gap-2">
                            <strong>{{ $p->title ?: (__('مشروع') . ' #' . $p->id) }}</strong>
                            <i class="fas fa-chevron-left tone-muted"></i>
                        </div>
                        <div class="mt-2">
                            @if($partners > 0)
                                <span class="badge bg-success"><i class="fas fa-users"></i> {{ $partners }} {{ __('شريك') }}</span>
                            @else
                                <span class="text-xs tone-muted"><i class="fas fa-user-plus"></i> {{ __('بلا شركاء — افتح لدعوة مقاولي باطن واستشاريين') }}</span>
                            @endif
                        </div>
                    </a>
                @empty
                    <div class="bg-white rounded-lg shadow-sm p-5 text-center tone-muted text-sm">
                        <i class="fas fa-folder-open text-2xl d-block mb-2"></i>
                        {{ __('لا توجد مشاريع') }}
                    </div>
                @endforelse
            </div>
        </section>

        {{-- مشاريع لدى غيرنا --}}
        <section>
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-bold mb-0"><i class="fas fa-sign-in-alt text-primary"></i> {{ __('مشاريع لدى غيرنا') }}</h2>
                <span class="text-xs tone-muted">{{ __('نعمل فيها كشريك') }} · {{ $joined->count() }}</span>
            </div>
            <div class="grid gap-3">
                @forelse($joined as $m)
                    <a href="{{ route('facility.workspace.show', $m->product_id) }}"
                       class="block bg-white rounded-lg shadow-sm p-4 border hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between gap-2">
                            <strong>{{ $m->project?->title }}</strong>
                            <i class="fas fa-chevron-left tone-muted"></i>
                        </div>
                        <div class="flex items-center gap-2 mt-2 flex-wrap text-xs">
                            <span class="badge bg-primary">{{ \App\Models\ProjectMember::roleLabels()[$m->role] ?? $m->role }}</span>
                            <span class="tone-muted"><i class="fas fa-building"></i> {{ $m->host?->name }}</span>
                        </div>
                    </a>
                @empty
                    <div class="bg-white rounded-lg shadow-sm p-5 text-center tone-muted text-sm">
                        <i class="fas fa-inbox text-2xl d-block mb-2"></i>
                        {{ __('لم تنضم لأي مشروع بعد. عند دعوتك تظهر الدعوة في الأعلى.') }}
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
