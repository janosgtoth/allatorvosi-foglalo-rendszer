<?php

namespace App\Domains\WaitingRoom;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Az ajtómatrica QR-kódja (ADR-0001): a nyilvános érkezési oldal címe nyomtatható SVG-ként.
 * A bacon/bacon-qr-code a Fortify függőségeként már telepítve van, külön csomag nem kell.
 */
class ArrivalQrCode
{
    /**
     * Tintaszínű modulok fehér alapon, a szabványos 4 modulos csendes zónával és Q szintű
     * hibajavítással, hogy a kopott vagy karcos matrica is beolvasható maradjon.
     */
    public static function svg(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(
            new RendererStyle(512, 4, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(30, 33, 36))),
            new SvgImageBackEnd,
        )))->writeString($url, ecLevel: ErrorCorrectionLevel::Q());

        // Az XML-fejléc nélkül, így közvetlenül HTML-be vagy data URI-ba illeszthető.
        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
