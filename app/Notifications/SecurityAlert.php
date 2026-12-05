<?php

namespace App\Notifications;

use App\Security\AccountRecovery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Something changed how the account signs in. If it wasn't its owner, the
 * email tells them and its link takes the account back (AccountRecovery).
 */
class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** What happened, by SecurityEvent type */
    /** Alerts per account and day */
    public const PER_DAY = 5;

    public const DESCRIPTIONS = [
        'password_changed' => 'Se cambió la contraseña de tu cuenta.',
        'password_reset' => 'Se restableció la contraseña de tu cuenta con un enlace por correo.',
        'passkey_added' => 'Se agregó una passkey a tu cuenta: :detail.',
        'passkey_removed' => 'Se quitó una passkey de tu cuenta: :detail.',
        'two_factor_enabled' => 'Se activó la verificación en dos pasos.',
        'two_factor_disabled' => 'Se desactivó la verificación en dos pasos.',
        'recovery_codes_generated' => 'Se generaron nuevos códigos de recuperación.',
        'email_change_requested' => 'Pidieron cambiar el correo de tu cuenta a :detail. El cambio se hace cuando lo confirmen desde ese correo; mientras, todo sigue llegando aquí.',
        'email_changed' => 'El correo de tu cuenta cambió a :detail. Desde ahora, los avisos y los enlaces para recuperar tu contraseña llegan ahí.',
        'account_recovered' => 'Tu cuenta se recuperó con el enlace "No fui yo": se cerraron las sesiones y se quitaron las passkeys y la verificación en dos pasos.',
    ];

    public function __construct(
        public string $type,
        public ?string $detail,
        public Carbon $at,
        public ?string $device,
        public string $recoveryUrl,
        /** The last one for a day: what happens next is only in the activity */
        public bool $last = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = str_replace(':detail', (string) $this->detail, self::DESCRIPTIONS[$this->type]);
        $when = $this->at->copy()->setTimezone(config('security.timezone'))->locale('es_MX')->isoFormat('D [de] MMMM [a las] H:mm');

        $mail = (new MailMessage)
            ->subject(config('app.name').': aviso de seguridad')
            ->line($what)
            ->line($this->device ? "Cuándo: {$when}, desde {$this->device}." : "Cuándo: {$when}.")
            ->lineIf($this->last, 'Hubo muchos cambios en tu cuenta: no te mandaremos más avisos en un día. Lo que pase lo ves en Seguridad.')
            ->line('Si fuiste tú, no tienes que hacer nada.')
            ->line('Si no fuiste tú, recupera tu cuenta: vuelve a este correo, se cierran todas las sesiones, se quitan las passkeys y la verificación en dos pasos, y eliges una contraseña nueva. El enlace sirve '.AccountRecovery::DAYS.' días.')
            ->action('No fui yo', $this->recoveryUrl);

        if ($contact = config('privacy.email')) {
            $mail->line("Si algo no funciona, escríbenos a {$contact} desde este correo.");
        }

        return $mail;
    }
}
