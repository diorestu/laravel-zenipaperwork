<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMouRequest;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Mou;
use App\Models\Quotation;
use App\Services\MouService;
use App\Support\ActivityNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class MouController extends Controller
{
    public function index(Request $request, MouService $mouService)
    {
        $companyId = auth()->user()->company_id;
        $mouService->generateDueInvoices($companyId);

        if ($request->boolean('datatable')) {
            return $this->datatable($request, $companyId, $mouService);
        }

        $editMou = null;
        if ($request->filled('edit')) {
            $editMou = Mou::forCompany($companyId)->with(['client', 'quotation', 'bankAccount', 'paymentSchedules'])->find($request->input('edit'));
        }

        $prefillQuotation = null;
        if ($request->filled('quotation_id')) {
            $prefillQuotation = Quotation::forCompany($companyId)
                ->whereIn('status', ['sent', 'approved', 'converted'])
                ->with(['client', 'items.product'])
                ->find($request->input('quotation_id'));
        }

        $totalMous = Mou::forCompany($companyId)->count();
        $approvedMous = Mou::forCompany($companyId)->where('status', 'approved')->count();
        $activeContractValue = Mou::forCompany($companyId)->where('status', 'approved')->sum('contract_value');
        $generatedInvoicesCount = Invoice::forCompany($companyId)->whereNotNull('mou_id')->count();

        $mouStats = [
            [
                'label' => 'Total MoU',
                'value' => $totalMous,
                'meta' => 'Seluruh perjanjian kerjasama',
            ],
            [
                'label' => 'MoU Disetujui',
                'value' => $approvedMous,
                'meta' => 'Kontrak aktif berjalan',
            ],
            [
                'label' => 'Nilai Kontrak Aktif',
                'value' => 'Rp '.number_format((float) $activeContractValue, 0, ',', '.'),
                'meta' => 'Total kontrak MoU disetujui',
            ],
            [
                'label' => 'Invoice dari MoU',
                'value' => $generatedInvoicesCount,
                'meta' => 'Invoice periode diterbitkan',
            ],
        ];

        return view('mous.index', $this->formData($companyId) + compact('editMou', 'prefillQuotation', 'mouStats'));
    }

    public function create(Request $request)
    {
        return redirect()->route('mous.index', array_filter([
            'modal' => 'create',
            'quotation_id' => $request->input('quotation_id'),
        ]));
    }

    public function store(StoreMouRequest $request, MouService $service)
    {
        $mou = $service->create($request->user(), $request->validated());
        ActivityNotifier::record($request->user(), 'MoU baru dibuat', 'MoU '.$mou->number.' berhasil dibuat.');

        return redirect()->route('mous.show', $mou)->with('success', 'MoU berhasil dibuat.');
    }

    public function show(Mou $mou, MouService $service)
    {
        $this->authorize('view', $mou);
        $mou->load(['company', 'client', 'quotation', 'bankAccount', 'paymentSchedules', 'invoices']);
        $periods = $service->computePeriods($mou);
        $clauses = $service->resolveClauses($mou);

        return view('mous.show', compact('mou', 'periods', 'clauses'));
    }

    public function editClauses(Mou $mou, MouService $service)
    {
        $this->authorize('update', $mou);
        $mou->load(['company', 'client', 'quotation', 'bankAccount']);
        $clauses = $service->resolveClauses($mou);

        return view('mous.clauses', compact('mou', 'clauses'));
    }

    public function updateClauses(Request $request, Mou $mou, MouService $service)
    {
        $this->authorize('update', $mou);

        $data = $request->validate([
            'clauses' => ['required', 'array', 'min:1'],
            'clauses.*.title' => ['required', 'string', 'max:255'],
            'clauses.*.paragraphs' => ['nullable', 'array'],
            'clauses.*.paragraphs.*.text' => ['nullable', 'string'],
            'clauses.*.paragraphs.*.sub_items' => ['nullable', 'array'],
            'clauses.*.paragraphs.*.sub_items.*' => ['nullable', 'string'],
        ]);

        $normalized = $service->normalizeClauses($data['clauses']);
        $mou->update(['clauses' => $normalized]);

        ActivityNotifier::record($request->user(), 'Pasal MoU diperbarui', 'Pasal dan ayat pada MoU '.$mou->number.' telah diperbarui.');

        return redirect()->route('mous.show', $mou)->with('success', 'Pasal dan ayat MoU berhasil diperbarui.');
    }

    public function resetClauses(Mou $mou)
    {
        $this->authorize('update', $mou);
        $mou->update(['clauses' => null]);

        return redirect()->route('mous.clauses.edit', $mou)->with('success', 'Pasal dan ayat MoU dikembalikan ke template default.');
    }

    public function edit(Mou $mou)
    {
        $this->authorize('update', $mou);

        return redirect()->route('mous.index', ['edit' => $mou->id]);
    }

    public function update(StoreMouRequest $request, Mou $mou, MouService $service)
    {
        $this->authorize('update', $mou);
        $service->update($mou, $request->validated());

        return redirect()->route('mous.show', $mou)->with('success', 'MoU berhasil diperbarui.');
    }

    public function status(Request $request, Mou $mou, MouService $service)
    {
        $this->authorize('update', $mou);
        $data = $request->validate([
            'status' => ['required', 'in:draft,sent,approved,completed,cancelled'],
        ]);

        if ($data['status'] === 'approved') {
            $mou = $service->approve($mou);
            $invoiceCount = $mou->invoices()->count();
            ActivityNotifier::record($request->user(), 'MoU disetujui', 'MoU '.$mou->number.' telah disetujui dan jadwal invoice diaktifkan.');

            $message = $invoiceCount > 0
                ? "MoU disetujui dan {$invoiceCount} invoice periode yang sudah masuk jadwal telah diterbitkan."
                : 'MoU disetujui. Invoice akan otomatis terbit pada tanggal periode dimulai.';

            return redirect()->route('mous.show', $mou)->with('success', $message);
        }

        $mou->update(['status' => $data['status']]);
        $service->syncNextInvoiceDate($mou);

        return back()->with('success', 'Status MoU diperbarui.');
    }

    public function generateInvoice(Request $request, Mou $mou, MouService $service)
    {
        $this->authorize('update', $mou);

        if ($mou->status !== 'approved') {
            return back()->withErrors(['status' => 'MoU harus disetujui terlebih dahulu sebelum menerbitkan invoice periode.']);
        }

        $data = $request->validate([
            'period_number' => ['required', 'integer', 'min:1'],
        ]);

        $invoice = $service->generateInvoiceForPeriod($mou, (int) $data['period_number']);
        if (! $invoice) {
            return back()->withErrors(['period_number' => 'Periode penagihan tidak ditemukan.']);
        }

        ActivityNotifier::record($request->user(), 'Invoice periode MoU dibuat', 'Invoice '.$invoice->number.' diterbitkan dari MoU '.$mou->number.'.');

        return redirect()->route('mous.show', $mou)->with('success', 'Invoice '.$invoice->number.' berhasil diterbitkan untuk periode '.$data['period_number'].'.');
    }

    public function pdf(Mou $mou, MouService $service)
    {
        $this->authorize('view', $mou);
        $filename = str_replace(['/', '\\'], '-', $mou->number).'.pdf';
        $mou->load(['company', 'client', 'quotation', 'bankAccount']);
        $clauses = $service->resolveClauses($mou);

        return Pdf::loadView('pdf.mou', compact('mou', 'clauses'))->download($filename);
    }

    public function destroy(Mou $mou)
    {
        $this->authorize('delete', $mou);
        $mou->delete();

        return redirect()->route('mous.index')->with('success', 'MoU dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids) || ! is_array($ids)) {
            return back()->with('error', 'Tidak ada MoU yang dipilih.');
        }

        $mous = Mou::whereIn('id', $ids)->where('company_id', $request->user()->company_id)->get();

        foreach ($mous as $mou) {
            $this->authorize('delete', $mou);
            $mou->delete();
        }

        return back()->with('success', count($mous).' MoU berhasil dihapus.');
    }

    private function datatable(Request $request, int $companyId, MouService $mouService)
    {
        $search = trim((string) $request->input('search.value', ''));
        $statusFilter = trim((string) $request->input('status_filter', ''));
        $start = max((int) $request->input('start', 0), 0);
        $length = max((int) $request->input('length', 10), 1);

        $baseQuery = Mou::query()->forCompany($companyId);
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)
            ->with(['client', 'quotation'])
            ->withCount('invoices')
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($q) use ($search): void {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('company_name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('quotation', function ($q) use ($search): void {
                            $q->where('number', 'like', "%{$search}%");
                        });
                });
            });

        $recordsFiltered = (clone $filteredQuery)->count();
        $mous = $filteredQuery->latest()->skip($start)->take($length)->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $mous->map(function (Mou $mou) use ($mouService): array {
                $totalPeriods = $mouService->computePeriods($mou)->count();

                return [
                    'checkbox' => '<input type="checkbox" form="mous-bulk-delete-form" name="ids[]" value="'.$mou->id.'" class="dt-checkbox size-4 cursor-pointer rounded border-gray-300 bg-gray-50 text-brand-600 shadow-theme-xs transition-colors focus:ring-2 focus:ring-brand-500/20 focus:ring-offset-0 dark:border-gray-700 dark:bg-gray-900">',
                    'number' => '<div><a href="'.route('mous.show', $mou).'" class="font-medium text-brand-600 hover:text-brand-700">'.e($mou->number).'</a><p class="text-xs text-gray-500 truncate max-w-xs">'.e($mou->title).'</p></div>',
                    'client' => '<div><p class="font-medium text-gray-900 dark:text-white/90">'.e($mou->client->name).'</p>'.($mou->client->company_name ? '<p class="text-xs text-gray-500">'.e($mou->client->company_name).'</p>' : '').($mou->quotation ? '<p class="text-[11px] text-brand-600">Quo: '.e($mou->quotation->number).'</p>' : '').'</div>',
                    'period' => '<div><p class="text-xs font-medium text-gray-900 dark:text-white/90">'.$mou->start_date->format('d M Y').' – '.$mou->end_date->format('d M Y').'</p><p class="text-[11px] text-gray-500">'.$mou->billingCycleLabel().' ('.$mou->invoices_count.'/'.$totalPeriods.' invoice)</p></div>',
                    'value' => '<div><p class="font-medium text-gray-900 dark:text-white/90">Rp '.number_format((float) $mou->contract_value, 0, ',', '.').'</p><p class="text-[11px] text-gray-500">Tagihan: Rp '.number_format((float) $mou->billing_amount, 0, ',', '.').'/'.$mou->billingCycleUnitLabel().'</p></div>',
                    'status' => view('components.status-badge', ['status' => $mou->status])->render(),
                    'action' => view('mous.partials.datatable-actions', compact('mou'))->render(),
                ];
            }),
        ]);
    }

    private function formData(int $companyId): array
    {
        return [
            'company' => auth()->user()->company,
            'clients' => Client::forCompany($companyId)->orderBy('name')->get(),
            'dealQuotations' => Quotation::forCompany($companyId)
                ->whereIn('status', ['sent', 'approved', 'converted'])
                ->with(['client', 'items.product'])
                ->latest()
                ->get(),
            'bankAccounts' => BankAccount::forCompany($companyId)->where('is_active', true)->get(),
        ];
    }
}
