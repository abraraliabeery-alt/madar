@extends('facility.layouts.app')

@section('title', __('تعديل المستخدم - ') . $user->name)

@section('content')
<div class="w-full px-4 my-6">
    <div class="bg-white rounded-lg shadow-lg">
        <div class="bg-gradient-to-r from-primary-500 to-primary-600 text-white px-6 py-4 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-semibold">{{ __('تعديل المستخدم:') }} {{ $user->name }}</h3>
                <div class="flex space-x-3 space-x-reverse">
                    <a href="{{ route('facility.users.show', $user) }}" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                        <i class="fas fa-eye"></i>
                        <span>{{ __('عرض') }}</span>
                    </a>
                    <a href="{{ route('facility.users.index') }}" class="bg-white bg-opacity-20 hover:bg-opacity-30 text-white px-4 py-2 rounded-lg flex items-center space-x-2 space-x-reverse transition-colors">
                        <i class="fas fa-arrow-right"></i>
                        <span>{{ __('العودة للقائمة') }}</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="p-6">
            <form method="POST" action="{{ route('facility.users.update', $user) }}" id="editUserForm">
                @csrf
                @method('PUT')
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- معلومات أساسية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-user text-primary-600 mr-2"></i>
                            {{ __('المعلومات الأساسية') }}
                        </h5>

                        <!-- الاسم -->
                        <div class="mb-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'name', 'label' => __('الاسم الكامل'), 'requiredFirst' => true], ['key' => 'info', 'label' => __('نبذة'), 'type' => 'textarea', 'rows' => 2]], 'items' => (\App\Models\User::hasNameTranslations() && $user->translations->count()) ? $user->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name, 'info' => $t->info])->values()->all() : [['locale' => app()->getLocale(), 'name' => $user->name]]])@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>

                        <!-- البريد الإلكتروني -->
                        <div class="mb-6">
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                                {{ __('البريد الإلكتروني') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="email" 
                                   name="email" 
                                   id="email" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('email') border-red-500 @enderror" 
                                   value="{{ old('email', $user->email) }}" 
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
                                   value="{{ old('phone_number', $user->phone_number ?? $user->phone) }}">
                            @error('phone_number')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- كلمة المرور -->
                        <div class="mb-6">
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">{{ __('كلمة المرور الجديدة') }}</label>
                            <input type="password" 
                                   name="password" 
                                   id="password" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('password') border-red-500 @enderror" 
                                   placeholder="{{ __('اتركه فارغا إذا لم ترد تغيير كلمة المرور') }}">
                            @error('password')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- تأكيد كلمة المرور -->
                        <div class="mb-6">
                            <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">{{ __('تأكيد كلمة المرور الجديدة') }}</label>
                            <input type="password" 
                                   name="password_confirmation" 
                                   id="password_confirmation" 
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500" 
                                   placeholder="{{ __('تأكيد كلمة المرور الجديدة') }}">
                        </div>
                    </div>

                    <!-- إعدادات إضافية -->
                    <div>
                        <h5 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-cog text-primary-600 mr-2"></i>
                            {{ __('الإعدادات الإضافية') }}
                        </h5>

                        <!-- الأدوار -->
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('الأدوار') }}</label>
                            <div class="space-y-2">
                                @foreach($roles as $role)
                                    <label class="flex items-center">
                                        <input type="checkbox" 
                                               name="role_ids[]" 
                                               value="{{ $role->id }}" 
                                               class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 @error('role_ids') border-red-500 @enderror"
                                               {{ in_array($role->id, old('role_ids', $userRoles ?? [])) ? 'checked' : '' }}>
                                        <span class="mr-2 text-sm text-gray-700">{{ \App\Helpers\LanguageHelper::label($role->name) }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('role_ids')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الحالة -->
                        <div class="mb-6">
                            <label for="is_active" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الحالة') }}</label>
                            <select name="is_active" id="is_active" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('is_active') border-red-500 @enderror">
                                <option value="1" {{ old('is_active', $user->is_active) == 1 ? 'selected' : '' }}>{{ __('نشط') }}</option>
                                <option value="0" {{ old('is_active', $user->is_active) == 0 ? 'selected' : '' }}>{{ __('غير نشط') }}</option>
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
                                   value="{{ old('location', $user->location) }}">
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
                                   value="{{ old('date_of_birth', $user->date_of_birth ? $user->date_of_birth->format('Y-m-d') : '') }}">
                            @error('date_of_birth')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- الجنس -->
                        <div class="mb-6">
                            <label for="gender" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الجنس') }}</label>
                            <select name="gender" id="gender" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('gender') border-red-500 @enderror">
                                <option value="">{{ __('اختر الجنس') }}</option>
                                <option value="male" {{ old('gender', $user->gender) == 'male' ? 'selected' : '' }}>{{ __('ذكر') }}</option>
                                <option value="female" {{ old('gender', $user->gender) == 'female' ? 'selected' : '' }}>{{ __('أنثى') }}</option>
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
                                      class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500 @error('bio') border-red-500 @enderror">{{ old('bio', $user->bio) }}</textarea>
                            @error('bio')
                                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <!-- أزرار الإجراءات -->
                <div class="flex justify-end space-x-4 space-x-reverse mt-8 pt-6 border-t border-gray-200">
                    <a href="{{ route('facility.users.show', $user) }}" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg transition-colors">
                        <i class="fas fa-arrow-right mr-2"></i>{{ __('إلغاء') }}
                    </a>
                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-3 rounded-lg transition-colors">
                        <i class="fas fa-save mr-2"></i>{{ __('حفظ التعديلات') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // التحقق من تطابق كلمات المرور
    document.getElementById('password_confirmation').addEventListener('input', function() {
        const password = document.getElementById('password').value;
        const confirmPassword = this.value;
        
        if (password && password !== confirmPassword) {
            this.setCustomValidity(@js(__('كلمات المرور غير متطابقة')));
        } else {
            this.setCustomValidity('');
        }
    });

    // التحقق من صحة النموذج
    document.getElementById('editUserForm').addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('password_confirmation').value;
        
        if (password && password !== confirmPassword) {
            e.preventDefault();
            alert(@js(__('كلمات المرور غير متطابقة')));
            return false;
        }
        
        if (password && password.length < 8) {
            e.preventDefault();
            alert(@js(__('كلمة المرور يجب أن تكون 8 أحرف على الأقل')));
            return false;
        }
    });
</script>
@endpush