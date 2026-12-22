<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetCode extends Notification
{
    public function __construct(private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('رمز استعادة كلمة المرور — سوق غزة')
            ->line('رمز استعادة كلمة المرور الخاص بك هو')
            ->line($this->code)
            ->line('الرمز صالح لمدة 10 دقائق. إذا لم تطلب الاستعادة، تجاهل هذه الرسالة.')
            ->view(['html' => 'emails.password-reset-code', 'text' => 'emails.password-reset-code-text'], ['code' => $this->code]);
    }
}
