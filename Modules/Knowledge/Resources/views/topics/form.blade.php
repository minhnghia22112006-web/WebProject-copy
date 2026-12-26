<form method="post" action="{{ route('modules.knowledge.topics.store') }}">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $topicKey) }}">

    <label for="name">Tên chủ đề mới</label>
    <input id="name" name="name" value="{{ old('name') }}" maxlength="120" required>
    @error('name') <div class="error">{{ $message }}</div> @enderror

    <label for="parent_id">Chủ đề cha</label>
    <select id="parent_id" name="parent_id">
        <option value="">(Không có)</option>
        @foreach ($parents as $topic)
            <option value="{{ $topic['id'] }}" @selected(old('parent_id') == $topic['id'])>{{ $topic['name'] }}</option>
        @endforeach
    </select>
    @error('parent_id') <div class="error">{{ $message }}</div> @enderror

    <button>Tạo chủ đề</button>
</form>
