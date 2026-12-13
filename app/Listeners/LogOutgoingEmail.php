<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;

/**
 * Registra cada correo saliente en email_logs (estado "sending" → "sent").
 * Si el envío falla en todos los reintentos, SportNotification::failed() lo marca "failed".
 */
class LogOutgoingEmail
{
    public const HEADER = 'X-SportPlanning-Log';

    public function sending(MessageSending $event): void
    {
        $message = $event->message;
        $to = collect($message->getTo())->map(fn (Address $a) => $a->getAddress())->join(', ');
        $notification = $event->data['__laravel_notification'] ?? null;
        $notificationId = $event->data['__laravel_notification_id'] ?? null;

        $uid = ($notificationId ?? 'mail').':'.Str::random(20);
        $message->getHeaders()->addTextHeader(self::HEADER, $uid);

        EmailLog::create([
            'user_id' => User::where('email', explode(', ', $to)[0])->value('id'),
            'to_email' => mb_substr($to, 0, 190),
            'template' => $notification ? class_basename($notification) : 'mail',
            'subject' => mb_substr((string) $message->getSubject(), 0, 190),
            'provider' => (string) config('mail.default'),
            'status' => 'sending',
            'message_uid' => $uid,
        ]);
    }

    public function sent(MessageSent $event): void
    {
        $headers = $event->sent->getOriginalMessage()->getHeaders();
        $uid = $headers->get(self::HEADER)?->getBodyAsString();
        if (! $uid) {
            return;
        }

        EmailLog::where('message_uid', $uid)->update([
            'status' => 'sent',
            'sent_at' => now(),
            'provider_message_id' => mb_substr($headers->get('X-Resend-Email-ID')?->getBodyAsString() ?? (string) $event->sent->getMessageId(), 0, 120),
        ]);
    }
}
