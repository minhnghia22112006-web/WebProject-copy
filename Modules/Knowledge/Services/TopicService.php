<?php

namespace Modules\Knowledge\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Knowledge\Models\Topic;
use Modules\Knowledge\Policies\TopicPolicy;

class TopicService
{
    public function __construct(
        private KnowledgeScope $scope,
        private TopicPolicy $policy,
        private AuditWriter $audit,
    ) {}

    public function parents(User $user): array
    {
        return $this->rows($user, 'parent');
    }

    public function writable(User $user): array
    {
        return $this->rows($user, 'write');
    }

    private function rows(User $user, string $purpose): array
    {
        $topics = $this->policy->allowed($user, Topic::query(), $purpose)->orderBy('id')->get();
        $visible = $topics->pluck('id')->flip();

        return $topics->map(fn (Topic $t) => [
            'id' => (int) $t->id,
            'name' => $t->name,
            'parent_id' => $visible->has($t->parent_id) ? (int) $t->parent_id : null,
        ])->all();
    }

    public function create(User $user, array $data): Topic
    {
        $key = $this->scope->key($user);
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        $name = trim($data['name']);
        $hash = hash('sha256', json_encode(['name' => $name, 'parent_id' => $parentId]));
        $unique = [
            'scope_key' => $key,
            'created_by' => $user->id,
            'idempotency_key' => $data['idempotency_key'],
        ];

        abort_unless($this->policy->create($user, null), 403);

        if ($existing = Topic::where($unique)->first()) {
            return $this->replay($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($user, $key, $parentId, $name, $hash, $unique) {
                if ($parentId !== null) {
                    $this->checkParent($user, $parentId);
                }

                $topic = Topic::create($unique + [
                    'parent_id' => $parentId,
                    'name' => $name,
                    'status' => 'active',
                    'creation_hash' => $hash,
                ]);

                $this->audit->record($user, $key, 'topic.created', $topic->id, $unique['idempotency_key']);

                return $topic;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = Topic::where($unique)->first();
            if (! $existing) {
                throw $e;
            }

            return $this->replay($existing, $hash);
        }
    }

    private function replay(Topic $existing, string $hash): Topic
    {
        abort_unless(hash_equals($existing->creation_hash, $hash), 409);

        return $existing;
    }

    // Cha và mọi tổ tiên phải thấy được, không tạo vòng.
    private function checkParent(User $user, int $id): void
    {
        $seen = [];

        while ($id !== null) {
            abort_if(isset($seen[$id]), 422, 'Cây chủ đề bị lặp vòng.');
            $seen[$id] = true;

            $topic = $this->policy->allowed($user, Topic::query(), 'parent')
                ->lockForUpdate()->find($id);
            abort_unless($topic, 404);

            $id = $topic->parent_id === null ? null : (int) $topic->parent_id;
        }
    }
}
