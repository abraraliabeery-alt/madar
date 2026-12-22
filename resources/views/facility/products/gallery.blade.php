@extends('facility.layouts.app')
@section('title', __('معرض الصور'))
@section('content')
<div class="container py-4">
<h1>{{ __('معرض الصور') }}</h1>
<a href="{{ route('facility.products.show',$product) }}">{{ $product->getTranslatedTitle() }}</a>
@if($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
<form class="my-3" method="POST" enctype="multipart/form-data" action="{{ route('facility.products.gallery.store',$product) }}">@csrf
<label for="gallery">{{ __('صور المنتج') }}</label>
<input id="gallery" type="file" name="image_gallery[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple required><button class="btn btn-primary">{{ __('رفع الصور') }}</button></form>
<div class="row g-3">
@forelse($product->image_gallery ?? [] as $path)
<div class="col-auto"><img src="{{ Storage::disk('public')->url($path) }}" width="160" alt="{{ $product->getTranslatedTitle() }}">
<form method="POST" action="{{ route('facility.products.gallery.delete',[$product,hash('sha256',$path)]) }}">@csrf @method('DELETE')<button class="btn btn-outline-danger">{{ __('حذف الصورة') }}</button></form></div>
@empty <p>{{ __('لا توجد صور') }}</p> @endforelse
</div></div>
@endsection
