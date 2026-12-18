<?php

return [
    // Email approver tiket baru (Lead Development & Lead Infra)
    'approvers' => [
        'iwan.hermawan@proenergi.co.id',
        'reno.oktavian@proenergi.com',
    ],

    // SLA respon: tiket yang sudah disetujui lead tapi belum diambil staff infra/developer dalam N menit
    // akan diingatkan berulang tiap M menit sampai diambil (status berubah dari open).
    'sla_response_minutes' => 15,
    'reminder_interval_minutes' => 3,
    // Hanya tiket yang disetujui (atau dibuat, bila tanpa approval) pada/setelah waktu ini yang diingatkan,
    // supaya tiket lama yang menumpuk tidak memicu email. Bisa diubah lewat .env HELPDESK_REMINDER_START_AT.
    'reminder_start_at' => env('HELPDESK_REMINDER_START_AT', '2026-12-18 00:00:00'),
    // Penerima email tim IT: tiket baru, tiket disetujui, dan pengingat SLA
    'reminder_recipients' => [
        'iwan.hermawan@proenergi.co.id',
        'fadli.fathur@proenergi.co.id',
        'gary.salsabilla@proenergi.co.id',
        'sultony.saddam@proenergi.co.id',
        'ferry.indrawan@plazatoyota.co.id',
        'thufail.qolba@proenergi.com',
        'reno.oktavian@proenergi.com',
    ],

    // Hanya email ini yang bisa melihat dan mengelola menu IT Budgeting
    'budget_viewers' => [
        'iwan.hermawan@proenergi.co.id',
        'reno.oktavian@proenergi.com',
    ],

    // Aturan pembelian: di bawah batas ini (per unit) pada dasarnya bukan Asset (CAPEX) melainkan Inventory (OPEX).
    // Pengecualian ada di tangan GA, misalnya barang habis pakai di atas batas tetap Inventory.
    'capex_threshold' => 2000000,
];
