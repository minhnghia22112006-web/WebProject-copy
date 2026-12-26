<?php

namespace Modules\Knowledge\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // TopicService kiểm tra quyền
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'scope_key' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
