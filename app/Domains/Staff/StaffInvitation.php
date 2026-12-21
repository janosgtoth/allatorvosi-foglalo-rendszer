<?php

namespace App\Domains\Staff;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Meghívó új munkatársnak: a Fortify jelszó-visszaállító linkjével állítja be az első jelszavát.
 * A queue-n megy, a fiók létrehozásának véglegesítése után; hibája a failed_jobs-ban marad (04 spec, K12).
 */
class StaffInvitation extends ResetPassword implements ShouldQueueAfterCommit
{
    use Queueable;

    public const SUBJECT = 'Meghívó a rendelő munkatársi felületére';

    /**
     * @param  User  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(self::SUBJECT)
            ->greeting("Kedves {$notifiable->name}!")
            ->line('Fiókot hoztunk létre Önnek a '.config('clinic.name').' munkatársi felületén. A belépéshez először állítson be jelszót.')
            ->action('Jelszó beállítása', $this->resetUrl($notifiable))
            ->line("A link {$minutes} percig érvényes. Ha lejárt, a bejelentkezési oldalon az „Elfelejtette a jelszavát?” linkkel kérhet újat.")
            ->salutation('Üdvözlettel: '.config('clinic.name'));
    }
}
