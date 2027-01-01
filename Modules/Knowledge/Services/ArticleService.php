<?php

namespace Modules\Knowledge\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Knowledge\Models\Article;
use Modules\Knowledge\Models\Review;
use Modules\Knowledge\Models\Topic;
use Modules\Knowledge\Policies\ArticlePolicy;
use Modules\Knowledge\Policies\TopicPolicy;

/**
 * Xử lý tạo nháp, đọc danh sách/chi tiết và cập nhật phiên bản mới cho bài tri thức.
 */
class ArticleService
{
    public function __construct(
        private KnowledgeScope $scope,
        private ArticlePolicy $policy,
        private TopicPolicy $topics,
        private AuditWriter $audit,
    ) {}

    /**
     * Tạo bài nháp mới (phiên bản 1), chống tạo trùng theo idempotency_key.
     */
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

    /**
     * Lưu nội dung chỉnh sửa thành phiên bản mới (không ghi đè bản cũ),
     * đồng thời hủy mọi yêu cầu duyệt đang chờ và đưa bài về Nháp.
     */
    public function updateDraft(User $user, int $id, array $data): Article
    {
        $key = $this->scope->key($user);
        $title = trim($data['title']);
        $content = str_replace(["\r\n", "\r"], "\n", $data['content']);
        $rawReason = isset($data['change_reason']) ? trim((string) $data['change_reason']) : '';
        $changeReason = $rawReason === '' ? null : $rawReason;

        $hasIdempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== '';
        $requestKey = $hasIdempotencyKey
            ? strtolower(trim((string) $data['idempotency_key']))
            : (string) Str::uuid();

        return DB::transaction(function () use (
            $user,
            $id,
            $key,
            $title,
            $content,
            $changeReason,
            $data,
            $hasIdempotencyKey,
            $requestKey,
        ) {
            // Khóa Article trước Review để đồng bộ thứ tự khóa với DecisionService.
            $article = Article::query()
                ->where('scope_key', $key)
                ->lockForUpdate()
                ->find($id);

            abort_unless($article, 404);
            // TODO: đồng bộ tên method kiểm tra quyền sửa với ArticlePolicy.
            abort_unless($this->policy->update($user, $article), 403);
            abort_unless(
                $article->status !== 'archived',
                409,
                'Bài viết đã lưu trữ, không thể chỉnh sửa.'
            );

            $latestVersion = $article->versions()
                ->lockForUpdate()
                ->orderByDesc('version_number')
                ->firstOrFail();

            // Kiểm tra idempotency trước khi đối chiếu version để cho phép gửi lại cùng request.
            if ($hasIdempotencyKey) {
                $existingAudit = DB::table('knowledge_audits')
                    ->where('scope_key', $key)
                    ->where('actor_id', $user->id)
                    ->where('event', 'article.version_updated')
                    ->where('subject_type', 'article')
                    ->where('subject_id', $article->id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existingAudit !== null) {
                    $samePayload = $latestVersion->title === $title
                        && $latestVersion->content === $content
                        && $latestVersion->change_reason === $changeReason;

                    abort_unless(
                        $samePayload,
                        409,
                        'Mã yêu cầu (idempotency_key) đã được dùng cho nội dung khác. Vui lòng tải lại trang để kiểm tra phiên bản mới nhất.'
                    );

                    return $article;
                }
            }

            // Phát hiện sửa đồng thời khi client truyền phiên bản đang mở.
            if (array_key_exists('expected_version_number', $data) && $data['expected_version_number'] !== null && $data['expected_version_number'] !== '') {
                abort_unless(
                    (int) $latestVersion->version_number === (int) $data['expected_version_number'],
                    409,
                    'Bài viết đã có phiên bản mới hơn. Vui lòng tải lại trang để đối chiếu trước khi lưu.'
                );
            }

            if (array_key_exists('expected_version_id', $data) && $data['expected_version_id'] !== null && $data['expected_version_id'] !== '') {
                abort_unless(
                    (int) $latestVersion->id === (int) $data['expected_version_id'],
                    409,
                    'Phiên bản bài viết đã thay đổi. Vui lòng tải lại trang để đối chiếu trước khi lưu.'
                );
            }

            $fromStatus = (string) $article->status;

            // Thêm bản chụp mới để giữ nguyên lịch sử và bản đã công bố trước đó.
            $article->versions()->create([
                'version_number' => ((int) $latestVersion->version_number) + 1,
                'editor_id' => $user->id,
                'title' => $title,
                'content' => $content,
                'change_reason' => $changeReason,
            ]);

            // TODO: chuyển sang gọi $this->audit->record(...) sau khi đồng bộ chữ ký AuditWriter.
            DB::table('knowledge_audits')->insert([
                'scope_key' => $key,
                'actor_id' => $user->id,
                'event' => 'article.version_updated',
                'subject_type' => 'article',
                'subject_id' => $article->id,
                'request_key' => $requestKey,
                'from_status' => $fromStatus,
                'to_status' => $fromStatus,
                'reason' => $changeReason,
                'created_at' => now(),
            ]);

            // Hủy các yêu cầu duyệt đang chờ của bài sau khi tác giả cập nhật nội dung.
            $this->cancelPendingReviews($article, $user, $key, $requestKey);

            return $article->refresh();
        });
    }

