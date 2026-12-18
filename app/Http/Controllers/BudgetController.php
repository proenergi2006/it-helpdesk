<?php

namespace App\Http\Controllers;

use App\Models\BudgetExpense;
use App\Models\BudgetItem;
use App\Models\BudgetLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BudgetController extends Controller
{
    // Hanya email yang terdaftar di config yang boleh membuka IT Budgeting
    public static function allows($user): bool
    {
        return $user && in_array(strtolower((string) $user->email), array_map('strtolower', config('helpdesk.budget_viewers', [])), true);
    }

    // Terima nominal berformat rupiah ("1.500.000" atau "1.500.000,50") sebagai angka biasa
    private function normalizeMoney(Request $request): void
    {
        $clean = function ($v) {
            if (!is_string($v)) {
                return $v;
            }
            $v = trim(str_replace(['Rp', ' '], '', $v));
            if (str_contains($v, ',')) {
                return str_replace(',', '.', str_replace('.', '', $v));
            }

            return preg_match('/^\d{1,3}(\.\d{3})+$/', $v) ? str_replace('.', '', $v) : $v;
        };

        foreach (['amount', 'total'] as $key) {
            if ($request->has($key)) {
                $request->merge([$key => $clean($request->input($key))]);
            }
        }
        if (is_array($request->input('plan'))) {
            $request->merge(['plan' => array_map($clean, $request->input('plan'))]);
        }
    }

    public function index(Request $request)
    {
        $year = (int) ($request->query('year') ?: max(BudgetItem::max('year'), BudgetLimit::max('year')) ?: 2027);

        $items = BudgetItem::where('year', $year)->withSum('expenses', 'amount')->orderBy('sort')->orderBy('id')->get();

        // Anggaran setahun per divisi dan jenis (OPEX / CAPEX): diisi manual; bila belum diisi, memakai jumlah pos
        $limits = BudgetLimit::where('year', $year)->get()->mapWithKeys(fn ($l) => [$l->division.'|'.$l->kind => (float) $l->amount]);
        $spentBy = BudgetExpense::where('year', $year)->selectRaw('division, kind, sum(amount) as total')->groupBy('division', 'kind')->get()
            ->mapWithKeys(fn ($r) => [$r->division.'|'.$r->kind => (float) $r->total]);

        $summary = [];
        foreach (BudgetItem::DIVISIONS as $key => $label) {
            $kinds = [];
            foreach (BudgetItem::KINDS as $kind => $kindLabel) {
                $list = $items->where('division', $key)->where('kind', $kind);
                $itemsTotal = (float) $list->sum('total');
                $total = $limits->has("$key|$kind") ? $limits["$key|$kind"] : $itemsTotal;
                $spent = (float) ($spentBy["$key|$kind"] ?? 0);
                $kinds[$kind] = [
                    'label' => $kindLabel, 'hint' => BudgetItem::KIND_HINTS[$kind], 'total' => $total, 'spent' => $spent, 'balance' => $total - $spent,
                    'limit_set' => $limits->has("$key|$kind"), 'items_total' => $itemsTotal,
                    'groups' => $list->groupBy(fn ($i) => $i->group_name ?: 'Lainnya'),
                ];
            }
            $total = array_sum(array_column($kinds, 'total'));
            $spent = array_sum(array_column($kinds, 'spent'));
            $summary[$key] = [
                'label' => $label, 'total' => $total, 'spent' => $spent, 'balance' => $total - $spent,
                'kinds' => $kinds, 'items_total' => array_sum(array_column($kinds, 'items_total')),
            ];
        }

        $years = BudgetItem::select('year')->distinct()->pluck('year')->merge(BudgetLimit::select('year')->distinct()->pluck('year'))
            ->push($year)->unique()->sortDesc()->values();

        $recent = BudgetExpense::with('item', 'creator')->where('year', $year)->latest('spent_at')->latest('id')->limit(10)->get();

        return view('budget.index', compact('year', 'years', 'items', 'summary', 'recent'));
    }

    public function showItem(BudgetItem $item)
    {
        $item->loadSum('expenses', 'amount');
        $expenses = $item->expenses()->with('creator')->get();

        // realisasi per bulan di tahun anggaran; sisanya (di luar tahun) dipisah
        $byMonth = array_fill(0, 12, 0.0);
        $outside = 0.0;
        foreach ($expenses as $e) {
            if ((int) $e->spent_at->year === (int) $item->year) {
                $byMonth[$e->spent_at->month - 1] += $e->amount;
            } else {
                $outside += $e->amount;
            }
        }

        return view('budget.show', compact('item', 'expenses', 'byMonth', 'outside'));
    }

    private function itemRules(): array
    {
        return [
            'year'        => 'required|integer|min:2020|max:2100',
            'division'    => 'required|in:'.implode(',', array_keys(BudgetItem::DIVISIONS)),
            'kind'        => 'required|in:'.implode(',', array_keys(BudgetItem::KINDS)),
            'group_name'  => 'nullable|string|max:255',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'total'       => 'nullable|numeric|min:0|max:100000000000',
            'timing'      => 'nullable|in:manual,even,1,2,3,4,5,6,7,8,9,10,11,12',
            'plan'        => 'nullable|array|max:12',
            'plan.*'      => 'nullable|numeric|min:0|max:100000000000',
        ];
    }

    // Anggaran per bulan: dari total + jadwal (bagi rata / sekali di bulan tertentu), atau dari 12 kotak bulanan
    private function planFrom(array $data): array
    {
        $total = (float) ($data['total'] ?? 0);
        $timing = $data['timing'] ?? 'manual';
        $monthly = array_map(fn ($i) => (float) ($data['plan'][$i] ?? 0), range(0, 11));

        if ($total > 0 && $timing !== 'manual') {
            $plan = $timing === 'even' ? array_fill(0, 12, round($total / 12, 2)) : array_replace(array_fill(0, 12, 0.0), [(int) $timing - 1 => $total]);
        } elseif (array_sum($monthly) > 0) {
            $plan = $monthly;
        } elseif ($total > 0) {
            $plan = array_fill(0, 12, round($total / 12, 2));
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages(['total' => 'Isi total anggaran, atau anggaran per bulan, minimal salah satunya.']);
        }

        return ['plan' => $plan, 'total' => array_sum($plan)];
    }

    public function storeItem(Request $request)
    {
        $this->normalizeMoney($request);
        $data = $request->validate($this->itemRules());

        $item = BudgetItem::create(array_merge(
            collect($data)->except(['plan', 'total', 'timing'])->all(),
            $this->planFrom($data),
            ['sort' => (int) BudgetItem::where('year', $data['year'])->max('sort') + 1, 'created_by' => Auth::id()]
        ));

        return redirect()->route('budget.index', ['year' => $item->year])->with('success', "Pos \"{$item->name}\" ditambahkan.");
    }

    public function updateItem(Request $request, BudgetItem $item)
    {
        $this->normalizeMoney($request);
        $data = $request->validate($this->itemRules());
        $item->update(array_merge(collect($data)->except(['plan', 'total', 'timing'])->all(), $this->planFrom($data)));

        return redirect()->route('budget.items.show', $item)->with('success', 'Pos anggaran diperbarui.');
    }

    public function destroyItem(BudgetItem $item)
    {
        if ($item->expenses()->exists()) {
            return back()->with('error', 'Pos ini sudah punya realisasi, hapus realisasinya dulu.');
        }

        $item->delete();

        return redirect()->route('budget.index', ['year' => $item->year])->with('success', 'Pos anggaran dihapus.');
    }

    public function setLimit(Request $request)
    {
        $this->normalizeMoney($request);
        $data = $request->validate([
            'year'     => 'required|integer|min:2020|max:2100',
            'division' => 'required|in:'.implode(',', array_keys(BudgetItem::DIVISIONS)),
            'kind'     => 'required|in:'.implode(',', array_keys(BudgetItem::KINDS)),
            'amount'   => 'required|numeric|min:0|max:100000000000000',
        ]);

        BudgetLimit::updateOrCreate(
            ['year' => $data['year'], 'division' => $data['division'], 'kind' => $data['kind']],
            ['amount' => $data['amount'], 'updated_by' => Auth::id()]
        );

        return back()->with('success', 'Anggaran '.BudgetItem::DIVISIONS[$data['division']].' '.BudgetItem::KINDS[$data['kind']].' '.$data['year'].' disimpan: Rp '.number_format($data['amount'], 0, ',', '.').'.');
    }

    public function storeExpense(Request $request)
    {
        $this->normalizeMoney($request);
        $data = $request->validate([
            'division'       => 'required_without:budget_item_id|nullable|in:'.implode(',', array_keys(BudgetItem::DIVISIONS)),
            'kind'           => 'required_without:budget_item_id|nullable|in:'.implode(',', array_keys(BudgetItem::KINDS)),
            'year'           => 'required_without:budget_item_id|nullable|integer|min:2020|max:2100',
            'budget_item_id' => 'nullable|exists:budget_items,id',
            'spent_at'       => 'required|date',
            'amount'         => 'required|numeric|gt:0|max:100000000000',
            'ref_no'         => 'nullable|string|max:100',
            'description'    => 'nullable|string|max:255',
        ]);

        // bila memilih pos, divisi dan tahun mengikuti pos itu
        if (!empty($data['budget_item_id'])) {
            $item = BudgetItem::find($data['budget_item_id']);
            $data['division'] = $item->division;
            $data['year'] = $item->year;
            $data['kind'] = $item->kind;
        }

        $expense = BudgetExpense::create($data + ['created_by' => Auth::id()]);

        $label = BudgetItem::DIVISIONS[$expense->division].' '.BudgetItem::KINDS[$expense->kind];
        $where = fn ($q) => $q->where('year', $expense->year)->where('division', $expense->division)->where('kind', $expense->kind);
        $total = (float) ($where(BudgetLimit::query())->value('amount') ?? $where(BudgetItem::query())->sum('total'));
        $balance = $total - (float) $where(BudgetExpense::query())->sum('amount');

        $msg = 'Realisasi Rp '.number_format($expense->amount, 0, ',', '.')." dicatat. Saldo $label {$expense->year}: Rp ".number_format($balance, 0, ',', '.').'.';

        return back()->with($balance < 0 ? 'error' : 'success', $balance < 0 ? $msg.' Perhatian: realisasi melebihi anggaran jenis ini.' : $msg);
    }

    public function destroyExpense(BudgetExpense $expense)
    {
        $expense->delete();

        return back()->with('success', 'Realisasi dihapus, saldo dikembalikan.');
    }
}
