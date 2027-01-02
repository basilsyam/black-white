<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassificationGroup;
use App\Services\ClassificationService;
use App\Support\RequestSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassificationController extends Controller
{
    public function __construct(private ClassificationService $classifications) {}

    public function index()
    {
        Gate::authorize('catalog.manage_classifications');
        $groups = RequestSchema::hasTable('classification_groups')
            ? ClassificationGroup::with('values.children')->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return view('catalog.admin.classifications.index', compact('groups'));
    }

    public function storeGroup(Request $request)
    {
        Gate::authorize('catalog.manage_classifications');
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'name_he' => ['nullable', 'string', 'max:120'],
            'aliases' => ['nullable', 'string', 'max:500'],
        ]);
        $aliases = array_filter(array_map('trim', explode(',', (string) ($data['aliases'] ?? ''))));
        $group = $this->classifications->createGroup([
            'name_en' => $data['name_en'],
            'name_ar' => $data['name_ar'] ?? '',
            'name_he' => $data['name_he'] ?? '',
            'aliases' => $aliases,
        ]);

        return $request->expectsJson()
            ? response()->json(['group' => $group], 201)
            : redirect()->route('admin.classifications.index')->with('notice', __('catalog.saved'));
    }

    public function storeValue(Request $request, ClassificationGroup $group)
    {
        Gate::authorize('catalog.manage_classifications');
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'name_he' => ['nullable', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:classification_values,id'],
            'aliases' => ['nullable', 'string', 'max:500'],
        ]);
        $aliases = array_filter(array_map('trim', explode(',', (string) ($data['aliases'] ?? ''))));
        $value = $this->classifications->createValue($group, [
            'name_en' => $data['name_en'],
            'name_ar' => $data['name_ar'] ?? '',
            'name_he' => $data['name_he'] ?? '',
            'parent_id' => $data['parent_id'] ?? null,
            'aliases' => $aliases,
        ]);

        return $request->expectsJson()
            ? response()->json(['value' => $value], 201)
            : redirect()->route('admin.classifications.index')->with('notice', __('catalog.saved'));
    }
}
