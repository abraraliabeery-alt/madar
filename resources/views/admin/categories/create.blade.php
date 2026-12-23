@extends('admin.layouts.app')

@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center" data-intro="{{ __('admin.tour.categories_create_header_desc') }}" data-step="66">
            <h5 class="mb-0">{{ __('admin.categories.create') }}</h5>
            <a href="{{ route('admin.categories.index') }}" class="btn btn-secondary">
                <i class="fas fa-arrow-right me-2"></i>{{ __('admin.categories.back') }}
            </a>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.categories.store') }}" method="POST" enctype="multipart/form-data" id="categoryForm">
                @csrf

                <div class="row g-4">
                    <!-- Basic Information -->
                    <div class="col-md-8">
                        <!-- Hierarchy Warning -->
                        <div class="alert alert-info mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-info-circle fa-lg me-3"></i>
                                <div>
                                    <h6 class="mb-1">{{ __('admin.categories.hierarchy_warning_title') }}</h6>
                                    <p class="mb-0">
                                        <strong>1. فئة رئيسية:</strong> {{ __('admin.categories.hierarchy_warning_main') }}<br>
                                        <strong>2. فئة فرعية:</strong> {{ __('admin.categories.hierarchy_warning_sub') }}<br>
                                        <em>{{ __('admin.categories.hierarchy_warning_note') }}</em>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">{{ __('admin.categories.basic_info') }}</h6>
                            </div>
                            <div class="card-body">
                                @include('components.translations-repeater', [
                                    'locales' => $locales,
                                    'namePrefix' => 'translations',
                                    'fields' => [
                                        [
                                            'type' => 'input',
                                            'key' => 'name',
                                            'label' => __('admin.categories.name'),
                                            'requiredFirst' => true,
                                        ],
                                        [
                                            'type' => 'textarea',
                                            'key' => 'description',
                                            'label' => __('admin.categories.description'),
                                            'rows' => 4,
                                        ],
                                    ],
                                    'addLabel' => __('admin.ui.layout.add_new'),
                                    'removeLabel' => __('admin.actions.delete'),
                                    'minItems' => 1,
                                    'maxItems' => is_array($locales) ? count($locales) : null,
                                ])

                                <div class="mb-3">
                                    <label for="parent_id" class="form-label">{{ __('admin.categories.parent') }}</label>
                                    <select class="form-select @error('parent_id') is-invalid @enderror" id="parent_id" name="parent_id">
                                        <option value="" class="main-category-option">
                                            <i class="fas fa-folder me-2"></i>{{ __('admin.categories.main_category_option') }}
                                        </option>
                                        @if($categories->where('parent_id', null)->count() > 0)
                                            <optgroup label="{{ __('admin.categories.available_main_categories') }}">
                                                @foreach($categories->where('parent_id', null) as $category)
                                                    <option value="{{ $category->id }}" {{ old('parent_id') == $category->id ? 'selected' : '' }}>
                                                        <i class="fas fa-folder-open me-2"></i>{{ $category->name }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                    </select>
                                    <small class="text-muted">
                                        <i class="fas fa-info-circle me-1"></i>
                                        <strong>فئة رئيسية:</strong> {{ __('admin.categories.parent_help_main') }} 
                                        <strong>فئة فرعية:</strong> {{ __('admin.categories.parent_help_sub') }}
                                    </small>
                                    @error('parent_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="mb-3">
                                    <label for="order" class="form-label">{{ __('admin.categories.order') }}</label>
                                    <input type="number" class="form-control @error('order') is-invalid @enderror" id="order" name="order" value="{{ old('order', 0) }}" min="0">
                                    @error('order')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="mb-3">
                                    <label for="platform_mode" class="form-label">وضع المنصة</label>
                                    <select class="form-select @error('platform_mode') is-invalid @enderror" id="platform_mode" name="platform_mode" required>
                                        @php($selectedMode = old('platform_mode', \App\Enums\PlatformMode::Lifecycle->value))
                                        @foreach(\App\Enums\PlatformMode::cases() as $mode)
                                            <option value="{{ $mode->value }}" {{ $selectedMode === $mode->value ? 'selected' : '' }}>
                                                {{ $mode->label() }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('platform_mode')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Media -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">{{ __('admin.categories.media') }}</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label for="icon" class="form-label">{{ __('admin.categories.icon') }}</label>
                                    <input type="file" class="form-control @error('icon') is-invalid @enderror" id="icon" name="icon" accept="image/*" data-max-size="2048">
                                    <small class="text-muted d-block mt-2">{{ __('admin.categories.icon_dimensions') }}</small>
                                    <div class="mt-2" id="icon-preview"></div>
                                    @error('icon')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                    <div class="invalid-feedback" id="icon-error"></div>
                                </div>

                                <div class="mb-3">
                                    <label for="image" class="form-label">{{ __('admin.categories.image') }}</label>
                                    <input type="file" class="form-control @error('image') is-invalid @enderror" id="image" name="image" accept="image/*" data-max-size="2048">
                                    <small class="text-muted d-block mt-2">{{ __('admin.categories.image_dimensions') }}</small>
                                    <div class="mt-2" id="image-preview"></div>
                                    @error('image')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                    <div class="invalid-feedback" id="image-error"></div>
                                </div>

                                <div class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" {{ old('is_active', 1) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_active">{{ __('admin.categories.is_active') }}</label>
                                </div>

                                <div class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" id="is_featured" name="is_featured" value="1" {{ old('is_featured') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_featured">{{ __('admin.categories.is_featured') }}</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas fa-save me-2"></i>{{ __('admin.categories.save') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.alert-info {
    border-left: 4px solid var(--brand-brown);
    background-color: #f8f9fa;
}

.alert-info .fas {
    color: var(--brand-brown);
}

.alert-info h6 {
    color: #2c3e50;
    font-weight: 600;
}

.alert-info p {
    color: #6c757d;
    margin-bottom: 0;
}

/* Locale Tabs Styling */
.nav-tabs {
    border-bottom: 2px solid #dee2e6;
}

.nav-tabs .nav-link {
    border: none;
    border-bottom: 3px solid transparent;
    color: #6c757d;
    font-weight: 500;
    padding: 0.75rem 1rem;
    transition: all 0.3s ease;
}

.nav-tabs .nav-link:hover {
    border-color: transparent;
    color: #495057;
    background-color: #f8f9fa;
}

.nav-tabs .nav-link.active {
    color: var(--brand-brown);
    background-color: transparent;
    border-bottom-color: var(--brand-brown);
    font-weight: 600;
}

.nav-tabs .nav-link .badge {
    font-size: 0.75rem;
    padding: 0.25em 0.5em;
}

/* Parent category select styling */
#parent_id option {
    padding: 8px;
}

#parent_id option.main-category-option {
    font-weight: 600;
    color: var(--brand-brown);
    background-color: #f8fff9;
}

