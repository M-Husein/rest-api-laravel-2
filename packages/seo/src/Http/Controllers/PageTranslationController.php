<?php
namespace Programmeria\Seo\Http\Controllers;

use Illuminate\Routing\Controller;
use Programmeria\Seo\Models\PageTranslation;
use Programmeria\Seo\Support\PageTranslationFileSync;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;

class PageTranslationController extends Controller{
  /**
   * Display a listing of page translations.
   */
  public function index(Request $request){
    $query = PageTranslation::query();

    // Optional filters
    if($request->has('name')){
      $query->where('name', $request->name);
    }
    if($request->has('lang')){
      $query->where('lang', $request->lang);
    }

    $translations = $query->paginate($request->query('perPage', 10));
    return jsonPaginated($translations);
  }

  /**
   * Store a newly created page translation.
   */
  public function store(Request $request){
    $validated = $request->validate([
      // Restricted charset: `name` maps to lang/custom/page/{lang}/{name}.json
      // (see PageTranslationFileSync) — no dots/slashes, no traversal.
      'name' => ['required','string','max:50','regex:/^[a-z0-9-]+$/'],
      'lang' => ['required','string','size:2',Rule::in(config('localizer.supported_locales', []))],
      'text' => 'required|array'
      // 'is_system' => 'sometimes|boolean'
    ]);

    // Check for duplicate name+lang
    $exists = PageTranslation::query()
      ->where('name', $validated['name'])
      ->where('lang', $validated['lang'])
      ->exists();

    if($exists){
      // "Translation for page name '{$validated['name']}' and language '{$validated['lang']}' already exists."
      return jsonError(__('Duplicate', ['name' => 'name & lang']), 409, errorCode: 'DUPLICATE_PAGE_TRANSLATION');
    }

    try {
      $translation = PageTranslation::create($validated);
      try {
        // Dual-write: the JSON file is the versionable source of truth, so a
        // page created via the Admin UI needs no manual re-seed afterwards.
        PageTranslationFileSync::sync($validated['lang'], $validated['name'], $translation->text);
      } catch (\Throwable $fileError){
        report($fileError);
        // Compensate: don't leave a DB row without its file.
        $translation->delete();
        return jsonError('Page translation could not be saved to file. Please retry.', 500, errorCode: 'PAGE_FILE_SYNC_FAILED');
      }
      return jsonSuccess($translation, '', 201);
    } catch (QueryException $e){
      // Get the underlying PDOException to access errorInfo
      /** @var \Throwable $e */ // This helps static analysis
      $pdoException = $e->getPrevious();
      // MySQL duplicate entry error code is 1062
      if($pdoException && $pdoException->errorInfo[1] == 1062){
        // 'Duplicate entry: name + lang already exists.' (database constraint)
        return jsonError(__('Duplicate', ['name' => 'name & lang']), 409, errorCode: 'DUPLICATE_PAGE_TRANSLATION');
      }
      throw $e;
    }
  }

  /**
   * Display the specified page translation.
   */
  public function show(int $id){
    $translation = PageTranslation::query()->find($id);
    if(!$translation){
      // 'Page translation not found'
      return jsonError(__('http-statuses.404'), 404);
    }
    return jsonSuccess($translation);
  }

