<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Mou;
use App\Models\Quotation;
use App\Models\User;
use App\Support\IndonesianFormatter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MouService
{
    public function generateNumber(Company $company, ?Carbon $date = null): string
    {
        $date = $date ?? now();
        $roman = IndonesianFormatter::romanMonth($date->month);
        $year = $date->format('Y');

        $slug = Str::upper(Str::slug(Str::limit($company->name, 10, ''), ''));
        if ($slug === '') {
            $slug = 'PAPERWORK';
        }

        $count = Mou::withTrashed()->where('company_id', $company->id)->count() + 1;
        do {
            $padded = str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $candidate = "MOU/{$padded}PKS/{$slug}/{$roman}/{$year}";
            $exists = Mou::withTrashed()
                ->where('company_id', $company->id)
                ->where('number', $candidate)
                ->exists();
            $count++;
        } while ($exists);

        return $candidate;
    }

    public function create(User $user, array $data): Mou
    {
        return DB::transaction(function () use ($user, $data): Mou {
            $company = $user->company;
            $signingDate = Carbon::parse($data['signing_date'] ?? now());
            $number = ! empty($data['number'])
                ? trim((string) $data['number'])
                : ($company ? $this->generateNumber($company, $signingDate) : 'MOU-'.now()->format('Ymd-His'));

            $scopeItems = $this->normalizeScopeItems($data['scope_items'] ?? []);
            if ($scopeItems === [] && ! empty($data['quotation_id'])) {
                $quotation = Quotation::with('items.product')->find($data['quotation_id']);
                if ($quotation) {
                    $scopeItems = $this->scopeItemsFromQuotation($quotation);
                }
            }

            $status = $data['status'] ?? 'draft';

            $schedules = $this->normalizePaymentSchedules($data['payment_schedules'] ?? []);
            $billingAmount = (float) ($data['billing_amount'] ?? ($schedules[0]['amount'] ?? 0));

            $mou = Mou::create([
                'company_id' => $user->company_id,
                'client_id' => $data['client_id'],
                'quotation_id' => $data['quotation_id'] ?? null,
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'number' => $number,
                'title' => $data['title'],
                'attachment_ref' => $data['attachment_ref'] ?? $number,
                'signing_location' => $data['signing_location'] ?? 'Jakarta',
                'signing_date' => $signingDate->toDateString(),
                'first_party_name' => $data['first_party_name'],
                'first_party_position' => $data['first_party_position'] ?? 'Direktur Utama',
                'first_party_company' => $data['first_party_company'],
                'first_party_nib' => $data['first_party_nib'] ?? null,
                'first_party_address' => $data['first_party_address'] ?? null,
                'first_party_business_field' => $data['first_party_business_field'] ?? 'Konsultan Bisnis, Konsultan Keuangan & Konsultan Perpajakan',
                'second_party_name' => $data['second_party_name'],
                'second_party_position' => $data['second_party_position'] ?? 'Direktur',
                'second_party_company' => $data['second_party_company'],
                'second_party_nib' => $data['second_party_nib'] ?? null,
                'second_party_address' => $data['second_party_address'] ?? null,
                'second_party_business_field' => $data['second_party_business_field'] ?? null,
                'contract_value' => (float) ($data['contract_value'] ?? 0),
                'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
                'billing_amount' => $billingAmount,
                'payment_due_days' => (int) ($data['payment_due_days'] ?? 7),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'auto_generate_invoice' => (bool) ($data['auto_generate_invoice'] ?? true),
                'scope_items' => $scopeItems,
                'work_days_per_month' => (int) ($data['work_days_per_month'] ?? 30),
                'renewal_notice_days' => (int) ($data['renewal_notice_days'] ?? 30),
                'non_solicitation_years' => (int) ($data['non_solicitation_years'] ?? 2),
                'non_solicitation_penalty' => (float) ($data['non_solicitation_penalty'] ?? 100000000),
                'status' => $status,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($schedules !== []) {
                $mou->paymentSchedules()->createMany($schedules);
            }

            if ($status === 'approved') {
                return $this->approve($mou);
            }

            return $mou->load(['client', 'quotation', 'bankAccount', 'paymentSchedules', 'invoices']);
        });
    }

    public function update(Mou $mou, array $data): Mou
    {
        return DB::transaction(function () use ($mou, $data): Mou {
            $scopeItems = $this->normalizeScopeItems($data['scope_items'] ?? []);
            $wasApproved = $mou->status === 'approved';
            $newStatus = $data['status'] ?? $mou->status;

            $schedules = $this->normalizePaymentSchedules($data['payment_schedules'] ?? []);
            $billingAmount = (float) ($data['billing_amount'] ?? ($schedules[0]['amount'] ?? $mou->billing_amount));

            $mou->update([
                'client_id' => $data['client_id'],
                'quotation_id' => $data['quotation_id'] ?? $mou->quotation_id,
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'number' => $data['number'],
                'title' => $data['title'],
                'attachment_ref' => $data['attachment_ref'] ?? $data['number'],
                'signing_location' => $data['signing_location'] ?? $mou->signing_location,
                'signing_date' => $data['signing_date'],
                'first_party_name' => $data['first_party_name'],
                'first_party_position' => $data['first_party_position'] ?? 'Direktur Utama',
                'first_party_company' => $data['first_party_company'],
                'first_party_nib' => $data['first_party_nib'] ?? null,
                'first_party_address' => $data['first_party_address'] ?? null,
                'first_party_business_field' => $data['first_party_business_field'] ?? $mou->first_party_business_field,
                'second_party_name' => $data['second_party_name'],
                'second_party_position' => $data['second_party_position'] ?? 'Direktur',
                'second_party_company' => $data['second_party_company'],
                'second_party_nib' => $data['second_party_nib'] ?? null,
                'second_party_address' => $data['second_party_address'] ?? null,
                'second_party_business_field' => $data['second_party_business_field'] ?? null,
                'contract_value' => (float) ($data['contract_value'] ?? 0),
                'billing_cycle' => $data['billing_cycle'] ?? $mou->billing_cycle,
                'billing_amount' => $billingAmount,
                'payment_due_days' => (int) ($data['payment_due_days'] ?? 7),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'auto_generate_invoice' => (bool) ($data['auto_generate_invoice'] ?? true),
                'scope_items' => $scopeItems,
                'work_days_per_month' => (int) ($data['work_days_per_month'] ?? 30),
                'renewal_notice_days' => (int) ($data['renewal_notice_days'] ?? 30),
                'non_solicitation_years' => (int) ($data['non_solicitation_years'] ?? 2),
                'non_solicitation_penalty' => (float) ($data['non_solicitation_penalty'] ?? 100000000),
                'status' => $newStatus,
                'notes' => $data['notes'] ?? null,
            ]);

            if (array_key_exists('payment_schedules', $data)) {
                $mou->paymentSchedules()->delete();
                if ($schedules !== []) {
                    $mou->paymentSchedules()->createMany($schedules);
                }
            }

            if (! $wasApproved && $newStatus === 'approved') {
                return $this->approve($mou);
            }

            if ($newStatus === 'approved') {
                $this->syncNextInvoiceDate($mou);
            }

            return $mou->refresh()->load(['client', 'quotation', 'bankAccount', 'paymentSchedules', 'invoices']);
        });
    }

    public function approve(Mou $mou): Mou
    {
        return DB::transaction(function () use ($mou): Mou {
            $mou->update([
                'status' => 'approved',
                'approved_at' => $mou->approved_at ?? now(),
            ]);

            $this->syncNextInvoiceDate($mou);

            if ($mou->auto_generate_invoice) {
                $this->generateDueInvoicesForMou($mou);
            }

            return $mou->refresh()->load(['client', 'quotation', 'bankAccount', 'invoices']);
        });
    }

    public function computePeriods(Mou $mou): Collection
    {
        $mou->loadMissing(['invoices', 'paymentSchedules']);
        $invoicesByPeriod = $mou->invoices->keyBy('mou_period_number');

        if ($mou->paymentSchedules->isNotEmpty()) {
            return $mou->paymentSchedules->map(function ($schedule) use ($invoicesByPeriod): array {
                return [
                    'period_number' => (int) $schedule->period_number,
                    'label' => $schedule->label,
                    'start_date' => $schedule->issue_date->copy()->startOfDay(),
                    'end_date' => $schedule->due_date->copy()->startOfDay(),
                    'issue_date' => $schedule->issue_date->copy()->startOfDay(),
                    'due_date' => $schedule->due_date->copy()->startOfDay(),
                    'amount' => (float) $schedule->amount,
                    'invoice' => $invoicesByPeriod->get($schedule->period_number),
                ];
            })->values();
        }

        $start = $mou->start_date?->copy()->startOfDay();
        $end = $mou->end_date?->copy()->startOfDay();

        if (! $start || ! $end || $start->gt($end)) {
            return collect();
        }

        if ($mou->billing_cycle === 'one_time') {
            $invoice = $invoicesByPeriod->get(1);

            return collect([[
                'period_number' => 1,
                'label' => 'Periode 1',
                'start_date' => $start->copy(),
                'end_date' => $end->copy(),
                'issue_date' => $start->copy(),
                'due_date' => $start->copy()->addDays(max(0, (int) $mou->payment_due_days)),
                'amount' => (float) ($mou->billing_amount > 0 ? $mou->billing_amount : $mou->contract_value),
                'invoice' => $invoice,
            ]]);
        }

        $monthsPerStep = match ($mou->billing_cycle) {
            'quarterly' => 3,
            'yearly' => 12,
            default => 1, // monthly
        };

        $periods = collect();
        $index = 0;

        while ($index < 240) {
            $periodStart = $index === 0
                ? $start->copy()
                : $start->copy()->addMonthsNoOverflow($index * $monthsPerStep);

            if ($index > 0 && $periodStart->gte($end)) {
                break;
            }

            if ($periodStart->gt($end)) {
                break;
            }

            $nextPeriodStart = $start->copy()->addMonthsNoOverflow(($index + 1) * $monthsPerStep);
            $periodEnd = $nextPeriodStart->copy()->subDay();
            if ($periodEnd->gt($end)) {
                $periodEnd = $end->copy();
            }
            if ($periodEnd->lt($periodStart)) {
                $periodEnd = $periodStart->copy();
            }

            $periodNumber = $index + 1;

            $periods->push([
                'period_number' => $periodNumber,
                'label' => 'Periode '.$periodNumber,
                'start_date' => $periodStart,
                'end_date' => $periodEnd,
                'issue_date' => $periodStart->copy(),
                'due_date' => $periodStart->copy()->addDays(max(0, (int) $mou->payment_due_days)),
                'amount' => (float) $mou->billing_amount,
                'invoice' => $invoicesByPeriod->get($periodNumber),
            ]);

            $index++;
        }

        return $periods;
    }

    public function generateDueInvoices(?int $companyId = null): int
    {
        $today = Carbon::today();

        $mous = Mou::query()
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->where('status', 'approved')
            ->where('auto_generate_invoice', true)
            ->whereNotNull('next_invoice_date')
            ->whereDate('next_invoice_date', '<=', $today->toDateString())
            ->with(['company', 'client', 'quotation.items', 'bankAccount', 'paymentSchedules', 'invoices'])
            ->get();

        $createdCount = 0;

        foreach ($mous as $mou) {
            $createdCount += $this->generateDueInvoicesForMou($mou, $today);
        }

        return $createdCount;
    }

    public function generateDueInvoicesForMou(Mou $mou, ?Carbon $asOfDate = null): int
    {
        if ($mou->status !== 'approved') {
            return 0;
        }

        $asOf = ($asOfDate ?? Carbon::today())->copy()->endOfDay();
        $periods = $this->computePeriods($mou);
        $created = 0;

        foreach ($periods as $period) {
            if ($period['invoice'] !== null) {
                continue;
            }

            if ($period['issue_date']->gt($asOf)) {
                continue;
            }

            $invoice = $this->generateInvoiceForPeriod($mou, $period['period_number']);
            if ($invoice) {
                $created++;
            }
        }

        $this->syncNextInvoiceDate($mou);

        return $created;
    }

    public function generateInvoiceForPeriod(Mou $mou, int $periodNumber): ?Invoice
    {
        if ($mou->status !== 'approved') {
            return null;
        }

        return DB::transaction(function () use ($mou, $periodNumber): ?Invoice {
            $existing = Invoice::where('mou_id', $mou->id)
                ->where('mou_period_number', $periodNumber)
                ->first();

            if ($existing) {
                return $existing;
            }

            $periods = $this->computePeriods($mou);
            $period = $periods->firstWhere('period_number', $periodNumber);

            if (! $period) {
                return null;
            }

            $mou->loadMissing(['company', 'client', 'quotation.items', 'bankAccount']);
            $company = $mou->company;

            $issueDate = $period['issue_date'];
            $dueDate = $period['due_date'];

            $invoiceNumber = $company
                ? $company->generateNextInvoiceNumber($issueDate, true)
                : 'INV-'.$issueDate->format('Ymd').'-'.Str::upper(Str::random(4));

            if (Invoice::where('company_id', $mou->company_id)->where('number', $invoiceNumber)->exists()) {
                $invoiceNumber .= '-P'.$periodNumber;
            }

            $amount = round((float) $period['amount'], 2);
            $quotation = $mou->quotation;
            $useQuotationBreakdown = $quotation
                && $periods->count() === 1
                && abs((float) $quotation->total - $amount) < 0.01
                && $quotation->items->isNotEmpty();

            $periodLabel = $period['label'] ?? 'Periode '.$periodNumber;
            $notes = "Tagihan {$periodLabel} berdasarkan Perjanjian Kerjasama (MoU) No: {$mou->number}";
            if ($quotation) {
                $notes .= "\nReferensi Penawaran: {$quotation->number}";
            }
            $notes .= "\nTanggal Terbit: ".$issueDate->format('d M Y').' | Jatuh Tempo: '.$dueDate->format('d M Y');

            if ($mou->bankAccount) {
                $notes .= "\n\nPembayaran ke rekening:\n{$mou->bankAccount->bank_name} a/n {$mou->bankAccount->account_name} ({$mou->bankAccount->account_number})";
            }

            if ($useQuotationBreakdown) {
                $pphAmount = round((float) $quotation->subtotal * ((float) $quotation->tax_rate / 100), 2);
                $invoice = Invoice::create([
                    'company_id' => $mou->company_id,
                    'client_id' => $mou->client_id,
                    'quotation_id' => $quotation->id,
                    'mou_id' => $mou->id,
                    'mou_period_number' => $periodNumber,
                    'mou_period_start' => $period['start_date']->toDateString(),
                    'mou_period_end' => $period['end_date']->toDateString(),
                    'bank_account_id' => $mou->bank_account_id,
                    'number' => $invoiceNumber,
                    'issue_date' => $issueDate->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'status' => 'sent',
                    'sent_at' => now(),
                    'invoice_type' => 'standard',
                    'tax_rate' => $quotation->tax_rate,
                    'pph_rate' => 0,
                    'pph_amount' => $pphAmount,
                    'custom_taxes' => $quotation->custom_taxes,
                    'discount_type' => $quotation->discount_type ?? 'fixed',
                    'discount_rate' => $quotation->discount_rate ?? 0,
                    'discount_amount' => $quotation->discount_amount ?? 0,
                    'subtotal' => $quotation->subtotal,
                    'tax_total' => $quotation->tax_total,
                    'total' => $quotation->total,
                    'down_payment_amount' => 0,
                    'profit_total' => round((float) $quotation->total - $pphAmount, 2),
                    'notes' => $notes,
                ]);

                $invoice->items()->createMany(
                    $quotation->items->map(fn ($item): array => [
                        'product_id' => $item->product_id,
                        'description' => $item->description,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'line_total' => $item->line_total,
                    ])->all()
                );
            } else {
                $periodRange = $period['start_date']->format('d M Y').' – '.$period['end_date']->format('d M Y');
                $scopeSummary = collect($mou->scope_items ?? [])->take(3)->implode("\n- ");
                $description = "{$mou->title} — {$periodLabel} ({$periodRange})";
                if ($scopeSummary !== '') {
                    $description .= "\n- {$scopeSummary}";
                }

                $invoice = Invoice::create([
                    'company_id' => $mou->company_id,
                    'client_id' => $mou->client_id,
                    'quotation_id' => $mou->quotation_id,
                    'mou_id' => $mou->id,
                    'mou_period_number' => $periodNumber,
                    'mou_period_start' => $period['start_date']->toDateString(),
                    'mou_period_end' => $period['end_date']->toDateString(),
                    'bank_account_id' => $mou->bank_account_id,
                    'number' => $invoiceNumber,
                    'issue_date' => $issueDate->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'status' => 'sent',
                    'sent_at' => now(),
                    'invoice_type' => 'standard',
                    'tax_rate' => 0,
                    'pph_rate' => 0,
                    'pph_amount' => 0,
                    'custom_taxes' => [],
                    'discount_type' => 'fixed',
                    'discount_rate' => 0,
                    'discount_amount' => 0,
                    'subtotal' => $amount,
                    'tax_total' => 0,
                    'total' => $amount,
                    'down_payment_amount' => 0,
                    'profit_total' => $amount,
                    'notes' => $notes,
                ]);

                $invoice->items()->create([
                    'product_id' => null,
                    'description' => $description,
                    'quantity' => 1,
                    'unit_price' => $amount,
                    'line_total' => $amount,
                ]);
            }

            AppNotification::create([
                'company_id' => $mou->company_id,
                'title' => "Invoice MoU Periode {$periodNumber}: {$invoice->number}",
                'body' => "Invoice {$invoice->number} dari MoU {$mou->number} sebesar Rp ".number_format($amount, 0, ',', '.').' telah diterbitkan.',
            ]);

            $this->syncNextInvoiceDate($mou);

            return $invoice->load(['client', 'items']);
        });
    }

    public function syncNextInvoiceDate(Mou $mou): void
    {
        if ($mou->status !== 'approved') {
            $mou->updateQuietly(['next_invoice_date' => null]);

            return;
        }

        $mou->unsetRelation('invoices');
        $mou->unsetRelation('paymentSchedules');
        $nextPeriod = $this->computePeriods($mou)->first(fn (array $period) => $period['invoice'] === null);

        $mou->updateQuietly([
            'next_invoice_date' => $nextPeriod ? $nextPeriod['issue_date']->toDateString() : null,
        ]);
    }

    private function normalizePaymentSchedules(array $schedules): array
    {
        return collect($schedules)
            ->filter(fn (array $row): bool => ! empty($row['issue_date']) && ! empty($row['due_date']))
            ->values()
            ->map(function (array $row, int $index): array {
                $periodNumber = $index + 1;
                $label = trim((string) ($row['label'] ?? ''));

                return [
                    'period_number' => $periodNumber,
                    'label' => $label !== '' ? $label : 'Periode '.$periodNumber,
                    'issue_date' => $row['issue_date'],
                    'due_date' => $row['due_date'],
                    'amount' => round((float) ($row['amount'] ?? 0), 2),
                ];
            })
            ->all();
    }

    public function scopeItemsFromQuotation(Quotation $quotation): array
    {
        $quotation->loadMissing('items.product');

        return $quotation->items->map(function ($item): string {
            if ($item->product && $item->description) {
                $desc = trim((string) $item->description);

                return $desc !== '' ? $desc : $item->product->name;
            }

            return trim((string) ($item->description ?: $item->product?->name ?: 'Jasa sesuai penawaran'));
        })->filter()->values()->all();
    }

    private function normalizeScopeItems(array|string|null $items): array
    {
        if (is_string($items)) {
            $items = preg_split('/\r\n|\r|\n/', $items) ?: [];
        }

        return collect($items)
            ->map(fn ($line) => trim((string) $line))
            ->filter(fn (string $line) => $line !== '')
            ->values()
            ->all();
    }
}
