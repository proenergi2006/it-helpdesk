<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class TicketSlaReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Ticket $ticket, public int $waitingMinutes, public int $reminderNo)
    {
    }

    public function build()
    {
        return $this->subject("[REMINDER #{$this->reminderNo}] Ticket #{$this->ticket->id} belum direspon {$this->waitingMinutes} menit")
            ->view('emails.ticket_sla_reminder');
    }
}