#parent_id optgroup {
    font-weight: 600;
    color: #495057;
    background-color: #f8f9fa;
}

#parent_id optgroup option {
    font-weight: normal;
    color: #6c757d;
    padding-left: 20px;
}

/* Validation feedback styling */
.invalid-feedback {
    display: block;
    margin-top: 0.25rem;
    font-size: 0.875em;
    color: #dc3545;
}

/* Valid state styling */
.form-select.is-valid {
    border-color: var(--brand-brown);
    box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25);
}

.form-select.is-valid:focus {
    border-color: var(--brand-brown);
    box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25);
}

/* Help text styling */
small.text-muted {
    line-height: 1.4;
}

small.text-muted strong {
    color: #495057;
}

small.text-muted .text-success {
    color: var(--brand-brown) !important;
}

/* Tab content styling */
.tab-content {
    border: 1px solid #dee2e6;
    border-top: none;
    padding: 1.5rem;
    background-color: #fff;
    border-radius: 0 0 0.375rem 0.375rem;
}

.tab-pane {
    min-height: 200px;
}
</style>
@endpush

@push('scripts')
<script>
$(document).ready(function() {
    // Initialize summernote for all textareas
    $('#categoryForm textarea').summernote({
        height: 150,
        toolbar: [
            ['style', ['bold', 'italic', 'underline', 'clear']],
            ['font', ['strikethrough', 'superscript', 'subscript']],
            ['fontsize', ['fontsize']],
        ]
    });

    // Initialize select2
    $('.form-select').select2({
        theme: 'bootstrap-5',
        width: '100%'
    });

    // File validation function
    function validateFile(file, maxSizeMB, allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/svg+xml']) {
        const maxSizeBytes = maxSizeMB * 1024 * 1024;
        
        if (file.size > maxSizeBytes) {
            return '{{ __('admin.categories.file_size_error', ['size' => ':size']) }}'.replace(':size', maxSizeMB);
        }
        
        if (!allowedTypes.includes(file.type)) {
            return '{{ __('admin.categories.file_type_error') }}';
        }
        
        return null;
    }

    // Preview icon with validation
    $('#icon').change(function() {
        const file = this.files[0];
        const maxSize = parseInt($(this).data('max-size'));
        const previewDiv = $('#icon-preview');
        const errorDiv = $('#icon-error');
        
        // Clear previous preview and errors
        previewDiv.html('');
        errorDiv.html('').hide();
        $(this).removeClass('is-invalid');
        
        if (file) {
            // Validate file
            const error = validateFile(file, maxSize);
            if (error) {
                $(this).addClass('is-invalid');
                errorDiv.html(error).show();
                return;
            }
            
            // Show preview
            const reader = new FileReader();
            reader.onload = function(e) {
                previewDiv.html(`
                    <div class="position-relative">
                        <img src="${e.target.result}" class="img-thumbnail" width="64" alt="Icon Preview">
                        <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0" onclick="clearFileInput('icon')">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                `);
            }
            reader.readAsDataURL(file);
        }
    });

    // Preview image with validation
    $('#image').change(function() {
        const file = this.files[0];
        const maxSize = parseInt($(this).data('max-size'));
        const previewDiv = $('#image-preview');
        const errorDiv = $('#image-error');
        
        // Clear previous preview and errors
        previewDiv.html('');
        errorDiv.html('').hide();
        $(this).removeClass('is-invalid');
        
        if (file) {
            // Validate file
            const error = validateFile(file, maxSize);
            if (error) {
                $(this).addClass('is-invalid');
                errorDiv.html(error).show();
                return;
            }
            
            // Show preview
            const reader = new FileReader();
            reader.onload = function(e) {
                previewDiv.html(`
                    <div class="position-relative">
                        <img src="${e.target.result}" class="img-thumbnail" width="200" alt="Image Preview">
                        <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0" onclick="clearFileInput('image')">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                `);
            }
            reader.readAsDataURL(file);
        }
    });

    // Form submission validation
    $('#categoryForm').on('submit', function(e) {
        let hasErrors = false;
        
        // Check if at least one translation name is filled
        let hasTranslation = false;
        $('input[name*="[name]"]').each(function() {
            if ($(this).val().trim()) {
                hasTranslation = true;
                return false;
            }
        });
        
        if (!hasTranslation) {
            // Show error on first tab
            $('#tab-ar').tab('show');
            $('#name_ar').addClass('is-invalid');
            hasErrors = true;
        }
        
        // Check file sizes if files are selected
        const iconFile = $('#icon')[0].files[0];
        const imageFile = $('#image')[0].files[0];
        
        if (iconFile) {
            const maxSize = parseInt($('#icon').data('max-size'));
            if (iconFile.size > maxSize * 1024 * 1024) {
                $('#icon').addClass('is-invalid');
                $('#icon-error').html('{{ __('admin.categories.file_size_error', ['size' => ':size']) }}'.replace(':size', maxSize)).show();
                hasErrors = true;
            }
        }
        
        if (imageFile) {
            const maxSize = parseInt($('#image').data('max-size'));
            if (imageFile.size > maxSize * 1024 * 1024) {
                $('#image').addClass('is-invalid');
                $('#image-error').html('{{ __('admin.categories.file_size_error', ['size' => ':size']) }}'.replace(':size', maxSize)).show();
                hasErrors = true;
            }
        }
        
        if (hasErrors) {
            e.preventDefault();
            $('html, body').animate({
                scrollTop: $('.is-invalid:first').offset().top - 100
            }, 500);
        }
    });

    // Clear file input function
    window.clearFileInput = function(inputId) {
        $(`#${inputId}`).val('');
        $(`#${inputId}-preview`).html('');
        $(`#${inputId}`).removeClass('is-invalid');
        $(`#${inputId}-error`).html('').hide();
    };

    // Parent category validation and feedback
    $('#parent_id').change(function() {
        const selectedValue = $(this).val();
        const parentSelect = $(this);
        const helpText = parentSelect.next('small');
        
        // Clear any previous validation states
        parentSelect.removeClass('is-invalid is-valid');
        parentSelect.next('.invalid-feedback').hide();
        
        if (selectedValue === '') {
            // Main category selected
            parentSelect.addClass('is-valid');
            helpText.html(`
                <i class="fas fa-check-circle text-success me-1"></i>
                <strong>فئة رئيسية:</strong> {{ __('admin.categories.parent_main_selected') }}
            `);
        } else if (selectedValue) {
            // Subcategory selected - check if parent is valid
            $.ajax({
                url: '{{ route("admin.categories.check-parent") }}',
                method: 'GET',
                data: { category_id: selectedValue },
                success: function(response) {
                    if (response.is_main_category) {
                        parentSelect.addClass('is-valid');
                        helpText.html(`
                            <i class="fas fa-check-circle text-success me-1"></i>
                            <strong>فئة فرعية:</strong> '{{ __('admin.categories.parent_sub_selected', ['name' => ':name']) }}'.replace(':name', response.name)
                        `);
                    } else {
                        parentSelect.addClass('is-invalid');
                        parentSelect.next('.invalid-feedback').html('{{ __('admin.categories.parent_invalid') }}').show();
                        parentSelect.val(''); // Reset selection
                        helpText.html(`
                            <i class="fas fa-info-circle me-1"></i>
                            <strong>فئة رئيسية:</strong> {{ __('admin.categories.parent_help_main') }} 
                            <strong>فئة فرعية:</strong> {{ __('admin.categories.parent_help_sub') }}
                        `);
                    }
                },
                error: function() {
                    parentSelect.addClass('is-invalid');
                    parentSelect.next('.invalid-feedback').html('{{ __('admin.categories.parent_check_error') }}').show();
                }
            });
        } else {
            // No selection - show default help text
            helpText.html(`
                <i class="fas fa-info-circle me-1"></i>
                <strong>فئة رئيسية:</strong> {{ __('admin.categories.parent_help_main') }} 
                <strong>فئة فرعية:</strong> {{ __('admin.categories.parent_help_sub') }}
            `);
        }
    });
});
</script>
@endpush
