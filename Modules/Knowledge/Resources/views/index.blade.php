@extends('knowledge::layout')

@section('content')
<div class="grid">
    <aside class="card side">
        <h3>Chủ đề</h3>
        <ul>
            @forelse ($parents as $topic)
                <li>{{ $topic['name'] }}
                    @if ($topic['parent_id'])
                        <small>(thuộc {{ collect($parents)->firstWhere('id', $topic['parent_id'])['name'] ?? '' }})</small>
                    @endif
                </li>
            @empty
                <li>Chưa có chủ đề.</li>
            @endforelse
        </ul>
        @if ($canCreateTopic)
            @include('knowledge::topics.form')
        @endif
    </aside>

    <section class="card content">
        <h2>Bản nháp của tôi</h2>
        @if ($canCreateArticle)
            <a class="btn" href="{{ route('modules.knowledge.articles.create') }}">Soạn bài</a>
        @endif
        @forelse ($articles as $article)
            <p>
                <a href="{{ route('modules.knowledge.articles.show', $article['id']) }}">{{ $article['title'] }}</a>
                <span class="tag">Nháp v{{ $article['version_number'] }}</span><br>
                <small>{{ $article['topic_name'] }}</small>
            </p>
        @empty
            <p>Không có bài nào.</p>
        @endforelse
    </section>
</div>
@endsection
