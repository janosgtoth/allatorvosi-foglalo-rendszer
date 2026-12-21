<?php

namespace App\Domains\Schedule;

use Database\Factories\Domains\Schedule\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A rendelő (pl. „2. rendelő”): a behívás célállomása. Orvoshoz alapértelmezettként, heti műszakhoz a hetek váltása
 * szerint rendelhető (felhasználói döntés, 2026-12-16). A kijelzőn a neve jelenik meg.
 *
 * @property int $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;
}
