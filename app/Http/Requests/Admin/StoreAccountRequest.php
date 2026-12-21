<?php

namespace App\Http\Requests\Admin;

use App\Concerns\ProfileValidationRules;
use App\Domains\Staff\StaffRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Új munkatársi fiók (Admin › Fiókok). A foglalható profil külön, opcionális adat.
 */
class StoreAccountRequest extends FormRequest
{
    use ProfileValidationRules;

    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules(),
            'role' => ['required', Rule::enum(StaffRole::class)],
            'bookable' => ['boolean'],
            'display_name' => ['required_if_accepted:bookable', 'nullable', 'string', 'max:255'],
            'default_room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'display_name.required_if_accepted' => 'Adja meg, milyen néven jelenjen meg a naptárban!',
            'default_room_id.*' => 'Ez a rendelő már nem létezik. Töltse be újra az oldalt.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
