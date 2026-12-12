<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions,Middleware};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Spatie\Permission\Middleware\{RoleMiddleware,PermissionMiddleware,RoleOrPermissionMiddleware};
use NielsNumbers\LaravelLocalizer\Middleware\{SetLocale,RedirectLocale};
use App\Http\Middleware\{EnsureRbac,SecurityHeaders,SecureApiHeaders};

return Application::configure(basePath:dirname(__DIR__))
  ->withRouting(
    web:__DIR__.'/../routes/web.php',
    api:__DIR__.'/../routes/api.php',
    commands:__DIR__.'/../routes/console.php',
    health:'/up'
  )
  ->withCommands()
  ->withMiddleware(function(Middleware $middleware){
    $middleware->statefulApi();// Enable stateful API for Sanctum SPA cookie auth
    $middleware->preventRequestForgery(except: ['api/*']);// Exclude API routes from CSRF verification

    // The UI package owns the web auth shell. Without it (api/multilingual
    // presets) there are no guest/auth web routes to redirect to.
    $hasUi = class_exists(\Programmeria\Ui\UiServiceProvider::class);
    $hasSeo = class_exists(\Programmeria\Seo\SeoServiceProvider::class);

    if($hasUi){
      $middleware->redirectUsersTo($hasSeo ? '/' : '/app');// After login: public home, or the admin shell when there is no site
      $middleware->redirectGuestsTo('/login');
    }

    $middleware->web(remove: [SubstituteBindings::class]);
    $middleware->web(append: [
      SecurityHeaders::class,
      SetLocale::class,
      RedirectLocale::class,
      SubstituteBindings::class,
      \RzlZone\BladeMinify\Middleware\RzlBladeOutputMinifier::class
    ]);
    $middleware->api(append: [SecureApiHeaders::class]);
    $middleware->alias([
      'role' => RoleMiddleware::class,
      'permission' => PermissionMiddleware::class,
      'role_or_permission' => RoleOrPermissionMiddleware::class,
      'rbac' => EnsureRbac::class
    ]);
  })
  ->withExceptions(function(Exceptions $exceptions){
    // API routes always return JSON errors, never redirects
    $exceptions->shouldRenderJsonWhen(
      fn(Request $request) => $request->is('api/*') || $request->expectsJson()
    );

    // Custom API exception handler — contract: { error: { code, message, details? } }
    // `code` is derived from the HTTP status (apiErrorCode in helpers.php).
    $exceptions->render(function(Throwable $e, Request $request){
      if($request->expectsJson() || $request->is('api/*')){
        $statusCode = 500;
        $msgKey = 'error.unspecific';
        $errors = null;

        if($e instanceof ValidationException){
          $statusCode = 422;
          $msgKey = 'validation.failed';
          $errors = $e->errors();
        }
        elseif($e instanceof NotFoundHttpException || $e instanceof ModelNotFoundException){
          $statusCode = 404;
          $msgKey = 'error.404';
        }
        elseif($e instanceof AuthenticationException){
          $statusCode = 401;
          $msgKey = 'auth.failed';
        }
        elseif($e instanceof AuthorizationException){
          $statusCode = 403;
          $msgKey = 'error.403';
        }
        elseif($e instanceof ThrottleRequestsException){
          $statusCode = 429;// Rate Limit
          $msgKey = "error.429";
        }
        elseif($e instanceof HttpException){
          $statusCode = $e->getStatusCode();
          $msgKey = "error.{$statusCode}";
        }

        $message = __($msgKey);
        if($message === $msgKey){
          // Fall back to the localized HTTP status text (lang/*/http-statuses.php)
          $statusText = __("http-statuses.{$statusCode}");
          $message = $statusText !== "http-statuses.{$statusCode}"
            ? $statusText
            : ($statusCode >= 500 ? 'Server error occurred' : 'An error occurred');
        }
        // Preserve explicit messages from abort($status, '...') calls
        if($e instanceof HttpException && $e->getMessage() !== ''){
          $message = $e->getMessage();
        }
        if(config('app.debug') && $statusCode >= 500){
          $errors = [
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTrace()
          ];
        }
        return jsonError($message, $statusCode, $errors);
      }
      return null;
    });
  })
  ->create();