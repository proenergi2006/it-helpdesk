<?php

namespace Tests\Feature;

use App\Models\BudgetExpense;
use App\Models\BudgetItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(string $email = 'iwan.hermawan@proenergi.co.id'): User
    {
        return User::factory()->create(['email' => $email, 'role' => 'it']);
    }

    private function item(array $over = []): BudgetItem
    {
        return BudgetItem::create($over + [
            'year' => 2027, 'division' => 'aplikasi', 'group_name' => 'AI', 'name' => 'Claude Pro',
            'plan' => array_fill(0, 12, 1000), 'total' => 12000,
        ]);
    }

    public function test_hanya_iwan_dan_reno_yang_bisa_membuka_menu(): void
    {
        $this->actingAs($this->viewer())->get('/it-budget')->assertOk();
        $this->actingAs($this->viewer('reno.oktavian@proenergi.com'))->get('/it-budget')->assertOk();

        $lain = User::factory()->create(['email' => 'fadli.fathur@proenergi.co.id', 'role' => 'it']);
        $this->actingAs($lain)->get('/it-budget')->assertForbidden();
        $this->actingAs($lain)->post('/it-budget/expenses', [])->assertForbidden();
        $this->get('/it-budget')->assertForbidden();
    }

    public function test_realisasi_mengurangi_saldo(): void
    {
        $item = $this->item();
        $user = $this->viewer();

        $this->actingAs($user)->post('/it-budget/expenses', [
            'budget_item_id' => $item->id, 'spent_at' => '2027-01-15', 'amount' => 4500, 'description' => 'Januari',
        ])->assertSessionHasNoErrors();

        $this->assertSame(7500.0, $item->fresh()->balance);
        $this->actingAs($user)->get('/it-budget?year=2027')->assertOk()->assertSee('Claude Pro');
        $this->actingAs($user)->get("/it-budget/items/{$item->id}")->assertOk()->assertSee('Januari');

        $expense = BudgetExpense::first();
        $this->actingAs($user)->delete("/it-budget/expenses/{$expense->id}");
        $this->assertSame(12000.0, $item->fresh()->balance);
    }

    public function test_anggaran_divisi_diisi_manual_dan_berkurang_otomatis_tanpa_pos(): void
    {
        $user = $this->viewer();

        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'infrastructure', 'kind' => 'opex', 'amount' => 1000000000])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'aplikasi', 'kind' => 'opex', 'amount' => 120000000]);

        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'infrastructure', 'kind' => 'opex', 'year' => 2027, 'spent_at' => '2027-01-10', 'amount' => 250000000, 'description' => 'Server baru'])
            ->assertSessionHas('success');
        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'aplikasi', 'kind' => 'opex', 'year' => 2027, 'spent_at' => '2027-01-12', 'amount' => 5000000]);

        $page = $this->actingAs($user)->get('/it-budget?year=2027')->assertOk();
        $page->assertSee('Rp 750.000.000')->assertSee('Rp 115.000.000')->assertSee('Rp 865.000.000')->assertSee('Server baru');

        // anggaran divisi bisa diubah, saldo ikut menyesuaikan; melebihi anggaran memberi peringatan
        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'aplikasi', 'kind' => 'opex', 'amount' => 4000000]);
        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'aplikasi', 'kind' => 'opex', 'year' => 2027, 'spent_at' => '2027-02-01', 'amount' => 1000])->assertSessionHas('error');

        $this->actingAs($user)->post('/it-budget/expenses', ['spent_at' => '2027-01-10', 'amount' => 1000])->assertSessionHasErrors('division');
    }

    public function test_nominal_berformat_rupiah_diterima(): void
    {
        $user = $this->viewer();

        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'infrastructure', 'kind' => 'opex', 'amount' => '1.549.190.000'])->assertSessionHasNoErrors();
        $this->assertSame(1549190000.0, \App\Models\BudgetLimit::first()->amount);

        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'infrastructure', 'kind' => 'opex', 'year' => 2027, 'spent_at' => '2027-01-10', 'amount' => 'Rp 2.500.000,50'])->assertSessionHasNoErrors();
        $this->assertSame(2500000.5, BudgetExpense::first()->amount);

        $this->actingAs($user)->post('/it-budget/items', ['year' => 2027, 'division' => 'aplikasi', 'kind' => 'opex', 'name' => 'Apple', 'total' => '1.772.100', 'timing' => '1']);
        $this->assertSame(1772100.0, BudgetItem::firstWhere('name', 'Apple')->total);

        $this->actingAs($user)->get('/it-budget?year=2027')->assertOk()->assertSee('data-rupiah', false);
    }

    public function test_opex_dan_capex_dipisah_per_divisi(): void
    {
        $user = $this->viewer();
        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'infrastructure', 'kind' => 'opex', 'amount' => 300000000]);
        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'infrastructure', 'kind' => 'capex', 'amount' => 1000000000]);

        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'infrastructure', 'kind' => 'capex', 'year' => 2027, 'spent_at' => '2027-03-01', 'amount' => 615000000, 'description' => 'Server Monitoring']);
        $this->actingAs($user)->post('/it-budget/expenses', ['division' => 'infrastructure', 'kind' => 'opex', 'year' => 2027, 'spent_at' => '2027-03-02', 'amount' => 6105000, 'description' => 'M365']);

        $page = $this->actingAs($user)->get('/it-budget?year=2027')->assertOk();
        $page->assertSee('Rp 385.000.000')->assertSee('Rp 293.895.000')->assertSee('Rp 1.300.000.000');

        // pos capex: realisasi lewat pos mengikuti jenis pos
        $capex = $this->item(['division' => 'infrastructure', 'kind' => 'capex', 'name' => 'UPS', 'total' => 60000000]);
        $this->actingAs($user)->post('/it-budget/expenses', ['budget_item_id' => $capex->id, 'spent_at' => '2027-01-05', 'amount' => 60000000]);
        $this->assertSame('capex', BudgetExpense::latest('id')->first()->kind);

        $this->actingAs($user)->post('/it-budget/limits', ['year' => 2027, 'division' => 'aplikasi', 'amount' => 1])->assertSessionHasErrors('kind');
    }

    public function test_realisasi_berlebih_diberi_peringatan_dan_pos_berealisasi_tidak_bisa_dihapus(): void
    {
        $item = $this->item();
        $user = $this->viewer();

        $this->actingAs($user)->post('/it-budget/expenses', ['budget_item_id' => $item->id, 'spent_at' => '2027-02-01', 'amount' => 15000])
            ->assertSessionHas('error');
        $this->assertSame(-3000.0, $item->fresh()->balance);

        $this->actingAs($user)->delete("/it-budget/items/{$item->id}")->assertSessionHas('error');
        $this->assertNotNull(BudgetItem::find($item->id));
    }

    public function test_pos_dengan_total_dan_jadwal_atau_tanpa_anggaran(): void
    {
        $user = $this->viewer();
        $base = ['year' => 2027, 'division' => 'aplikasi', 'kind' => 'opex'];

        $this->actingAs($user)->post('/it-budget/items', $base + ['name' => 'Bulanan', 'total' => 1200, 'timing' => 'even']);
        $this->assertSame(1200.0, BudgetItem::firstWhere('name', 'Bulanan')->total);
        $this->assertSame(100.0, BudgetItem::firstWhere('name', 'Bulanan')->planMonths()[5]);

        $this->actingAs($user)->post('/it-budget/items', $base + ['name' => 'Tahunan', 'total' => 1772100, 'timing' => '1']);
        $tahunan = BudgetItem::firstWhere('name', 'Tahunan');
        $this->assertSame(1772100.0, $tahunan->total);
        $this->assertSame(1772100.0, $tahunan->planMonths()[0]);
        $this->assertSame(0.0, $tahunan->planMonths()[1]);

        $this->actingAs($user)->post('/it-budget/items', $base + ['name' => 'Kosong', 'timing' => 'even'])->assertSessionHasErrors('total');
        $this->assertNull(BudgetItem::firstWhere('name', 'Kosong'));
    }

    public function test_tambah_dan_ubah_pos_menghitung_total_dari_bulan(): void
    {
        $user = $this->viewer();
        $this->actingAs($user)->post('/it-budget/items', [
            'year' => 2027, 'division' => 'infrastructure', 'kind' => 'capex', 'name' => 'Internet', 'timing' => 'manual', 'plan' => [0 => 100, 1 => 200],
        ])->assertSessionHasNoErrors();

        $item = BudgetItem::firstWhere('name', 'Internet');
        $this->assertSame(300.0, $item->total);
        $this->assertCount(12, $item->plan);

        $this->actingAs($user)->put("/it-budget/items/{$item->id}", [
            'year' => 2027, 'division' => 'infrastructure', 'kind' => 'capex', 'name' => 'Internet', 'timing' => 'manual', 'plan' => array_fill(0, 12, 50),
        ]);
        $this->assertSame(600.0, $item->fresh()->total);
    }
}
