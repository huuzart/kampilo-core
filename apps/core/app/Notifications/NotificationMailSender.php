<?php

namespace App\Notifications;

use App\Models\User;

interface NotificationMailSender
{
    public function available(User $recipient): bool;

    public function send(User $recipient, string $title, string $message): void;
}
