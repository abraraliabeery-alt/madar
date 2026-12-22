@extends('facility.layouts.app')
@section('title', __('تعليقات المنتج'))
@section('content')
<div class="container py-4"><h1>{{ __('تعليقات المنتج') }}</h1>
<a href="{{ route('facility.products.show',$product) }}">{{ $product->getTranslatedTitle() }}</a>
@if($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
@forelse($comments as $comment)
<article class="card p-3 my-3"><p>{{ $comment->comment }}</p>
@foreach($comment->replies as $reply)<blockquote>{{ $reply->comment }}</blockquote>@endforeach
<form method="POST" action="{{ route('facility.products.comments.reply',[$product,$comment]) }}">@csrf
<label for="reply-{{ $comment->id }}">{{ __('الرد') }}</label><textarea class="form-control" id="reply-{{ $comment->id }}" name="comment" maxlength="3000" required></textarea><button class="btn btn-primary">{{ __('إرسال الرد') }}</button></form>
<form method="POST" action="{{ route('facility.products.comments.delete',[$product,$comment]) }}" onsubmit="return confirm('حذف التعليق وردوده؟')">@csrf @method('DELETE')<button class="btn btn-outline-danger">{{ __('حذف التعليق') }}</button></form></article>
@empty <p>{{ __('لا توجد تعليقات') }}</p> @endforelse
{{ $comments->links() }}</div>
@endsection
