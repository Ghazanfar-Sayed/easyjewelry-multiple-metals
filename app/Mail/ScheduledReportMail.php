<?php

namespace App\Mail;

use App\Services\Reports\ReportCatalog;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** FTA plan F22: a scheduled report e-mailed with its file (App\Services\Reports\ReportScheduler). */
class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public object $schedule, public string $path, public string $name, public string $type, public string $periodFrom, public string $periodTo) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->schedule->name.' · '.date('d/m/Y', strtotime($this->periodFrom)).' – '.date('d/m/Y', strtotime($this->periodTo)).' · '.cfg('company_name'));
    }

    public function content(): Content
    {
        return new Content(htmlString: 'Dear Sir / Madam,<br><br>Attached: <strong>'.e(ReportCatalog::label((string) $this->schedule->report)).'</strong> for '
            .e(date('d/m/Y', strtotime($this->periodFrom))).' – '.e(date('d/m/Y', strtotime($this->periodTo))).'.<br><br><small>Scheduled report "'
            .e($this->schedule->name).'" of '.e((string) cfg('company_name')).'. An administrator can change or stop it on the Report Schedules page.</small>');
    }

    public function attachments(): array
    {
        return [Attachment::fromPath($this->path)->as($this->name)->withMime($this->type)];
    }
}
