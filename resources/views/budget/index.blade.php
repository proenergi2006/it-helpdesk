@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $grandTotal = collect($summary)->sum('total');
    $grandSpent = collect($summary)->sum('spent');
    $kindBadge = ['opex' => 'bg-sky-50 text-sky-700 ring-sky-200', 'capex' => 'bg-violet-50 text-violet-700 ring-violet-200'];
    $bar = fn ($pct) => $pct > 100 ? 'bg-red-500' : ($pct >= 90 ? 'bg-red-500' : ($pct >= 70 ? 'bg-amber-500' : 'bg-emerald-500'));
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">💰 IT Budgeting {{ $year }}</h2>
            <form method="GET" class="flex items-center gap-2">
                <select name="year" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm">
                    @foreach ($years as $y)<option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>@endforeach
                </select>
            </form>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="w-full px-4 sm:px-6 lg:px-8 space-y-5">
            @if (session('success'))<div class="p-3 rounded-lg bg-green-50 text-green-700 border border-green-200 text-sm">{{ session('success') }}</div>@endif
            @if (session('error'))<div class="p-3 rounded-lg bg-red-50 text-red-700 border border-red-200 text-sm">{{ session('error') }}</div>@endif
            @if ($errors->any())<div class="p-3 rounded-lg bg-red-50 text-red-700 border border-red-200 text-sm">{{ $errors->first() }}</div>@endif

            <p class="text-xs text-gray-500">
                <span class="inline-block px-2 py-0.5 rounded-full ring-1 {{ $kindBadge['opex'] }}">OPEX</span> biaya langganan / rutin setahun (internet, server cloud, domain, lisensi).
                <span class="inline-block px-2 py-0.5 rounded-full ring-1 {{ $kindBadge['capex'] }} ml-2">CAPEX</span> investasi di awal (UPS, server, CCTV, perangkat jaringan).
            </p>

            {{-- Ringkasan: anggaran setahun per divisi dan jenis (diisi manual), saldo berkurang otomatis dari realisasi --}}
            @php $pctTotal = $grandTotal > 0 ? min(100, round($grandSpent / $grandTotal * 100, 1)) : 0; @endphp
            <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total IT {{ $year }}</div>
                    <div class="text-xs text-gray-500">Anggaran {{ $rp($grandTotal) }} · Terpakai {{ $rp($grandSpent) }} ({{ $pctTotal }}%)</div>
                </div>
                <div class="mt-1 text-2xl font-semibold {{ $grandTotal - $grandSpent < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $rp($grandTotal - $grandSpent) }} <span class="text-sm font-normal text-gray-500">saldo tersisa</span></div>
                <div class="mt-3 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-full {{ $bar($pctTotal) }}" style="width: {{ $pctTotal }}%"></div></div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @foreach ($summary as $div => $s)
                    @php $pct = $s['total'] > 0 ? min(100, round($s['spent'] / $s['total'] * 100, 1)) : 0; @endphp
                    <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $s['label'] }}</div>
                        <div class="mt-1 text-2xl font-semibold {{ $s['balance'] < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $rp($s['balance']) }} <span class="text-sm font-normal text-gray-500">saldo</span></div>
                        <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-full {{ $bar($pct) }}" style="width: {{ $pct }}%"></div></div>
                        <div class="mt-1 flex justify-between text-xs text-gray-500"><span>Anggaran {{ $rp($s['total']) }}</span><span>Terpakai {{ $rp($s['spent']) }} ({{ $pct }}%)</span></div>

                        <div class="mt-4 space-y-4">
                            @foreach ($s['kinds'] as $kind => $k)
                                @php $kp = $k['total'] > 0 ? min(100, round($k['spent'] / $k['total'] * 100, 1)) : 0; @endphp
                                <div class="rounded-xl bg-gray-50 p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs ring-1 {{ $kindBadge[$kind] }}">{{ $k['label'] }} <span class="opacity-70">· {{ $k['hint'] }}</span></span>
                                        <span class="text-sm font-semibold {{ $k['balance'] < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $rp($k['balance']) }}</span>
                                    </div>
                                    <div class="mt-2 h-1.5 rounded-full bg-gray-200 overflow-hidden"><div class="h-full {{ $bar($kp) }}" style="width: {{ $kp }}%"></div></div>
                                    <div class="mt-1 flex justify-between text-[11px] text-gray-500"><span>Anggaran {{ $rp($k['total']) }}</span><span>Terpakai {{ $rp($k['spent']) }}</span></div>
                                    <form method="POST" action="{{ route('budget.limits.set') }}" class="mt-2 flex items-end gap-2">
                                        @csrf <input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="division" value="{{ $div }}"><input type="hidden" name="kind" value="{{ $kind }}">
                                        <label class="flex-1 text-[11px] text-gray-500">Anggaran {{ $k['label'] }} {{ $s['label'] }} setahun
                                            <input data-rupiah type="text" inputmode="decimal" autocomplete="off" name="amount" value="{{ $k['limit_set'] || $k['total'] ? (float) $k['total'] : '' }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                                        </label>
                                        <button class="px-3 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-500">Simpan</button>
                                    </form>
                                    @unless ($k['limit_set'])<p class="text-[11px] text-amber-600 mt-1">Belum diisi manual, sementara memakai jumlah pos.</p>@endunless
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Catat realisasi --}}
            <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">Catat realisasi (mengurangi saldo)</div>
                <form method="POST" action="{{ route('budget.expenses.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end"
                      x-data="{ division: '{{ old('division', 'aplikasi') }}', kind: '{{ old('kind', 'opex') }}' }">
                    @csrf <input type="hidden" name="year" value="{{ $year }}">
                    <label class="text-xs text-gray-500">Divisi
                        <select name="division" x-model="division" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                            @foreach (\App\Models\BudgetItem::DIVISIONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-xs text-gray-500">Jenis
                        <select name="kind" x-model="kind" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                            @foreach (\App\Models\BudgetItem::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }} ({{ \App\Models\BudgetItem::KIND_HINTS[$k] }})</option>@endforeach
                        </select>
                    </label>
                    <label class="md:col-span-2 text-xs text-gray-500">Pos (opsional)
                        <select name="budget_item_id" @change="const o = $event.target.selectedOptions[0]; if (o && o.dataset.division) { division = o.dataset.division; kind = o.dataset.kind }" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">Tanpa pos, langsung ke divisi</option>
                            @foreach ($items->groupBy('division') as $div => $list)
                                <optgroup label="{{ \App\Models\BudgetItem::DIVISIONS[$div] ?? $div }}">
                                    @foreach ($list as $i)
                                        <option value="{{ $i->id }}" data-division="{{ $div }}" data-kind="{{ $i->kind }}" @selected(old('budget_item_id') == $i->id)>[{{ strtoupper($i->kind) }}] {{ $i->group_name ? $i->group_name.' / ' : '' }}{{ \Illuminate\Support\Str::limit($i->name, 55) }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs text-gray-500">Tanggal
                        <input type="date" name="spent_at" value="{{ old('spent_at', now()->toDateString()) }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    </label>
                    <label class="md:col-span-2 text-xs text-gray-500">Nominal (Rp)
                        <input data-rupiah type="text" inputmode="decimal" autocomplete="off" name="amount" value="{{ old('amount') }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    </label>
                    <label class="md:col-span-2 text-xs text-gray-500">No. invoice / PO
                        <input name="ref_no" value="{{ old('ref_no') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    </label>
                    <label class="md:col-span-2 text-xs text-gray-500">Keterangan
                        <input name="description" value="{{ old('description') }}" placeholder="mis. Bayar internet Moratelindo Januari" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    </label>
                    <div class="md:col-span-6"><button class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-500">Catat realisasi</button> <span class="text-xs text-gray-400 ml-2">Bila memilih pos, divisi dan jenis mengikuti pos.</span></div>
                </form>
            </div>

            {{-- Rincian pos per divisi dan jenis (opsional) --}}
            @foreach ($summary as $div => $s)
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                    <div class="text-sm font-semibold text-gray-900 mb-3">Rincian pos {{ $s['label'] }} <span class="text-xs font-normal text-gray-400">(opsional, rencana per pos)</span></div>
                    @php $any = false; @endphp
                    @foreach ($s['kinds'] as $kind => $k)
                        @continue($k['groups']->isEmpty())
                        @php $any = true; @endphp
                        <div class="mt-3 first:mt-0">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs ring-1 {{ $kindBadge[$kind] }}">{{ $k['label'] }}</span>
                                <span class="text-xs text-gray-500">jumlah pos {{ $rp($k['items_total']) }}</span>
                            </div>
                            @foreach ($k['groups'] as $group => $list)
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mt-2">{{ $group }}</div>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full text-sm"><tbody>
                                        @foreach ($list as $i)
                                            @php $pct = $i->total > 0 ? min(100, $i->used_percent) : ($i->spent > 0 ? 100 : 0); @endphp
                                            <tr class="border-b border-gray-100 hover:bg-gray-50">
                                                <td class="py-2 pr-3"><a href="{{ route('budget.items.show', $i) }}" class="text-gray-800 hover:text-indigo-600">{{ $i->name }}</a></td>
                                                <td class="py-2 pr-3 text-right text-gray-600 whitespace-nowrap">{{ $rp($i->total) }}</td>
                                                <td class="py-2 pr-3 text-right text-gray-600 whitespace-nowrap">{{ $rp($i->spent) }}</td>
                                                <td class="py-2 pr-3 text-right font-medium whitespace-nowrap {{ $i->balance < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $rp($i->balance) }}</td>
                                                <td class="py-2 w-28"><div class="h-1.5 rounded-full bg-gray-100 overflow-hidden"><div class="h-full {{ $bar($i->used_percent) }}" style="width: {{ $pct }}%"></div></div></td>
                                            </tr>
                                        @endforeach
                                    </tbody></table>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    @if (!$any)<p class="text-sm text-gray-500">Belum ada pos. Tidak wajib: realisasi bisa dicatat langsung ke divisi dan jenis.</p>
                    @else<p class="text-[11px] text-gray-400 mt-3">Kolom: anggaran, terpakai, saldo, persentase pemakaian. Klik nama pos untuk rincian per bulan dan riwayat realisasi.</p>@endif
                </div>
            @endforeach

            {{-- Realisasi terbaru --}}
            @if ($recent->isNotEmpty())
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">Realisasi terbaru</div>
                    @foreach ($recent as $e)
                        <div class="flex items-center justify-between gap-3 py-2 border-b border-gray-100 last:border-0 text-sm">
                            <div class="min-w-0 truncate text-gray-800">
                                <span class="inline-block px-1.5 rounded ring-1 text-[10px] {{ $kindBadge[$e->kind] ?? '' }}">{{ strtoupper($e->kind) }}</span>
                                <span class="text-xs text-gray-400">{{ \App\Models\BudgetItem::DIVISIONS[$e->division] ?? $e->division }}</span>
                                @if ($e->item)<a href="{{ route('budget.items.show', $e->item) }}" class="hover:text-indigo-600">{{ $e->item->name }}</a>@endif
                                <span class="text-xs text-gray-500">{{ $e->description }}</span>
                            </div>
                            <span class="shrink-0 text-gray-500 text-xs">{{ $e->spent_at->format('d M Y') }}</span>
                            <span class="shrink-0 font-medium">{{ $rp($e->amount) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Tambah pos --}}
            <details class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 p-5">
                <summary class="cursor-pointer text-sm font-medium text-gray-800">+ Tambah pos anggaran</summary>
                <div class="mt-4">
                    @include('budget._item_form', ['item' => new \App\Models\BudgetItem(['year' => $year, 'division' => 'aplikasi', 'kind' => 'opex']), 'action' => route('budget.items.store'), 'method' => 'POST', 'submit' => 'Tambah pos'])
                </div>
            </details>
            <datalist id="budget-groups">@foreach ($items->pluck('group_name')->filter()->unique() as $g)<option value="{{ $g }}">@endforeach</datalist>
        </div>
    </div>
    @include('budget._rupiah')
</x-app-layout>
