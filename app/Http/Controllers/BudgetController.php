<?php

namespace App\Http\Controllers;

use App\Models\BudgetExpense;
use App\Models\BudgetItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BudgetController extends Controller
{
    // Hanya email yang terdaftar di config yang boleh membuka IT Budgeting
    public static function allows($user): bool
    {
        return $user && in_array(strtolower((string) $user->email), array_map('strtolower', config('helpdesk.budget_viewers', [])), true);
    }

    public function index(Request $request)
    {
        $year = (int) ($request->query('year') ?: BudgetItem::max('year') ?: 2027);

        $items = BudgetItem::where('year', $year)->withSum('expenses', 'amount')->orderBy('sort')->orderBy('id')->get();

        $summary = [];
        foreach (BudgetItem::DIVISIONS as $key => $label) {
            $list = $items->where('division', $key);
            $total = $list->sum('total');
            $spent = $list->sum(fn ($i) => $i->spent);
            $summary[$key] = [
                'label' => $label, 'total' => $total, 'spent' => $spent, 'balance' => $total - $spent,
                'percent' => $total > 0 ? round($spent / $total * 100, 1) : 0,
                'groups' => $list->groupBy(fn ($i) => $i->group_name ?: 'Lainnya'),
            ];
        }

        $years = BudgetItem::select('year')->distinct()->orderByDesc('year')->pluck('year');
        if (!$years->contains($year)) {
            $years = $years->push($year)->sortDesc()->values();
        }

        $recent = BudgetExpense::with('item', 'creator')->whereHas('item', fn ($q) => $q->where('year', $year))
            ->latest('spent_at')->latest('id')->limit(10)->get();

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
            'group_name'  => 'nullable|string|max:255',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'plan'        => 'nullable|array|max:12',
            'plan.*'      => 'nullable|numeric|min:0|max:100000000000',
        ];
    }

    private function planFrom(array $data): array
    {
        $plan = array_map(fn ($i) => (float) ($data['plan'][$i] ?? 0), range(0, 11));

        return ['plan' => $plan, 'total' => array_sum($plan)];
    }

    public function storeItem(Request $request)
    {
        $data = $request->validate($this->itemRules());

        $item = BudgetItem::create(array_merge(
            collect($data)->except('plan')->all(),
            $this->planFrom($data),
            ['sort' => (int) BudgetItem::where('year', $data['year'])->max('sort') + 1, 'created_by' => Auth::id()]
        ));

        return redirect()->route('budget.index', ['year' => $item->year])->with('success', "Pos \"{$item->name}\" ditambahkan.");
    }

    public function updateItem(Request $request, BudgetItem $item)
    {
        $data = $request->validate($this->itemRules());
        $item->update(array_merge(collect($data)->except('plan')->all(), $this->planFrom($data)));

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

    public function storeExpense(Request $request)
    {
        $data = $request->validate([
            'budget_item_id' => 'required|exists:budget_items,id',
            'spent_at'       => 'required|date',
            'amount'         => 'required|numeric|gt:0|max:100000000000',
            'ref_no'         => 'nullable|string|max:100',
            'description'    => 'nullable|string|max:255',
        ]);

        $expense = BudgetExpense::create($data + ['created_by' => Auth::id()]);
        $item = $expense->item()->withSum('expenses', 'amount')->first();

        $note = $item->balance < 0 ? ' Perhatian: realisasi melebihi anggaran pos ini.' : '';

        return back()->with($item->balance < 0 ? 'error' : 'success',
            'Realisasi Rp '.number_format($expense->amount, 0, ',', '.')." dicatat. Saldo \"{$item->name}\": Rp ".number_format($item->balance, 0, ',', '.').'.'.$note);
    }

    public function destroyExpense(BudgetExpense $expense)
    {
        $expense->delete();

        return back()->with('success', 'Realisasi dihapus, saldo dikembalikan.');
    }
}
