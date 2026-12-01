<?php

namespace App\Mail;

use App\Services\SystemAlerts;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * FTA plan F21: a system alert e-mailed to the administrators (App\Services\SystemAlerts). Its links open
 * the panel (/admin), which works whether or not the Classic UI is switched on.
 */
class SystemAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public object $alert) {}

    public function envelope(): Envelope
    {
        $prefix = $this->alert->level === 'danger' ? '[Action needed] ' : '[Notice] ';

        return new Envelope(subject: $prefix.$this->alert->title.' — '.cfg('company_name'));
    }

    public function content(): Content
    {
        $a = $this->alert;
        $link = $a->url ? '<br><br><a href="'.e((string) SystemAlerts::link($a->url, true)).'">Open it</a>' : '';

        return new Content(
            htmlString: 'Dear Admin,<br><br><strong>'.e($a->title).'</strong><br>'.nl2br(e((string) $a->message)).$link
                .'<br><br><a href="'.e((string) SystemAlerts::link('/systemalerts', true)).'">All system alerts</a>'
                .'<br><small>First seen '.e(date('d/m/Y H:i', strtotime((string) $a->first_at))).'</small>',
        );
    }
}
