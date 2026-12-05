<?php

namespace App\Notifications;

use App\EmailChanges\EmailChange;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the new address: the change happens when this link is opened.
 */
class ConfirmNewEmail extends Notification implements ShouldQueue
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
            ->subject(config('app.name').': confirma tu correo nuevo')
            ->line('Pediste usar este correo para entrar a '.config('app.name').'. Confírmalo con el botón; el enlace vence en '.EmailChange::CONFIRM_HOURS.' horas.')
            ->action('Confirmar correo', $this->url)
            ->line('Hasta que lo confirmes, la cuenta sigue usando el correo anterior. Si no pediste esto, ignora este mensaje.');
    }
}
