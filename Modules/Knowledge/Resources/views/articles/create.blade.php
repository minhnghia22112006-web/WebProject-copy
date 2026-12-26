@extends('knowledge::layout')

@section('content')
<div class="card">
    <h2>Soạn bài nháp</h2>
    @if (empty($topics))
        <p class="error">Chưa có chủ đề. Hãy tạo chủ đề trước.</p>
    @endif
    <form method="post" action="{{ route('modules.knowledge.articles.store') }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

        <label for="topic_id">Chủ đề</label>
        <select id="topic_id" name="topic_id" required>
            @foreach ($topics as $topic)
                <option value="{{ $topic['id'] }}" @selected(old('topic_id') == $topic['id'])>{{ $topic['name'] }}</option>
            @endforeach
        </select>
        @error('topic_id') <div class="error">{{ $message }}</div> @enderror

        <label for="title">Tiêu đề</label>
        <input id="title" name="title" value="{{ old('title') }}" maxlength="200" required>
        @error('title') <div class="error">{{ $message }}</div> @enderror

        <label for="content">Nội dung</label>
        <textarea id="content" name="content" rows="12" required>{{ old('content') }}</textarea>
        @error('content') <div class="error">{{ $message }}</div> @enderror

        <button @disabled(empty($topics))>Lưu bản nháp</button>
        <a href="{{ route('modules.knowledge.index') }}">Quay lại</a>
    </form>
</div>
@endsection
