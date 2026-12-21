<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Schedule\ClinicHours;
use App\Domains\Schedule\ClinicSettings;
use Carbon\CarbonImmutable;

/**
 * A kódkiadás állapota (KioskState) a sorszámkiadónak és a QR-kódkérésnek. A „Zárva” a rendelő
 * nyitvatartásából jön, és erősebb a kézi szünetnél (K8); a szünet a visszakapcsolásig marad.
 */
class KioskStatus
{
    public const DEFAULT_MESSAGE = 'A kódkiadás most szünetel.';

    public function __construct(private ClinicHours $hours) {}

    /**
     * @return array{kind: 'ready'}|array{kind: 'paused', message: string}|array{kind: 'closed', nextOpeningAt: string|null}
     */
    public function current(CarbonImmutable $now): array
    {
        if (! $this->hours->isOpenAt($now)) {
            return [
                'kind' => 'closed',
                'nextOpeningAt' => $this->hours->nextOpeningAfter($now)?->setTimezone(config('clinic.timezone'))->toIso8601String(),
            ];
        }

        $settings = self::settings();

        return $settings['issuingPaused'] ? ['kind' => 'paused', 'message' => $settings['pausedMessage']] : ['kind' => 'ready'];
    }

    /**
     * A tárolt kézi szünet (KioskSettings) az Admin › Eszközök oldalnak és a várólista kapcsolójának.
     *
     * @return array{issuingPaused: bool, pausedMessage: string}
     */
    public static function settings(): array
    {
        $settings = ClinicSettings::current();

        return [
            'issuingPaused' => $settings->kiosk_issuing_paused,
            'pausedMessage' => $settings->kiosk_paused_message ?: self::DEFAULT_MESSAGE,
        ];
    }
}
