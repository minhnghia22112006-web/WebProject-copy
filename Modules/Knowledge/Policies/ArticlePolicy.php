<?php

namespace Modules\Knowledge\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Knowledge\Models\Article;
use Modules\Knowledge\Models\Topic;
use Modules\Knowledge\Services\KnowledgeScope;

class ArticlePolicy
{
    public function __construct(private KnowledgeScope $scope) {}

    public function create(User $user, ?Topic $topic): bool
    {
        if (! $this->scope->has($user, 'knowledge.articles.create')) {
            return false;
        }

        $key = $this->scope->key($user);

        return $topic === null
            || ($topic->scope_key === $key && $topic->status === 'active');
    }

    // Chỉ thấy nháp của mình, cùng đơn vị, còn quyền.
    public function visibleDrafts(User $user, Builder $query): Builder
    {
        if (! $this->scope->has($user, 'knowledge.articles.create')) {
            return $query->whereRaw('1 = 0');
        }

        $key = $this->scope->key($user);

        return $query->where('scope_key', $key)
            ->where('author_id', $user->id)
            ->where('status', 'draft')
            ->whereIn('topic_id', DB::table('knowledge_topics')
                ->select('id')
                ->where('scope_key', $key)
                ->where('status', 'active'));
    }

    public function view(User $user, Article $article): bool
    {
        return $this->visibleDrafts($user, Article::query())
            ->whereKey($article->getKey())
            ->exists();
    }
}
