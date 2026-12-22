{{-- Project team: who is on this project. Members of roles limited to "assigned projects" only see projects they are on. --}}
@php $canManageTeam = \App\Support\FacilityAccess::can(auth()->user(), 'contracting.projects.manage'); @endphp
<div class="bg-white rounded-lg shadow-sm p-6" id="team">
    <div class="flex items-center justify-between mb-2">
        <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-people-group ml-1 tone-text"></i>{{ __('أعضاء المشروع في النظام') }}</h2>
        <span class="text-xs tone-muted">{{ $teamMembers->count() }}</span>
    </div>
    <p class="text-xs tone-muted mb-3">{{ __('الموظف الذي دوره محدود بـ«المشاريع المسندة له فقط» لا يرى المشروع إلا إذا كان في فريقه.') }}</p>

    @forelse($teamMembers as $m)
        <div class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0 text-sm">
            <span>{{ $m->name }}@if(isset($scopedRoleUsers[$m->id])) <span class="text-xs tone-muted">· {{ __('محدود بمشاريعه') }}</span>@endif</span>
            @if($canManageTeam)
                <form method="POST" action="{{ route('facility.projects.members.destroy', [$project, $m]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إزالة من فريق المشروع؟')) }})">
                    @csrf @method('DELETE')
                    <button title="{{ __('إزالة') }}" class="text-xs tone-muted"><i class="fas fa-user-minus"></i></button>
                </form>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-400">{{ __('ما أسند أحد لهذا المشروع بعد.') }}</p>
    @endforelse

    @if($canManageTeam)
        @php $available = $facilityUsers->whereNotIn('id', $teamMembers->pluck('id')); @endphp
        @if($available->isNotEmpty())
            <form method="POST" action="{{ route('facility.projects.members.store', $project) }}" class="flex gap-2 mt-3">
                @csrf
                <select name="user_id" required class="flex-1 text-sm">
                    @foreach($available as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}@if(isset($scopedRoleUsers[$u->id])) — {{ __('محدود بمشاريعه') }}@endif</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm"><i class="fas fa-user-plus me-1"></i>{{ __('إضافة') }}</button>
            </form>
        @endif
    @endif
</div>