  /**
   * Update the specified page translation.
   */
  public function update(Request $request, int $id){
    $translation = PageTranslation::query()->find($id);

    if(!$translation){
      // 'Page translation not found'
      return jsonError(__('http-statuses.404'), 404);
    }

    $validated = $request->validate([
      'name' => [
        'sometimes',
        'required',
        'string',
        'max:50',
        'regex:/^[a-z0-9-]+$/',
        Rule::unique('page_translations', 'name')->where(function($query) use ($request, $id, $translation){
          return $query->where('lang', $request->input('lang', $translation->lang))
                        ->where('id', '<>', $id);
        }),
      ],
      'lang' => [
        'sometimes',
        'required',
        'string',
        'size:2',
        Rule::in(config('localizer.supported_locales', [])),
        Rule::unique('page_translations', 'lang')->where(function($query) use ($request, $id, $translation){
          return $query->where('name', $request->input('name', $translation->name))
                        ->where('id', '<>', $id);
        }),
      ],
      'text' => 'sometimes|required|array'
      // 'is_system' => 'sometimes|boolean'
    ]);

    // Additional manual duplicate check if page name or lang changed
    $newPage = $validated['name'] ?? $translation->name;
    $newLang = $validated['lang'] ?? $translation->lang;

    if($newPage !== $translation->name || $newLang !== $translation->lang){
      $exists = PageTranslation::query()->where('name', $newPage)
        ->where('lang', $newLang)
        ->where('id', '<>', $id)
        ->exists();

      if($exists){
        // "Another translation with page '{$newPage}' and language '{$newLang}' already exists."
        return jsonError(__('Duplicate', ['name' => 'name & lang']), 409, errorCode: 'DUPLICATE_PAGE_TRANSLATION');
      }
    }

    $oldName = $translation->name;
    $oldLang = $translation->lang;
    $oldText = $translation->text;

    try {
      $translation->update($validated);
    } catch (QueryException $e){
      /** @var \Throwable $e */ // This helps static analysis
      $pdoException = $e->getPrevious();
      if($pdoException && $pdoException->errorInfo[1] == 1062){
        // 'Duplicate entry: name + lang already exists.'
        return jsonError(__('Duplicate', ['name' => 'name & lang']), 409, errorCode: 'DUPLICATE_PAGE_TRANSLATION');
      }
      throw $e;
    }

    // Dual-write the JSON file (same contract as store). On FS failure the
    // DB row already holds the new content — restore the previous file
    // content best-effort and report an explicit, retryable 500.
    $fresh = $translation->fresh();
    $renamed = $fresh->name !== $oldName || $fresh->lang !== $oldLang;
    try {
      PageTranslationFileSync::sync($fresh->lang, $fresh->name, $fresh->text);
      if($renamed){
        PageTranslationFileSync::forget($oldLang, $oldName);
      }
    } catch (\Throwable $fileError){
      report($fileError);
      try {
        PageTranslationFileSync::sync($oldLang, $oldName, is_array($oldText) ? $oldText : []);
        if($renamed){
          PageTranslationFileSync::forget($fresh->lang, $fresh->name);
        }
      } catch (\Throwable) {}
      return jsonError('Page updated in database, but the translation file could not be written. Please re-save.', 500, errorCode: 'PAGE_FILE_SYNC_FAILED');
    }
    return jsonSuccess($translation); // , 'Page translation updated successfully'
  }

  /**
   * Remove the specified page translation.
   */
  public function destroy(int $id){
    // $translation = PageTranslation::query()->find($id);
    // if(!$translation){
    //   return jsonError(__('http-statuses.404'), 404);
    // }

    // Prevent deletion of system translations (optional but recommended)
    // if($translation->is_system){
    //   return jsonError('System page translations cannot be deleted', 403);
    // }

    $translation = PageTranslation::query()->find($id);
    if(!$translation){
      return jsonError(__('http-statuses.404'), 404);
    }
    // Dual-write: file first (idempotent), then the row. Retrying a failed
    // delete stays safe on both sides.
    PageTranslationFileSync::forget($translation->lang, $translation->name);
    $translation->delete();
    return response()->noContent();
  }

  /**
   * Get translations for a specific page name and language (frontend endpoint).
   * This is separate from CRUD and doesn't require authentication.
   * Route: /locales/{lang}/page/{name}
   */
  public function getByPageLang(string $lang, string $name){
    $translation = PageTranslation::query()
      ->where('name', $name)
      ->where('lang', $lang)
      ->first();

    if(!$translation){
      // 'Translations not found for this page name and language'
      return jsonError(__('http-statuses.404'), 404);
    }
    return jsonSuccess($translation->text);
  }
}