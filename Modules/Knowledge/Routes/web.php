<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Knowledge\Http\Controllers\ArticleController;
use Modules\Knowledge\Http\Controllers\TopicController;

// Scanner lõi đã bọc web + module.active:Knowledge.
Route::middleware(['auth', 'can:access Knowledge'])
    ->prefix('modules/knowledge')
    ->name('modules.knowledge.')
    ->group(function (): void {
        Route::get('/', [ArticleController::class, 'index'])->name('index');
        Route::post('/topics', [TopicController::class, 'store'])->name('topics.store');
        Route::get('/articles/create', [ArticleController::class, 'create'])->name('articles.create');
        Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
        Route::get('/articles/{article}', [ArticleController::class, 'show'])
            ->whereNumber('article')->name('articles.show');
    });

ExampleRoutes::register('Knowledge', 'knowledge');
