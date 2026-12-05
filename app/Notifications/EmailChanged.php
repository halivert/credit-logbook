<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * To the previous address: if someone else changed it, its owner finds out
 * from the address they still have. The new one goes masked, enough to
 * recognize it without handing it out.
 */
class EmailChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $newEmail) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(config('app.name').': cambió el correo de tu cuenta')
            ->line('El correo con el que entras a '.config('app.name').' cambió a '.self::mask($this->newEmail).'. Desde ahora, los avisos y los enlaces para recuperar tu contraseña llegan ahí.')
            ->line('Si fuiste tú, no tienes que hacer nada.');

        if ($contact = config('privacy.email')) {
            $mail->line("Si no fuiste tú, escríbenos a {$contact} desde este correo para recuperar tu cuenta.");
        }

        return $mail;
    }

    /** h***@gmail.com */
    public static function mask(string $email): string
    {
        return Str::substr(Str::before($email, '@'), 0, 1).'***@'.Str::after($email, '@');
    }
}
