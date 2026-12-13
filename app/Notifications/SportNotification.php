<?php

namespace App\Notifications;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Base de todos los avisos de SportPlanning.
 *  - Siempre se guarda un aviso dentro de la app (canal "database", inmediato).
 *  - Además se manda un correo si el usuario no apagó esa categoría.
 *  - El correo va EN COLA: si Resend tarda o falla, la acción del usuario no se rompe;
 *    se reintenta 3 veces y el resultado queda en email_logs.
 *  - Nada se envía si la transacción que lo originó se deshace (afterCommit).
 */
abstract class SportNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> segundos entre reintentos */
    public array $backoff = [60, 300];

    public function __construct()
    {
        $this->afterCommit();
    }

    /** reservations | reminders | tournaments | club | account */
    abstract public function category(): string;

    abstract public function title(): string;

    abstract public function body(): string;

    abstract public function url(): string;

    public function actionText(): string
    {
        return 'Ver en SportPlanning';
    }

    /** Líneas extra del correo (detalle del turno, del partido…). @return array<int, string> */
    public function details(): array
    {
        return [];
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        $optional = $this->category() !== 'account';
        if ($notifiable instanceof User && $notifiable->isActive() && (! $optional || $notifiable->wantsEmail($this->category()))) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** El aviso interno se escribe al momento; solo el correo pasa por la cola. @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('¡Hola, '.($notifiable->first_name ?? '').'!')
            ->line($this->body());

        foreach ($this->details() as $line) {
            $mail->line($line);
        }

        return $mail->action($this->actionText(), $this->url())
            ->salutation('— El equipo de SportPlanning');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category(),
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
        ];
    }

    /** Último intento fallido: queda registrado en email_logs. */
    public function failed(Throwable $e): void
    {
        EmailLog::where('message_uid', 'like', $this->id.':%')->where('status', 'sending')
            ->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
    }
}
