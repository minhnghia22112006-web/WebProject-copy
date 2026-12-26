<?php
// Chỉ cho local. Chạy: docker compose --profile mysql exec -T app php Modules/Knowledge/Tests/demo_accounts.php

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! $app->environment('local')) {
    exit("Chỉ chạy trên local.\n");
}

use App\Models\User;
use Modules\Knowledge\Database\Seeders\KnowledgePermissionSeeder;
use Spatie\Permission\Models\Permission;

(new KnowledgePermissionSeeder)->run();
Permission::firstOrCreate(['name' => 'access Knowledge', 'guard_name' => 'web']);

$accounts = [
    'tacgia@erp.test' => ['access Knowledge', 'knowledge.topics.create', 'knowledge.articles.create'],
    'nguoidoc@erp.test' => ['access Knowledge'],
];

foreach ($accounts as $email => $permissions) {
    $user = User::updateOrCreate(['email' => $email], ['name' => $email, 'password' => 'Demo-local-12345']);
    $user->syncPermissions($permissions);
    echo "Đã tạo $email\n";
}
