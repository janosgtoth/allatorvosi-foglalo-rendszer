<?php

use App\Mail\BookingCancelled;
use App\Mail\BookingConfirmed;
use App\Mail\BookingMailData;
use App\Mail\BookingRequestExpired;
use App\Mail\BookingRequestReceived;
use App\Mail\BookingRequestRejected;
use App\Mail\BookingRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;

/** Kitalált foglalás; az időpont UTC-ben érkezik (14:30Z = 15:30 budapesti téli idő). */
function bookingMailData(): BookingMailData
{
    return new BookingMailData('Minta Márta', 'Bodri', 'Kontroll', CarbonImmutable::parse('2027-01-13 14:30:00', 'UTC'), 30, 'dr. Minta Anna');
}

const ARRIVAL_URL = 'https://example.test/erkezes/demo-alairt-link';

it('magyar tárgysorral és budapesti idővel renderel', function (Mailable $mail, string $subject) {
    $mail->assertHasSubject($subject)
        ->assertSeeInHtml('2027. január 13., szerda 15:30–16:00')
        ->assertSeeInText('2027. január 13., szerda 15:30–16:00')
        ->assertSeeInHtml('dr. Minta Anna')
        ->assertSeeInText('+36 1 234 5678');
})->with([
    'átvételi értesítés' => [fn () => new BookingRequestReceived(bookingMailData()), 'Kérelmét megkaptuk: 2027. január 13., szerda 15:30'],
    'visszaigazolás' => [fn () => new BookingConfirmed(bookingMailData(), 'K7M4', ARRIVAL_URL), 'Visszaigazolt időpont: 2027. január 13., szerda 15:30'],
    'elutasítás' => [fn () => new BookingRequestRejected(bookingMailData()), 'Elutasított kérelem: 2027. január 13., szerda 15:30'],
    'lejárt kérelem' => [fn () => new BookingRequestExpired(bookingMailData()), 'Lejárt kérelem: 2027. január 13., szerda 15:30'],
    'lemondás' => [fn () => new BookingCancelled(bookingMailData()), 'Lemondott időpont: 2027. január 13., szerda 15:30'],
    'átfoglalás' => [fn () => new BookingRescheduled(bookingMailData(), CarbonImmutable::parse('2027-01-12 09:00:00', 'UTC'), 'M3W7', ARRIVAL_URL), 'Új időpont: 2027. január 13., szerda 15:30'],
]);

it('az átvételi értesítésben nincs behívókód és érkezési link', function () {
    $mail = new BookingRequestReceived(bookingMailData());

    $mail->assertDontSeeInHtml('Megérkeztem')
        ->assertDontSeeInText('Megérkeztem')
        ->assertSeeInHtml('Jóváhagyásra vár');
});

it('a visszaigazolásban szerepel a kód, a „Megérkeztem” link és a QR-kódos érkezés', function () {
    $mail = new BookingConfirmed(bookingMailData(), 'K7M4', ARRIVAL_URL);

    $mail->assertSeeInHtml('K7M4')
        ->assertSeeInHtml('href="'.ARRIVAL_URL.'"', false)
        ->assertSeeInHtml('Megérkeztem')
        ->assertSeeInHtml('Az ajtón lévő QR-kóddal is jelezheti érkezését.')
        ->assertSeeInText('K7M4')
        ->assertSeeInText(ARRIVAL_URL)
        ->assertSeeInText('Az ajtón lévő QR-kóddal is jelezheti érkezését.');
});

it('átfoglaláskor a régi időpontot érvénytelennek mondja, és csak visszaigazolt új időponthoz ad kódot', function () {
    $previousStartsAt = CarbonImmutable::parse('2027-01-12 09:00:00', 'UTC');

    $confirmed = new BookingRescheduled(bookingMailData(), $previousStartsAt, 'M3W7', ARRIVAL_URL);
    $pending = new BookingRescheduled(bookingMailData(), $previousStartsAt);

    $confirmed->assertSeeInHtml('2027. január 12., kedd 10:00')
        ->assertSeeInHtml('már nem érvényes')
        ->assertSeeInHtml('M3W7')
        ->assertSeeInHtml('href="'.ARRIVAL_URL.'"', false);
    $pending->assertSeeInText('2027. január 12., kedd 10:00')
        ->assertSeeInHtml('Az új időpont még jóváhagyásra vár.')
        ->assertDontSeeInHtml('>Megérkeztem</a>', false)
        ->assertDontSeeInText('Megérkeztem: ');
});

test('a levéladatban nincs mező a panasz szövegének', function () {
    $properties = array_map(
        fn (ReflectionProperty $property): string => $property->getName(),
        (new ReflectionClass(BookingMailData::class))->getProperties(),
    );

    expect(array_intersect($properties, ['note', 'optionalNote', 'complaint']))->toBeEmpty();
});
