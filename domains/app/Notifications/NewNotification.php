<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NewNotification extends Notification
{
    use Queueable;

    protected $title;
    protected $message;
    protected $link;
    protected $icon;
    protected $data;

    /**
     * Create a new notification instance.
     */
    public function __construct(string $title, ?string $message = null, ?string $link = null, ?string $icon = null, ?array $data = null)
    {
        $this->title = $title;
        $this->message = $message;
        $this->link = $link;
        $this->icon = $icon ?? '/icon-192x192.png';
        $this->data = $data ?? [];
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return [WebPushChannel::class];
    }

    /**
     * Get the WebPush representation of the notification.
     */
    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->body($this->message)
            ->icon($this->icon)
            ->badge('/badge-72x72.png')
            ->data(['url' => $this->link])
            ->options([
                'TTL' => 86400, // 24 hours
                'urgency' => 'normal',
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'link' => $this->link,
            'data' => $this->data,
        ];
    }
}
