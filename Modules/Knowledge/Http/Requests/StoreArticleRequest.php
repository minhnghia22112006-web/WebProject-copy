<?php

namespace Modules\Knowledge\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ArticleService kiểm tra quyền
    }

    public function rules(): array
    {
        return [
            'topic_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:50000'],
            'idempotency_key' => ['required', 'uuid'],
            'id' => ['prohibited'],
            'author_id' => ['prohibited'],
            'editor_id' => ['prohibited'],
            'scope_key' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
