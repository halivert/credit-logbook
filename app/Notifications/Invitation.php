<?php

namespace App\Notifications;

use App\Invitations\Invitation as InvitationLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The link from `php artisan user:invite`, so the admin doesn't have to
 * forward it by hand.
 */
class Invitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu invitación a '.config('app.name'))
            ->greeting('Hola, '.$notifiable->name)
            ->line('Ya tienes una cuenta en '.config('app.name').' con este correo. Elige tu contraseña para entrar; el enlace sirve una vez y vence en '.InvitationLink::DAYS.' días.')
            ->action('Elegir contraseña', $this->url)
            ->line('Si no esperabas esta invitación, ignora este mensaje.');
    }
}
