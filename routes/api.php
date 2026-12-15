<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\{
  AccessController,
  AuthController,
  AuthSpaController,
  AuthTokenController,
  SessionController,
  RegisterController,
  TokenController,
  TranslationController,
  SocialAuthController,
  UserController,
  ArticleController,
  ContactController,
  LoginHistoriesController,
  LoggedUsersController,
  ClearCacheController
};

Route::prefix('v1')->group(function(){
  Route::get('locales/{lang}/common', [TranslationController::class, 'getCommon']);
  Route::get('articles', [ArticleController::class, 'index']);
  Route::get('contacts', [ContactController::class, 'index']);

  // Public OAuth endpoints
  // $providerPattern = implode('|', array_keys(
  //   array_filter(
  //     config('services', []),
  //     fn($c) => is_array($c) && ($c['type'] ?? null) === 'auth'
  //   )
  // ));

  // SPA — get redirect URL
  // ✅ Redirect must be accessible by both guests AND authenticated users
  Route::post('auth/{provider}/redirect', [SocialAuthController::class, 'redirect']);
    // ->middleware('throttle:oauth');

  // Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect']);
    // ->where('provider', $providerPattern);

  // Mobile — send native SDK token, get Sanctum token back
  Route::post('auth/{provider}/mobile', [SocialAuthController::class, 'mobileCallback'])
    ->middleware(['throttle:login', 'throttle:oauth']);
    // ->where('provider', $providerPattern);

  Route::middleware('guest:sanctum')->group(function(){
    // SPA Auth (cookie / session based)
    Route::post('login', [AuthSpaController::class, 'login']);// ->middleware('throttle:login');

    Route::post('login/mobile', [AuthTokenController::class, 'login'])->middleware('throttle:login');

    // SPA & Mobile
    Route::post('register', RegisterController::class)->middleware('throttle:register');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:sensitive');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:sensitive');
  });

  Route::middleware('auth:sanctum')->group(function(){
    Route::get('me', [AuthController::class, 'me']);
    Route::put('me', [AuthController::class, 'updateUser']);

    Route::get('me/access', [AccessController::class, 'show']);
    Route::post('me/access/check', [AccessController::class, 'check']);

    // Set Password — for social-registered users with no password
    Route::post('me/password', [AuthController::class, 'setPassword']);

    Route::put('me/change-password', [AuthController::class, 'changePassword']);
    Route::post('me/avatar', [AuthController::class, 'updateAvatar']);
      // ->middleware('throttle:upload');
    Route::delete('me/avatar', [AuthController::class, 'deleteAvatar']);

    // Route::post('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    //   ->middleware('signed')
    //   ->name('verification.verify');
    Route::post('email/resend', [AuthController::class, 'resendVerification'])
      ->name('verification.resend')
      ->middleware('throttle:sensitive');
    
    Route::get('me/email/verify/{token}', [AuthController::class, 'verifyPendingEmail']);
    Route::delete('me/email/pending', [AuthController::class, 'cancelPendingEmail']);

    Route::post('logout', [AuthSpaController::class, 'logout']);
    Route::post('logout/all', [AuthSpaController::class, 'logoutAll']);
    Route::post('logout/mobile', [AuthTokenController::class, 'logout']);

    Route::get('auth/providers', [SocialAuthController::class, 'linkedProviders']);

    // Link / unlink provider (auth required, password re-verified)
    // auth/{provider}/link | auth/link/{provider}
    Route::post('auth/{provider}/link-redirect', [SocialAuthController::class, 'linkRedirect'])
      ->middleware('throttle:sensitive');
      // ->where('provider', $providerPattern);
    Route::post('auth/{provider}/link', [SocialAuthController::class, 'link'])
      ->middleware('throttle:sensitive');
      // ->where('provider', $providerPattern);
    Route::delete('auth/providers/{provider}', [SocialAuthController::class, 'unlink'])
      ->middleware('throttle:sensitive');
      // ->where('provider', $providerPattern);

    Route::prefix('admin')->group(function(){
      Route::apiResource('contacts', ContactController::class)
        ->middlewareFor('index', 'rbac:contacts.view,viewAny,App\Models\Contact')
        ->middlewareFor('store', 'rbac:contacts.create,create,App\Models\Contact')
        ->middlewareFor('show', 'rbac:contacts.view,view,App\Models\Contact')
        ->middlewareFor('update', 'rbac:contacts.update,update,App\Models\Contact')
        ->middlewareFor('destroy', 'rbac:contacts.delete,delete,App\Models\Contact');
    });

    Route::delete('users/delete', [UserController::class, 'destroyMany'])
      ->middleware('rbac:users.delete,deleteAny,App\Models\User');
    Route::apiResource('users', UserController::class)
      ->middlewareFor('index', 'rbac:users.view,viewAny,App\Models\User')
      ->middlewareFor('store', 'rbac:users.create,create,App\Models\User')
      ->middlewareFor('show', 'rbac:users.view,view,App\Models\User')
      ->middlewareFor('update', 'rbac:users.update,update,App\Models\User')
      ->middlewareFor('destroy', 'rbac:users.delete,delete,App\Models\User');

    // login_histories
    // 1. Frontend Telemetry (Ad-blocker evasion - strictly POST)
    Route::post('setup', [LoginHistoriesController::class, 'store']);

    // 2. Admin Dashboard Management (Strictly GET and DELETE)
    Route::delete('login-histories/delete', [LoginHistoriesController::class, 'destroyMany'])
      ->middleware('rbac:login_histories.delete,deleteAny,App\Models\LoginHistory');
    Route::apiResource('login-histories', LoginHistoriesController::class)
      ->except(['store','update'])
      ->middlewareFor('index', 'rbac:login_histories.view,viewAny,App\Models\LoginHistory')
      ->middlewareFor('show', 'rbac:login_histories.view_own,view,App\Models\LoginHistory')
      ->middlewareFor('destroy', 'rbac:login_histories.delete,delete,App\Models\LoginHistory');

    Route::post('clear-cache', ClearCacheController::class)
      ->middleware('rbac:cache.clear');

    // Admin: logged-in users management (audit table login_histories is read-only;
    // kickout works by deleting SPA sessions and/or Sanctum tokens only).
    Route::get('logged-users', [LoggedUsersController::class, 'index'])
      ->middleware('rbac:login_histories.view');
    Route::get('logged-users/{id}', [LoggedUsersController::class, 'show'])
      ->middleware('rbac:login_histories.view');
    Route::delete('logged-users/{id}/tokens/{tokenId}', [LoggedUsersController::class, 'destroyToken'])
      ->middleware('rbac:users.delete');
    Route::delete('logged-users/{id}/sessions/{sessionId}', [LoggedUsersController::class, 'destroySession'])
      ->middleware('rbac:users.delete');
    Route::post('logged-users/revoke', [LoggedUsersController::class, 'revoke'])
      ->middleware('rbac:users.delete');
  });

  // Session Management (SPA — web devices)
  Route::prefix('sessions')->name('sessions.')->middleware('auth:sanctum')->group(function(){
    Route::get('', [SessionController::class, 'index'])->name('index');
    Route::delete('current', [SessionController::class, 'destroyCurrent'])->name('destroy.current');
    Route::delete('others', [SessionController::class, 'destroyOthers'])->name('destroy.others');
    Route::delete('all', [SessionController::class, 'destroyAll'])->name('destroy.all');
    Route::delete('{sessionId}', [SessionController::class, 'destroy'])->name('destroy');
  });

  // Token Management (Mobile devices)
  Route::prefix('tokens')->name('tokens.')->middleware('auth:sanctum')->group(function(){
    Route::get('', [TokenController::class, 'index'])->name('index');
    Route::delete('current', [TokenController::class, 'destroyCurrent'])->name('destroy.current');
    Route::delete('all', [TokenController::class, 'destroyAll'])->name('destroy.all');
    Route::delete('{tokenId}', [TokenController::class, 'destroy'])->name('destroy');
  });

  // // Your app's protected API endpoints (add your own routes below)
  // Route::middleware('auth:sanctum')->group(function(){
  //   // Example: Route::apiResource('posts', PostController::class);
  // });
});