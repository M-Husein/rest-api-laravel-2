<?php

use Illuminate\Support\Facades\Route;
use Programmeria\Seo\Http\Controllers\PageTranslationController;

Route::middleware('api')->prefix('api')->group(function () {
    Route::prefix('v1')->group(function () {
        Route::get('locales/{lang}/page/{name}', [PageTranslationController::class, 'getByPageLang']);
    });

    // Admin management (create/update/delete page translations).
    // Same protection pattern as admin/languages: auth + rbac.
    // Writes through to lang/custom/page/{lang}/{name}.json (see
    // PageTranslationFileSync), so no manual re-seed is ever needed.
    Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
        Route::prefix('admin')->group(function () {
            Route::apiResource('page-translations', PageTranslationController::class)
                // `{id}` matches the controller signatures show/update/destroy(int $id).
                ->parameters(['page-translations' => 'id'])
                ->middlewareFor('index', 'rbac:languages.view')
                ->middlewareFor('store', 'rbac:languages.manage')
                ->middlewareFor('show', 'rbac:languages.view')
                ->middlewareFor('update', 'rbac:languages.manage')
                ->middlewareFor('destroy', 'rbac:languages.manage');
        });
    });
});
