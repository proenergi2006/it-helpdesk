<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetDocument;
use App\Models\AssetMutation;
use App\Models\AssetRepairPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AssetController extends Controller
{
    private const IMPORT_HEADERS = [
        'no_aset_accurate', 'departemen', 'nama', 'jenis', 'merk', 'model', 'serial_number', 'cabang', 'lokasi',
        'pengguna', 'departemen_pengguna', 'status', 'tanggal_beli', 'garansi_sampai',
        'processor', 'ram', 'storage', 'os', 'spesifikasi_lain', 'catatan',
        // kolom format GA / Logistik (boleh dikosongkan untuk aset IT)
        'subkategori', 'no_aset_lama', 'kelas', 'jumlah', 'harga_satuan', 'kondisi', 'status_ppn',
        'tanggal_disposal', 'alasan_disposal', 'no_ba_disposal', 'nilai_disposal',
        'no_permohonan_penghapusan', 'no_fpu_pr_po',
    ];

    // Filter daftar aset (dipakai halaman daftar dan export)
    private function filtered(Request $request)
    {
        $q = Asset::query()->orderByDesc('id');

        if ($request->filled('q')) {
            $term = '%'.$request->q.'%';
            $q->where(fn ($qq) => $qq
                ->where('code', 'like', $term)
                ->orWhere('legacy_code', 'like', $term)
                ->orWhere('accurate_no', 'like', $term)
                ->orWhere('name', 'like', $term)
                ->orWhere('subcategory', 'like', $term)
                ->orWhere('serial_number', 'like', $term)
                ->orWhere('user_name', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)));
        }
        if ($request->filled('review')) {
            $q->review($request->input('review'));
        }
        foreach (['type', 'cabang', 'status', 'department', 'user_department', 'asset_class'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->input($f));
            }
        }

        $sort = $request->input('sort');
        if (in_array($sort, ['purchase_asc', 'purchase_desc'], true)) {
            $q->reorder()->orderByRaw('purchase_date is null')->orderBy('purchase_date', $sort === 'purchase_asc' ? 'asc' : 'desc')->orderBy('id');
        }

        return $q;
    }

    public function index(Request $request)
    {
        $assets = $this->filtered($request)->with(['user', 'documents'])->withCount('tickets')->paginate(20)->withQueryString();
        $userDepartments = Asset::query()->whereNotNull('user_department')->distinct()->orderBy('user_department')->pluck('user_department');

        return view('assets.index', compact('assets', 'userDepartments'));
    }

    public function dashboard()
    {
        $today = now()->startOfDay();
        $live = fn () => Asset::query()->where('status', '!=', 'disposal');
        $group = fn (string $col) => $live()->whereNotNull($col)->selectRaw("$col as label, count(*) as total")
            ->groupBy($col)->orderByDesc('total')->pluck('total', 'label');

        $repairCost = function ($from) {
            return (float) \Illuminate\Support\Facades\DB::table('asset_repair_parts as p')
                ->join('asset_repairs as r', 'r.id', '=', 'p.asset_repair_id')
                ->join('assets as a', 'a.id', '=', 'r.asset_id')
                ->when(Asset::restrictedDepartment(), fn ($q, $dept) => $q->where('a.department', $dept))
                ->where('r.repaired_at', '>=', $from)
                ->sum(\Illuminate\Support\Facades\DB::raw('p.qty * coalesce(p.cost, 0)'));
        };

        $audit = \App\Models\AssetAudit::current();
        $auditTotal = $audit?->assetsInScope()->count() ?? 0;
        $auditDone = $audit ? $audit->assetsInScope()->whereIn('id', $audit->items()->pluck('asset_id'))->count() : 0;

        $aging = [];
        foreach (Asset::AGING_RULES as $key => $rule) {
            $aging[$key] = $rule + ['assets' => Asset::aging($key)->with(['user', 'checks'])->orderBy('purchase_date')->get()];
        }

        $data = [
            'aging'        => $aging,
            'total'        => Asset::count(),
            'live'         => $live()->count(),
            'byStatus'     => Asset::selectRaw('status as label, count(*) as total')->groupBy('status')->pluck('total', 'label'),
            'byType'       => $group('type'),
            'byCabang'     => $group('cabang'),
            'byDepartment' => $group('user_department'),
            'warrantyExpired'  => $live()->whereNotNull('warranty_until')->where('warranty_until', '<', $today)->count(),
            'warrantySoon'     => $live()->whereBetween('warranty_until', [$today, $today->copy()->addDays(60)])->orderBy('warranty_until')->limit(8)->get(),
            'repairsMonth'     => \App\Models\AssetRepair::whereHas('asset')->where('repaired_at', '>=', now()->startOfMonth())->count(),
            'costMonth'        => $repairCost(now()->startOfMonth()),
            'costYear'         => $repairCost(now()->startOfYear()),
            'topRepaired'      => Asset::withCount('repairs')->having('repairs_count', '>', 0)->orderByDesc('repairs_count')->limit(5)->get(),
            'recentRepairs'    => \App\Models\AssetRepair::whereHas('asset')->with('asset')->latest('repaired_at')->latest('id')->limit(5)->get(),
            'recentMutations'  => \App\Models\AssetMutation::whereHas('asset')->with('asset')->latest('mutated_at')->latest('id')->limit(5)->get(),
            'openTickets'      => \App\Models\Ticket::whereIn('asset_id', Asset::select('id'))->whereIn('status', ['open', 'in_progress'])->count(),
            'audit'            => $audit,
            'auditTotal'       => $auditTotal,
            'auditDone'        => $auditDone,
            'noHolder'         => $live()->whereNull('user_id')->whereNull('user_name')->count(),
            'noPhoto'          => $live()->whereNull('photo_path')->count(),
            'noDepartment'     => $live()->whereNull('user_department')->count(),
            'noSerial'         => $live()->whereNull('serial_number')->where('no_serial', false)->count(),
            'capex'            => ['count' => $live()->where('asset_class', 'asset')->count(), 'value' => (float) $live()->where('asset_class', 'asset')->sum(\Illuminate\Support\Facades\DB::raw('coalesce(acquisition_amount, 0) * qty'))],
            'opex'             => ['count' => $live()->where('asset_class', 'inventory')->count(), 'value' => (float) $live()->where('asset_class', 'inventory')->sum(\Illuminate\Support\Facades\DB::raw('coalesce(acquisition_amount, 0) * qty'))],
            'reviewCounts'     => collect(['belum_klasifikasi', 'asset_murah', 'inventory_mahal', 'tanpa_harga'])
                ->mapWithKeys(fn ($k) => [$k => $live()->review($k)->count()]),
            'noAccurate'       => $live()->whereNull('accurate_no')->count(),
            'docIncomplete'    => $live()->where(fn ($q) => $q->whereNull('photo_path')
                ->orWhereRaw('(select count(*) from asset_documents d where d.asset_id = assets.id) < 3'))->count(),
        ];

        return view('assets.dashboard', $data);
    }

    public function create()
    {
        return view('assets.form', ['asset' => new Asset(['status' => 'aktif']), 'users' => $this->users()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        unset($data['photo'], $data['remove_photo'], $data['doc_box'], $data['doc_serial'], $data['doc_receipt']);

        $asset = Asset::create($data + ['created_by' => Auth::id()]);
        $this->savePhoto($request, $asset);
        foreach (['box' => 'doc_box', 'serial' => 'doc_serial', 'receipt' => 'doc_receipt'] as $type => $field) {
            if ($request->hasFile($field)) {
                $this->saveDocument($asset, $type, $request->file($field));
            }
        }

        $msg = "Aset {$asset->code} berhasil ditambahkan.";
        // tombol "Simpan & Tambah Baru" / "Simpan & Salin": lanjut input tanpa kembali ke daftar
        if ($request->input('then') === 'new') {
            return redirect()->route('assets.create')->with('success', $msg);
        }
        if ($request->input('then') === 'copy') {
            return redirect()->route('assets.copy', $asset)->with('success', $msg.' Silakan lengkapi salinannya.');
        }

        return redirect()->route('assets.show', $asset)->with('success', $msg);
    }

    public function show(Asset $asset)
    {
        $asset->load([
            'user',
            'tickets' => fn ($q) => $q->with('takenByUser')->limit(50),
            'repairs.parts', 'repairs.creator', 'repairs.ticket', 'repairs.photos',
            'mutations.creator', 'documents', 'checks.checker',
        ]);

        $users = $this->users();

        $openAudit = \App\Models\AssetAudit::current();

        // lampiran tiket (foto) yang bisa dipakai sebagai foto alasan perbaikan
        $ticketPhotos = \Illuminate\Support\Facades\DB::table('ticket_attachments')
            ->whereIn('ticket_id', $asset->tickets->pluck('id'))
            ->get(['id', 'ticket_id', 'file_name', 'file_path'])
            ->filter(fn ($f) => preg_match('/\.(jpe?g|png)$/i', $f->file_name))
            ->groupBy('ticket_id')
            ->map(fn ($rows) => $rows->map(fn ($f) => ['id' => $f->id, 'name' => $f->file_name, 'url' => asset('storage/'.$f->file_path)])->values());

        return view('assets.show', compact('asset', 'users', 'openAudit', 'ticketPhotos'));
    }

    public function edit(Asset $asset)
    {
        return view('assets.form', ['asset' => $asset, 'users' => $this->users()]);
    }

    public function update(Request $request, Asset $asset)
    {
        $data = $this->validated($request, $asset);
        unset($data['photo'], $data['remove_photo'], $data['doc_box'], $data['doc_serial'], $data['doc_receipt']);

        $location = [
            'cabang'          => $data['cabang'] ?? null,
            'location'        => $data['location'] ?? null,
            'user_id'         => $data['user_id'] ?? null,
            'user_name'       => $data['user_name'] ?? null,
            'user_department' => $data['user_department'] ?? null,
        ];
        unset($data['cabang'], $data['location'], $data['user_id'], $data['user_name'], $data['user_department']);

        $asset->update($data);
        $asset->mutateTo($location, 'Perubahan lewat edit data aset', null, Auth::id());
        $this->savePhoto($request, $asset);

        return redirect()->route('assets.show', $asset)->with('success', 'Aset berhasil diperbarui.');
    }

    // Salin aset: form tambah terisi dari aset sumber. Data unik dan lokasi dikosongkan agar diisi untuk cabang lain.
    public function copy(Asset $asset)
    {
        $new = $asset->replicate([
            'code', 'legacy_code', 'serial_number', 'accurate_no', 'old_asset_no', 'photo_path', 'user_id', 'user_name',
            'cabang', 'location', 'user_department', 'status', 'disposed_at', 'disposal_reason', 'disposal_ba_no', 'disposal_amount', 'no_serial',
        ]);
        $new->status = 'aktif';

        return view('assets.form', ['asset' => $new, 'users' => $this->users(), 'copyOf' => $asset]);
    }

    // Export ke Excel dengan kolom yang sama dengan template import, kolom pertama = kode aset.
    // Setelah diedit di Excel, file bisa diimpor kembali dan memperbarui aset berdasarkan kode aset.
    public function export(Request $request)
    {
        $ids = array_filter((array) $request->input('ids'), 'is_numeric');
        $query = $ids ? Asset::whereIn('id', $ids)->orderBy('id') : $this->filtered($request)->reorder()->orderBy('id');

        $ws = ($book = new Spreadsheet())->getActiveSheet();
        $ws->setTitle('Aset');
        $headers = array_merge(['kode_aset'], self::IMPORT_HEADERS, ['tanpa_serial']);
        $ws->fromArray([$headers]);

        $row = 2;
        foreach ($query->with('user')->cursor() as $a) {
            $d = fn ($v) => $v?->format('Y-m-d');
            $ws->fromArray([[
                $a->code, $a->accurate_no, $a->department, $a->name, $a->type, $a->brand, $a->model, $a->serial_number, $a->cabang, $a->location,
                $a->holder_name, $a->user_department, $a->status, $d($a->purchase_date), $d($a->warranty_until),
                $a->spec_cpu, $a->spec_ram, $a->spec_storage, $a->spec_os, $a->spec_other, $a->notes,
                $a->subcategory, $a->old_asset_no, $a->asset_class, $a->qty, $a->acquisition_amount, $a->condition_note, $a->vat_status,
                $d($a->disposed_at), $a->disposal_reason, $a->disposal_ba_no, $a->disposal_amount, $a->disposal_request_no, $a->disposal_ref_no, $a->no_serial ? 'ya' : '',
            ]], null, 'A'.$row++);
        }

        $ws->getStyle('A1:'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)).'1')->applyFromArray([
            'font' => ['bold' => true], 'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FED7AA']],
        ]);
        $ws->freezePane('B2');
        foreach (range(1, count($headers)) as $c) {
            $ws->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'aset-'.now()->format('Ymd-His').'.xlsx');
    }

    // ---- Aksi massal dari daftar aset ----

    private function pickedAssets(Request $request)
    {
        $ids = array_filter((array) $request->input('ids'), 'is_numeric');
        abort_if(empty($ids), 422, 'Pilih minimal satu aset.');

        return Asset::whereIn('id', $ids)->get();
    }

    public function bulkStatus(Request $request)
    {
        $request->validate(['status' => ['required', Rule::in(array_keys(Asset::STATUSES))]]);
        $assets = $this->pickedAssets($request);

        // disposal Asset perlu berita acara dan permohonan penghapusan: hanya lewat Edit. Inventory boleh massal.
        $skipped = collect();
        if ($request->status === 'disposal') {
            $skipped = $assets->filter(fn ($a) => $a->asset_class !== 'inventory');
            $assets = $assets->reject(fn ($a) => $a->asset_class !== 'inventory');
        }
        Asset::whereIn('id', $assets->pluck('id'))->update(['status' => $request->status]);

        $msg = $assets->count().' aset diubah statusnya menjadi '.Asset::STATUSES[$request->status].'.';
        if ($skipped->isNotEmpty()) {
            $msg .= ' Dilewati '.$skipped->count().' aset yang bukan Inventory: disposal Asset harus lewat Edit dengan No. BA dan permohonan penghapusan.';
        }

        return back()->with($assets->isNotEmpty() ? 'success' : 'error', $msg);
    }

    // Ubah klasifikasi Asset / Inventory banyak aset sekaligus (untuk merapikan kekeliruan pencatatan)
    public function bulkClass(Request $request)
    {
        $request->validate(['asset_class' => ['required', Rule::in(array_keys(Asset::ASSET_CLASSES))]]);
        $assets = $this->pickedAssets($request);
        Asset::whereIn('id', $assets->pluck('id'))->update(['asset_class' => $request->asset_class]);

        return back()->with('success', $assets->count().' aset diklasifikasikan sebagai '.Asset::ASSET_CLASSES[$request->asset_class].' ('.Asset::CLASS_BUDGET[$request->asset_class].').');
    }

    // Pindahkan banyak aset sekaligus; kolom yang dikosongkan tidak diubah. Tiap aset dicatat di riwayat mutasi.
    public function bulkMutate(Request $request)
    {
        $data = $request->validate([
            'cabang'          => ['nullable', 'string', 'max:50'],
            'location'        => ['nullable', 'string', 'max:150'],
            'user_department' => ['nullable', 'string', 'max:150'],
            'reason'          => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Alasan mutasi wajib diisi.']);

        if (!filled($data['cabang'] ?? null) && !filled($data['location'] ?? null) && !filled($data['user_department'] ?? null)) {
            return back()->with('error', 'Isi minimal satu tujuan: cabang, lokasi, atau departemen pengguna.');
        }

        $moved = 0;
        foreach ($this->pickedAssets($request) as $a) {
            $moved += (int) $a->mutateTo([
                'cabang'          => filled($data['cabang'] ?? null) ? $data['cabang'] : $a->cabang,
                'location'        => filled($data['location'] ?? null) ? $data['location'] : $a->location,
                'user_id'         => $a->user_id,
                'user_name'       => $a->user_name,
                'user_department' => filled($data['user_department'] ?? null) ? $data['user_department'] : $a->user_department,
            ], $data['reason'], null, Auth::id());
        }

        return back()->with('success', "{$moved} aset dipindahkan dan dicatat di riwayat mutasi.");
    }

    public function bulkDelete(Request $request)
    {
        $deleted = 0;
        $blocked = [];
        foreach ($this->pickedAssets($request) as $a) {
            if ($reason = $this->deleteBlocker($a)) {
                $blocked[] = "{$a->code} ({$reason})";
                continue;
            }
            $this->removeAsset($a);
            $deleted++;
        }

        $msg = "{$deleted} aset dihapus.";
        if ($blocked) {
            $msg .= ' Tidak bisa dihapus: '.implode('; ', array_slice($blocked, 0, 5)).(count($blocked) > 5 ? '; ...' : '').'. Ubah statusnya menjadi Disposal.';
        }

        return back()->with($deleted ? 'success' : 'error', $msg);
    }

    // Aset yang sudah punya riwayat kerja tidak boleh dihapus agar jejak audit tetap ada
    private function deleteBlocker(Asset $a): ?string
    {
        if ($a->tickets()->exists()) {
            return 'sudah ada tiket';
        }
        if ($a->repairs()->exists()) {
            return 'sudah ada perbaikan';
        }
        if (\App\Models\AssetAuditItem::where('asset_id', $a->id)->exists()) {
            return 'sudah masuk opname';
        }

        return null;
    }

    private function removeAsset(Asset $a): void
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        foreach ($a->documents as $doc) {
            $disk->delete($doc->path);
        }
        foreach ($a->mutations as $m) {
            $disk->delete(array_filter([$m->photo_path, $m->receipt_path]));
        }
        $a->documents()->delete();
        $a->mutations()->delete();
        $a->checks()->delete();
        $this->deletePhoto($a);
        $a->delete();
    }

    public function destroy(Asset $asset)
    {
        if ($reason = $this->deleteBlocker($asset)) {
            return back()->with('error', "Aset tidak bisa dihapus ({$reason}). Ubah statusnya menjadi Disposal.");
        }

        $this->removeAsset($asset);

        return redirect()->route('assets.index')->with('success', 'Aset dihapus.');
    }

    public function labels(Request $request)
    {
        $ids = array_filter((array) $request->input('ids'), 'is_numeric');
        abort_if(empty($ids), 404);

        $assets = Asset::whereIn('id', $ids)->orderBy('code')->get();

        return view('assets.labels', compact('assets'));
    }

    // Hasil scan QR (publik): petugas yang sudah login -> form cek kondisi, selain itu -> halaman aset
    // publik yang hanya menampilkan kode, nama, dan pemegang aset
    public function scan(string $code)
    {
        // tanpa pembatasan departemen: halaman publik harus bisa menampilkan aset mana pun
        $asset = Asset::withoutGlobalScopes()->byCode($code)->firstOrFail();

        // petugas (IT / GA / Logistik) langsung ke form cek kondisi; detail lengkap ada di tombol di halaman itu
        if (Auth::check() && $asset->isManageableBy(Auth::user())) {
            return redirect()->route('assets.scan.check', $asset->code);
        }

        return view('assets.public', compact('asset'));
    }

    // Cek kondisi aset dari hasil scan QR: kondisi, lokasi, ruangan. Tersimpan sebagai riwayat dan terlihat di detail aset.
    public function checkForm(string $code)
    {
        $asset = Asset::withoutGlobalScopes()->byCode($code)->firstOrFail();
        $last = $asset->checks()->with('checker')->first();

        return view('assets.check', compact('asset', 'last'));
    }

    public function checkStore(Request $request, string $code)
    {
        $asset = Asset::withoutGlobalScopes()->byCode($code)->firstOrFail();

        $data = $request->validate([
            'condition' => ['required', Rule::in(array_keys(\App\Models\AssetCheck::CONDITIONS))],
            'cabang'    => ['required', 'string', 'max:50'],
            'room'      => ['nullable', 'string', 'max:150'],
            'note'      => ['nullable', 'string', 'max:1000'],
        ], ['condition.required' => 'Pilih kondisi aset.', 'cabang.required' => 'Pilih lokasi (cabang).']);

        $mismatch = ($asset->cabang && $asset->cabang !== $data['cabang'])
            || (filled($asset->location) && filled($data['room']) && mb_strtolower(trim($asset->location)) !== mb_strtolower(trim($data['room'])));

        $check = $asset->checks()->create($data + ['location_mismatch' => $mismatch, 'checked_by' => Auth::id()]);

        // sekaligus dihitung terverifikasi pada opname yang sedang berjalan (bila user berhak mengelola aset ini)
        $audit = $asset->isManageableBy(Auth::user()) ? \App\Models\AssetAudit::current() : null;
        if ($audit && $audit->isOpen() && $audit->assetsInScope()->whereKey($asset->id)->exists()) {
            $audit->items()->firstOrCreate(
                ['asset_id' => $asset->id],
                ['scanned_by' => Auth::id(), 'scanned_at' => now(), 'note' => 'Cek kondisi: '.$check->condition_label]
            );
        }

        return redirect()->route('assets.scan.check', $asset->code)->with('checked', $check->id);
    }

    // Tombol "Buat Tiket" di halaman depan: wajib login, lalu form tiket terbuka dengan aset terisi
    public function scanTicket(string $code)
    {
        $asset = Asset::withoutGlobalScopes()->byCode($code)->firstOrFail();

        return redirect()->route('welcome', ['open_ticket' => 1, 'asset' => $asset->code]);
    }

    public function importForm()
    {
        return view('assets.import');
    }

    public function importTemplate(Request $request)
    {
        // template GA / Logistik (format Master Asset): untuk user GA / Logistik, atau IT dengan ?format=ga
        if ($request->input('format') === 'ga' || Asset::restrictedDepartment()) {
            return response()->streamDownload(function () {
                (new Xlsx(\App\Support\AssetGaTemplate::build()))->setPreCalculateFormulas(false)->save('php://output');
            }, 'template-import-aset-GA.xlsx');
        }

        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->fromArray([
            self::IMPORT_HEADERS,
            ['FA-00123', 'IT', 'Laptop Finance 01', 'Laptop', 'Lenovo', 'ThinkPad E14', 'PF3ABC12', 'Head Office', 'Lantai 2', 'Budi', 'Finance', 'aktif', '2024-03-15', '2027-03-15', 'Core i5 gen 11', '8GB', '512GB SSD', 'Windows 11', '', '', '', '', 'asset', '1', '', '', '', '', '', '', ''],
            ['', 'GA', 'AC Daikin 1 PK', 'Peralatan Kantor', 'Daikin', 'FTP25AV', '', 'Pontianak', 'Office Pontianak', 'GA', '', 'aktif', '2025-07-20', '', '', '', '', '', '', '', 'AC split kantor', '', 'inventory', '2', '4700000', 'Baik', '', '', '', '', ''],
        ]);

        return response()->streamDownload(function () use ($sheet) {
            (new Xlsx($sheet))->save('php://output');
        }, 'template-import-aset.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);

        $rows = IOFactory::load($request->file('file')->getRealPath())
            ->getActiveSheet()->toArray(null, true, false, false);

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        // format GA memakai "kategori" untuk jenis aset
        if (!in_array('jenis', $header, true) && ($k = array_search('kategori', $header, true)) !== false) {
            $header[$k] = 'jenis';
        }
        $missing = array_diff(['nama', 'jenis'], $header);
        if ($missing) {
            return back()->with('error', 'Kolom wajib tidak ditemukan: '.implode(', ', $missing).'. Gunakan template yang disediakan.');
        }

        $created = 0;
        $updated = 0;
        $skipped = [];
        $restricted = Asset::restrictedDepartment();

        foreach ($rows as $i => $row) {
            $data = [];
            foreach ($header as $col => $name) {
                $data[$name] = isset($row[$col]) ? trim((string) $row[$col]) : '';
            }

            if (($data['nama'] ?? '') === '' && ($data['jenis'] ?? '') === '') {
                continue; // baris kosong
            }

            $line = $i + 2;

            if (($data['nama'] ?? '') === '' || ($data['jenis'] ?? '') === '') {
                $skipped[] = "baris {$line}: nama dan jenis wajib diisi";
                continue;
            }

            $accurateNo = $this->cleanAccurateNo($data['no_aset_accurate'] ?? '');

            // kolom kode_aset (dari hasil export) memperbarui aset yang sama; selain itu dicocokkan lewat No. Accurate
            $kode = $data['kode_aset'] ?? '';
            $existing = null;
            if ($kode !== '') {
                $existing = Asset::byCode($kode)->first();
                if (!$existing) {
                    $skipped[] = "baris {$line}: kode aset {$kode} tidak ditemukan";
                    continue;
                }
            } elseif ($accurateNo) {
                $existing = Asset::where('accurate_no', $accurateNo)->first();
            }
            if ($accurateNo && !$existing && Asset::withoutGlobalScopes()->where('accurate_no', $accurateNo)->exists()) {
                $skipped[] = "baris {$line}: no. aset {$accurateNo} sudah dipakai departemen lain";
                continue;
            }

            $serial = $data['serial_number'] ?? '';
            if ($serial !== '' && Asset::withoutGlobalScopes()->where('serial_number', $serial)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
                $skipped[] = "baris {$line}: serial number {$serial} sudah terdaftar";
                continue;
            }

            $status = strtolower($data['status'] ?? '');

            // kolom pengguna: cocokkan dengan akun (nama/email), jika tidak ketemu simpan sebagai teks
            $holder = $data['pengguna'] ?? '';
            $holderUser = $holder !== ''
                ? \App\Models\User::whereRaw('lower(name) = ?', [strtolower($holder)])->orWhereRaw('lower(email) = ?', [strtolower($holder)])->first()
                : null;

            $attrs = [
                'accurate_no'    => $accurateNo,
                'name'           => $data['nama'],
                'type'           => Asset::GA_CATEGORY_ALIASES[strtolower($data['jenis'])] ?? $data['jenis'],
                'subcategory'    => ($data['subkategori'] ?? '') ?: null,
                'brand'          => $data['merk'] ?? null ?: null,
                'model'          => $data['model'] ?? null ?: null,
                'serial_number'  => $serial ?: null,
                'no_serial'      => $serial === '' && in_array(strtolower($data['tanpa_serial'] ?? ''), ['ya', 'y', 'yes', '1', 'true', 'tanpa'], true),
                'cabang'         => ($data['cabang'] ?? '') ?: null,
                'location'       => ($data['lokasi'] ?? '') ?: null,
                'user_id'        => $holderUser?->id,
                'user_name'      => $holderUser ? null : ($holder ?: null),
                'status'         => array_key_exists($status, Asset::STATUSES) ? $status : 'aktif',
                'purchase_date'  => $this->parseDate($data['tanggal_beli'] ?? ''),
                'warranty_until' => $this->parseDate($data['garansi_sampai'] ?? ''),
                'notes'          => ($data['catatan'] ?? '') ?: null,
                'user_department' => ($data['departemen_pengguna'] ?? '') ?: null,
                'spec_cpu'       => ($data['processor'] ?? '') ?: null,
                'spec_ram'       => ($data['ram'] ?? '') ?: null,
                'spec_storage'   => ($data['storage'] ?? '') ?: null,
                'spec_os'        => ($data['os'] ?? '') ?: null,
                'spec_other'     => ($data['spesifikasi_lain'] ?? '') ?: null,
                'old_asset_no'   => ($data['no_aset_lama'] ?? '') ?: null,
                'asset_class'    => $this->parseAssetClass($data['kelas'] ?? ''),
                'qty'            => max(1, (int) ($data['jumlah'] ?? 1)),
                'acquisition_amount' => $this->parseMoney($data['harga_satuan'] ?? ''),
                'condition_note' => ($data['kondisi'] ?? '') ?: null,
                'vat_status'     => ($data['status_ppn'] ?? '') ?: null,
                'disposed_at'    => $this->parseDate($data['tanggal_disposal'] ?? ''),
                'disposal_reason' => ($data['alasan_disposal'] ?? '') ?: null,
                'disposal_ba_no' => ($data['no_ba_disposal'] ?? '') ?: null,
                'disposal_amount' => $this->parseMoney($data['nilai_disposal'] ?? ''),
                'disposal_request_no' => ($data['no_permohonan_penghapusan'] ?? '') ?: null,
                'disposal_ref_no' => ($data['no_fpu_pr_po'] ?? '') ?: null,
            ];

            $dept = strtoupper($data['departemen'] ?? '');
            $dept = array_key_exists($dept, Asset::DEPARTMENTS) ? $dept : null;
            if ($restricted) {
                $dept = $restricted; // GA / Logistik hanya bisa mengimpor aset departemennya sendiri
            }

            if ($existing) {
                // sudah ada (No. Aset Accurate sama): perbarui data, tanpa membuat dobel.
                // Kode aset tidak berubah.
                // perubahan cabang / lokasi / pengguna dicatat sebagai mutasi, bukan ditimpa diam-diam
                $place = array_intersect_key($attrs, array_flip(['cabang', 'location', 'user_id', 'user_name', 'user_department']));
                try {
                    $existing->update(array_diff_key($attrs, $place) + ($dept ? ['department' => $dept] : []));
                    $existing->mutateTo($place, 'Perubahan lewat import', null, Auth::id());
                    $updated++;
                } catch (\Illuminate\Database\QueryException $e) {
                    $skipped[] = "baris {$line}: gagal disimpan (".$this->importErrorHint($e).')';
                }
            } else {
                try {
                    Asset::create($attrs + ['department' => $dept ?? 'IT', 'created_by' => Auth::id()]);
                    $created++;
                } catch (\Illuminate\Database\QueryException $e) {
                    $skipped[] = "baris {$line}: gagal disimpan (".$this->importErrorHint($e).')';
                }
            }
        }

        $msg = "{$created} aset baru diimport".($updated ? ", {$updated} aset diperbarui" : '').'.';
        if ($skipped) {
            $msg .= ' Dilewati '.count($skipped).' baris: '.implode('; ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? '; ...' : '');
        }

        return redirect()->route('assets.index')->with(($created || $updated) ? 'success' : 'error', $msg);
    }

    private function importErrorHint(\Illuminate\Database\QueryException $e): string
    {
        if (preg_match("/Data too long for column '(\w+)'/", $e->getMessage(), $m)) {
            return "isi kolom {$m[1]} terlalu panjang";
        }

        return 'data tidak valid';
    }

    public function reconcileForm()
    {
        return view('assets.reconcile', ['result' => null]);
    }

    /**
     * Bandingkan ekspor daftar aset Accurate dengan data helpdesk (hanya baca, tidak mengubah data).
     */
    public function reconcile(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);

        $rows = IOFactory::load($request->file('file')->getRealPath())
            ->getActiveSheet()->toArray(null, true, false, false);

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);

        $noCol = $this->findColumn($header, ['no_aset_accurate', 'no. aset', 'no aset', 'nomor aset', 'kode aset', 'no_aset', 'asset no', 'asset number']);
        $nameCol = $this->findColumn($header, ['nama', 'nama aset', 'deskripsi', 'description', 'asset name']);

        if ($noCol === null) {
            return back()->with('error', 'Kolom nomor aset tidak ditemukan. Gunakan header "No. Aset" atau "no_aset_accurate".');
        }

        $accurate = [];
        foreach ($rows as $row) {
            $no = $this->normalizeNo($row[$noCol] ?? '');
            if ($no !== '') {
                $accurate[$no] = $nameCol !== null ? trim((string) ($row[$nameCol] ?? '')) : '';
            }
        }

        $assets = Asset::whereNotNull('accurate_no')->get()->keyBy(fn ($a) => $this->normalizeNo($a->accurate_no));

        $result = [
            'total_accurate' => count($accurate),
            'total_helpdesk' => $assets->count(),
            'matched'        => count(array_intersect_key($accurate, $assets->all())),
            'only_accurate'  => collect(array_diff_key($accurate, $assets->all()))
                ->map(fn ($name, $no) => ['no' => $no, 'name' => $name])->values(),
            'only_helpdesk'  => $assets->reject(fn ($a, $no) => isset($accurate[$no]))->values(),
            'disposed_still' => $assets->filter(fn ($a, $no) => isset($accurate[$no]) && $a->status === 'disposal')->values(),
        ];

        return view('assets.reconcile', compact('result'));
    }

    private function findColumn(array $header, array $candidates): ?int
    {
        foreach ($candidates as $c) {
            $i = array_search($c, $header, true);
            if ($i !== false) {
                return $i;
            }
        }

        return null;
    }

    public function storeRepair(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'repaired_at'    => ['required', 'date'],
            'problem'        => ['required', 'string', 'max:2000'],
            'action'         => ['nullable', 'string', 'max:2000'],
            'vendor'         => ['nullable', 'string', 'max:150'],
            'ticket_id'      => ['nullable', 'integer', Rule::exists('tickets', 'id')->where('asset_id', $asset->id)],
            'status_after'   => ['nullable', Rule::in(array_diff(array_keys(Asset::STATUSES), ['disposal']))],
            'photos'         => ['nullable', 'array', 'max:10'],
            'photos.*'       => ['file', 'mimes:jpg,jpeg', 'max:5120'],
            'ticket_photos'  => ['nullable', 'array'],
            'ticket_photos.*' => ['integer'],
            'parts'          => ['nullable', 'array'],
            'parts.*.name'   => ['nullable', 'string', 'max:255'],
            'parts.*.detail' => ['nullable', 'string', 'max:255'],
            'parts.*.qty'    => ['nullable', 'integer', 'min:1', 'max:999'],
            'parts.*.cost'   => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $repair = $asset->repairs()->create([
            'repaired_at' => $data['repaired_at'],
            'problem'     => $data['problem'],
            'action'      => $data['action'] ?? null,
            'vendor'      => $data['vendor'] ?? null,
            'ticket_id'   => $data['ticket_id'] ?? null,
            'created_by'  => Auth::id(),
        ]);

        foreach ($data['parts'] ?? [] as $part) {
            if (trim((string) ($part['name'] ?? '')) === '') {
                continue;
            }

            $repair->parts()->create([
                'name'   => trim($part['name']),
                'detail' => ($part['detail'] ?? '') ?: null,
                'qty'    => $part['qty'] ?? 1,
                'cost'   => ($part['cost'] ?? '') !== '' ? $part['cost'] : null,
            ]);
        }

        foreach ($request->file('photos', []) as $photo) {
            $repair->photos()->create([
                'path'          => $photo->store("asset-repairs/{$repair->id}", 'local'),
                'original_name' => $photo->getClientOriginalName(),
            ]);
        }

        // foto dari lampiran tiket (claim) yang terhubung ke aset ini
        if (!empty($data['ticket_photos']) && !empty($data['ticket_id'])) {
            $files = \Illuminate\Support\Facades\DB::table('ticket_attachments')
                ->where('ticket_id', $data['ticket_id'])->whereIn('id', $data['ticket_photos'])->get();
            foreach ($files as $f) {
                $public = \Illuminate\Support\Facades\Storage::disk('public');
                if (!$public->exists($f->file_path)) {
                    continue;
                }
                $dest = "asset-repairs/{$repair->id}/".uniqid().'-'.basename($f->file_path);
                \Illuminate\Support\Facades\Storage::disk('local')->put($dest, $public->get($f->file_path));
                $repair->photos()->create(['path' => $dest, 'original_name' => $f->file_name]);
            }
        }

        if (!empty($data['status_after'])) {
            $asset->update(['status' => $data['status_after']]);
        }

        return redirect()->route('assets.show', $asset)->with(['success' => 'Perbaikan berhasil dicatat.', 'tab' => 'perbaikan']);
    }

    public function mutate(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'mutated_at'      => ['required', 'date'],
            'from_cabang'     => ['nullable', 'string', 'max:50'],
            'cabang'          => ['nullable', 'string', 'max:50'],
            'location'        => ['nullable', 'string', 'max:150'],
            'user_id'         => ['nullable', 'integer', 'exists:users,id'],
            'user_name'       => ['nullable', 'string', 'max:150'],
            'user_department' => ['nullable', 'string', 'max:150'],
            'reason'          => ['required', 'string', 'max:500'],
            'photo'           => ['nullable', 'file', 'mimes:jpg,jpeg', 'max:5120'],
            'receipt'         => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'photo.mimes'   => 'Foto unit harus berformat JPG.',
            'receipt.mimes' => 'Tanda terima harus berformat PDF.',
        ]);

        $extra = ['from_cabang' => $data['from_cabang'] ?? null];
        if ($request->hasFile('photo')) {
            $extra['photo_path'] = $request->file('photo')->store("asset-mutations/{$asset->id}", 'local');
        }
        if ($request->hasFile('receipt')) {
            $extra['receipt_path'] = $request->file('receipt')->store("asset-mutations/{$asset->id}", 'local');
        }

        $changed = $asset->mutateTo($data, $data['reason'], $data['mutated_at'], Auth::id(), $extra);

        if (!$changed) {
            foreach (['photo_path', 'receipt_path'] as $k) {
                if (!empty($extra[$k])) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($extra[$k]);
                }
            }
        }

        return redirect()->route('assets.show', $asset)->with([
            ($changed ? 'success' : 'error') => $changed ? 'Mutasi aset berhasil dicatat.' : 'Tidak ada perubahan lokasi, pengguna, atau departemen pengguna.',
            'tab' => 'mutasi',
        ]);
    }

    public function storeDocument(Request $request, Asset $asset, string $type)
    {
        abort_unless(array_key_exists($type, Asset::DOCUMENT_TYPES), 404);

        $request->validate(
            ['file' => ['required', 'file', 'mimes:'.($type === 'receipt' ? 'pdf' : 'jpg,jpeg'), 'max:'.($type === 'receipt' ? 10240 : 5120)]],
            ['file.mimes' => $type === 'receipt' ? 'Tanda terima harus berformat PDF.' : 'Foto harus berformat JPG.']
        );

        $this->saveDocument($asset, $type, $request->file('file'));

        return redirect()->route('assets.show', $asset)->with(['success' => 'Dokumen disimpan.', 'tab' => 'dokumen']);
    }

    public function destroyDocument(AssetDocument $document)
    {
        $asset = $document->asset;
        abort_unless($asset, 404);
        \Illuminate\Support\Facades\Storage::disk('local')->delete($document->path);
        $document->delete();

        return redirect()->route('assets.show', $asset)->with(['success' => 'Dokumen dihapus.', 'tab' => 'dokumen']);
    }

    public function showDocument(AssetDocument $document)
    {
        abort_unless($document->asset, 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function mutationFile(AssetMutation $mutation, string $kind)
    {
        abort_unless($mutation->asset, 404);

        $path = match ($kind) {
            'photo'   => $mutation->photo_path,
            'receipt' => $mutation->receipt_path,
            default   => null,
        };
        abort_unless($path, 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
    }

    public function repairPhoto(AssetRepairPhoto $photo)
    {
        abort_unless($photo->repair?->asset, 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($photo->path, $photo->original_name);
    }

    private function saveDocument(Asset $asset, string $type, \Illuminate\Http\UploadedFile $file): void
    {
        $existing = $asset->documents()->where('type', $type)->first();
        if ($existing) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($existing->path);
        }

        $asset->documents()->updateOrCreate(['type' => $type], [
            'path'          => $file->store("asset-documents/{$asset->id}", 'local'),
            'original_name' => $file->getClientOriginalName(),
            'mime'          => $file->getMimeType(),
            'uploaded_by'   => Auth::id(),
        ]);
        $asset->unsetRelation('documents');
    }

    private function savePhoto(Request $request, Asset $asset): void
    {
        if ($request->hasFile('photo')) {
            $this->deletePhoto($asset);
            $asset->update(['photo_path' => $request->file('photo')->store('assets', 'public')]);
        } elseif ($request->boolean('remove_photo')) {
            $this->deletePhoto($asset);
            $asset->update(['photo_path' => null]);
        }
    }

    private function deletePhoto(Asset $asset): void
    {
        if ($asset->photo_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($asset->photo_path);
        }
    }

    private function users()
    {
        return \App\Models\User::orderBy('name')->get(['id', 'name', 'email']);
    }

    private function cleanAccurateNo(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    // Normalisasi nomor untuk pencocokan (abaikan huruf besar/kecil dan spasi)
    private function normalizeNo(?string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $value));
    }

    private function parseAssetClass(string $value): ?string
    {
        $value = strtolower(trim($value));

        return array_key_exists($value, Asset::ASSET_CLASSES) ? $value : null;
    }

    // "Rp 1.250.000,50" / "1250000" / "1,250,000" -> angka
    private function parseMoney(string $value): ?float
    {
        $value = preg_replace('/[^0-9,.\-]/', '', $value);
        if ($value === '' || $value === '-') {
            return null;
        }
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $value)) {
            $value = str_replace(',', '', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }

            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        // GA / Logistik: departemen selalu departemennya sendiri
        if ($restricted = Asset::restrictedDepartment()) {
            $request->merge(['department' => $restricted]);
        }

        // jenis yang diketik sendiri
        if ($request->input('type') === '__other') {
            $request->validate(['type_other' => ['required', 'string', 'max:50']], ['type_other.required' => 'Ketik jenis aset.']);
            $request->merge(['type' => trim($request->input('type_other'))]);
        }
        // "Tanpa serial number": kolom serial dikosongkan
        if ($request->boolean('no_serial')) {
            $request->merge(['serial_number' => null]);
        }

        // Disposal Asset (CAPEX) wajib lengkap dengan permohonan penghapusan dan berita acara; Inventory (OPEX) tidak seketat itu
        $isAssetDisposal = fn () => $request->input('status') === 'disposal' && $request->input('asset_class') === 'asset';
        $needsClass = fn () => in_array($request->input('department'), ['GA', 'LOG'], true) || $request->input('status') === 'disposal';

        $data = $request->validate([
            'disposal_request_no' => [Rule::requiredIf($isAssetDisposal), 'nullable', 'string', 'max:100'],
            'disposal_ref_no'     => ['nullable', 'string', 'max:100'],
            'no_serial'      => ['nullable', 'boolean'],
            'type_other'     => ['nullable', 'string', 'max:50'],
            'asset_class'    => [Rule::requiredIf($needsClass), 'nullable', Rule::in(array_keys(Asset::ASSET_CLASSES))],
            'old_asset_no'   => ['nullable', 'string', 'max:60'],
            'qty'            => ['nullable', 'integer', 'min:1', 'max:100000'],
            'acquisition_amount' => ['nullable', 'numeric', 'min:0'],
            'condition_note' => ['nullable', 'string', 'max:2000'],
            'vat_status'     => ['nullable', 'string', 'max:50'],
            'disposed_at'    => [Rule::requiredIf($isAssetDisposal), 'nullable', 'date'],
            'disposal_reason' => [Rule::requiredIf($isAssetDisposal), 'nullable', 'string', 'max:255'],
            'disposal_ba_no' => [Rule::requiredIf($isAssetDisposal), 'nullable', 'string', 'max:100'],
            'disposal_amount' => ['nullable', 'numeric', 'min:0'],
            'name'           => ['required', 'string', 'max:255'],
            'type'           => ['required', 'string', 'max:50'],
            'subcategory'    => ['nullable', 'string', 'max:100'],
            'brand'          => ['nullable', 'string', 'max:100'],
            'model'          => ['nullable', 'string', 'max:100'],
            'department'     => [$asset ? 'nullable' : 'required', Rule::in(array_keys(Asset::DEPARTMENTS))],
            'accurate_no'    => ['nullable', 'string', 'max:50', Rule::unique('assets', 'accurate_no')->ignore($asset?->id)],
            'serial_number'  => ['nullable', 'string', 'max:100', Rule::unique('assets', 'serial_number')->ignore($asset?->id)],
            'cabang'         => [$asset ? 'nullable' : 'required', 'string', 'max:50'],
            'location'       => ['nullable', 'string', 'max:150'],
            'user_id'        => ['nullable', 'integer', 'exists:users,id'],
            'user_name'      => ['nullable', 'string', 'max:150'],
            'status'         => ['required', Rule::in(array_keys(Asset::STATUSES))],
            'purchase_date'  => ['nullable', 'date'],
            'warranty_until' => ['nullable', 'date', 'after_or_equal:purchase_date'],
            'notes'          => ['nullable', 'string'],
            'spec_cpu'       => ['nullable', 'string', 'max:150'],
            'spec_ram'       => ['nullable', 'string', 'max:150'],
            'spec_storage'   => ['nullable', 'string', 'max:150'],
            'spec_os'        => ['nullable', 'string', 'max:150'],
            'spec_other'     => ['nullable', 'string', 'max:2000'],
            'user_department' => ['nullable', 'string', 'max:150'],
            'doc_box'        => ['nullable', 'file', 'mimes:jpg,jpeg', 'max:5120'],
            'doc_serial'     => ['nullable', 'file', 'mimes:jpg,jpeg', 'max:5120'],
            'doc_receipt'    => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'photo'          => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_photo'   => ['nullable', 'boolean'],
        ], [
            'asset_class.required' => 'Pilih klasifikasi: Asset (CAPEX) atau Inventory (OPEX).',
            'disposal_request_no.required' => 'Disposal Asset wajib mengisi No. permohonan penghapusan.',
            'disposed_at.required'         => 'Disposal Asset wajib mengisi tanggal disposal.',
            'disposal_reason.required'     => 'Disposal Asset wajib mengisi alasan.',
            'disposal_ba_no.required'      => 'Disposal Asset wajib mengisi No. Berita Acara.',
            'photo.image' => 'Foto harus berupa gambar.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max'   => 'Ukuran foto maksimal 3 MB.',
            'doc_box.mimes'     => 'Foto dus harus berformat JPG.',
            'doc_serial.mimes'  => 'Foto serial number harus berformat JPG.',
            'doc_receipt.mimes' => 'Tanda terima harus berformat PDF.',
        ]);

        $data['no_serial'] = $request->boolean('no_serial');
        unset($data['type_other']);

        return $data;
    }
}
