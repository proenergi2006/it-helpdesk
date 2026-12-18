{{-- Form pos anggaran (tambah / ubah). $item: BudgetItem, $action, $method --}}
@php $plan = old('plan', $item->planMonths()); @endphp
<form method="POST" action="{{ $action }}" class="space-y-3"
      >
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <label class="text-xs text-gray-500">Tahun
            <input type="number" name="year" value="{{ old('year', $item->year) }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
        </label>
        <label class="text-xs text-gray-500">Divisi
            <select name="division" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                @foreach (\App\Models\BudgetItem::DIVISIONS as $k => $l)
                    <option value="{{ $k }}" @selected(old('division', $item->division) === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs text-gray-500">Jenis
            <select name="kind" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                @foreach (\App\Models\BudgetItem::KINDS as $k => $l)
                    <option value="{{ $k }}" @selected(old('kind', $item->kind ?: 'opex') === $k)>{{ $l }} ({{ \App\Models\BudgetItem::KIND_HINTS[$k] }})</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs text-gray-500">Kelompok
            <input name="group_name" value="{{ old('group_name', $item->group_name) }}" list="budget-groups" placeholder="mis. AI Subscription" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
        </label>
        <label class="text-xs text-gray-500">Nama pos
            <input name="name" value="{{ old('name', $item->name) }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm">
        </label>
    </div>
    <label class="block text-xs text-gray-500">Keterangan / alasan pengadaan
        <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-gray-300 text-sm">{{ old('description', $item->description) }}</textarea>
    </label>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <label class="text-xs text-gray-500">Total anggaran setahun (Rp)
            <input data-rupiah type="text" inputmode="decimal" autocomplete="off" name="total" value="{{ old('total', $item->exists ? (float) $item->total : '') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm" placeholder="mis. 12888000">
        </label>
        <label class="text-xs text-gray-500">Jadwal pembayaran
            <select name="timing" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                @php $timing = old('timing', $item->exists ? 'manual' : 'even'); @endphp
                <option value="even" @selected($timing === 'even')>Bagi rata 12 bulan (langganan bulanan)</option>
                @foreach (\App\Models\BudgetItem::MONTHS as $i => $m)
                    <option value="{{ $i + 1 }}" @selected($timing == $i + 1)>Sekali bayar di {{ $m }} (tahunan / pembelian)</option>
                @endforeach
                <option value="manual" @selected($timing === 'manual')>Pakai rincian per bulan di bawah</option>
            </select>
        </label>
        <p class="text-xs text-gray-400 md:self-end">Isi total lalu pilih jadwal, itu cukup. Rincian per bulan di bawah hanya dipakai bila jadwal "Pakai rincian per bulan".</p>
    </div>
    <details {{ $item->exists ? 'open' : '' }}>
        <summary class="cursor-pointer text-xs text-gray-500">Rincian anggaran per bulan (opsional)</summary>
        <div class="grid grid-cols-3 md:grid-cols-6 lg:grid-cols-12 gap-2 mt-2">
            @foreach (\App\Models\BudgetItem::MONTHS as $i => $m)
                <label class="text-[11px] text-gray-400">{{ $m }}
                    <input data-rupiah data-compact type="text" inputmode="decimal" autocomplete="off" name="plan[{{ $i }}]" value="{{ (float) ($plan[$i] ?? 0) ?: '' }}" class="mt-0.5 w-full rounded-md border-gray-300 text-xs px-1.5 py-1">
                </label>
            @endforeach
        </div>
    </details>
    <button class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-500">{{ $submit ?? 'Simpan' }}</button>
</form>
