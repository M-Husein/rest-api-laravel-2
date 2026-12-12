<?php
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\{Paginator,LengthAwarePaginator};

/**
 * Response contract (see docs/Changes_to_REST_API_Response.md):
 *
 * Success: { "data": ..., "message"?: string, "meta"?: {...}, "links"?: {...} }
 *   - `message` is omitted when empty.
 *   - Bodyless success (delete/logout) uses 204 via response()->noContent().
 * Error:   { "error": { "code": string, "message": string, "details"?: [...] } }
 *   - `code` is a stable machine-readable string; `message` is human text.
 *   - `details` is a list of { "field": string|null, "message": string }.
 *
 * Naming: meta/links keys are camelCase (perPage, totalPages, nextCursor,
 * hasMore). Resource/model fields keep snake_case as in the database.
 */
if(!function_exists('jsonSuccess')){
  /**
   * Return success JSON response: { data, message? }
   */
  function jsonSuccess(
    mixed $data = null,
    string $message = '',
    int $code = 200,
    ?array $headers = [],
    ?bool $unescaped = true
  ):JsonResponse{
    $response = ['data' => $data];
    if($message !== ''){
      $response['message'] = $message;
    }
    return response()->json(
      $response,
      $code,
      $headers,
      $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0
    );
  }
}

if(!function_exists('apiErrorCode')){
  /**
   * Default machine-readable error code for an HTTP status.
   */
  function apiErrorCode(int $status):string{
    return match($status){
      400 => 'BAD_REQUEST',
      401 => 'UNAUTHENTICATED',
      403 => 'FORBIDDEN',
      404 => 'NOT_FOUND',
      405 => 'METHOD_NOT_ALLOWED',
      409 => 'CONFLICT',
      422 => 'VALIDATION_ERROR',
      429 => 'TOO_MANY_REQUESTS',
      500 => 'INTERNAL_SERVER_ERROR',
      default => 'HTTP_'.$status
    };
  }
}

if(!function_exists('apiErrorDetails')){
  /**
   * Normalize $errors into details list: [{field, message}, ...].
   *
   * Accepts Laravel validation errors (['age' => ['msg1', 'msg2']]) or an
   * already-normalized list. Debug payloads (with an 'exception' key) are
   * passed through untouched — only used behind app.debug in the handler.
   */
  function apiErrorDetails(mixed $errors):?array{
    if($errors === null){
      return null;
    }
    if(is_array($errors) && isset($errors['exception'])){
      return $errors;
    }
    if(is_string($errors)){
      return [['field' => null, 'message' => $errors]];
    }
    if(!is_array($errors)){
      return null;
    }
    if(array_is_list($errors)){
      // Assume already normalized [{field, message}, ...]
      return $errors;
    }
    $details = [];
    foreach($errors as $field => $messages){
      foreach(is_array($messages) ? $messages : [$messages] as $message){
        $details[] = ['field' => $field, 'message' => (string) $message];
      }
    }
    return $details;
  }
}

if(!function_exists('jsonError')){
  /**
   * Return error JSON response: { error: { code, message, details? } }
   *
   * @param string $errorCode Stable machine-readable code; derived from
   *                          the HTTP status when not given.
   */
  function jsonError(
    string $message = '',
    int $code = 400,
    mixed $errors = null,
    ?array $headers = [],
    ?bool $unescaped = true,
    ?string $errorCode = null
  ):JsonResponse{
    $error = [
      'code' => $errorCode ?? apiErrorCode($code),
      'message' => $message
    ];
    $details = apiErrorDetails($errors);
    if($details !== null){
      $error['details'] = $details;
    }
    return response()->json(
      ['error' => $error],
      $code,
      $headers,
      $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0
    );
  }
}

if(!function_exists('jsonPaginated')){
  /**
   * Return offset/page-based paginated response:
   * { data, meta: {page, perPage, total, totalPages}, links: {next, prev} }
   */
  function jsonPaginated(
    $paginator,
    string $message = '',
    int $code = 200,
    ?array $headers = [],
    ?bool $unescaped = true,
    mixed $data = null
  ):JsonResponse{
    // $data override: pass Resource-resolved items
    // (e.g. UserResource::collection($paginator->getCollection())->resolve($request))
    // while meta/links are still built from the paginator.
    $response = [
      'data' => $data ?? $paginator->items(),
      'meta' => [
        'page' => $paginator->currentPage(),
        'perPage' => $paginator->perPage(),
        'total' => $paginator instanceof LengthAwarePaginator ? $paginator->total() : null,
        'totalPages' => $paginator instanceof LengthAwarePaginator ? $paginator->lastPage() : null
      ],
      'links' => [
        'next' => $paginator->nextPageUrl(),
        'prev' => $paginator->previousPageUrl()
      ]
    ];
    if($message !== ''){
      $response['message'] = $message;
    }
    return response()->json(
      $response,
      $code,
      $headers,
      $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0
    );
  }
}

if(!function_exists('jsonLazy')){
  /**
   * Return lazy-loading (infinite scroll) response:
   * { data, meta: {nextCursor, hasMore, perPage} } for cursor pagination,
   * { data, meta: {hasMore, perPage} } for simple pagination.
   */
  function jsonLazy(
    $items,
    string $message = '',
    int $code = 200,
    ?array $headers = [],
    ?bool $unescaped = true,
    mixed $data = null
  ):JsonResponse{
    // $data override: pass Resource-resolved items while meta is still
    // built from the paginator.
    $meta = [];
    $resolved = $data;

    // CursorPaginator must be checked first: it also implements Paginator.
    if($items instanceof CursorPaginator){
      $resolved ??= $items->items();
      $meta = [
        'nextCursor' => $items->nextCursor()?->encode(),
        'hasMore' => $items->hasMorePages(),
        'perPage' => $items->perPage()
      ];
    }
    elseif($items instanceof Paginator){
      $resolved ??= $items->items();
      $meta = [
        'hasMore' => $items->hasMorePages(),
        'perPage' => $items->perPage(),
      ];
      if($items instanceof LengthAwarePaginator){
        $meta['total'] = $items->total();
      }
    }
    elseif($items instanceof Collection){
      $resolved ??= $items->values();
    }else{
      $resolved ??= $items;
    }

    $response = ['data' => $resolved, 'meta' => $meta];
    if($message !== ''){
      $response['message'] = $message;
    }
    return response()->json(
      $response,
      $code,
      $headers,
      $unescaped ? JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES : 0
    );
  }
}
