<?php

namespace App\Notifications;

use App\EmailChanges\EmailChange;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * To the current address: if someone else asked for the change, its owner
 * finds out and can take the account back. The new address goes masked,
 * enough to recognize it without handing it out.
 */
class EmailChangeRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $newEmail,
        public string $notMeUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(config('app.name').': pidieron cambiar el correo de tu cuenta')
            ->line('Alguien que tiene tu contraseña pidió cambiar el correo de tu cuenta de '.config('app.name').' a '.self::mask($this->newEmail).'. El cambio se hace cuando lo confirmen desde ese correo; mientras, todo sigue llegando aquí.')
            ->line('Si fuiste tú, no tienes que hacer nada.')
            ->line('Si no fuiste tú, recupera tu cuenta: se cancela el cambio (o se deshace si ya lo confirmaron), se cierran todas las sesiones, se quitan las passkeys y la verificación en dos pasos, y eliges una contraseña nueva. El enlace sirve '.EmailChange::NOT_ME_DAYS.' días.')
            ->action('No fui yo', $this->notMeUrl);

        if ($contact = config('privacy.email')) {
            $mail->line("Si algo no funciona, escríbenos a {$contact} desde este correo.");
        }

        return $mail;
    }

    /** h***@gmail.com */
    public static function mask(string $email): string
    {
        return Str::substr(Str::before($email, '@'), 0, 1).'***@'.Str::after($email, '@');
    }
}
