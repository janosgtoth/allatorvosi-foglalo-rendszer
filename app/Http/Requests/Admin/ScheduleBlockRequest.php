<?php

namespace App\Http\Requests\Admin;

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Új beosztási bejegyzés vagy sáv (Admin › Beosztás). A szövegek a felület validate() üzeneteivel egyeznek
 * (resources/js/pages/Admin/Schedule.tsx). A belső sáv célja „category:<id>” vagy „service:<id>” kulcs.
 */
class ScheduleBlockRequest extends FormRequest
{
    /** Egész napos bejegyzések: első és utolsó nap, időpont nélkül. */
    public const ALL_DAY_KINDS = [ScheduleBlockKind::Leave, ScheduleBlockKind::Closure];

    /** Munkatárshoz kötött bejegyzések. */
    public const STAFF_ONLY_KINDS = [
        ScheduleBlockKind::Leave, ScheduleBlockKind::ShiftOverride, ScheduleBlockKind::OnlineWindow, ScheduleBlockKind::InternalWindow,
    ];

    /** Csak a teljes rendelőre vonatkozó bejegyzések. */
    public const CLINIC_ONLY_KINDS = [ScheduleBlockKind::Closure, ScheduleBlockKind::OpeningOverride];

    public const RECURRING_KINDS = [ScheduleBlockKind::Break, ScheduleBlockKind::OnlineWindow, ScheduleBlockKind::InternalWindow];

    public const TARGET_MESSAGE = 'Válassza ki, mi foglalható ebbe a sávba!';

