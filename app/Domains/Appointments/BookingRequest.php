<?php

namespace App\Domains\Appointments;

use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Egy foglalási kérés a BookAppointment műveletnek.
 */
readonly class BookingRequest
{
    /**
     * @param  array<string, mixed>  $details  a BookingDetails::rules snake_case kulcsai
     * @param  int|null  $expectedDurationMin  amit a gazdi az összesítőn látott (MUSZAKI-TERV 3.8); személyzetnél null
     * @param  ApprovalMode|null  $expectedApprovalMode  amit a gazdi az összesítőn látott; személyzetnél null
     * @param  int|null  $durationMin  egyéni hossz a napi nézet naptárából (08), csak a személyzeti csatornán; null: a szolgáltatás hossza
     */
    public function __construct(
        public Service $service,
        public Staff $staff,
        public CarbonImmutable $startsAt,
        public array $details,
        public Channel $channel,
        public string $requestKey,
        public ?User $actor = null,
        public ?int $expectedDurationMin = null,
        public ?ApprovalMode $expectedApprovalMode = null,
        public ?int $durationMin = null,
    ) {}
}
