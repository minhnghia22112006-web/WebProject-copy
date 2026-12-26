<?php

namespace Modules\Knowledge\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Knowledge\Http\Requests\StoreArticleRequest;
use Modules\Knowledge\Policies\ArticlePolicy;
use Modules\Knowledge\Policies\TopicPolicy;
use Modules\Knowledge\Services\ArticleService;
use Modules\Knowledge\Services\TopicService;

class ArticleController
{
    public function __construct(
        private ArticleService $articles,
        private TopicService $topics,
    ) {}

    public function index(Request $request, ArticlePolicy $articlePolicy, TopicPolicy $topicPolicy): View
    {
        $user = $request->user();
        $canCreateTopic = $topicPolicy->create($user, null);

        return view('knowledge::index', [
            'articles' => $this->articles->drafts($user),
            'parents' => $this->topics->parents($user),
            'canCreateTopic' => $canCreateTopic,
            'canCreateArticle' => $articlePolicy->create($user, null),
            'topicKey' => $canCreateTopic ? (string) Str::uuid() : null,
        ]);
    }

    public function create(Request $request, ArticlePolicy $policy): View
    {
        abort_unless($policy->create($request->user(), null), 403);

        return view('knowledge::articles.create', [
            'topics' => $this->topics->writable($request->user()),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreArticleRequest $request): RedirectResponse
    {
        $this->articles->createDraft($request->user(), $request->validated());

        return redirect()->route('modules.knowledge.index')->with('status', 'Đã lưu bản nháp.');
    }

    public function show(Request $request, int $article): View
    {
        return view('knowledge::articles.show', [
            'article' => $this->articles->detail($request->user(), $article),
        ]);
    }
}
