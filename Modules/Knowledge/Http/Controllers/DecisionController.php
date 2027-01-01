<?php

namespace Modules\Knowledge\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Modules\Knowledge\Http\Requests\DecisionRequest;
use Modules\Knowledge\Models\Review;
use Modules\Knowledge\Policies\ReviewPolicy;
use Modules\Knowledge\Services\DecisionService;
use Modules\Knowledge\Services\KnowledgeScope;

/**
 * Tiếp nhận request lưu quyết định duyệt bài từ giao diện hoặc API.
 */
class DecisionController extends Controller
{
    public function __construct(
        private DecisionService $decisionService,
        private KnowledgeScope $scope,
        private ReviewPolicy $reviewPolicy,
    ) {}

    /**
     * Kiểm tra quyền duyệt, gọi DecisionService và trả JSON hoặc redirect.
     */
    public function store(DecisionRequest $request, Review $review): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        // TODO: đồng bộ tên method kiểm tra quyền duyệt trong ReviewPolicy.
        abort_unless($this->reviewPolicy->decide($user, $review), 403);

        $scopeKey = $this->scope->key($user);

        $updated = $this->decisionService->decide(
            targetReview: $review,
            actorId: (int) $user->id,
            scopeKey: $scopeKey,
            decision: $request->validated('decision'),
            expectedVersionId: (int) $request->validated('version_id'),
            comment: $request->validated('comment'),
            expectedVersionHash: $request->validated('version_hash'),
            requestKey: $request->validated('request_key'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã lưu quyết định duyệt.',
                'review' => [
                    'id' => (int) $updated->id,
                    'article_id' => (int) $updated->article_id,
                    'version_id' => (int) $updated->version_id,
                    'status' => (string) $updated->status,
                    'decision' => $updated->decision,
                    'decided_by' => $updated->decided_by,
                    'decided_at' => $updated->decided_at?->toIso8601String(),
                ],
            ]);
        }

        // TODO: đồng bộ tên route hiển thị chi tiết yêu cầu duyệt.
        return redirect()
            ->route('knowledge.reviews.show', $updated->id)
            ->with('status', 'Đã lưu quyết định duyệt.');
    }
}