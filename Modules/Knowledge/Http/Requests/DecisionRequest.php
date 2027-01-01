<?php

namespace Modules\Knowledge\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Knowledge\Services\DecisionService;

/**
 * Kiểm tra dữ liệu đầu vào khi người duyệt gửi quyết định chấp nhận hoặc trả về.
 */
class DecisionRequest extends FormRequest
{
    /**
     * Quyền thao tác cụ thể được kiểm tra ở Controller thông qua ReviewPolicy.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Chuẩn hóa dữ liệu trước khi validate: cắt khoảng trắng góp ý, gom request_key và version_hash.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('comment') && is_string($this->input('comment'))) {
            $trimmed = trim($this->input('comment'));
            $merge['comment'] = $trimmed === '' ? null : $trimmed;
        }

        // Ưu tiên header Idempotency-Key nếu có; nếu rỗng thì lấy từ field request_key.
        $headerKey = $this->header('Idempotency-Key');
        $rawKey = (is_string($headerKey) && trim($headerKey) !== '')
            ? $headerKey
            : $this->input('request_key');

        if (is_string($rawKey)) {
            $trimmedKey = trim($rawKey);
            $merge['request_key'] = $trimmedKey === '' ? null : strtolower($trimmedKey);
        }

        if ($this->has('version_hash') && is_string($this->input('version_hash'))) {
            $trimmedHash = trim($this->input('version_hash'));
            $merge['version_hash'] = $trimmedHash === '' ? null : strtolower($trimmedHash);
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * Ràng buộc dữ liệu quyết định; bắt buộc nhập góp ý khi trả về bài viết.
     */
    public function rules(): array
    {
        return [
            'decision'     => ['required', Rule::in([DecisionService::DECISION_ACCEPT, DecisionService::DECISION_RETURN])],
            'version_id'   => ['required', 'integer', 'min:1'],
            'version_hash' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'request_key'  => ['nullable', 'uuid'],
            'comment'      => [
                'nullable',
                'string',
                'max:2000',
                'required_if:decision,' . DecisionService::DECISION_RETURN,
            ],
        ];
    }

    /**
     * Thông báo lỗi tiếng Việt kèm hướng xử lý cho người dùng.
     */
    public function messages(): array
    {
        return [
            'decision.required'   => 'Vui lòng chọn Chấp nhận hoặc Trả về trước khi lưu quyết định.',
            'decision.in'         => 'Quyết định không hợp lệ. Vui lòng chọn lại Chấp nhận hoặc Trả về.',
            'version_id.required' => 'Thiếu mã phiên bản đang duyệt. Vui lòng tải lại trang và thử lại.',
            'version_id.integer'  => 'Mã phiên bản không hợp lệ. Vui lòng tải lại trang để lấy đúng phiên bản.',
            'version_hash.size'   => 'Dấu vân tay phiên bản không hợp lệ. Vui lòng tải lại trang trước khi quyết định.',
            'version_hash.regex'  => 'Dấu vân tay phiên bản không hợp lệ. Vui lòng tải lại trang trước khi quyết định.',
            'request_key.uuid'    => 'Mã yêu cầu (request_key) phải đúng định dạng UUID. Vui lòng tải lại trang và gửi lại.',
            'comment.required_if' => 'Khi trả về bài viết, bắt buộc nhập góp ý để tác giả biết cần sửa gì.',
            'comment.max'         => 'Góp ý tối đa 2000 ký tự. Vui lòng rút gọn trước khi gửi lại.',
        ];
    }
}