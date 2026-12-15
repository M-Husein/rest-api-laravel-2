<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use App\Support\QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserController extends Controller{
  /**
   * Display a paginated listing of users.
   *
   * Supports:
   * - Pagination
   * - Global search (q)
   * - Column filtering (filter[field])
   * - Sorting (sort)
   *
   * Example:
   * GET /users?page=1&perPage=10
   * GET /users?q=admin
   * GET /users?filter[name]=admin
   * GET /users?sort=-created_at
   *
   * @return Illuminate\Http\JsonResponse
   */
  public function index(Request $request){
    $same = ['name','email','username'];
    $same2 = [...$same,'created_at'];
    $query = QueryBuilder::for(User::query())
      ->search($same)
      ->filter($same2)
      ->sort($same2)
      ->select([
        ...$same2,
        'email_verified_at',
        'pending_email'
      ])
      // Global computed-field contract: guarantees has_password subselect,
      // pending_email column and roles relation regardless of `?select=`.
      ->withRequired(UserResource::class);

    $mode = $request->query('mode','table');
    if($mode === 'all'){
      return jsonSuccess(
        UserResource::collection($query->get())->resolve($request)
      );
    }
    if($mode === 'lazy'){
      $paginator = $query->simplePaginate();
      return jsonLazy(
        $paginator,
        data: UserResource::collection($paginator->getCollection())->resolve($request)
      );
    }
    $paginator = $query->paginate();
    return jsonPaginated(
      $paginator,
      data: UserResource::collection($paginator->getCollection())->resolve($request)
    );
  }

  /**
   * Store a newly created user.
   *
   * @param Request $request
   * @return Illuminate\Http\JsonResponse
   */
  public function store(Request $request){
    $data = $request->validate([
      'name' => [
        'required',
        'string',
        'max:150'
      ],
      'email' => [
        'required',
        'email',
        'max:255',
        'unique:users,email'
      ],
      'username' => [
        'nullable',
        'string',
        'max:32',
        'unique:users,username'
      ],
      'password' => [
        'required',
        'string',
        'min:6'
      ],
      'email_verified_at' => [
        'nullable',
        'date'
      ],
      'role' => [
        'required',
        'string',
        Rule::in([User::ROLE_ADMIN, User::ROLE_MEMBER])
      ]
    ]);

    $actor = $request->user();

    // Role guards are skipped when RBAC is disabled (preset "none"):
    // role assignment is then free, mirroring the open route middleware.
    $enforceRoleGuards = RbacPreset::current() !== RbacPreset::NONE;

    // Only the system account may grant the Admin role.
    abort_if(
      $enforceRoleGuards
        && $data['role'] === User::ROLE_ADMIN
        && !$this->isSystemUser($actor),
      403,
      'Only SuperAdmin can assign the Admin role.'
    );

    // Only users with the Admin role may pre-verify an email on create.
    abort_if(
      $enforceRoleGuards
        && !empty($data['email_verified_at'])
        && !$actor->hasRole(User::ROLE_ADMIN),
      403,
      'Only Admin can set email verification.'
    );

    $user = User::create([
      'name' => $data['name'],
      'email' => mb_strtolower($data['email']),
      'username' => $data['username'] ?? null,
      'email_verified_at' => $data['email_verified_at'] ?? null,
      'password' => Hash::make($data['password'])
    ]);
    $user->assignRole(Role::findOrCreate($data['role'], 'web'));
    $user->loadMissing('roles');

    return jsonSuccess((new UserResource($user))->resolve($request), '', 201);
  }

  /**
   * Display the specified user.
   *
   * @param string $user
   * @return Illuminate\Http\JsonResponse
   */
  public function show(Request $request, string $user){
    $q = User::query()
      ->with('roles')
      ->where(
        is_numeric($user) || Str::isUuid($user) ? 'id' : 'username',
        $user
      )->firstOrFail();

    return jsonSuccess((new UserResource($q))->resolve($request));

    // $user = User::findOrFail($id);
    // return jsonSuccess($user);
  }

  /**
   * Update the specified user.
   *
   * Password is optional.
   * If provided, the password will be updated.
   *
   * @param Request $request
   * @param string $id
   * @return Illuminate\Http\JsonResponse
   */
  public function update(
    Request $request,
    string $id
  ){
    $user = User::findOrFail($id);

    $data = $request->validate([
      'name' => [
        'required',
        'string',
        'max:150'
      ],
      'email' => [
        'required',
        'email',
        'max:255',
        Rule::unique('users','email')->ignore($user->id)
      ],
      'username' => [
        'nullable',
        'string',
        'max:32',
        Rule::unique('users','username')->ignore($user->id)
      ],
      'password' => [
        'nullable',
        'string',
        'min:6'
      ],
      'email_verified_at' => [
        'nullable',
        'date'
      ],
      'role' => [
        'required',
        'string',
        Rule::in([User::ROLE_ADMIN, User::ROLE_MEMBER])
      ]
    ]);

    $actor = $request->user();
    $currentRole = $user->getRoleAttribute();

    // Role guards are skipped when RBAC is disabled (preset "none").
    $enforceRoleGuards = RbacPreset::current() !== RbacPreset::NONE;

    if($data['role'] !== $currentRole){
      if($enforceRoleGuards){
        // Nobody — not even SuperAdmin — may change their own role.
        abort_if(
          $user->is($actor),
          403,
          'You cannot change your own role.'
        );

        // Only the system account may grant or revoke the Admin role.
        abort_if(
          ($currentRole === User::ROLE_ADMIN || $data['role'] === User::ROLE_ADMIN)
            && !$this->isSystemUser($actor),
          403,
          'Only SuperAdmin can change the role of an Admin user.'
        );

        // Never demote the last remaining Admin.
        if($currentRole === User::ROLE_ADMIN && $data['role'] !== User::ROLE_ADMIN){
          $otherAdmins = User::role(User::ROLE_ADMIN)
            ->whereKeyNot($user->getKey())
            ->exists();

          abort_unless(
            $otherAdmins,
            403,
            'Cannot demote the last Admin user.'
          );
        }
      }

      $user->syncRoles([Role::findOrCreate($data['role'], 'web')]);
      app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Email verification is immutable once set: any change to an existing
    // timestamp is rejected in every preset. The block only runs when the
    // key is present, so older clients that omit it are unaffected.
    if(array_key_exists('email_verified_at', $data)){
      $currentVerified = $user->email_verified_at;
      $incomingVerified = $data['email_verified_at'];

      if($currentVerified !== null && $this->verifiedAtDiffers($currentVerified, $incomingVerified)){
        abort(403, 'Email verification cannot be changed once set.');
      }

      // Only users with the Admin role may set verification on an unverified email.
      if($currentVerified === null && !empty($incomingVerified)){
        abort_if(
          $enforceRoleGuards && !$actor->hasRole(User::ROLE_ADMIN),
          403,
          'Only Admin can set email verification.'
        );

        $user->email_verified_at = $incomingVerified;
      }
    }

    $user->name = $data['name'];
    $user->email = mb_strtolower($data['email']);
    $user->username = $data['username'] ?? null;

    if(!empty($data['password'])){
      $user->password = bcrypt(
        $data['password']
      );
    }

    $user->save();
    $user->loadMissing('roles');

    return jsonSuccess((new UserResource($user))->resolve($request));
  }

  /**
   * Whether the given user is the system account.
   *
   * Mirrors the frontend `isUserSystem()` check: role Admin
   * with the reserved SuperAdmin username.
   */
  private function isSystemUser(User $user): bool{
    return $user->hasRole(User::ROLE_ADMIN) && $user->username === 'SuperAdmin';
  }

  /**
   * Whether an incoming `email_verified_at` value differs from the stored one.
   * Clearing the value counts as a change. The `date` validation rule runs
   * first, so the incoming value is parseable here.
   */
  private function verifiedAtDiffers($current, $incoming): bool{
    if($incoming === null || $incoming === ''){
      return true;
    }

    return Carbon::parse($incoming)->ne($current);
  }

  /**
   * Soft delete the specified user.
   *
   * @param string $id
   * @return Illuminate\Http\JsonResponse
   */
  public function destroy(string $id){
    $user = User::findOrFail($id);
    $user->delete();
    return response()->noContent();
  }

  /**
   * Soft delete multiple users.
   *
   * Expected payload:
   * {
   *   "ids": [1,2,3]
   * }
   *
   * @param Request $request
   * @return Illuminate\Http\JsonResponse
   */
  public function destroyMany(Request $request){
    $ids = $request->validate([
      'ids' => ['required','array','min:1'],
      'ids.*' => ['integer']
    ]);

    abort_if(
      in_array($request->user()->id, $ids['ids'], true),
      403,
      'You cannot delete your own account.'
    );

    User::whereIn('id', $ids['ids'])->delete();

    return response()->noContent();
  }
}