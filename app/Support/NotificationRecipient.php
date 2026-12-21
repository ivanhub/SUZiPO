<?php
// app/Support/NotificationRecipient.php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

class NotificationRecipient
{
    /**
     * Получить всех получателей уведомлений
     */
    public static function getAll(): Collection
    {
        $recipients = collect();

        // 1. Все urp admin
        $urpAdmins = User::role('urp admin')->get();
        $recipients = $recipients->merge($urpAdmins);

        // 2. Все metodist
        $metodists = User::role('metodist')->get();
        $recipients = $recipients->merge($metodists);

        // 3. stsup с включёнными уведомлениями
        $stsUp = User::role('stsup')
            ->where('enable_notifications', true)
            ->orderBy('notification_priority')
            ->get();
        $recipients = $recipients->merge($stsUp);

        // Убираем дубликаты по email
        return $recipients->unique('email')->values();
    }
}