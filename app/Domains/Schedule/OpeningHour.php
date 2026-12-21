<?php

namespace App\Domains\Schedule;

use Database\Factories\Domains\Schedule\OpeningHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A rendelő heti nyitvatartása, naponta legfeljebb egy sor. Hiányzó nap = zárva. Az idő budapesti helyi óra ("10:00:00").
 *
 * @property int $id
 * @property int $weekday 1 = hétfő … 7 = vasárnap
 * @property string $start_time
 * @property string $end_time
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['weekday', 'start_time', 'end_time'])]
class OpeningHour extends Model
{
    /** @use HasFactory<OpeningHourFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
        ];
    }
}
