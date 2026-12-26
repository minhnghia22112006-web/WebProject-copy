@extends('knowledge::layout')

@section('content')
<article class="card">
    <h2>{{ $article['title'] }}</h2>
    <p><span class="tag">Nháp v{{ $article['version_number'] }}</span> · {{ $article['topic_name'] }}</p>
    <div class="text">{{ $article['content'] }}</div>
    <p><a href="{{ route('modules.knowledge.index') }}">← Quay lại</a></p>
</article>
@endsection
