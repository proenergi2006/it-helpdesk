{{-- Form pos anggaran (tambah / ubah). $item: BudgetItem, $action, $method --}}
@php $plan = old('plan', $item->planMonths()); @endphp
<form method="POST" action="{{ $action }}" class="space-y-3"
      x-data="{ total: '', fill() { if (this.total === '') return; const v = Math.round(this.total / 12); this.$root.querySelectorAll('[data-plan]').forEach(e => e.value = v); } }">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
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
    <div>
        <div class="flex flex-wrap items-center gap-2 mb-1">
            <span class="text-xs text-gray-500">Anggaran per bulan (Rp). Total pos = jumlah 12 bulan.</span>
            <input type="number" x-model="total" placeholder="Total setahun" class="w-36 rounded-lg border-gray-300 text-xs py-1">
            <button type="button" @click="fill()" class="text-xs text-indigo-600 hover:underline">Bagi rata 12 bulan</button>
        </div>
        <div class="grid grid-cols-3 md:grid-cols-6 lg:grid-cols-12 gap-2">
            @foreach (\App\Models\BudgetItem::MONTHS as $i => $m)
                <label class="text-[11px] text-gray-400">{{ $m }}
                    <input type="number" step="any" min="0" name="plan[{{ $i }}]" data-plan value="{{ (float) ($plan[$i] ?? 0) ?: '' }}" class="mt-0.5 w-full rounded-md border-gray-300 text-xs px-1.5 py-1">
                </label>
            @endforeach
        </div>
    </div>
    <button class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-500">{{ $submit ?? 'Simpan' }}</button>
</form>
