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
      ]
    ]);

    $user = User::create([
      'name' => $data['name'],
      'email' => mb_strtolower($data['email']),
      'username' => $data['username'] ?? null,
      'password' => Hash::make($data['password'])
    ]);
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
      ]
    ]);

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