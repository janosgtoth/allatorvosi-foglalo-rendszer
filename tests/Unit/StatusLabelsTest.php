<?php

use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\WeekParity;

/**
 * Az éles kódban is használt PHP-feliratok (toast, validációs hiba) egyezzenek a felület közös
 * feliratforrásával (resources/js/lib/labels.ts). A többi enum felirata csak a TS-ben él.
 *
 * @return array<string, string>
 */
function tsLabels(string $constant): array
{
    $source = file_get_contents(__DIR__.'/../../resources/js/lib/labels.ts');
    preg_match('/export const '.$constant.'[^=]*= \{(.*?)\n\};/s', $source, $block);
    preg_match_all("/^\s+'?(\w+)'?: '([^']*)',/m", $block[1], $pairs, PREG_SET_ORDER);

    return array_column($pairs, 2, 1);
}

test('a PHP-enumok feliratai egyeznek a TS-feliratokkal', function (string $enum, string $constant) {
    $php = collect($enum::cases())
        ->mapWithKeys(fn (BackedEnum $case) => [$case->value => $case->label()])
        ->all();

    expect($php)->toBe(tsLabels($constant));
})->with([
    'beosztási bejegyzés típusa' => [ScheduleBlockKind::class, 'SCHEDULE_BLOCK_LABELS'],
    'hétparitás' => [WeekParity::class, 'WEEK_PARITY_LABELS'],
]);
