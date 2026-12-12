<?php
namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;

/**
 * User API resource (list + detail).
 *
 * Reference implementation of the global computed-field pattern:
 * - `hasPassword` is resolved from the `has_password` selectSub declared
 *   below — the password hash is NEVER selected into PHP memory on list
 *   queries and can never leak through `$hidden` mistakes.
 * - `pending_email` is a real display column the users table needs, so it
 *   is declared required and always selected even under `?select=` narrowing.
 * - `role` is read from the eager-loaded `roles` relation (`whenLoaded`
 *   semantics) to avoid N+1 on paginated lists.
 *
 * Detail paths (show/store/update) load the full model, so extra attributes
 * (phone, avatar, country, city, bio, ...) are included only when the
 * underlying query actually loaded them.
 */
class UserResource extends BaseApiResource{
  public static function requiredColumns(): array{
    return ['pending_email'];
  }

  public static function requiredSelectSubs(): array{
    return [
      // Portable across MySQL / PgSQL / SQLite.
      'has_password' => 'CASE WHEN password IS NOT NULL THEN 1 ELSE 0 END',
    ];
  }

  public static function requiredRelations(): array{
    return ['roles'];
  }

  /**
   * Resolve hasPassword without needing the password hash.
   * Falls back to the raw attribute on detail paths where the full
   * model is loaded without the selectSub.
   *
   * NOTE: must read getAttributes() directly, NOT getAttribute().
   * Eloquent maps the `has_password` key to the legacy
   * getHasPasswordAttribute() mutator (StudlyCase collision), which reads
   * the unselected `password` column and would always return false.
   */
  protected function resolveHasPassword(): bool{
    $raw = $this->resource->getAttributes();
    if(array_key_exists('has_password', $raw)){
      return (bool) $raw['has_password'];
    }
    return !empty($this->resource->getAttribute('password'));
  }

  /**
   * Resolve role from the eager-loaded relation; falls back to the model
   * accessor on detail paths (single row, one lazy load at most).
   */
  protected function resolveRole(): ?string{
    if($this->relationLoaded('roles')){
      return $this->roles->first()?->name;
    }
    return $this->resource->getRoleAttribute();
  }

  public function toArray(Request $request): array{
    $data = [
      'id' => $this->getAttribute('id'),
      'name' => $this->getAttribute('name'),
      'email' => $this->getAttribute('email'),
      'username' => $this->getAttribute('username'),
      'pending_email' => $this->getAttribute('pending_email'),
      'created_at' => $this->getAttribute('created_at'),
      'email_verified_at' => $this->getAttribute('email_verified_at'),
      'role' => $this->resolveRole(),
      'hasPassword' => $this->resolveHasPassword(),
    ];

    // Extra detail fields: only when the underlying query loaded them
    // (detail paths select *, list paths don't).
    foreach([
      'phone',
      'avatar',
      'country',
      'city',
      'bio',
      'phone_verified_at',
      'updated_at',
    ] as $extra){
      if(array_key_exists($extra, $this->resource->getAttributes())){
        $data[$extra] = $this->getAttribute($extra);
      }
    }

    return $data;
  }
}
