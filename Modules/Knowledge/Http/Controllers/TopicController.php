<?php

namespace Modules\Knowledge\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\Knowledge\Http\Requests\StoreTopicRequest;
use Modules\Knowledge\Services\TopicService;

class TopicController
{
    public function store(StoreTopicRequest $request, TopicService $topics): RedirectResponse
    {
        $topics->create($request->user(), $request->validated());

        return redirect()->route('modules.knowledge.index')->with('status', 'Đã tạo chủ đề.');
    }
}
