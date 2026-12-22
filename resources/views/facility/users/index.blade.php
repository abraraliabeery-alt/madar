@extends('facility.layouts.app')

@section('title', __('إدارة المستخدمين'))

@section('content')
<div class="container-fluid my-6">
    <div class="bg-white rounded-lg shadow-lg p-4 p-lg-6">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <h3 class="text-2xl font-bold text-gray-800 mb-0">{{ __('إدارة المستخدمين') }}</h3>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('facility.users.create') }}" class="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg d-inline-flex align-items-center gap-2 transition-colors">
                    <i class="fas fa-plus"></i>
                    <span>{{ __('إضافة مستخدم') }}</span>
                </a>
                <a href="{{ route('facility.roles.index') }}" class="bg-white border border-gray-200 text-gray-700 px-4 py-2 rounded-lg d-inline-flex align-items-center gap-2 transition-colors">
                    <i class="fas fa-user-shield"></i>
                    <span>{{ __('الأدوار والصلاحيات') }}</span>
                </a>
                <a href="{{ route('facility.users.statistics') }}" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg d-inline-flex align-items-center gap-2 transition-colors">
                    <i class="fas fa-chart-bar"></i>
                    <span>{{ __('الإحصائيات') }}</span>
                </a>
                <a href="{{ route('facility.users.export', request()->query()) }}" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg d-inline-flex align-items-center gap-2 transition-colors">
                    <i class="fas fa-download"></i>
                    <span>{{ __('تصدير') }}</span>
                </a>
            </div>
        </div>

        <!-- فلترة وبحث -->
        <div class="bg-gray-50 rounded-lg p-4 mb-6">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <input type="text" name="search" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500" placeholder="{{ __('البحث في المستخدمين...') }}" value="{{ request('search') }}">
                </div>
                <div>
                    <select name="role" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <option value="">{{ __('جميع الأدوار') }}</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" {{ request('role') == $role->id ? 'selected' : '' }}>
                                {{ \App\Helpers\LanguageHelper::label($role->name) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <option value="">{{ __('جميع الحالات') }}</option>
                        <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>{{ __('نشط') }}</option>
                        <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>{{ __('غير نشط') }}</option>
                        <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>{{ __('معلق') }}</option>
                    </select>
                </div>
                <div>
                    <input type="date" name="created_from" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500" placeholder="{{ __('من تاريخ') }}" value="{{ request('created_from') }}">
                </div>
                <div class="flex space-x-2 space-x-reverse">
                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                        <i class="fas fa-search"></i>
                        <span>{{ __('بحث') }}</span>
                    </button>
                    <a href="{{ route('facility.users.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                        <i class="fas fa-times"></i>
                        <span>{{ __('مسح') }}</span>
                    </a>
                </div>
            </form>
        </div>

        @if($users->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المستخدم') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('البريد الإلكتروني') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الأدوار') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider d-none d-md-table-cell">{{ __('تاريخ الانضمام') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @foreach($users as $user)
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="d-flex align-items-center gap-2">
                                        @if($user->profile_picture)
                                            <img class="h-10 w-10 rounded-full" src="{{ Storage::url($user->profile_picture) }}" alt="{{ $user->name }}">
                                        @else
                                            <div class="h-10 w-10 rounded-full bg-primary-600 text-white d-flex align-items-center justify-center fw-bold flex-shrink-0">
                                                {{ mb_substr(trim($user->name ?: __('؟')), 0, 1) }}
                                            </div>
                                        @endif
                                        <div class="mr-4">
                                            <div class="text-sm font-medium text-gray-900">{{ $user->name }}</div>
                                            <div class="text-sm text-gray-500" dir="ltr">{{ $user->phone_number ?? $user->phone ?? __('لا يوجد رقم هاتف') }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900" dir="ltr">{{ $user->email }}</div>
                                    @if($user->email_verified_at)
                                        <div class="text-xs text-green-600">{{ __('مؤكد') }}</div>
                                    @else
                                        <div class="text-xs text-yellow-600">{{ __('غير مؤكد') }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($user->roles as $role)
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                                {{ ['admin' => __('مدير'), 'facility' => __('منشأة'), 'client' => __('عميل'), 'facility_user' => __('موظف'), 'staff' => __('موظف')][$role->name] ?? \App\Helpers\LanguageHelper::label($role->name) }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($user->is_active)
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">{{ __('نشط') }}</span>
                                    @else
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">{{ __('غير نشط') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 d-none d-md-table-cell">
                                    {{ $user->created_at->format('Y-m-d') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <div class="d-flex gap-1">
                                        <a href="{{ route('facility.users.show', $user) }}" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded text-xs transition-colors">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('facility.users.edit', $user) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-3 py-1 rounded text-xs transition-colors">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <button type="button" class="bg-red-500 hover:bg-red-600 text-white px-3 py-1 rounded text-xs transition-colors" onclick="openRemoveModal({{ $user->id }}, '{{ $user->name }}')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="flex justify-center mt-6">
                {{ $users->appends(request()->query())->links() }}
            </div>
        @else
            <div class="text-center py-12">
                <i class="fas fa-users text-gray-400 text-6xl mb-4"></i>
                <h5 class="text-lg font-semibold text-gray-500 mb-2">{{ __('لا توجد مستخدمين') }}</h5>
                <p class="text-gray-400 mb-6">{{ __('ابدأ بإضافة مستخدم جديد') }}</p>
                <a href="{{ route('facility.users.create') }}" class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-3 rounded-lg transition-colors">
                    <i class="fas fa-plus mr-2"></i>{{ __('إضافة مستخدم جديد') }}
                </a>
            </div>
        @endif
    </div>
</div>

<!-- Modal for removing user -->
<div id="removeModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white" style="max-width: calc(100vw - 32px);">
        <div class="mt-3">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">{{ __('إزالة المستخدم') }}</h3>
                <button onclick="closeRemoveModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="mb-4">
                <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                    <div class="flex">
                        <i class="fas fa-exclamation-triangle text-red-400 mr-3 mt-1"></i>
                        <div>
                            <h4 class="text-sm font-medium text-red-800">{{ __('تحذير') }}</h4>
                            <p class="text-sm text-red-700 mt-1">{{ __('هل أنت متأكد من إزالة المستخدم') }} <span id="userName"></span>{{ __('؟') }}</p>
                        </div>
                    </div>
                </div>
            </div>
            <form id="removeForm" method="POST">
                @csrf
                @method('DELETE')
                <div class="flex justify-end space-x-3 space-x-reverse">
                    <button type="button" onclick="closeRemoveModal()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors">
                        {{ __('إلغاء') }}
                    </button>
                    <button type="submit" class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg transition-colors">
                        {{ __('إزالة') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openRemoveModal(userId, userName) {
        document.getElementById('userName').textContent = userName;
        document.getElementById('removeForm').action = `/facility/users/${userId}`;
        document.getElementById('removeModal').classList.remove('hidden');
    }

    function closeRemoveModal() {
        document.getElementById('removeModal').classList.add('hidden');
    }

    // Auto-submit form on filter change
    document.querySelectorAll('select[name="role"], select[name="status"]').forEach(select => {
        select.addEventListener('change', function() {
            this.form.submit();
        });
    });
</script>
@endpush