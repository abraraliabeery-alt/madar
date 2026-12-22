@extends('facility.layouts.app')

@section('title', __('facility.products.edit.title'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="flex justify-center">
        <div class="w-full max-w-6xl">
            <div class="bg-white rounded-lg shadow-lg">
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 rounded-t-lg">
                    <h4 class="text-lg font-semibold text-gray-800 mb-0">{{ __('facility.products.edit.title') }}</h4>
                </div>
                <div class="p-6">
                    <form method="POST" action="{{ route('facility.products.update', $product->id) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        
                        <!-- Basic Information -->
                        <div class="mb-8">
                            <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">
                                {{ __('facility.products.edit.basic_info') }}
                            </h5>
                            
                            <div class="mb-4">
                                @include('components.translations-repeater', [
                                    'locales' => config('locales.available', []),
                                    'namePrefix' => 'translations',
                                    'fields' => [
                                        ['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true],
                                        ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 3],
                                    ],
                                    'items' => $product->translations->map(fn ($t) => ['locale' => $t->locale, 'title' => $t->title, 'description' => $t->description])->values()->all(),
                                ])
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <x-form-select 
                                        name="category_id"
                                        :label="__('facility.products.edit.category')"
                                        :options="$categoryOptions"
                                        :selected="$product->category_id"
                                        :placeholder="__('facility.products.edit.select_category')"
                                        required="true"
                                    />
                                </div>
                            </div>

                            @if(!empty($userOptions))
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                    <div>
                                        <x-form-select 
                                            name="owner_user_id"
                                            :label="__('المالك (اختياري)')"
                                            :options="$userOptions"
                                            :selected="$product->owner_user_id"
                                            :placeholder="__('اختر المالك (إن وجد)')"
                                        />
                                    </div>
                                    <div>
                                        <x-form-select 
                                            name="seller_user_id"
                                            :label="__('الموظف المسؤول (اختياري)')"
                                            :options="$userOptions"
                                            :selected="$product->seller_user_id"
                                            :placeholder="__('اختر الموظف المسؤول')"
                                        />
                                    </div>
                                </div>
                            @endif

                            @if(!empty($parentProductOptions) || !empty($ownerOptions))
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                    @if(!empty($parentProductOptions))
                                        <div>
                                            <x-form-select
                                                name="parent_id"
                                                :label="__('المنتج الأب (اختياري)')"
                                                :options="$parentProductOptions"
                                                :selected="$product->parent_id"
                                                :placeholder="__('بدون أب (مستقل)')"
                                            />
                                        </div>
                                    @endif
                                    @if(!empty($ownerOptions))
                                        <div>
                                            <x-form-select
                                                name="owner_id"
                                                :label="__('المالك (اختياري)')"
                                                :options="$ownerOptions"
                                                :selected="$product->owner_id"
                                                :placeholder="__('بدون مالك')"
                                            />
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <x-form-select 
                                        name="city_id"
                                        :label="__('facility.products.edit.city')"
                                        :options="$cities->pluck('localized_name', 'id')->toArray()"
                                        :selected="$product->city_id"
                                        :placeholder="__('facility.products.edit.select_city')"
                                        required="true"
                                    />
                                </div>
                            </div>

                            <div class="mb-4">
                                <x-form-textarea 
                                    name="additional_info"
                                    :label="__('facility.products.edit.description')"
                                    :value="is_string($product->additional_info) ? $product->additional_info : ''"
                                    rows="4"
                                />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <x-form-select 
                                        name="status_id"
                                        :label="__('facility.products.edit.status')"
                                        :options="$statuses->pluck('name', 'id')->toArray()"
                                        :selected="$product->status ? $product->status->id : ''"
                                        :placeholder="__('facility.products.edit.select_status')"
                                        required="true"
                                    />
                                </div>
                            </div>
                        </div>

                        @include('products.partials._material_fields', ['product' => $product])

                        <!-- Location Information -->
                        <div id="location-info" class="mb-8">
                            <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">
                                {{ __('facility.products.edit.location_info') }}
                            </h5>
                            
                            <div class="mb-4">
                                <x-form-input 
                                    name="address"
                                    :label="__('facility.products.edit.address')"
                                    :value="$product->address"
                                    required="true"
                                />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div>
                                    <x-form-input 
                                        type="number"
                                        name="latitude"
                                        :label="__('facility.products.edit.latitude')"
                                        :value="$product->latitude"
                                        step="any"
                                    />
                                </div>
                                
                                <div>
                                    <x-form-input 
                                        type="number"
                                        name="longitude"
                                        :label="__('facility.products.edit.longitude')"
                                        :value="$product->longitude"
                                        step="any"
                                    />
                                </div>
                                
                                <div>
                                    <x-form-input 
                                        type="url"
                                        name="google_maps_url"
                                        :label="__('facility.products.edit.google_maps')"
                                        :value="$product->google_maps_url"
                                    />
                                </div>
                            </div>
                        </div>



                        <!-- Media -->
                        <div class="mb-8">
                            <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">
                                {{ __('facility.products.edit.media') }}
                            </h5>
                            
                            <div class="mb-4">
                                <x-form-file 
                                    name="main_image"
                                    :label="__('facility.products.edit.main_image')"
                                    accept="image/*"
                                />
                                @if($product->main_image)
                                    <div class="mt-2">
                                        <img src="{{ asset($product->main_image) }}" alt="Current image" class="w-32 h-32 object-cover rounded">
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Features & Options -->
                        <div class="mb-8">
                            <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">
                                {{ __('facility.products.edit.features_options') }}
                            </h5>
                            
                            <!-- Boolean Options -->
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                                <div class="flex items-center">
                                    <input type="checkbox" id="furnished" name="furnished" value="1" 
                                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 focus:ring-2" 
                                           {{ old('furnished', $product->furnished) ? 'checked' : '' }}>
                                    <label for="furnished" class="ml-2 text-sm font-medium text-gray-700">
                                        {{ __('facility.products.edit.furnished') }}
                                    </label>
                                </div>
                                
                                
                                <div class="flex items-center">
                                    <input type="checkbox" id="is_featured" name="is_featured" value="1" 
                                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 focus:ring-2" 
                                           {{ old('is_featured', $product->is_featured) ? 'checked' : '' }}>
                                    <label for="is_featured" class="ml-2 text-sm font-medium text-gray-700">
                                        {{ __('facility.products.edit.is_featured') }}
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Features Selection -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-gray-700 mb-3">{{ __('facility.products.edit.features') }}</label>
                                <div id="features-container">
                                    <p class="text-gray-500 text-sm">{{ __('facility.products.edit.select_category_for_features') }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Attributes -->
                        <div class="mb-8">
                            <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">
                                {{ __('facility.products.edit.attributes') }}
                            </h5>
                            
                            <div id="attributes-container">
                                <p class="text-gray-500 text-sm">{{ __('facility.products.edit.select_category_for_attributes') }}</p>
                            </div>
                        </div>

                        <!-- Submit Buttons -->
                        <div class="flex justify-end space-x-4 rtl:space-x-reverse">
                            <a href="{{ route('facility.products.index') }}" class="px-6 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                                {{ __('facility.products.edit.cancel') }}
                            </a>
                            <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                {{ __('facility.products.edit.update') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Store old input values from Laravel session and product attributes
    const oldInputs = @json(old('attributes', []));
    const productAttributes = @json($attributeValues ?? []);
    
    // Get attributes and features data from Laravel
    const attributesByCategory = @json($attributesByCategory ?? []);
    const featuresByCategory = @json($featuresByCategory ?? []);
    
    // Load attributes based on selected category
    const categorySelect = document.getElementById('category_id');
    if (categorySelect) {
        categorySelect.addEventListener('change', function() {
            const categoryId = this.value;
            if (categoryId) {
                loadAttributesByCategory(categoryId);
                loadFeaturesByCategory(categoryId);
            } else {
                document.getElementById('attributes-container').innerHTML = 
                    '<p class="text-gray-500 text-sm">{{ __("facility.products.edit.select_category_for_attributes") }}</p>';
                document.getElementById('features-container').innerHTML = 
                    '<p class="text-gray-500 text-sm">{{ __("facility.products.edit.select_category_for_features") }}</p>';
            }
        });

        // Load attributes and features on page load if category is selected
        const initialCategoryId = categorySelect.value;
        if (initialCategoryId) {
            // Add a small delay to ensure the DOM is fully loaded
            setTimeout(() => {
                loadAttributesByCategory(initialCategoryId);
                loadFeaturesByCategory(initialCategoryId);
            }, 100);
        }
    }

    function loadAttributesByCategory(categoryId) {
        // The controls come from the shared fields partial (same as the project and tree forms)
        const q = new URLSearchParams({ category_id: categoryId, format: 'html' });
        @if($product->level_id) q.append('level_id', {{ (int) $product->level_id }}); @endif
        const current = Object.assign({}, productAttributes);
        Object.keys(oldInputs).forEach(id => { if (oldInputs[id] && oldInputs[id].value !== undefined) current[oldInputs[id].attribute_id || id] = oldInputs[id].value; });
        Object.keys(current).forEach(id => q.append(`values[${id}]`, current[id] ?? ''));
        fetch(`{{ route('facility.attributes.by-category') }}?${q.toString()}`, {headers: {'Accept': 'text/html'}})
            .then(response => { if (!response.ok) throw response; return response.text(); })
            .then(html => { document.getElementById('attributes-container').innerHTML = html; })
            .catch(() => {
                document.getElementById('attributes-container').innerHTML =
                    '<p class="text-red-500 text-sm">{{ __("facility.products.edit.error_loading_attributes") }}</p>';
            });
    }

    function getCurrentAttributeValue(attributeId) {
        // First try to get from old inputs (Laravel session) - highest priority
        if (oldInputs[attributeId] && oldInputs[attributeId].value) {
            return oldInputs[attributeId].value;
        }
        
        // Then try to get from existing input element
        const input = document.querySelector(`input[name="attributes[${attributeId}][value]"]`);
        if (input && input.value) {
            return input.value;
        }
        
        // Finally, try to get from product's existing attributes
        return productAttributes[attributeId] || '';
    }

    function loadFeaturesByCategory(categoryId) {
        fetch(`/api/v1/features/by-category?category_id=${categoryId}&locale={{ app()->getLocale() }}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data.length > 0) {
                    let featuresHtml = '<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">';
                    data.data.forEach(function(feature) {
                        const iconHtml = feature.icon ? `<img src="${feature.icon}" alt="icon" width="20" class="inline mr-2">` : '';
                        // Use the product features JSON data for existing values
                        const isChecked = getCurrentFeatureValue(feature.id) ? 'checked' : '';
                        
                        featuresHtml += `
                            <div class="flex items-center">
                                <input type="checkbox" id="feature_${feature.id}" name="features[]" value="${feature.id}" 
                                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 focus:ring-2" ${isChecked}>
                                <label for="feature_${feature.id}" class="ml-2 text-sm text-gray-700">
                                    ${iconHtml}${feature.name}
                                </label>
                            </div>
                        `;
                    });
                    featuresHtml += '</div>';
                    document.getElementById('features-container').innerHTML = featuresHtml;
                } else {
                    document.getElementById('features-container').innerHTML = 
                        '<p class="text-gray-500 text-sm">{{ __("facility.products.edit.no_features_available") }}</p>';
                }
            })
            .catch(error => {
                document.getElementById('features-container').innerHTML = 
                    '<p class="text-red-500 text-sm">{{ __("facility.products.edit.error_loading_features") }}</p>';
            });
    }

    function getCurrentFeatureValue(featureId) {
        // Check if feature is currently selected for this product
        const productFeatures = @json($product->features->pluck('id')->toArray());
        const oldFeatures = @json(old('features', []));
        
        // Priority: old input values (in case of validation errors) > existing product features
        if (oldFeatures.length > 0) {
            return oldFeatures.includes(featureId.toString());
        }
        
        return productFeatures.includes(featureId);
    }
});
</script>
@endpush
