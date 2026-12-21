<?php

use App\Domains\WaitingRoom\ArrivalQrCode;

test('az ajtómatrica QR-kódja HTML-be illeszthető SVG, amely a megadott címtől függ', function () {
    $svg = ArrivalQrCode::svg('http://127.0.0.1:8080/erkezes');

    expect($svg)
        ->toStartWith('<svg ')
        ->toEndWith('</svg>')
        ->toContain('viewBox="0 0 512 512"')
        ->not->toContain('<?xml')
        ->and(ArrivalQrCode::svg('http://127.0.0.1:8080/erkezes'))->toBe($svg)
        ->and(ArrivalQrCode::svg('https://pelda.test/erkezes'))->not->toBe($svg);
});
