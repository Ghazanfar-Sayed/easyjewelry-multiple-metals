<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Here is your Portal Backup" e-mail with backup.sql attached (PHPMailer replacement). */
class BackupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $path) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Here is your Portal Backup On '.date('Y-m-d H:i:s'),
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: 'Dear Admin,<br><br> Here is your Backup',
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromPath($this->path)->as('backup.sql')->withMime('application/sql'),
        ];
    }
}
