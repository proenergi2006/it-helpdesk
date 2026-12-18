@php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); $plan = $item->planMonths(); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $item->name }}</h2>
            <a href="{{ route('budget.index', ['year' => $item->year]) }}" class="text-sm text-indigo-600 hover:underline">&larr; Kembali ke IT Budgeting {{ $item->year }}</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="w-full px-4 sm:px-6 lg:px-8 space-y-5">
            @if (session('success'))<div class="p-3 rounded-lg bg-green-50 text-green-700 border border-green-200 text-sm">{{ session('success') }}</div>@endif
            @if (session('error'))<div class="p-3 rounded-lg bg-red-50 text-red-700 border border-red-200 text-sm">{{ session('error') }}</div>@endif
            @if ($errors->any())<div class="p-3 rounded-lg bg-red-50 text-red-700 border border-red-200 text-sm">{{ $errors->first() }}</div>@endif

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5"><div class="text-xs uppercase text-gray-500">Anggaran</div><div class="mt-1 text-2xl font-semibold">{{ $rp($item->total) }}</div><div class="text-xs text-gray-400">{{ \App\Models\BudgetItem::DIVISIONS[$item->division] ?? $item->division }} · {{ strtoupper($item->kind) }}{{ $item->group_name ? ' · '.$item->group_name : '' }}</div></div>
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5"><div class="text-xs uppercase text-gray-500">Terpakai</div><div class="mt-1 text-2xl font-semibold">{{ $rp($item->spent) }}</div><div class="text-xs text-gray-400">{{ $item->used_percent }}% dari anggaran</div></div>
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5"><div class="text-xs uppercase text-gray-500">Saldo</div><div class="mt-1 text-2xl font-semibold {{ $item->balance < 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ $rp($item->balance) }}</div>@if ($item->balance < 0)<div class="text-xs text-red-600">Melebihi anggaran</div>@endif</div>
            </div>

            @if ($item->description)<p class="text-sm text-gray-600 bg-white rounded-2xl ring-1 ring-gray-100 p-4">{{ $item->description }}</p>@endif

            {{-- Anggaran vs realisasi per bulan --}}
            <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5 overflow-x-auto">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">Per bulan {{ $item->year }}</div>
                <table class="min-w-full text-sm">
                    <thead><tr class="text-xs uppercase text-gray-500 border-b border-gray-200"><th class="py-2 pr-3 text-left"></th>@foreach (\App\Models\BudgetItem::MONTHS as $m)<th class="py-2 px-2 text-right">{{ $m }}</th>@endforeach</tr></thead>
                    <tbody>
                        <tr class="border-b border-gray-100"><td class="py-2 pr-3 text-gray-500">Anggaran</td>@foreach ($plan as $v)<td class="py-2 px-2 text-right whitespace-nowrap {{ $v ? 'text-gray-800' : 'text-gray-300' }}">{{ number_format($v, 0, ',', '.') }}</td>@endforeach</tr>
                        <tr><td class="py-2 pr-3 text-gray-500">Realisasi</td>@foreach ($byMonth as $i => $v)<td class="py-2 px-2 text-right whitespace-nowrap {{ $v > ($plan[$i] ?? 0) ? 'text-red-600 font-medium' : ($v ? 'text-gray-800' : 'text-gray-300') }}">{{ number_format($v, 0, ',', '.') }}</td>@endforeach</tr>
                    </tbody>
                </table>
                @if ($outside > 0)<p class="text-xs text-gray-400 mt-2">+ {{ $rp($outside) }} dibayar di luar tahun {{ $item->year }} (ikut mengurangi saldo).</p>@endif
            </div>

            {{-- Catat realisasi --}}
            <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">Catat realisasi untuk pos ini</div>
                <form method="POST" action="{{ route('budget.expenses.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                    @csrf <input type="hidden" name="budget_item_id" value="{{ $item->id }}">
                    <label class="text-xs text-gray-500">Tanggal<input type="date" name="spent_at" value="{{ old('spent_at', now()->toDateString()) }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm"></label>
                    <label class="text-xs text-gray-500">Nominal (Rp)<input data-rupiah type="text" inputmode="decimal" autocomplete="off" name="amount" value="{{ old('amount') }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm"></label>
                    <label class="text-xs text-gray-500">No. invoice / PO<input name="ref_no" value="{{ old('ref_no') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm"></label>
                    <label class="text-xs text-gray-500 md:col-span-2">Keterangan<input name="description" value="{{ old('description') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm"></label>
                    <div class="md:col-span-5"><button class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-500">Catat realisasi</button></div>
                </form>
            </div>

            {{-- Riwayat --}}
            <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">Riwayat realisasi ({{ $expenses->count() }})</div>
                @forelse ($expenses as $e)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2 border-b border-gray-100 last:border-0 text-sm">
                        <div class="min-w-0"><span class="text-gray-800">{{ $e->description ?: 'Realisasi' }}</span> <span class="text-xs text-gray-400">{{ $e->ref_no }} · oleh {{ $e->creator?->name ?? '-' }}</span></div>
                        <div class="flex items-center gap-4">
                            <span class="text-xs text-gray-500">{{ $e->spent_at->format('d M Y') }}</span>
                            <span class="font-medium">{{ $rp($e->amount) }}</span>
                            <form method="POST" action="{{ route('budget.expenses.destroy', $e) }}" onsubmit="return confirm('Hapus realisasi ini? Saldo akan dikembalikan.')">@csrf @method('DELETE')<button class="text-xs text-red-600 hover:underline">Hapus</button></form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Belum ada realisasi, saldo masih penuh.</p>
                @endforelse
            </div>

            {{-- Ubah / hapus pos --}}
            <details class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <summary class="cursor-pointer text-sm font-medium text-gray-800">Ubah pos anggaran</summary>
                <div class="mt-4">
                    @include('budget._item_form', ['item' => $item, 'action' => route('budget.items.update', $item), 'method' => 'PUT', 'submit' => 'Simpan perubahan'])
                    <form method="POST" action="{{ route('budget.items.destroy', $item) }}" class="mt-4" onsubmit="return confirm('Hapus pos anggaran ini?')">@csrf @method('DELETE')<button class="text-sm text-red-600 hover:underline">Hapus pos ini</button> <span class="text-xs text-gray-400">(hanya bisa bila belum ada realisasi)</span></form>
                </div>
            </details>
        </div>
    </div>
    @include('budget._rupiah')
</x-app-layout>
