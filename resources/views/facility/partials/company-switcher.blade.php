{{-- Group companies: shown only to a user who belongs to more than one company. No ids: the sidebar may be rendered twice. --}}
<?php
    $switchUser = auth()->user();
    $switchCompanies = $switchUser ? $switchUser->facilities()->get() : collect();
?>
@if($switchCompanies->count() > 1 && \Illuminate\Support\Facades\Route::has('facility.switch-company'))
    <div class="company-switcher px-3 pb-2" data-no-unify>
        <form method="POST" action="{{ route('facility.switch-company', $facility?->id ?? $switchCompanies->first()->id) }}" class="m-0">
            @csrf
            <label class="small text-muted mb-1 d-block w-100">{{ __('الشركة الحالية') }}
                <select name="company" class="form-select form-select-sm mt-1" title="{{ __('انتقل إلى شركة أخرى') }}"
                    onchange="this.form.setAttribute('action', this.options[this.selectedIndex].dataset.url); this.form.submit();">
                    @foreach($switchCompanies as $company)
                        <option value="{{ $company->id }}" data-url="{{ route('facility.switch-company', $company->id) }}" @selected($facility && $company->id === $facility->id)>{{ $company->trName() }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    </div>
@endif
