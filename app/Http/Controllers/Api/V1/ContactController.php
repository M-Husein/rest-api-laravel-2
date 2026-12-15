<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Support\QueryBuilder;
use App\Models\Contact;

class ContactController extends Controller{
  public function index(Request $request){
    $same = ['label','value','type','icon','sort'];
    $same2 = ['id',...$same,'created_at','updated_at'];
    $query = QueryBuilder::for(Contact::query())
      ->search($same)
      ->filter($same2)
      ->sort($same2)
      ->select($same2);

    return match($request->query('mode','table')){
      'all' => jsonSuccess($query->get()),
      'lazy' => jsonLazy($query->simplePaginate()),
      default => jsonPaginated($query->paginate())
    };
  }

  public function store(Request $request){
    $validated = $this->validateContact($request);

    $contact = Contact::create($validated);

    return jsonSuccess($contact, '', 201);
  }

  public function show(Contact $contact){
    return jsonSuccess($contact);
  }

  public function update(Request $request, Contact $contact){
    $validated = $this->validateContact($request, $contact);

    $contact->update($validated);

    return jsonSuccess($contact->fresh());
  }

  public function destroy(Contact $contact){
    $contact->delete();
    return response()->noContent();
  }

  /**
   * Strict validation: base rules + conditional value/icon checks by type.
   *
   * - type=email  → value must be a valid email
   * - type=phone  → value must be a valid phone (digits 7-15, allows + spasi - ( ) .)
   * - type=link   → value must be a valid http(s) URL
   * - type=social → value must be a valid http(s) URL or @handle/username
   * - icon       → URL http(s) or path without spaces
   */
  private function validateContact(Request $request, ?Contact $contact = null): array{
    $isUpdate = $contact !== null;

    $rules = [
      'label' => [$isUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
      'value' => [$isUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:2000'],
      'type' => ['nullable', 'string', 'in:email,phone,link,social', 'max:50'],
      'icon' => ['nullable', 'string', 'max:2048'],
      'sort' => ['sometimes', 'integer', 'min:0', 'max:999999'],
    ];

    $validator = Validator::make($request->all(), $rules);

    $validator->after(function($validator) use ($request, $contact, $isUpdate){
      $data = $validator->validated();

      // Effective type/value: for update, fall back to existing model when absent.
      $type = array_key_exists('type', $data)
        ? $this->nullify($data['type'])
        : ($isUpdate ? $contact->type : null);
      $value = array_key_exists('value', $data)
        ? trim((string) $data['value'])
        : ($isUpdate ? (string) $contact->value : '');
      $icon = array_key_exists('icon', $data)
        ? $this->nullify($data['icon'])
        : ($isUpdate ? $contact->icon : null);

      if($type !== null && $value !== ''){
        $msg = match($type){
          'email' => self::isEmail($value) ? null : 'Value must be a valid email address for type email.',
          'phone' => self::isPhone($value) ? null : 'Value must be a valid phone number (7-15 digits, may contain + - ( ) . space).',
          'link' => self::isHttpUrl($value) ? null : 'Value must be a valid http(s) URL for type link.',
          'social' => self::isSocial($value) ? null : 'Value must be a valid http(s) URL or @handle for type social.',
          default => null,
        };
        if($msg !== null){
          $validator->errors()->add('value', $msg);
        }
      }

      if($icon !== null && $icon !== ''){
        if(!self::isIcon($icon)){
          $validator->errors()->add('icon', 'Icon must be a valid http(s) URL or a path without spaces.');
        }
      }
    });

    $validated = $validator->validate();

    // Normalize: trim + '' → null for nullable fields, default sort 0 on create.
    if(isset($validated['label'])){
      $validated['label'] = trim((string) $validated['label']);
    }
    if(isset($validated['value'])){
      $validated['value'] = trim((string) $validated['value']);
    }
    if(array_key_exists('type', $validated)){
      $validated['type'] = $this->nullify($validated['type']);
    }
    if(array_key_exists('icon', $validated)){
      $validated['icon'] = $this->nullify($validated['icon']);
    }
    if(!$isUpdate && !array_key_exists('sort', $validated)){
      $validated['sort'] = 0;
    }

    return $validated;
  }

  private function nullify(mixed $v): ?string{
    if($v === null) return null;
    $s = trim((string) $v);
    return $s === '' ? null : $s;
  }

  private static function isEmail(string $v): bool{
    return filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
  }

  private static function isPhone(string $v): bool{
    if(!preg_match('/^[+]?[0-9][0-9\s\-().]{5,30}$/', $v)){
      return false;
    }
    $digits = preg_replace('/\D/', '', $v) ?? '';
    $len = strlen($digits);
    return $len >= 7 && $len <= 15;
  }

  private static function isHttpUrl(string $v): bool{
    if(!preg_match('/^https?:\/\//i', $v)){
      return false;
    }
    return filter_var($v, FILTER_VALIDATE_URL) !== false;
  }

  private static function isSocial(string $v): bool{
    if(self::isHttpUrl($v)){
      return true;
    }
    // @handle or username (letters, numbers, dot, underscore, dash)
    return preg_match('/^@?[A-Za-z0-9._-]{2,50}$/', $v) === 1;
  }

  private static function isIcon(string $v): bool{
    if(str_contains($v, '://')){
      return self::isHttpUrl($v);
    }
    // Relative/absolute path or filename — no spaces allowed.
    return preg_match('/^[A-Za-z0-9_\-.\/]+$/', $v) === 1;
  }
}
