<?php

namespace App\Http\Requests\Admin;

use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Service;
use App\Domains\Catalog\ServiceVisibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Szolgáltatás létrehozása (POST) és módosítása (PATCH: csak a küldött mezők). Jogosult csak aktív munkatársi profil lehet.
 */
class ServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = $this->route('service');

        return $service instanceof Service
            ? $this->user()->can('update', $service)
            : $this->user()->can('create', Service::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];
        $service = $this->route('service');
        // A már jogosult, közben inaktivált munkatárs a listában maradhat; újként csak aktív választható.
        $assignedStaffIds = $service instanceof Service ? $service->staff()->pluck('staff.id')->all() : [];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'category_id' => [...$required, 'integer', 'exists:categories,id'],
            'duration_min' => [...$required, 'integer', 'min:1', 'max:1440'],
            'visibility' => [...$required, Rule::enum(ServiceVisibility::class)],
            'approval_mode' => [...$required, Rule::enum(ApprovalMode::class)],
            'staff_ids' => ['sometimes', 'array'],
            'staff_ids.*' => ['integer', 'distinct', Rule::exists('staff', 'id')->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $assignedStaffIds))],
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
        $duration = 'A hossz legalább 1 perc, egész számmal.';
        $staff = 'Csak aktív munkatárs választható.';

        return [
            'name.required' => 'Adjon meg nevet!',
            'category_id.required' => 'Válassza ki, melyik kategóriába tartozik!',
            'category_id.integer' => 'A választott kategória nem létezik.',
            'category_id.exists' => 'A választott kategória nem létezik.',
            'duration_min.required' => $duration,
            'duration_min.integer' => $duration,
            'duration_min.min' => $duration,
            'duration_min.max' => 'A hossz legfeljebb 1440 perc lehet.',
            'staff_ids.*.integer' => $staff,
            'staff_ids.*.distinct' => $staff,
            'staff_ids.*.exists' => $staff,
        ];
    }
}
