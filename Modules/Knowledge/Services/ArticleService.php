<?php

namespace Modules\Knowledge\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Knowledge\Models\Article;
use Modules\Knowledge\Models\Topic;
use Modules\Knowledge\Policies\ArticlePolicy;
use Modules\Knowledge\Policies\TopicPolicy;

class ArticleService
{
    public function __construct(
        private KnowledgeScope $scope,
        private ArticlePolicy $policy,
        private TopicPolicy $topics,
        private AuditWriter $audit,
    ) {}

    public function createDraft(User $user, array $data): Article
    {
        $key = $this->scope->key($user);
        $topicId = (int) $data['topic_id'];
        $title = trim($data['title']);
        $content = str_replace(["\r\n", "\r"], "\n", $data['content']);
        $hash = hash('sha256', json_encode([
            'content' => $content, 'title' => $title, 'topic_id' => $topicId,
        ]));
        $unique = [
            'scope_key' => $key,
            'author_id' => $user->id,
            'idempotency_key' => $data['idempotency_key'],
        ];

        abort_unless($this->policy->create($user, null), 403);

        if ($existing = Article::where($unique)->first()) {
            return $this->replay($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($user, $key, $topicId, $title, $content, $hash, $unique) {
                $topic = $this->topics->allowed($user, Topic::query(), 'write')
                    ->lockForUpdate()->find($topicId);
                abort_unless($topic, 404);
                abort_unless($this->policy->create($user, $topic), 403);

                $article = Article::create($unique + [
                    'topic_id' => $topic->id,
                    'status' => 'draft',
                    'creation_hash' => $hash,
                ]);

                $article->versions()->create([
                    'version_number' => 1,
                    'editor_id' => $user->id,
                    'title' => $title,
                    'content' => $content,
                ]);

                $this->audit->record($user, $key, 'article.draft_created', $article->id, $unique['idempotency_key']);

                return $article;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = Article::where($unique)->first();
            if (! $existing) {
                throw $e;
            }

            return $this->replay($existing, $hash);
        }
    }

    public function drafts(User $user): array
    {
        return $this->policy->visibleDrafts($user, Article::query())
            ->with(['topic', 'versions'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Article $a) => $this->row($a))
            ->all();
    }

    public function detail(User $user, int $id): array
    {
        $article = $this->policy->visibleDrafts($user, Article::query())
            ->with(['topic', 'versions'])
            ->findOrFail($id);

        return $this->row($article) + [
            'content' => $article->versions->sortByDesc('version_number')->first()->content,
        ];
    }

    private function row(Article $article): array
    {
        $version = $article->versions->sortByDesc('version_number')->first();

        return [
            'id' => (int) $article->id,
            'title' => $version->title,
            'topic_id' => (int) $article->topic_id,
            'topic_name' => $article->topic->name,
            'status' => $article->status,
            'version_number' => (int) $version->version_number,
        ];
    }

    private function replay(Article $existing, string $hash): Article
    {
        abort_unless(hash_equals($existing->creation_hash, $hash), 409);

        return $existing;
    }
}
