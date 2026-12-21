<?php

use Inertia\Testing\AssertableInertia as Assert;

it('a vendégnek regisztráció nélkül megmutatja a gazdi kezdőoldalát a rendelő adataival', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gazdi/Home')
            ->where('clinic.name', 'Minta Állatorvosi Rendelő')
            ->where('clinic.address', '1234 Budapest, Minta utca 1.')
            ->where('clinic.phone', '+36 1 234 5678'));
});

it('a Facebook-blokkot csak érvényes facebook.com címmel ágyazza be', function (?string $pageUrl, ?string $embedUrl) {
    config(['clinic.facebook_page_url' => $pageUrl]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('facebookEmbedUrl', $embedUrl));
})->with([
    'üres' => [null, null],
    'üres szöveg' => ['', null],
    'www.facebook.com' => [
        'https://www.facebook.com/mintarendelo.allatorvos',
        'https://www.facebook.com/plugins/page.php?href=https%3A%2F%2Fwww.facebook.com%2Fmintarendelo.allatorvos&tabs=timeline&width=500&height=500&adapt_container_width=true&small_header=true',
    ],
    'facebook.com' => [
        'https://facebook.com/mintarendelo',
        'https://www.facebook.com/plugins/page.php?href=https%3A%2F%2Ffacebook.com%2Fmintarendelo&tabs=timeline&width=500&height=500&adapt_container_width=true&small_header=true',
    ],
    'más hoszt' => ['https://example.test/mintarendelo', null],
    'álcázott hoszt' => ['https://facebook.com.example.test/mintarendelo', null],
    'felhasználónév-trükk' => ['https://facebook.com@example.test/mintarendelo', null],
    'http' => ['http://www.facebook.com/mintarendelo', null],
    'oldal nélkül' => ['https://www.facebook.com/', null],
]);
