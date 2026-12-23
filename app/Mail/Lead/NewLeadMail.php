<?php

declare(strict_types=1);

namespace App\Mail\Lead;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewLeadMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Labels of the extra fields the site's forms leave in the lead's payload.
     *
     * @var array<string, string>
     */
    protected const PAYLOAD_LABELS = [];

    public function __construct(public Lead $lead) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nuevo lead: '.$this->lead->name,
            replyTo: [$this->lead->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.leads.new',
            with: ['extraFields' => $this->extraFields()],
        );
    }

    /**
     * The extra answers of the form as label => value, empty ones left out.
     *
     * @return array<string, string>
     */
    public function extraFields(): array
    {
        $fields = [];

        foreach ($this->lead->payload ?? [] as $key => $value) {
            $label = self::PAYLOAD_LABELS[$key] ?? str($key)->replace('_', ' ')->ucfirst()->toString();
            $fields[$label] = $this->extraValue((string) $key, $value);
        }

        return array_filter($fields, filled(...));
    }

    protected function extraValue(string $key, mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }
}
