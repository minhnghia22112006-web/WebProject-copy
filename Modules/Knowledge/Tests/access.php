<?php
// docker compose --profile mysql exec -T app php Modules/Knowledge/Tests/access.php

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['cache.default' => 'array', 'permission.cache.store' => 'array']);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Knowledge\Database\Seeders\KnowledgePermissionSeeder;
use Modules\Knowledge\Policies\ArticlePolicy;
use Modules\Knowledge\Policies\TopicPolicy;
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

    $make = fn (string $email) => User::firstOrCreate(
        ['email' => $email],
        ['name' => 'Test', 'password' => 'local-test-only-123'],
    );
    $author = $make('e.author@erp.test');
    $reader = $make('e.reader@erp.test');
    $author->givePermissionTo('access Knowledge', 'knowledge.topics.create', 'knowledge.articles.create');
    $reader->givePermissionTo('access Knowledge');

    $topics = app(TopicPolicy::class);
    $articles = app(ArticlePolicy::class);

    check($topics->create($author, null), 'tác giả tạo được chủ đề');
    check($articles->create($author, null), 'tác giả soạn được bài');
    check(! $topics->create($reader, null), 'người đọc không tạo được chủ đề');
    check(! $articles->create($reader, null), 'người đọc không soạn được bài');

    $author->revokePermissionTo('knowledge.articles.create');
    check(! $articles->create($author, null), 'thu hồi quyền có hiệu lực');
} finally {
    DB::rollBack();
}
