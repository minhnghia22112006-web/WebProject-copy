<?php

namespace Modules\Knowledge\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Knowledge\Models\Topic;
use Modules\Knowledge\Services\KnowledgeScope;

class TopicPolicy
{
    public function __construct(private KnowledgeScope $scope) {}

    public function create(User $user, ?Topic $parent): bool
    {
        if (! $this->scope->has($user, 'knowledge.topics.create')) {
            return false;
        }

        $key = $this->scope->key($user);

        return $parent === null
            || ($parent->scope_key === $key && $parent->status === 'active');
    }

    public function allowed(User $user, Builder $query, string $purpose): Builder
    {
        $permission = match ($purpose) {
            'parent' => 'knowledge.topics.create',
            'write' => 'knowledge.articles.create',
            default => null,
        };

        if ($permission === null || ! $this->scope->has($user, $permission)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('scope_key', $this->scope->key($user))
            ->where('status', 'active');
    }
}
