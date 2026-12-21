<?php

namespace App\Http\Requests\Admin;

use App\Domains\Staff\StaffRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Fiók módosítása, inaktiválása. Az admin a saját fiókját nem zárhatja ki (ne maradjon admin nélkül a rendelő).
 */
class UpdateAccountRequest extends StoreAccountRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->account());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isSelf = $this->account()->is($this->user());

        return [
            ...parent::rules(),
            'email' => $this->emailRules($this->account()->id),
            'active' => ['required', 'boolean', ...($isSelf ? ['accepted'] : [])],
            'role' => ['required', Rule::enum(StaffRole::class), ...($isSelf ? [Rule::in([StaffRole::Admin->value])] : [])],
            // Csak olyan vizittípus, amelyet a munkatárs végez (service_staff).
            'default_service_id' => ['nullable', 'integer', Rule::exists('service_staff', 'service_id')
                ->where('staff_id', $this->account()->staff->id ?? 0)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'active.accepted' => 'Saját fiókját nem inaktiválhatja.',
            'role.in' => 'Saját admin szerepkörét nem veheti el.',
            'default_service_id.exists' => 'Ezt a vizittípust a munkatárs nem végzi.',
        ];
    }

    private function account(): User
    {
        /** @var User */
        return $this->route('user');
    }
}
