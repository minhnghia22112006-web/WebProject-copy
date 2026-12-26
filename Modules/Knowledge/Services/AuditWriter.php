<?php

namespace Modules\Knowledge\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AuditWriter
{
    // Gọi bên trong DB::transaction của nơi tạo hồ sơ. Không ghi nội dung bài.
    public function record(User $actor, string $scope, string $event, int $subjectId, string $requestKey): void
    {
        [$type, $status] = match ($event) {
            'topic.created' => ['topic', 'active'],
            'article.draft_created' => ['article', 'draft'],
            default => throw new InvalidArgumentException("Sự kiện không hợp lệ: $event"),
        };

        DB::table('knowledge_audits')->insert([
            'scope_key' => $scope,
            'actor_id' => $actor->id,
            'event' => $event,
            'subject_type' => $type,
            'subject_id' => $subjectId,
            'request_key' => $requestKey,
            'to_status' => $status,
        ]);
    }
}
