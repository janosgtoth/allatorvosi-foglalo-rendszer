<?php

use App\Domains\WaitingRoom\Ticket;

test('a PHP kód-ábécéje egyezik a TS CALL_CODE_ALPHABET-tel', function () {
    $source = file_get_contents(__DIR__.'/../../resources/js/pages/Gazdi/components/qr-code-input.tsx');
    preg_match("/export const CALL_CODE_ALPHABET = '([^']*)';/", $source, $match);

    expect($match[1] ?? null)->toBe(Ticket::CODE_ALPHABET);
});
