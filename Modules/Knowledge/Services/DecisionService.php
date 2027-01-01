<?php

namespace Modules\Knowledge\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Knowledge\Models\Article;
use Modules\Knowledge\Models\ArticleVersion;
use Modules\Knowledge\Models\Review;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Xử lý lưu quyết định duyệt bài (chấp nhận hoặc trả về), chống quyết định trùng
 * và phát hiện xung đột phiên bản trong transaction.
 */
class DecisionService
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_RETURNED  = 'returned';
    public const STATUS_CANCELLED = 'cancelled';

    public const DECISION_ACCEPT = 'accept';
    public const DECISION_RETURN = 'return';

    // TODO: đồng bộ hằng số trạng thái bài với ArticleService.
    public const ARTICLE_DRAFT   = 'draft';
    public const ARTICLE_PENDING = 'pending_review';

    public function __construct(
        private PublicationService $publicationService,
        private AuditWriter $auditWriter,
    ) {}

    /**
     * Tạo mã băm SHA-256 cho nội dung một phiên bản bài viết
     * để phát hiện trường hợp dữ liệu thay đổi sau khi người duyệt mở trang.
     */
    public static function versionHash(ArticleVersion $version): string
    {
        $payload = json_encode([
            'id'             => (int) $version->getKey(),
            'article_id'     => (int) $version->article_id,
            'version_number' => (int) $version->version_number,
            'editor_id'      => (int) $version->editor_id,
            'title'          => (string) $version->title,
            'content'        => (string) $version->content,
            'change_reason'  => $version->change_reason !== null ? (string) $version->change_reason : null,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $payload);
    }

    /**
     * Ghi nhận quyết định chấp nhận hoặc trả về cho một yêu cầu duyệt.
     *
     * - Chống xử lý lặp (idempotency theo request_key).
     * - Chống duyệt trùng, duyệt bản đã cũ hoặc lệch version/hash (trả HTTP 409).
     * - Khi chấp nhận sẽ gọi PublicationService trong cùng transaction để đảm bảo rollback đồng bộ.
     */
    public function decide(
        Review $targetReview,
        int $actorId,
        string $scopeKey,
        string $decision,
        int $expectedVersionId,
        ?string $comment = null,
        ?string $expectedVersionHash = null,
        ?string $requestKey = null,
    ): Review {
        $comment = $comment !== null ? trim($comment) : null;
        if ($comment === '') {
            $comment = null;
        }

        $expectedVersionHash = $expectedVersionHash !== null ? strtolower(trim($expectedVersionHash)) : null;
        if ($expectedVersionHash === '') {
            $expectedVersionHash = null;
        }

        if (!in_array($decision, [self::DECISION_ACCEPT, self::DECISION_RETURN], true)) {
            throw new InvalidArgumentException('Quyết định không hợp lệ. Vui lòng chọn Chấp nhận hoặc Trả về.');
        }

        if ($decision === self::DECISION_RETURN && $comment === null) {
            throw new InvalidArgumentException('Khi trả về bài viết, bắt buộc nhập góp ý để tác giả biết cần sửa gì.');
        }

        $hasClientRequestKey = $requestKey !== null && trim($requestKey) !== '';
        $effectiveRequestKey = $hasClientRequestKey
            ? strtolower(trim($requestKey))
            : (string) Str::uuid();

        $expectedEvent = $decision === self::DECISION_ACCEPT ? 'review.accepted' : 'review.returned';

        return DB::transaction(function () use (
            $targetReview,
            $actorId,
            $scopeKey,
            $decision,
            $expectedVersionId,
            $comment,
            $expectedVersionHash,
            $hasClientRequestKey,
            $effectiveRequestKey,
            $expectedEvent,
        ) {
            // Khóa Article trước Review (giống thứ tự trong ArticleService) để tránh deadlock.
            $article = Article::query()
                ->whereKey($targetReview->article_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Chặn thao tác vượt phạm vi đơn vị.
            if ($article->scope_key !== $scopeKey) {
                throw new AccessDeniedHttpException('Bạn không có quyền xử lý bài viết ngoài phạm vi đơn vị.');
            }

            $review = Review::query()
                ->whereKey($targetReview->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $review->article_id !== (int) $article->getKey()) {
                throw new ConflictHttpException('Yêu cầu duyệt không khớp bài viết. Vui lòng tải lại trang và thử lại.');
            }

            // Kiểm tra idempotency: gửi lại cùng request_key và nội dung thì trả kết quả đã lưu.
            if ($hasClientRequestKey && $review->status !== self::STATUS_PENDING) {
                $existingAudit = DB::table('knowledge_audits')
                    ->where('scope_key', $scopeKey)
                    ->where('actor_id', $actorId)
                    ->where('subject_type', 'review')
                    ->where('subject_id', $review->getKey())
                    ->where('request_key', $effectiveRequestKey)
                    ->first();

                if ($existingAudit !== null) {
                    $sameOperation = $existingAudit->event === $expectedEvent
                        && $review->decision === $decision
                        && (int) $review->version_id === $expectedVersionId
                        && $review->comment === $comment;

                    if ($sameOperation) {
                        return $review->fresh();
                    }

                    throw new ConflictHttpException(
                        'Mã yêu cầu (request_key) đã được dùng cho quyết định khác. Vui lòng tải lại trang để kiểm tra trạng thái.'
                    );
                }
            }

            // Chặn quyết định lần hai hoặc xử lý yêu cầu đã bị hủy khi tác giả sửa bài.
            if ($review->status !== self::STATUS_PENDING) {
                throw new ConflictHttpException(
                    'Yêu cầu duyệt này đã được xử lý hoặc đã bị hủy. Vui lòng tải lại trang và mở yêu cầu mới nhất.'
                );
            }

            if ($article->status !== self::ARTICLE_PENDING) {
                throw new ConflictHttpException(
                    'Bài viết hiện không ở trạng thái Chờ duyệt. Vui lòng tải lại trang để xem trạng thái mới nhất.'
                );
            }

            // Đối chiếu version_id từ request với phiên bản gắn trên yêu cầu duyệt.
            if ((int) $review->version_id !== $expectedVersionId) {
                throw new ConflictHttpException(
                    'Phiên bản gửi lên không khớp với yêu cầu duyệt hiện tại. Vui lòng tải lại trang để rà soát đúng phiên bản.'
                );
            }

            $version = ArticleVersion::query()
                ->whereKey($review->version_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $version->article_id !== (int) $article->getKey()) {
                throw new ConflictHttpException('Phiên bản không thuộc bài viết này. Vui lòng tải lại trang.');
            }

            // Chặn duyệt bản cũ nếu bài đã phát sinh phiên bản mới hơn.
            $latestVersionNumber = (int) ArticleVersion::query()
                ->where('article_id', $article->getKey())
                ->max('version_number');

            if ((int) $version->version_number !== $latestVersionNumber) {
                throw new ConflictHttpException(
                    'Bài viết đã có phiên bản mới hơn. Không thể duyệt bản cũ; vui lòng yêu cầu tác giả trình duyệt phiên bản mới.'
                );
            }

            // Kiểm tra hash để phát hiện bản chụp bị thay đổi sau khi mở duyệt.
            if ($expectedVersionHash !== null && !hash_equals(self::versionHash($version), $expectedVersionHash)) {
                throw new ConflictHttpException(
                    'Nội dung phiên bản này đã thay đổi sau khi bạn mở xem. Vui lòng tải lại trang để kiểm tra lại trước khi quyết định.'
                );
            }

            $fromReviewStatus  = (string) $review->status;
            $fromArticleStatus = (string) $article->status;
            $newReviewStatus   = $decision === self::DECISION_ACCEPT ? self::STATUS_APPROVED : self::STATUS_RETURNED;

            // Lưu quyết định trên yêu cầu duyệt, giữ nguyên version_id để truy vết.
            // TODO: đồng bộ tên cột với migration knowledge_reviews.
            $review->forceFill([
                'status'     => $newReviewStatus,
                'decision'   => $decision,
                'comment'    => $comment,
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();

            // Cập nhật trạng thái bài hoặc chốt công bố phiên bản đã duyệt.
            if ($decision === self::DECISION_RETURN) {
                // Đưa bài về Nháp nhưng giữ nguyên bản đã công bố trước đó (nếu có).
                $article->forceFill([
                    'status' => self::ARTICLE_DRAFT,
                ])->save();
            } else {
                // TODO: đồng bộ chữ ký PublicationService::publish().
                $this->publicationService->publish($article, $review, $version, $actorId);
            }

            $article->refresh();

            // Ghi nhật ký thay đổi cho cả review và article để truy vết trước/sau.
            $this->writeAudit(
                scopeKey: $scopeKey,
                actorId: $actorId,
                event: $expectedEvent,
                subjectType: 'review',
                subjectId: (int) $review->getKey(),
                requestKey: $effectiveRequestKey,
                fromStatus: $fromReviewStatus,
                toStatus: $newReviewStatus,
                reason: $comment,
            );

            $this->writeAudit(
                scopeKey: $scopeKey,
                actorId: $actorId,
                event: $decision === self::DECISION_ACCEPT ? 'article.published' : 'article.returned',
                subjectType: 'article',
                subjectId: (int) $article->getKey(),
                requestKey: $effectiveRequestKey,
                fromStatus: $fromArticleStatus,
                toStatus: (string) $article->status,
                reason: $comment,
            );

            return $review->fresh();
        });
    }

    /**
     * Ghi một dòng audit vào bảng knowledge_audits.
     */
    private function writeAudit(
        string $scopeKey,
        int $actorId,
        string $event,
        string $subjectType,
        int $subjectId,
        string $requestKey,
        ?string $fromStatus,
        string $toStatus,
        ?string $reason,
    ): void {
        // TODO: chuyển sang gọi $this->auditWriter khi đồng bộ interface.
        DB::table('knowledge_audits')->insert([
            'scope_key'    => $scopeKey,
            'actor_id'     => $actorId,
            'event'        => $event,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'request_key'  => $requestKey,
            'from_status'  => $fromStatus,
            'to_status'    => $toStatus,
            'reason'       => $reason,
            'created_at'   => now(),
        ]);
    }
}