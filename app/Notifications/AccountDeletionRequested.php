<?php

namespace App\Notifications;

use App\AccountDeletions\AccountDeletion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * If someone else asked to delete the account, its owner finds out while
 * it can still be stopped.
 */
class AccountDeletionRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Carbon $deleteAt,
        public string $cancelUrl,
        public string $recoveryUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->deleteAt->copy()->setTimezone(config('security.timezone'))->locale('es_MX');

        $mail = (new MailMessage)
            ->subject(config('app.name').': se pidió borrar tu cuenta')
            ->line('Se pidió borrar tu cuenta de '.config('app.name').'. Se borrará el '.$date->isoFormat('D [de] MMMM [a las] H:mm')
                .', con tus tarjetas, compras y pagos, y no se podrá recuperar.')
            ->line('Si no fuiste tú, recupera tu cuenta: se cancela el borrado, se cierran todas las sesiones, se quitan las passkeys y la verificación en dos pasos, y eliges una contraseña nueva.')
            // The likelier reason to act: one step cancels the deletion and
            // closes whatever the password let them set up
            ->action('No fui yo', $this->recoveryUrl)
            ->line("Si fuiste tú, no tienes que hacer nada. Si cambiaste de opinión, [cancela el borrado]({$this->cancelUrl}) o hazlo desde tu perfil.");

        if ($contact = config('privacy.email')) {
            $mail->line("Si algo no funciona, escríbenos a {$contact}.");
        }

        return $mail;
    }
}
