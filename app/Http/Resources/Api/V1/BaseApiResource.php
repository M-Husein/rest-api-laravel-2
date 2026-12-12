<?php
namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base class for all API resources.
 *
 * Global contract for computed/custom fields (see docs/Changes_to_REST_API_Response.md):
 *
 * A computed field MUST declare everything it needs to be resolved, so the
 * query layer can guarantee it regardless of the frontend `?select=` param:
 *
 * - `requiredColumns()`    real columns that must always be selected
 *                          (e.g. `pending_email` for a display column).
 * - `requiredSelectSubs()` `[alias => sqlExpression]` computed at DB level
 *                          (e.g. `has_password => password IS NOT NULL`).
 *                          Preferred over selecting sensitive columns: the
 *                          hash never enters PHP memory and can never leak
 *                          through `$hidden` mistakes.
 * - `requiredRelations()`  relations that must always be eager loaded
 *                          (e.g. `roles`), read via `whenLoaded()` to avoid N+1.
 *
 * Controllers apply the contract with:
 *
 *   QueryBuilder::for(User::query())->...->withRequired(UserResource::class)
 *
 * `?select=` from the frontend may only narrow *display* columns; required
 * columns/subs/relations are always merged back in `QueryBuilder`.
 */
abstract class BaseApiResource extends JsonResource{
  /**
   * Real columns always selected, even when `?select=` narrows the query.
   *
   * @return list<string>
   */
  public static function requiredColumns(): array{
    return [];
  }

  /**
   * DB-level computed columns, `[alias => sqlExpression]`.
   * Added as `selectSub`, so they survive `?select=` narrowing too.
   *
   * @return array<string,string>
   */
  public static function requiredSelectSubs(): array{
    return [];
  }

  /**
   * Relations always eager loaded, even when `?select=` narrows the query.
   *
   * @return list<string>
   */
  public static function requiredRelations(): array{
    return [];
  }
}
