<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Reminder SLA Ticket</title></head>
<body style="font-family: Arial, sans-serif; background:#f5f7fb; padding:20px;">
    <div style="background:#ffffff; max-width:600px; margin:auto; border-radius:10px; padding:20px; border:1px solid #fecaca;">
        <h2 style="color:#dc2626; margin-top:0;">⏰ Ticket Belum Direspon</h2>
        <p>Ticket <b>#{{ str_pad($ticket->id, 3, '0', STR_PAD_LEFT) }}</b> sudah disetujui dan berstatus <b>Open</b> selama
            <b>{{ $waitingMinutes }} menit</b>, melewati target respon SLA {{ config('helpdesk.sla_response_minutes') }} menit.
            Pengingat ini dikirim tiap {{ config('helpdesk.reminder_interval_minutes') }} menit sampai ada yang mengambil ticket.</p>
        <table style="width:100%; border-collapse:collapse;">
            <tr><td style="font-weight:bold; width:130px;">Judul</td><td>{{ $ticket->title }}</td></tr>
            <tr><td style="font-weight:bold;">Pemohon</td><td>{{ $ticket->nama }} ({{ $ticket->cabang }})</td></tr>
            <tr><td style="font-weight:bold;">Kategori</td><td>{{ ucfirst($ticket->category) }}</td></tr>
            <tr><td style="font-weight:bold;">Disetujui</td><td>{{ $ticket->sla_start_at->format('d M Y H:i') }}</td></tr>
        </table>
        <a href="https://helpdesk.proenergi.com/login"
            style="display:inline-block; margin-top:15px; padding:10px 15px; background:#dc2626; color:#fff; text-decoration:none; border-radius:6px;">
            Ambil Ticket Sekarang
        </a>
    </div>
</body>
</html>
