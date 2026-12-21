<?php

namespace App\Http\Requests\Admin;

use App\Domains\Catalog\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Kategória vagy almenü létrehozása (POST) és módosítása (PATCH: csak a küldött mezők). A körkörös szülőt a modell tiltja.
 */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category
            ? $this->user()->can('update', $category)
            : $this->user()->can('create', Category::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * A szövegek a felület validateDraft üzeneteivel egyeznek (resources/js/pages/Admin/service-tree.ts).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Adjon meg nevet!',
            'parent_id.integer' => 'A választott kategória nem létezik.',
            'parent_id.exists' => 'A választott kategória nem létezik.',
        ];
    }
}