    /**
     * Lấy danh sách bài nháp người dùng có quyền xem.
     */
    public function drafts(User $user): array
    {
        return $this->policy->visibleDrafts($user, Article::query())
            ->with(['topic', 'versions'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Article $a) => $this->row($a))
            ->all();
    }

    /**
     * Lấy chi tiết phiên bản mới nhất của một bài nháp.
     */
    public function detail(User $user, int $id): array
    {
        $article = $this->policy->visibleDrafts($user, Article::query())
            ->with(['topic', 'versions'])
            ->findOrFail($id);

        return $this->row($article) + [
            'content' => $article->versions->sortByDesc('version_number')->first()->content,
        ];
    }

    /**
     * Hủy toàn bộ yêu cầu duyệt đang chờ khi bài bị sửa sau khi gửi,
     * đưa trạng thái bài về Nháp và giữ nguyên dữ liệu đã công bố (published_*).
     */
    private function cancelPendingReviews(
        Article $lockedArticle,
        User $user,
        string $scopeKey,
        string $requestKey,
    ): int {
        $pendingReviews = Review::query()
            ->where('article_id', $lockedArticle->id)
            ->where('status', DecisionService::STATUS_PENDING)
            ->lockForUpdate()
            ->get();

        $reason = 'Đã hủy yêu cầu duyệt cũ do tác giả chỉnh sửa bài sau khi gửi. Vui lòng trình duyệt phiên bản mới.';

        // Chuyển từng yêu cầu đang chờ sang cancelled, giữ nguyên version_id gốc để truy vết.
        foreach ($pendingReviews as $pending) {
            // TODO: đồng bộ tên cột với migration knowledge_reviews.
            $pending->forceFill([
                'status' => DecisionService::STATUS_CANCELLED,
                'comment' => $reason,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ])->save();

            // TODO: chuyển sang gọi $this->audit->record(...) sau khi đồng bộ AuditWriter.
            DB::table('knowledge_audits')->insert([
                'scope_key' => $scopeKey,
                'actor_id' => $user->id,
                'event' => 'review.cancelled_on_edit',
                'subject_type' => 'review',
                'subject_id' => (int) $pending->id,
                'request_key' => $requestKey,
                'from_status' => DecisionService::STATUS_PENDING,
                'to_status' => DecisionService::STATUS_CANCELLED,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        }

        // Chỉ hạ status bài về draft, không thay đổi published_version_id/published_at/published_by.
        if ($pendingReviews->isNotEmpty() || $lockedArticle->status === DecisionService::ARTICLE_PENDING) {
            $fromStatus = (string) $lockedArticle->status;

            $lockedArticle->forceFill([
                'status' => DecisionService::ARTICLE_DRAFT,
            ])->save();

            if ($fromStatus !== DecisionService::ARTICLE_DRAFT) {
                DB::table('knowledge_audits')->insert([
                    'scope_key' => $scopeKey,
                    'actor_id' => $user->id,
                    'event' => 'article.reverted_on_edit',
                    'subject_type' => 'article',
                    'subject_id' => $lockedArticle->id,
                    'request_key' => $requestKey,
                    'from_status' => $fromStatus,
                    'to_status' => DecisionService::ARTICLE_DRAFT,
                    'reason' => $reason,
                    'created_at' => now(),
                ]);
            }
        }

        return $pendingReviews->count();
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