    public function authorize(): bool
    {
        return $this->user()->can('create', ScheduleBlock::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $kind = $this->kind();
        $allDay = in_array($kind, self::ALL_DAY_KINDS, true);
        $time = ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]0$/'];

        return [
            'kind' => ['required', Rule::enum(ScheduleBlockKind::class)],
            'staff_id' => [
                Rule::requiredIf(in_array($kind, self::STAFF_ONLY_KINDS, true)),
                Rule::prohibitedIf(in_array($kind, self::CLINIC_ONLY_KINDS, true)),
                'nullable', 'integer', Rule::exists('staff', 'id')->where('active', true),
            ],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => $allDay ? ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'] : ['nullable'],
            'start_time' => $allDay ? ['nullable'] : $time,
            'end_time' => $allDay ? ['nullable'] : [...$time, 'after:start_time'],
            'recurring' => ['sometimes', 'boolean', function (string $attribute, mixed $value, Closure $fail) use ($kind): void {
                if ($value && ! in_array($kind, self::RECURRING_KINDS, true)) {
                    $fail('Ismétlődés csak szünetnél és sávnál lehet.');
                }
            }],
            'target' => $kind === ScheduleBlockKind::InternalWindow
                ? ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->targetColumns() === null) {
                        $fail(self::TARGET_MESSAGE);
                    }
                }]
                : ['nullable'],
            'note' => ['nullable', 'string', 'max:500'],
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
            'kind.*' => 'Válassza ki a bejegyzés típusát!',
            'staff_id.required' => 'Ehhez válasszon munkatársat!',
            'staff_id.prohibited' => 'A zárás és az eltérő nyitvatartás csak a teljes rendelőre vonatkozhat.',
            'staff_id.integer' => 'Csak aktív munkatárs választható.',
            'staff_id.exists' => 'Csak aktív munkatárs választható.',
            'starts_on.*' => $date,
            'ends_on.required' => $date,
            'ends_on.date_format' => $date,
            'ends_on.after_or_equal' => 'Az utolsó nap nem lehet korábbi az elsőnél.',
            'start_time.*' => $time,
            'end_time.required' => $time,
            'end_time.string' => $time,
            'end_time.regex' => $time,
            'end_time.after' => 'A vége legyen későbbi a kezdeténél.',
            'target.*' => self::TARGET_MESSAGE,
        ];
    }

    /**
     * Kétértelmű átfedő speciális sáv (K8): ugyanannál a munkatársnál két belső sáv semmilyen formában nem fedheti egymást.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->kind() !== ScheduleBlockKind::InternalWindow) {
                return;
            }

            // shortcut: a zárolás előtt ellenőriz, két admin egyidejű mentése átcsúszhat; ha többen szerkesztik, a ScheduleChange zárján belülre kell vinni.
            $other = $this->overlappingInternalWindow();

            if ($other !== null) {
                $validator->errors()->add('start_time', "Ez a speciális sáv átfedne egy másikkal ({$this->describe($other)}). Válasszon másik időt!");
            }
        }];
    }

    /**
     * A ScheduleChange::addBlock mezői (published_at nélkül).
     *
     * @return array<string, mixed>
     */
    public function blockAttributes(): array
    {
        $kind = $this->kind();
        $allDay = in_array($kind, self::ALL_DAY_KINDS, true);

        return [
            'kind' => $kind,
            'staff_id' => in_array($kind, self::CLINIC_ONLY_KINDS, true) || $this->input('staff_id') === null ? null : $this->integer('staff_id'),
            'starts_on' => $this->input('starts_on'),
            'ends_on' => $allDay ? $this->input('ends_on') : $this->input('starts_on'),
            'start_time' => $allDay ? null : $this->input('start_time'),
            'end_time' => $allDay ? null : $this->input('end_time'),
            'recurring' => $this->boolean('recurring'),
            'note' => $this->input('note'),
            ...($this->targetColumns() ?? ['target_category_id' => null, 'target_service_id' => null]),
        ];
    }

    private function kind(): ?ScheduleBlockKind
    {
        return ScheduleBlockKind::tryFrom((string) $this->input('kind'));
    }

    /**
     * A belső sáv célja: aktív kategória vagy nem archivált szolgáltatás; null, ha nincs ilyen.
     *
     * @return array{target_category_id: int|null, target_service_id: int|null}|null
     */
    private function targetColumns(): ?array
    {
        if ($this->kind() !== ScheduleBlockKind::InternalWindow
            || ! preg_match('/^(category|service):(\d+)$/', (string) $this->input('target'), $match)) {
            return null;
        }

        $id = (int) $match[2];
        $exists = $match[1] === 'category'
            ? Category::whereKey($id)->where('active', true)->exists()
            : Service::whereKey($id)->whereNull('archived_at')->exists();

        return $exists ? [
            'target_category_id' => $match[1] === 'category' ? $id : null,
            'target_service_id' => $match[1] === 'service' ? $id : null,
        ] : null;
    }

    /**
     * Ugyanannak a munkatársnak egy másik, időben átfedő belső sávja (tervezet vagy közzétett) egy közös napon.
     * Az ismétlődő sáv a starts_on hét napján él, a recurring_until napig; az új sáv ismétlődése vég nélküli.
     */
    private function overlappingInternalWindow(): ?ScheduleBlock
    {
        $day = CarbonImmutable::parse($this->input('starts_on'));
        $recurring = $this->boolean('recurring');

        return ScheduleBlock::query()
            ->where('kind', ScheduleBlockKind::InternalWindow)
            ->where('staff_id', $this->integer('staff_id'))
            ->where('start_time', '<', $this->input('end_time'))
            ->where('end_time', '>', $this->input('start_time'))
            ->orderBy('starts_on')
            ->get()
            ->first(function (ScheduleBlock $other) use ($day, $recurring): bool {
                if (! $other->recurring && ! $recurring) {
                    return $other->starts_on->isSameDay($day);
                }

                if ($other->starts_on->isoWeekday() !== $day->isoWeekday()) {
                    return false;
                }

                $otherEndsAfterStart = $other->recurring_until === null || $other->recurring_until->gte($day);

                return match (true) {
                    $other->recurring && ! $recurring => $other->starts_on->lte($day) && $otherEndsAfterStart,
                    ! $other->recurring => $other->starts_on->gte($day),
                    default => $otherEndsAfterStart,
                };
            });
    }

    /** Például „szerda 17:00–18:00, hetente” vagy „január 13. 17:30–18:30”. */
    private function describe(ScheduleBlock $block): string
    {
        $time = substr((string) $block->start_time, 0, 5).'–'.substr((string) $block->end_time, 0, 5);

        return $block->recurring
            ? "{$block->starts_on->isoFormat('dddd')} {$time}, hetente"
            : "{$block->starts_on->isoFormat('MMMM D.')} {$time}";
    }
}
