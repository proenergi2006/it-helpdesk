<?php

namespace App\Console\Commands;

use App\Models\BudgetExpense;
use App\Models\BudgetItem;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Impor anggaran IT dari file "BP IT" (Aplikasi = sheet BP 2027, Infrastructure = Renewal + Fixed Asset)
class ImportBudget extends Command
{
    protected $signature = 'budget:import {file : Path file Excel BP IT} {--year=2027} {--fresh : Hapus pos tahun ini yang belum punya realisasi lalu impor ulang} {--dry-run : Hanya tampilkan hasil baca, tidak menyimpan}';

    protected $description = 'Impor pos anggaran IT (Aplikasi dan Infrastructure) dari Excel BP IT';

    private const SHEET_APP = 'BP 2027';
    private const SHEET_RENEWAL = 'BP IT (RenewalMonthYear)';
    private const SHEET_FIXED = 'Fixed Asset';

    public function handle(): int
    {
        ini_set('memory_limit', '1G');
        $file = $this->argument('file');
        $year = (int) $this->option('year');

        if (!is_file($file)) {
            $this->error("File tidak ditemukan: $file");

            return self::FAILURE;
        }

        $existing = BudgetItem::where('year', $year);
        if (!$this->option('dry-run') && $existing->exists()) {
            if (!$this->option('fresh')) {
                $this->error("Sudah ada pos anggaran $year. Pakai --fresh untuk impor ulang (hanya jika belum ada realisasi).");

                return self::FAILURE;
            }
            if (BudgetExpense::whereIn('budget_item_id', $existing->pluck('id'))->exists()) {
                $this->error('Ada realisasi di pos tahun ini, impor ulang dibatalkan supaya data tidak hilang.');

                return self::FAILURE;
            }
        }

        $rows = [];
        foreach ([[self::SHEET_APP, 'readApplications', 'aplikasi', 'opex'], [self::SHEET_RENEWAL, 'readRenewal', 'infrastructure', 'opex'], [self::SHEET_FIXED, 'readFixedAssets', 'infrastructure', 'capex']] as [$sheet, $method, $division, $kind]) {
            $ws = $this->sheet($file, $sheet);
            if (!$ws) {
                $this->error("Sheet \"$sheet\" tidak ditemukan.");

                return self::FAILURE;
            }
            $found = $this->$method($ws);
            $this->line(sprintf('%-28s %3d pos  Rp %s', $sheet, count($found), number_format(array_sum(array_column($found, 'total')), 0, ',', '.')));
            foreach ($found as $r) {
                $rows[] = $r + ['division' => $division, 'kind' => $kind];
            }
        }

        $this->warnDuplicates($rows);

        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($rows, $year) {
            if ($this->option('fresh')) {
                BudgetItem::where('year', $year)->delete();
            }
            foreach ($rows as $n => $r) {
                BudgetItem::create($r + ['year' => $year, 'sort' => $n + 1]);
            }
        });

        $this->info(count($rows)." pos anggaran $year diimpor.");

