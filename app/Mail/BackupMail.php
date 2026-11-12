<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The backup e-mail (was: PHPMailer with an unencrypted backup.sql). FTA plan F20: it carries the
 * encrypted backup file (App\Services\BackupService) — readable only with the backup key — or, when the
 * file is too big to attach, only a notice that the backup was made.
 */
class BackupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $path, public ?object $backup = null, public bool $attach = true) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Here is your Portal Backup On '.date('Y-m-d H:i:s'),
        );
    }

    public function content(): Content
    {
        $b = $this->backup;
        $facts = $b ? '<br><br>File: '.e($b->file).'<br>Size: '.number_format((int) $b->size / 1024, 0).' KB'
            .'<br>Tables: '.(int) $b->tables.', rows: '.number_format((int) $b->rows).'<br>SHA-256: '.e((string) $b->sha256) : '';

        return new Content(
            htmlString: 'Dear Admin,<br><br>'
                .($this->attach
                    ? 'Here is your backup. It is encrypted: it can be restored only by Easy Jewelry with your backup key.'
                    : 'Your backup was made and is kept on the server (too big to attach). Download it from Settings &gt; Backup.')
                .$facts,
        );
    }

    public function attachments(): array
    {
        return $this->attach
            ? [Attachment::fromPath($this->path)->as(basename($this->path))->withMime('application/octet-stream')]
            : [];
    }
}
