<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan,Log};

class ClearCacheController extends Controller{
  public function __invoke(Request $request){
    $validated = $request->validate([
      'types' => 'bail|required|array|min:1',
      'types.*' => 'in:cache,config,route,view,event,compiled'
    ]);

    $typeToCommand = [
      'cache' => 'cache:clear',
      'config' => 'config:clear',
      'route' => 'route:clear',
      'view' => 'view:clear',
      'event' => 'event:clear',
      'compiled' => 'clear-compiled'
    ];

    $cleared = [];
    foreach ($validated['types'] as $type) {
      $command = $typeToCommand[$type];
      $exitCode = Artisan::call($command);

      if ($exitCode === 0) {
        $cleared[] = $type;
      } else {
        // Log the failure for debugging, but continue processing other caches.
        Log::channel('maintenance')->warning("Failed to clear {$type} cache.", [
          'command' => $command,
          'exitCode' => $exitCode
        ]);
      }
    }

    if (empty($cleared)) {
      return jsonError('No caches were cleared due to errors.', 500, errorCode: 'CACHE_CLEAR_FAILED');
    }

    $user = $request->user();
    Log::channel('maintenance')->info('Cache cleared by '.($user->username ?? $user->name ?? ('user #'.$user->id)).'.', [
      'types' => implode(',', $cleared),
      'user_id' => $user->id,
      // 'email' => $user->email, // Option
      'ip' => $request->ip()
    ]);

    return jsonSuccess($cleared);
  }
}