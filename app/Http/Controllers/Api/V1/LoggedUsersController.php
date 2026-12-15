<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\QueryBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @tags Logged Users
 *
 * Admin management of currently/recently logged-in users.
 * Audit table `login_histories` is READ-ONLY here (never deleted).
 * Kickout works by deleting SPA sessions and/or Sanctum tokens.
 */
class LoggedUsersController extends Controller{
  /**
   * List users with login presence (table pagination).
   *
   * Source: users having at least one login history, Sanctum token,
   * or database session. Enriched with last login info + active counts.
   */
  public function index(Request $request){
    $query = QueryBuilder::for(
      User::query()->where(function($q){
        $q->whereExists(function($sq){
          $sq->select(DB::raw(1))->from('login_histories')
            ->whereColumn('login_histories.user_id', 'users.id');
        })->orWhereExists(function($sq){
          $sq->select(DB::raw(1))->from('personal_access_tokens')
            ->where('personal_access_tokens.tokenable_type', User::class)
            ->whereColumn('personal_access_tokens.tokenable_id', 'users.id');
        })->orWhereExists(function($sq){
          $sq->select(DB::raw(1))->from('sessions')
            ->whereColumn('sessions.user_id', 'users.id');
        });
      })
    )
      ->search(['name', 'email', 'username'])
      ->filter(['id'])
      ->sort(['id', 'name', 'created_at']);

    $mode = $request->query('mode', 'table');

    $enrich = function($users){
      $ids = collect($users)->pluck('id')->all();
      if(empty($ids)){
        return [];
      }

      $latestByUser = LoginHistory::whereIn('user_id', $ids)
        ->orderByDesc('id')
        ->get()
        ->unique('user_id')
        ->keyBy('user_id');

      $loginCounts = LoginHistory::whereIn('user_id', $ids)
        ->selectRaw('user_id, COUNT(*) as cnt')
        ->groupBy('user_id')
        ->pluck('cnt', 'user_id');

      $tokenCounts = PersonalAccessToken::where('tokenable_type', User::class)
        ->whereIn('tokenable_id', $ids)
        ->where(function($q){
          $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        })
        ->selectRaw('tokenable_id, COUNT(*) as cnt')
        ->groupBy('tokenable_id')
        ->pluck('cnt', 'tokenable_id');

      $sessionCounts = DB::table('sessions')
        ->whereIn('user_id', $ids)
        ->selectRaw('user_id, COUNT(*) as cnt')
        ->groupBy('user_id')
        ->pluck('cnt', 'user_id');

      return collect($users)->map(function($user) use (
        $latestByUser, $loginCounts, $tokenCounts, $sessionCounts
      ){
        $arr = $user instanceof User ? $user->toArray() : (array) $user;
        $uid = $arr['id'];
        $latest = $latestByUser->get($uid);
        $tokens = (int) ($tokenCounts->get($uid, 0));
        $sessions = (int) ($sessionCounts->get($uid, 0));

        $arr['last_login_at'] = $latest?->created_at;
        $arr['last_ip'] = $latest?->ip_address;
        $arr['login_count'] = (int) ($loginCounts->get($uid, 0));
        $arr['active_tokens_count'] = $tokens;
        $arr['active_sessions_count'] = $sessions;
        $arr['is_online'] = $tokens > 0 || $sessions > 0;
        return $arr;
      })->all();
    };

    return match($mode){
      'all' => jsonSuccess($enrich($query->get())),
      'lazy' => (function() use ($query, $enrich){
        $paginator = $query->cursorPaginate();
        return jsonLazy($paginator, data: $enrich($paginator->items()));
      })(),
      default => (function() use ($query, $enrich){
        $paginator = $query->paginate();
        return jsonPaginated($paginator, data: $enrich($paginator->items()));
      })(),
    };
  }

  /**
   * Detail one user: profile + active tokens + active sessions + recent login history.
   */
  public function show(Request $request, string $id){
    $user = User::findOrFail($id);

    $tokens = $user->tokens()
      ->orderByDesc('last_used_at')
      ->get()
      ->map(fn($token) => [
        'id' => $token->id,
        'name' => $token->name,
        'last_used_at' => $token->last_used_at,
        'expires_at' => $token->expires_at,
        'created_at' => $token->created_at,
      ]);

    $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
    $sessions = DB::table('sessions')
      ->where('user_id', $user->id)
      ->orderByDesc('last_activity')
      ->get()
      ->map(fn($sess) => [
        'id' => $sess->id,
        'ip_address' => $sess->ip_address,
        'user_agent' => $sess->user_agent,
        'uad' => $sess->uad ? json_decode($sess->uad, true) : null,
        'last_active' => Carbon::createFromTimestamp($sess->last_activity)->diffForHumans(),
        'is_current' => $sess->id === $currentSessionId,
      ]);

    $history = LoginHistory::where('user_id', $user->id)
      ->orderByDesc('id')
      ->limit(50)
      ->get();

    return jsonSuccess([
      'user' => $user,
      'tokens' => $tokens,
      'sessions' => $sessions,
      'history' => $history,
    ]);
  }

  /**
   * Revoke one mobile/API token of a user (kick 1 device).
   */
  public function destroyToken(Request $request, string $id, int $tokenId){
    $user = User::findOrFail($id);
    $this->guardNotSelf($request, $user);

    $deleted = $user->tokens()->where('id', $tokenId)->delete();
    if(!$deleted){
      return jsonError('Token not found for this user.', 404, errorCode: 'TOKEN_NOT_FOUND');
    }
    return response()->noContent();
  }

  /**
   * Kick one SPA/web session of a user.
   */
  public function destroySession(Request $request, string $id, string $sessionId){
    $user = User::findOrFail($id);
    $this->guardNotSelf($request, $user);

    $deleted = DB::table('sessions')
      ->where('user_id', $user->id)
      ->where('id', $sessionId)
      ->delete();
    if(!$deleted){
      return jsonError('Session not found for this user.', 404, errorCode: 'SESSION_NOT_FOUND');
    }
    return response()->noContent();
  }

  /**
   * Kickout total: revoke ALL tokens + delete ALL sessions of a user.
   *
   * Expected payload: { "user_id": 123 }
   */
  public function revoke(Request $request){
    $validated = $request->validate([
      'user_id' => 'bail|required|exists:users,id',
    ]);

    $user = User::findOrFail($validated['user_id']);
    $this->guardNotSelf($request, $user);

    $revokedTokens = $user->tokens()->delete();
    $revokedSessions = DB::table('sessions')->where('user_id', $user->id)->delete();

    return jsonSuccess(
      ['revoked_tokens' => $revokedTokens, 'revoked_sessions' => $revokedSessions],
      "User {$user->name} has been logged out from all devices."
    );
  }

  /**
   * Admins cannot kick/revoke their own session via this endpoint.
   * Use personal /logout/all + /tokens/all instead.
   */
  protected function guardNotSelf(Request $request, User $target): void{
    if((int) $target->id === (int) $request->user()->id){
      abort(response()->json(
        ['error' => [
          'code' => 'FORBIDDEN',
          'message' => 'You cannot revoke your own sessions via this endpoint. Use personal logout instead.',
        ]],
        403
      ));
    }
  }
}
