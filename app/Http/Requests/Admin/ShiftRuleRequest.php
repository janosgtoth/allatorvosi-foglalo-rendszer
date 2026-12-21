<?php

namespace App\Http\Requests\Admin;

use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Új vagy módosított heti műszakszabály (Admin › Beosztás › Heti minta). A módosítás a régi szabály ($replaces)
 * törlése és az új felvétele egy lépésben (K7). A szövegek a felület validateShift() üzeneteivel egyeznek.
 */
class ShiftRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ScheduleBlock::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $time = ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]0$/'];

        return [
            'staff_id' => ['required', 'integer', Rule::exists('staff', 'id')->where('active', true)],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'parity' => ['required', Rule::enum(WeekParity::class)],
            'start_time' => $time,
            'end_time' => [...$time, 'after:start_time'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('valid_from'), 'after_or_equal:valid_from')],
            'replaces' => ['nullable', 'integer', Rule::exists('shift_rules', 'id')],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $date = 'Adja meg így: 2027-01-13.';
        $time = 'Tízperces lépésben adja meg, pl. 18:30.';

        return [
            'staff_id.required' => 'Válasszon munkatársat!',
            'staff_id.*' => 'Csak aktív munkatárs választható.',
            'weekday.*' => 'Válassza ki a hét napját!',
            'parity.*' => 'Válassza ki, melyik héten érvényes!',
            'start_time.*' => $time,
            'end_time.required' => $time,
            'end_time.string' => $time,
            'end_time.regex' => $time,
            'end_time.after' => 'A vége legyen későbbi a kezdeténél.',
            'valid_from.*' => $date,
            'valid_until.date_format' => $date,
            'valid_until.after_or_equal' => 'Az érvényesség vége nem lehet korábbi a kezdeténél.',
            'replaces.*' => 'A módosított műszak már nem létezik. Töltse be újra az oldalt.',
            'room_id.*' => 'Ez a rendelő már nem létezik. Töltse be újra az oldalt.',
        ];
    }

    /**
     * Ugyanannak a munkatársnak ugyanazon a napon nem lehet két egymást fedő szabálya; a „minden hét” mindkét paritást fedi.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // shortcut: a zárolás előtt ellenőriz, két admin egyidejű mentése átcsúszhat; ha többen szerkesztik, a ScheduleChange zárján belülre kell vinni.
            $other = $this->overlappingRule();

            if ($other !== null) {
                $time = substr($other->start_time, 0, 5).'–'.substr($other->end_time, 0, 5);
                $validator->errors()->add('start_time', "Ez a műszak átfedne egy meglévővel ({$time}, {$other->parity->label()}). Válasszon másik időt!");
            }
        }];
    }

    /**
     * A ScheduleChange::addShiftRule mezői.
     *
     * @return array<string, mixed>
     */
    public function ruleAttributes(): array
    {
        return $this->safe()->only(['staff_id', 'weekday', 'parity', 'start_time', 'end_time', 'valid_from', 'valid_until', 'room_id']);
    }

    public function replacedRule(): ?ShiftRule
    {
        return $this->filled('replaces') ? ShiftRule::find($this->integer('replaces')) : null;
    }

    /**
     * A lejárt szabály nem számít: az új érvényessége legkorábban ma kezdődik, ha nincs megadva.
     */
    private function overlappingRule(): ?ShiftRule
    {
        $parity = WeekParity::from($this->input('parity'));
        $from = $this->input('valid_from') ?? CarbonImmutable::now(config('clinic.timezone'))->toDateString();
        $until = $this->input('valid_until');

        return ShiftRule::query()
            ->where('staff_id', $this->integer('staff_id'))
            ->where('weekday', $this->integer('weekday'))
            ->when($this->filled('replaces'), fn ($query) => $query->whereKeyNot($this->integer('replaces')))
            ->when($parity !== WeekParity::Every, fn ($query) => $query->whereIn('parity', [WeekParity::Every, $parity]))
            ->where('start_time', '<', $this->input('end_time'))
            ->where('end_time', '>', $this->input('start_time'))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where(fn ($query) => $query->whereNull('valid_from')->orWhere('valid_from', '<=', $until)))
            ->orderBy('start_time')
            ->first();
    }
}
