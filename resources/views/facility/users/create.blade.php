@extends('facility.layouts.app')

@section('title', __('إضافة مستخدم جديد'))

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gradient-to-r from-primary-500 to-primary-600 text-white px-6 py-4 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-semibold">{{ __('إضافة مستخدم جديد') }}</h3>
                <a href="{{ route('facility.users.index') }}" class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg text-sm transition-colors">
                    <i class="fas fa-arrow-right mr-2"></i>{{ __('العودة للقائمة') }}
                </a>
            </div>
        </div>

        <div class="p-6">
            <form method="POST" action="{{ route('facility.users.store') }}" id="createUserForm">
                @csrf
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- معلومات أساسية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-user text-primary-600 mr-2"></i>
                            {{ __('المعلومات الأساسية') }}
                        </h5>

                        <!-- الاسم -->
                        <div class="mb-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'name', 'label' => __('الاسم الكامل'), 'requiredFirst' => true], ['key' => 'info', 'label' => __('نبذة'), 'type' => 'textarea', 'rows' => 2]], 'items' => []])@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>

                        <!-- البريد الإلكتروني -->
                        <div class="mb-6">
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('البريد الإلكتروني') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="email" 
                                   name="email" 
                                   id="email" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('email') border-red-500 @enderror" 
                                   value="{{ old('email') }}" 
                                   required>
                            @error('email')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- رقم الهاتف -->
                        <div class="mb-6">
                            <label for="phone_number" class="block text-sm font-medium text-gray-700 mb-2">{{ __('رقم الهاتف') }} <span class="text-red-500">*</span></label>
                            <input type="tel" 
                                   name="phone_number" required 
                                   id="phone_number" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('phone_number') border-red-500 @enderror" 
                                   value="{{ old('phone_number') }}">
                            @error('phone_number')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- كلمة المرور -->
                        <div class="mb-6">
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('كلمة المرور') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="password" 
                                   name="password" 
                                   id="password" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('password') border-red-500 @enderror" 
                                   required>
                            @error('password')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- تأكيد كلمة المرور -->
                        <div class="mb-6">
                            <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('تأكيد كلمة المرور') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="password" 
                                   name="password_confirmation" 
                                   id="password_confirmation" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500" 
                                   required>
                        </div>
                    </div>

                    <!-- إعدادات إضافية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-cog text-primary-600 mr-2"></i>
                            {{ __('الإعدادات الإضافية') }}
                        </h5>

                        <!-- الدور -->
                        <div class="mb-6">
                            <label for="role_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الدور') }} <span class="text-red-500">*</span></label>
                            <select id="role_id" name="role_id" required
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('role_id') border-red-500 @enderror">
                                <option value="">{{ __('اختر الدور...') }}</option>
                                @foreach($roles as $role)
                                    <option value="{{ $role->id }}" {{ old('role_id') == $role->id ? 'selected' : '' }}>{{ \App\Helpers\LanguageHelper::label($role->name) }}</option>
                                @endforeach
                            </select>
                            @error('role_id')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الحالة -->
                        <div class="mb-6">
                            <label for="is_active" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الحالة') }}</label>
                            <select name="is_active" id="is_active" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('is_active') border-red-500 @enderror">
                                <option value="1" {{ old('is_active', 1) == 1 ? 'selected' : '' }}>{{ __('نشط') }}</option>
                                <option value="0" {{ (string) old('is_active', '1') === '0' ? 'selected' : '' }}>{{ __('غير نشط') }}</option>
                            </select>
                            @error('is_active')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الموقع -->
                        <div class="mb-6">
                            <label for="location" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الموقع') }}</label>
                            <input type="text" 
                                   name="location" 
                                   id="location" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('location') border-red-500 @enderror" 
                                   value="{{ old('location') }}">
                            @error('location')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- تاريخ الميلاد -->
                        <div class="mb-6">
                            <label for="date_of_birth" class="block text-sm font-medium text-gray-700 mb-2">{{ __('تاريخ الميلاد') }}</label>
                            <input type="date" 
                                   name="date_of_birth" 
                                   id="date_of_birth" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('date_of_birth') border-red-500 @enderror" 
                                   value="{{ old('date_of_birth') }}">
                            @error('date_of_birth')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الجنس -->
                        <div class="mb-6">
                            <label for="gender" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الجنس') }}</label>
                            <select name="gender" id="gender" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('gender') border-red-500 @enderror">
                                <option value="">{{ __('اختر الجنس') }}</option>
                                <option value="male" {{ old('gender') == 'male' ? 'selected' : '' }}>{{ __('ذكر') }}</option>
                                <option value="female" {{ old('gender') == 'female' ? 'selected' : '' }}>{{ __('أنثى') }}</option>
                            </select>
                            @error('gender')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الوصف -->
                        <div class="mb-6">
                            <label for="bio" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الوصف') }}</label>
                            <textarea name="bio" 
                                      id="bio" 
                                      rows="3" 
                                      class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('bio') border-red-500 @enderror">{{ old('bio') }}</textarea>
                            @error('bio')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <!-- أزرار الإجراءات -->
                <div class="flex justify-end space-x-4 space-x-reverse mt-8 pt-6 border-t border-gray-200">
                    <a href="{{ route('facility.users.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg transition-colors">
                        <i class="fas fa-arrow-right mr-2"></i>{{ __('إلغاء') }}
                    </a>
                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-3 rounded-lg transition-colors">
                        <i class="fas fa-save mr-2"></i>{{ __('حفظ المستخدم') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- إضافة مستخدم موجود -->
<div class="mt-8 bg-white rounded-lg shadow-lg">
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white px-6 py-4 rounded-t-lg">
        <h3 class="text-xl font-semibold">{{ __('إضافة مستخدم موجود') }}</h3>
    </div>
    <div class="p-6">
        <form method="POST" action="{{ route('facility.users.add-existing') }}" id="assignUserForm">
            @csrf
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div>
                    <label for="identifier" class="block text-sm font-medium text-gray-700 mb-2">{{ __('جوال أو بريد الشخص المسجل في المنصة') }}</label>
                    <input name="identifier" id="identifier" value="{{ old('identifier') }}" required dir="ltr" placeholder="05xxxxxxxx" class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('identifier') border-red-500 @enderror">
                    @error('identifier')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="existing_role_id" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الدور') }} <span class="text-red-500">*</span></label>
                    <select id="existing_role_id" name="role_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('role_id') border-red-500 @enderror">
                        <option value="">{{ __('اختر الدور...') }}</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}">{{ \App\Helpers\LanguageHelper::label($role->name) }}</option>
                        @endforeach
                    </select>
                    @error('role_id')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="flex justify-end space-x-4 space-x-reverse mt-6">
                <a href="{{ route('facility.users.index') }}" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg transition-colors">
                    <i class="fas fa-arrow-right mr-2"></i>{{ __('إلغاء') }}
                </a>
                <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-lg transition-colors">
                    <i class="fas fa-user-plus mr-2"></i>{{ __('إضافة المستخدم') }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // التحقق من تطابق كلمات المرور
    document.getElementById('password_confirmation').addEventListener('input', function() {
        const password = document.getElementById('password').value;
        const confirmPassword = this.value;
        
        if (password !== confirmPassword) {
            this.setCustomValidity(@js(__('كلمات المرور غير متطابقة')));
        } else {
            this.setCustomValidity('');
        }
    });

    // التحقق من صحة النموذج
    document.getElementById('createUserForm').addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('password_confirmation').value;
        
        if (password !== confirmPassword) {
            e.preventDefault();
            alert(@js(__('كلمات المرور غير متطابقة')));
            return false;
        }
        
        if (password.length < 8) {
            e.preventDefault();
            alert(@js(__('كلمة المرور يجب أن تكون 8 أحرف على الأقل')));
            return false;
        }
    });
</script>
@endpush