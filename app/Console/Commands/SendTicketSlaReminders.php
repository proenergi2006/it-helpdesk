<?php

namespace App\Console\Commands;

use App\Mail\TicketSlaReminder;
use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendTicketSlaReminders extends Command
{
    protected $signature = 'tickets:sla-reminders';

    protected $description = 'Ingatkan staff infra/developer untuk tiket yang sudah disetujui tapi belum direspon melewati SLA';

    public function handle(): int
    {
        $sla = (int) config('helpdesk.sla_response_minutes', 15);
        $every = (int) config('helpdesk.reminder_interval_minutes', 3);
        $to = config('helpdesk.reminder_recipients', []);
        $startAt = config('helpdesk.reminder_start_at');

        // Tiket lama tanpa approval dihitung sejak dibuat (sama seperti Ticket::sla_start_at)
        $tickets = Ticket::where('status', 'open')
            ->whereNull('taken_by')->whereNull('taken_at')
            ->whereRaw('coalesce(approved_at, created_at) <= ?', [now()->subMinutes($sla)])
            ->when($startAt, fn ($q) => $q->whereRaw('coalesce(approved_at, created_at) >= ?', [$startAt]))
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subMinutes($every)))
            ->get();

        foreach ($tickets as $ticket) {
            // klaim dulu secara atomik supaya tidak terkirim ganda bila scheduler tumpang tindih
            $claimed = Ticket::where('id', $ticket->id)->where('status', 'open')->whereNull('taken_by')
                ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subMinutes($every)))
                ->update(['last_reminded_at' => now(), 'reminder_count' => $ticket->reminder_count + 1]);

            if ($claimed && $to) {
                Mail::to($to)->send(new TicketSlaReminder($ticket, (int) $ticket->sla_start_at->diffInMinutes(now()), $ticket->reminder_count + 1));
            }
        }

        $this->info("Reminder terkirim untuk {$tickets->count()} ticket.");

        return self::SUCCESS;
    }
}