        return self::SUCCESS;
    }

    private function sheet(string $file, string $name): ?Worksheet
    {
        $reader = IOFactory::createReaderForFile($file);
        $reader->setLoadSheetsOnly([$name]);

        return $reader->load($file)->getSheetByName($name);
    }

    private function val(Worksheet $ws, string $cell)
    {
        $v = $ws->getCell($cell)->getCalculatedValue();

        return is_string($v) ? trim($v) : $v;
    }

    private function num(Worksheet $ws, string $cell): float
    {
        $v = $this->val($ws, $cell);

        return is_numeric($v) ? (float) $v : 0.0;
    }

    private function months(Worksheet $ws, int $row, array $cols): array
    {
        return array_map(fn ($c) => round($this->num($ws, $c.$row), 2), $cols);
    }

    // Nama bulan (Jan, January, Sept, Jan-Dec) => anggaran total ditaruh di bulan itu, atau dibagi rata 12
    private function byTiming(float $total, ?string $timing): array
    {
        $plan = array_fill(0, 12, 0.0);
        $t = strtolower(trim((string) $timing));
        if ($t === '' || str_contains($t, '-') || str_contains($t, 'year')) {
            return array_fill(0, 12, round($total / 12, 2));
        }
        $map = ['jan' => 0, 'feb' => 1, 'mar' => 2, 'apr' => 3, 'may' => 4, 'mei' => 4, 'jun' => 5, 'jul' => 6, 'aug' => 7, 'agu' => 7, 'sep' => 8, 'oct' => 9, 'okt' => 9, 'nov' => 10, 'dec' => 11, 'des' => 11];
        $plan[$map[substr($t, 0, 3)] ?? 0] = $total;

        return $plan;
    }

    private function readApplications(Worksheet $ws): array
    {
        $cols = ['J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U'];
        $out = [];
        $group = $note = null;
        for ($r = 6; $r <= $ws->getHighestRow(); $r++) {
            $b = $this->val($ws, "B$r");
            $c = $this->val($ws, "C$r");
            if (stripos((string) $b, 'Total') === 0) {
                break;
            }
            if ($b) {
                $group = $b;
                $note = $this->val($ws, "W$r") ?: null;
            }
            if (!$c) {
                continue;
            }
            $plan = $this->months($ws, $r, $cols);
            $desc = trim(($this->val($ws, "E$r") ?: '').($note ? "\nCatatan: $note" : ''));
            $out[] = ['group_name' => $group, 'name' => $c, 'description' => $desc ?: null, 'plan' => $plan, 'total' => array_sum($plan)];
        }

        return $out;
    }

    private function readRenewal(Worksheet $ws): array
    {
        $cols = ['X', 'Y', 'Z', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI'];
        $out = [];
        $group = null;
        for ($r = 7; $r <= 60; $r++) {
            $c = $this->val($ws, "C$r");
            $h = $this->num($ws, "H$r");
            if (!$c) {
                continue;
            }
            if (!$this->num($ws, "G$r") && !$h && !$this->val($ws, "A$r")) {
                $group = $c; // baris judul kelompok

                continue;
            }
            if ($h <= 0) {
                continue; // anggaran dipegang departemen lain (mis. Accurate = Finance)
            }
            $plan = $this->months($ws, $r, $cols);
            if (abs(array_sum($plan) - $h) > 1) {
                $plan = $this->byTiming($h, $this->val($ws, "I$r"));
            }
            $out[] = ['group_name' => $group, 'name' => preg_replace('/\s+/', ' ', $c), 'description' => $this->val($ws, "D$r") ?: null, 'plan' => $plan, 'total' => $h];
        }

        return $out;
    }

    private function readFixedAssets(Worksheet $ws): array
    {
        $out = [];
        for ($r = 44; $r <= 109; $r++) {
            $c = $this->val($ws, "C$r");
            $amount = $this->num($ws, "F$r");
            if (!$c || $amount <= 0) {
                continue;
            }
            $unit = (int) $this->num($ws, "E$r");
            $loc = $this->val($ws, "H$r") ?: 'Lainnya';
            $life = $this->val($ws, "I$r");
            $desc = trim(($this->val($ws, "D$r") ?: '').($life ? "\nMasa pakai: ".str_replace("\n", ' ', $life) : ''));
            $out[] = [
                'group_name' => "Investasi IT - $loc",
                'name' => $c.($unit > 1 ? " ($unit unit)" : ''),
                'description' => $desc ?: null,
                'plan' => $this->byTiming($amount, $this->val($ws, "G$r")),
                'total' => $amount,
            ];
        }

        return $out;
    }

    // Baris kembar di Excel (nama, kelompok, nominal sama) kemungkinan salah ketik, beri tahu pengguna
    private function warnDuplicates(array $rows): void
    {
        $seen = [];
        foreach ($rows as $r) {
            $key = $r['name'].'|'.$r['group_name'].'|'.$r['total'].'|'.($r['description'] ?? '');
            if (isset($seen[$key])) {
                $this->warn("Mungkin dobel: \"{$r['name']}\" ({$r['group_name']}) Rp ".number_format($r['total'], 0, ',', '.'));
            }
            $seen[$key] = true;
        }
    }
}
