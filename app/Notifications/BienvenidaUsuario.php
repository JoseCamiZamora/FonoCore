<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de bienvenida con el enlace para crear la contraseña (HC-F1-03, primer ingreso por correo).
 * El enlace sale del broker "bienvenida" (config/auth.php) y vence según su "expire".
 */
class BienvenidaUsuario extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $usuario): array
    {
        return ['mail'];
    }

    public function toMail(User $usuario): MailMessage
    {
        $horas = intdiv((int) config('auth.passwords.bienvenida.expire'), 60);

        return (new MailMessage)
            ->subject('Bienvenido a '.config('app.name'))
            ->greeting("Hola, {$usuario->name}")
            ->line('El administrador creó tu usuario en '.config('app.name').'.')
            ->line('Para entrar, primero crea tu contraseña con este enlace:')
            ->action('Crear mi contraseña', $this->url($usuario))
            ->line("El enlace vence en {$horas} horas. Si vence, pídele al administrador que te envíe uno nuevo.")
            ->salutation('Si no esperabas este correo, no tienes que hacer nada.');
    }

    public function url(User $usuario): string
    {
        return route('bienvenida', ['token' => $this->token, 'email' => $usuario->email]);
    }
}
