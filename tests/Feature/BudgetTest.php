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

    public function test_tambah_dan_ubah_pos_menghitung_total_dari_bulan(): void
    {
        $user = $this->viewer();
        $this->actingAs($user)->post('/it-budget/items', [
            'year' => 2027, 'division' => 'infrastructure', 'name' => 'Internet', 'plan' => [0 => 100, 1 => 200],
        ])->assertSessionHasNoErrors();

        $item = BudgetItem::firstWhere('name', 'Internet');
        $this->assertSame(300.0, $item->total);
        $this->assertCount(12, $item->plan);

        $this->actingAs($user)->put("/it-budget/items/{$item->id}", [
            'year' => 2027, 'division' => 'infrastructure', 'name' => 'Internet', 'plan' => array_fill(0, 12, 50),
        ]);
        $this->assertSame(600.0, $item->fresh()->total);
    }
}
