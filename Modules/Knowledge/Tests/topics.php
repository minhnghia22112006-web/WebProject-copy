<?php
// docker compose --profile mysql exec -T app php Modules/Knowledge/Tests/topics.php

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['cache.default' => 'array', 'permission.cache.store' => 'array']);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Knowledge\Database\Seeders\KnowledgePermissionSeeder;
use Modules\Knowledge\Services\TopicService;
use Spatie\Permission\Models\Permission;

function check(bool $ok, string $label): void
{
    if (! $ok) throw new RuntimeException('FAIL: '.$label);
    echo "OK: $label\n";
}

DB::beginTransaction();
try {
    (new KnowledgePermissionSeeder)->run();
    Permission::firstOrCreate(['name' => 'access Knowledge', 'guard_name' => 'web']);
    $author = User::firstOrCreate(
        ['email' => 'e.author@erp.test'],
        ['name' => 'Test', 'password' => 'local-test-only-123'],
    );
    $author->givePermissionTo('access Knowledge', 'knowledge.topics.create', 'knowledge.articles.create');

    $service = app(TopicService::class);
    $data = ['name' => 'Hành chính', 'parent_id' => null, 'idempotency_key' => (string) Str::uuid()];
    $root = $service->create($author, $data);
    check($service->create($author, $data)->id === $root->id, 'gửi lặp không nhân đôi');

    $child = $service->create($author, [
        'name' => 'Thẻ nhân viên', 'parent_id' => $root->id, 'idempotency_key' => (string) Str::uuid(),
    ]);
    check((int) $child->parent_id === (int) $root->id, 'tạo được chủ đề con');
    check(collect($service->writable($author))->contains('id', $child->id), 'chủ đề có trong danh sách');

    try {
        $service->create($author, ['name' => 'Khác'] + $data);
        check(false, 'khóa trùng khác dữ liệu phải bị chặn');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        check($e->getStatusCode() === 409, 'khóa trùng khác dữ liệu trả 409');
    }
} finally {
    DB::rollBack();
}
