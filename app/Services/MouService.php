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
                'language' => $data['language'] ?? 'id',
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
                'language' => $data['language'] ?? $mou->language ?? 'id',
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

            $isEnglish = ($mou->language ?? 'id') === 'en';
            $periodLabel = $period['label'] ?? ($isEnglish ? 'Period '.$periodNumber : 'Periode '.$periodNumber);
            if ($isEnglish) {
                $notes = "Billing {$periodLabel} under Cooperation Agreement (MoU) No: {$mou->number}";
                if ($quotation) {
                    $notes .= "\nQuotation Reference: {$quotation->number}";
                }
                $notes .= "\nIssue Date: ".$issueDate->format('d M Y').' | Due Date: '.$dueDate->format('d M Y');

                if ($mou->bankAccount) {
                    $notes .= "\n\nPayment to bank account:\n{$mou->bankAccount->bank_name} a/c {$mou->bankAccount->account_name} ({$mou->bankAccount->account_number})";
                }
            } else {
                $notes = "Tagihan {$periodLabel} berdasarkan Perjanjian Kerjasama (MoU) No: {$mou->number}";
                if ($quotation) {
                    $notes .= "\nReferensi Penawaran: {$quotation->number}";
                }
                $notes .= "\nTanggal Terbit: ".$issueDate->format('d M Y').' | Jatuh Tempo: '.$dueDate->format('d M Y');

                if ($mou->bankAccount) {
                    $notes .= "\n\nPembayaran ke rekening:\n{$mou->bankAccount->bank_name} a/n {$mou->bankAccount->account_name} ({$mou->bankAccount->account_number})";
                }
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
                    'language' => $mou->language ?? 'id',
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
                    'language' => $mou->language ?? 'id',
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

    public function resolveClauses(Mou $mou): array
    {
        if (is_array($mou->clauses) && count($mou->clauses) > 0) {
            return $this->normalizeClauses($mou->clauses);
        }

        return $this->defaultClauses($mou);
    }

    public function normalizeClauses(array $clauses): array
    {
        return collect($clauses)
            ->filter(fn ($clause) => is_array($clause) && trim((string) ($clause['title'] ?? '')) !== '')
            ->values()
            ->map(function (array $clause, int $index): array {
                $paragraphs = collect($clause['paragraphs'] ?? [])
                    ->map(function ($p): array {
                        if (is_string($p)) {
                            return ['text' => trim($p), 'sub_items' => []];
                        }

                        $subItems = collect($p['sub_items'] ?? [])
                            ->map(fn ($s) => trim((string) $s))
                            ->filter(fn (string $s) => $s !== '')
                            ->values()
                            ->all();

                        return [
                            'text' => trim((string) ($p['text'] ?? '')),
                            'sub_items' => $subItems,
                        ];
                    })
                    ->filter(fn (array $p) => $p['text'] !== '' || count($p['sub_items']) > 0)
                    ->values()
                    ->all();

                return [
                    'number' => $index + 1,
                    'title' => trim((string) $clause['title']),
                    'paragraphs' => $paragraphs,
                ];
            })
            ->all();
    }

    public function defaultClauses(Mou $mou): array
    {
        $mou->loadMissing(['company', 'quotation', 'bankAccount']);
        $isEn = ($mou->language ?? 'id') === 'en';
        $company = $mou->company;

        $bankName = $mou->bankAccount?->bank_name ?: ($company?->bank_name ?: '-');
        $bankAccountName = $mou->bankAccount?->account_name ?: ($company?->bank_account_name ?: $mou->first_party_company);
        $bankAccountNumber = $mou->bankAccount?->account_number ?: ($company?->bank_account_number ?: '-');
        $picName = $company?->pic_name ?: $mou->first_party_name;
        $picPhone = $company?->pic_phone ?: ($company?->phone ?: '-');
        $picEmail = $company?->pic_email ?: ($company?->email ?: '-');

        $contractAmount = 'Rp '.number_format((float) $mou->contract_value, 0, ',', '.');
        $billingAmount = 'Rp '.number_format((float) $mou->billing_amount, 0, ',', '.');
        $penaltyAmount = 'Rp '.number_format((float) $mou->non_solicitation_penalty, 0, ',', '.').',-';

        if ($isEn) {
            $contractWords = IndonesianFormatter::englishRupiahWords($mou->contract_value);
            $billingWords = IndonesianFormatter::englishRupiahWords($mou->billing_amount);
            $penaltyWords = strtolower(IndonesianFormatter::englishRupiahWords($mou->non_solicitation_penalty));
            $startLong = IndonesianFormatter::englishLongDate($mou->start_date);
            $endLong = IndonesianFormatter::englishLongDate($mou->end_date);
            $periodRange = "{$startLong} – {$endLong}";
            $cycleUnit = match ($mou->billing_cycle) {
                'monthly' => 'month',
                'quarterly' => 'quarter',
                'yearly' => 'year',
                'one_time' => 'contract',
                'custom' => 'installment',
                default => 'period',
            };
            $scopeItems = $mou->scope_items ?: ['Services as specified in the attached Quotation'];
            $refPhrase = $mou->quotation
                ? "quotation number {$mou->quotation->number} and agreement number {$mou->number}"
                : "agreement number {$mou->number}";
            $scopeRef = $mou->quotation
                ? "quotation number {$mou->quotation->number}"
                : "agreement number {$mou->number}";
            $billingPhrase = $mou->billing_cycle !== 'one_time'
                ? " under a billing scheme per {$cycleUnit} of {$billingAmount} ({$billingWords})"
                : '';

            return [
                [
                    'number' => 1,
                    'title' => 'PURPOSE AND OBJECTIVES',
                    'paragraphs' => [
                        ['text' => "THE FIRST PARTY has submitted a price quotation to provide {$mou->title} services to THE SECOND PARTY in the amount of {$contractAmount} ({$contractWords}){$billingPhrase}.", 'sub_items' => []],
                        ['text' => "THE SECOND PARTY agrees to the quotation and fees offered by THE FIRST PARTY for the Services attached in ARTICLE 2 regarding \"SCOPE OF WORK\" and this Cooperation Agreement under {$refPhrase}.", 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 2,
                    'title' => 'SCOPE OF WORK',
                    'paragraphs' => [
                        ['text' => "In performing this agreement, THE FIRST PARTY shall provide {$mou->title} services to THE SECOND PARTY for {$contractAmount} ({$contractWords}) for the period of {$periodRange} in accordance with the services specified in {$scopeRef}.", 'sub_items' => []],
                        ['text' => 'The scope of services includes:', 'sub_items' => array_values($scopeItems)],
                        ['text' => 'THE FIRST PARTY hereby binds itself to execute all aspects of the services referred to in paragraph 2 effective upon the signing of this AGREEMENT.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 3,
                    'title' => 'RIGHTS AND OBLIGATIONS OF THE PARTIES',
                    'paragraphs' => [
                        [
                            'text' => 'Rights and Obligations of THE SECOND PARTY:',
                            'sub_items' => [
                                "THE SECOND PARTY is entitled to receive the deliverables of {$mou->title} periodically in accordance with this AGREEMENT.",
                                "THE SECOND PARTY is obliged to pay service fees to THE FIRST PARTY in the amount of {$contractAmount} ({$contractWords}) ({$billingAmount} per {$cycleUnit}) on time starting from {$periodRange}.",
                                'THE SECOND PARTY is obliged to provide accurate, valid, and complete data, documents, transaction records, and information access required by THE FIRST PARTY.',
                                'THE SECOND PARTY guarantees the validity and accuracy of all submitted documents. Any delay in document submission by THE SECOND PARTY causing reporting delays shall be the sole responsibility of THE SECOND PARTY.',
                            ],
                        ],
                        [
                            'text' => 'Rights and Obligations of THE FIRST PARTY:',
                            'sub_items' => [
                                "THE FIRST PARTY shall receive service fee payments of {$contractAmount} ({$contractWords}) starting from {$periodRange} as stipulated in this AGREEMENT.",
                                'THE FIRST PARTY is obliged to perform the services in accordance with the agreed quotation and requirements of THE SECOND PARTY.',
                                'THE FIRST PARTY shall attend in-person or virtual meetings if either PARTY is unable to attend physically.',
                            ],
                        ],
                    ],
                ],
                [
                    'number' => 4,
                    'title' => 'TERM',
                    'paragraphs' => [
                        ['text' => "This AGREEMENT shall be effective from {$startLong} until {$endLong}.", 'sub_items' => []],
                        ['text' => "THE PARTIES shall fulfill their respective rights and obligations during {$mou->work_days_per_month} (".strtolower(IndonesianFormatter::englishNumberWords($mou->work_days_per_month)).') working days each month within the term of this AGREEMENT.', 'sub_items' => []],
                        ['text' => "Renewal of the Agreement Term may be executed upon written agreement of THE PARTIES no later than {$mou->renewal_notice_days} (".strtolower(IndonesianFormatter::englishNumberWords($mou->renewal_notice_days)).') calendar days prior to expiration.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 5,
                    'title' => 'PAYMENT',
                    'paragraphs' => [
                        [
                            'text' => 'Service fee payments shall be made by THE SECOND PARTY via bank transfer to THE FIRST PARTY’s official bank account as follows:',
                            'sub_items' => [
                                "Account Name: {$bankAccountName}",
                                "Account Number: {$bankAccountNumber}",
                                "Bank Name: {$bankName}",
                                "PIC Name: {$picName}",
                                "Phone & Email: {$picPhone} and {$picEmail}",
                            ],
                        ],
                        ['text' => 'Payment shall be deemed valid once funds are effectively credited to the above bank account of THE FIRST PARTY.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 6,
                    'title' => 'TAXATION',
                    'paragraphs' => [
                        ['text' => 'All tax obligations arising from the implementation of this AGREEMENT (including but not limited to Income Tax / PPh and VAT / PPN) shall be withheld, remitted, and reported in accordance with the prevailing tax laws and regulations of the Republic of Indonesia.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 7,
                    'title' => 'CONFIDENTIALITY',
                    'paragraphs' => [
                        ['text' => 'THE PARTIES are obliged to maintain the confidentiality of all data, documents, financial information, business strategies, ideas, and other internal data belonging to the other party obtained in connection with this AGREEMENT.', 'sub_items' => []],
                        ['text' => 'These confidentiality provisions shall remain binding in accordance with the Non-Disclosure Agreement (NDA) agreed by THE PARTIES and shall survive the termination or expiration of this AGREEMENT.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 8,
                    'title' => 'FORCE MAJEURE',
                    'paragraphs' => [
                        ['text' => 'Force Majeure means any event or circumstance beyond the reasonable control of THE PARTIES, including but not limited to natural disasters (earthquakes, floods, landslides), fires, wars, civil unrest, epidemics/pandemics, or official government monetary/legal policies.', 'sub_items' => []],
                        ['text' => 'If Force Majeure prevents either PARTY from performing its obligations under this AGREEMENT, such PARTY shall be released from claims for damages or default.', 'sub_items' => []],
                        ['text' => 'The PARTY experiencing Force Majeure shall notify the other PARTY in writing within 7 (seven) calendar days of the occurrence accompanied by official supporting evidence.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 9,
                    'title' => 'DEFAULT AND CONTRACT TERM PENALTY',
                    'paragraphs' => [
                        ['text' => 'In the event either PARTY breaches or fails to fulfill its obligations under this AGREEMENT, such PARTY shall be deemed in Default.', 'sub_items' => []],
                        ['text' => 'If THE SECOND PARTY unilaterally terminates this AGREEMENT prior to the expiration of the Term set forth in Article 4, or fails to fulfill the agreed contract term obligations, THE SECOND PARTY shall pay the entire remaining contract value until the end of the agreement term in full and immediately within 7 (seven) business days from the termination date.', 'sub_items' => []],
                        ['text' => 'Payment of the remaining contract value referred to in paragraph 2 shall be absolute as a penalty and compensation for resource allocation of THE FIRST PARTY and shall be non-refundable.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 10,
                    'title' => 'NON-SOLICITATION',
                    'paragraphs' => [
                        [
                            'text' => "During the term of this AGREEMENT and for {$mou->non_solicitation_years} (".strtolower(IndonesianFormatter::englishNumberWords($mou->non_solicitation_years)).') years after its expiration, THE SECOND PARTY is strictly prohibited, directly or indirectly, from:',
                            'sub_items' => [
                                'Recruiting, employing, offering individual cooperation, or transferring employees/subcontractors of THE FIRST PARTY to join THE SECOND PARTY.',
                                'Engaging in personal/direct cooperation with employees or experts of THE FIRST PARTY without official written consent from the management of THE FIRST PARTY.',
                            ],
                        ],
                        ['text' => "If THE SECOND PARTY violates paragraph 1, THE SECOND PARTY shall legally pay a penalty of {$penaltyAmount} ({$penaltyWords}) to THE FIRST PARTY for each violation or solicited individual.", 'sub_items' => []],
                        ['text' => "Such penalty of {$penaltyAmount} ({$penaltyWords}) shall be settled in cash immediately within 14 (fourteen) business days from written notice by THE FIRST PARTY, without prejudice to THE FIRST PARTY’s right to pursue additional civil or criminal remedies.", 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 11,
                    'title' => 'TERMINATION',
                    'paragraphs' => [
                        ['text' => 'This AGREEMENT shall terminate by operation of law upon expiration of the Term in Article 4 and fulfillment of all obligations by THE PARTIES.', 'sub_items' => []],
                        ['text' => 'In connection with termination, THE PARTIES expressly waive Articles 1266 and 1267 of the Indonesian Civil Code (KUHPerdata) to the extent a court ruling is required to terminate an agreement.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 12,
                    'title' => 'GOVERNING LAW',
                    'paragraphs' => [
                        ['text' => 'This AGREEMENT is made, construed, and governed in accordance with the laws and regulations of the Republic of Indonesia.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 13,
                    'title' => 'ADDENDUM AND AMENDMENTS',
                    'paragraphs' => [
                        ['text' => 'Matters not yet regulated or amendments to this AGREEMENT shall be determined by mutual consensus of THE PARTIES.', 'sub_items' => []],
                        ['text' => 'Such amendments shall be executed in writing as an Addendum or Amendment signed by authorized representatives of THE PARTIES and shall form an integral part of this AGREEMENT.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 14,
                    'title' => 'DISPUTE RESOLUTION',
                    'paragraphs' => [
                        ['text' => 'Any dispute or difference arising out of or in connection with this AGREEMENT shall first be resolved amicably through deliberation by THE PARTIES.', 'sub_items' => []],
                        ['text' => 'If the dispute cannot be resolved amicably within 30 (thirty) calendar days, THE PARTIES agree to settle such dispute through the Indonesian National Board of Arbitration (BANI) in accordance with BANI arbitration rules and procedures.', 'sub_items' => []],
                    ],
                ],
                [
                    'number' => 15,
                    'title' => 'CLOSING',
                    'paragraphs' => [
                        ['text' => 'This AGREEMENT is made in 2 (two) original copies with sufficient stamp duty, each having equal legal force and binding effect upon execution by THE PARTIES.', 'sub_items' => []],
                        ['text' => 'This AGREEMENT shall become effective as of the signing date stated at the beginning of this AGREEMENT.', 'sub_items' => []],
                    ],
                ],
            ];
        }

        $contractWords = IndonesianFormatter::terbilangRupiah($mou->contract_value);
        $billingWords = IndonesianFormatter::terbilangRupiah($mou->billing_amount);
        $penaltyWords = strtolower(IndonesianFormatter::terbilangRupiah($mou->non_solicitation_penalty));
        $startLong = IndonesianFormatter::tanggalPanjang($mou->start_date);
        $endLong = IndonesianFormatter::tanggalPanjang($mou->end_date);
        $periodRange = "{$startLong} – {$endLong}";
        $cycleUnit = $mou->billingCycleUnitLabel();
        $scopeItems = $mou->scope_items ?: ['Penyediaan Jasa sesuai Penawaran Terlampir'];
        $refPhrase = $mou->quotation
            ? "penawaran {$mou->quotation->number} dan nomor perjanjian {$mou->number}"
            : $mou->number;
        $scopeRef = $mou->quotation
            ? "penawaran nomor {$mou->quotation->number}"
            : "perjanjian nomor {$mou->number}";
        $billingPhrase = $mou->billing_cycle !== 'one_time'
            ? " dengan skema penagihan per {$cycleUnit} sebesar {$billingAmount} ({$billingWords})"
            : '';

        return [
            [
                'number' => 1,
                'title' => 'MAKSUD DAN TUJUAN',
                'paragraphs' => [
                    ['text' => "PIHAK PERTAMA telah melakukan penawaran harga untuk memberikan {$mou->title} kepada PIHAK KEDUA sebesar {$contractAmount} ({$contractWords}){$billingPhrase}.", 'sub_items' => []],
                    ['text' => "PIHAK KEDUA menyetujui surat penawaran serta biaya yang ditawarkan dari PIHAK PERTAMA dengan Jasa yang dilampirkan pada PASAL 2 perihal \"RUANG LINGKUP\" dan Surat Perjanjian Kerjasama dengan nomor {$refPhrase}.", 'sub_items' => []],
                ],
            ],
            [
                'number' => 2,
                'title' => 'RUANG LINGKUP',
                'paragraphs' => [
                    ['text' => "Dalam pelaksanaan perjanjian ini, PIHAK PERTAMA melakukan {$mou->title} kepada PIHAK KEDUA sebesar {$contractAmount} ({$contractWords}) dimulai dari periode {$periodRange} dan PIHAK PERTAMA dengan ini sepakat melakukan pekerjaan sesuai dengan jasa yang terlampir pada {$scopeRef} dengan sebaik-baiknya terhadap pembayaran yang dilakukan.", 'sub_items' => []],
                    ['text' => 'Ruang lingkup jasa meliputi:', 'sub_items' => array_values($scopeItems)],
                    ['text' => 'PIHAK PERTAMA dengan ini sepakat mengikatkan diri untuk melaksanakan segala aspek pekerjaan sebagaimana dimaksud pada ayat 2 yang berlaku setelah ditandatanganinya PERJANJIAN ini.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 3,
                'title' => 'HAK DAN KEWAJIBAN PARA PIHAK',
                'paragraphs' => [
                    [
                        'text' => 'Hak dan Kewajiban PIHAK KEDUA:',
                        'sub_items' => [
                            "PIHAK KEDUA berhak menerima hasil pengerjaan {$mou->title} secara berkala sesuai ketentuan PERJANJIAN ini.",
                            "PIHAK KEDUA berkewajiban membayar biaya jasa kepada PIHAK PERTAMA sebesar {$contractAmount} ({$contractWords}) ({$billingAmount} per {$cycleUnit}) secara tepat waktu dimulai dari {$periodRange}.",
                            'PIHAK KEDUA berkewajiban memberikan data, dokumen, bukti transaksi, serta akses informasi yang akurat, valid, dan lengkap yang dibutuhkan oleh PIHAK PERTAMA guna mempermudah proses penginputan dan penyusunan pekerjaan.',
                            'PIHAK KEDUA menjamin keabsahan dan kebenaran seluruh dokumen yang diserahkan. Keterlambatan penyerahan dokumen oleh PIHAK KEDUA yang mengakibatkan keterlambatan penyusunan laporan sepenuhnya menjadi tanggung jawab PIHAK KEDUA.',
                        ],
                    ],
                    [
                        'text' => 'Hak dan Kewajiban PIHAK PERTAMA:',
                        'sub_items' => [
                            "PIHAK PERTAMA menerima pembayaran jasa sebesar {$contractAmount} ({$contractWords}) dimulai dari {$periodRange}, sebagaimana diatur dalam PERJANJIAN ini.",
                            'PIHAK PERTAMA wajib untuk melakukan pengerjaan sebagaimana penawaran yang diberikan dan dibutuhkan oleh PIHAK KEDUA.',
                            'PIHAK PERTAMA akan menghadiri pertemuan langsung atau diwakilkan melalui pertemuan virtual apabila ada salah satu PIHAK yang berhalangan hadir.',
                        ],
                    ],
                ],
            ],
            [
                'number' => 4,
                'title' => 'JANGKA WAKTU',
                'paragraphs' => [
                    ['text' => "PERJANJIAN ini berlaku efektif mulai tanggal {$startLong} sampai dengan tanggal {$endLong}.", 'sub_items' => []],
                    ['text' => "PARA PIHAK wajib menyelesaikan dan memenuhi seluruh hak dan kewajiban masing-masing selama {$mou->work_days_per_month} (".strtolower(IndonesianFormatter::terbilang($mou->work_days_per_month)).') hari kerja pada setiap bulannya dalam periode PERJANJIAN ini.', 'sub_items' => []],
                    ['text' => "Perpanjangan Jangka Waktu Perjanjian dapat dilakukan atas kesepakatan tertulis PARA PIHAK selambat-lambatnya {$mou->renewal_notice_days} (".strtolower(IndonesianFormatter::terbilang($mou->renewal_notice_days)).') hari kalender sebelum Jangka Waktu Perjanjian berakhir.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 5,
                'title' => 'PEMBAYARAN',
                'paragraphs' => [
                    [
                        'text' => 'Transaksi pembayaran atas Jasa wajib dilakukan oleh PIHAK KEDUA melalui transfer bank ke rekening resmi PIHAK PERTAMA sebagai berikut:',
                        'sub_items' => [
                            "Nama Rekening: {$bankAccountName}",
                            "Nomor Rekening: {$bankAccountNumber}",
                            "Nama Bank: {$bankName}",
                            "Nama PIC: {$picName}",
                            "No Hp dan Email: {$picPhone} dan {$picEmail}",
                        ],
                    ],
                    ['text' => 'Pembayaran dinyatakan sah apabila dana telah efektif diterima di rekening bank PIHAK PERTAMA tersebut di atas.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 6,
                'title' => 'PERPAJAKAN',
                'paragraphs' => [
                    ['text' => 'Segala bentuk kewajiban perpajakan yang timbul dari pelaksanaan PERJANJIAN ini (termasuk namun tidak terbatas pada PPh dan PPN) akan dipotong, disetor, dan dilaporkan sesuai dengan ketentuan peraturan perundang-undangan perpajakan yang berlaku di Republik Indonesia.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 7,
                'title' => 'KERAHASIAAN INFORMASI (CONFIDENTIALITY)',
                'paragraphs' => [
                    ['text' => 'PARA PIHAK berkewajiban untuk menjaga kerahasiaan seluruh data, dokumen, informasi keuangan, strategi bisnis, gagasan, serta data internal lainnya milik pihak lain yang diperoleh dalam rangka pelaksanaan PERJANJIAN ini.', 'sub_items' => []],
                    ['text' => 'Ketentuan kerahasiaan ini diatur lebih lanjut dan mengikat PARA PIHAK sesuai dengan Perjanjian Kerahasiaan (Non-Disclosure Agreement / NDA) yang disepakati dan ditandatangani oleh PARA PIHAK, serta tetap berlaku meskipun PERJANJIAN ini telah berakhir.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 8,
                'title' => 'KEADAAN KAHAR (FORCE MAJEURE)',
                'paragraphs' => [
                    ['text' => 'Yang dimaksud dengan Keadaan Kahar (Force Majeure) adalah kejadian atau peristiwa di luar kekuasaan dan kemampuan wajar PARA PIHAK untuk mencegahnya, termasuk namun tidak terbatas pada bencana alam (gempa bumi, banjir, tanah longsor), kebakaran, perang, huru-hara, epidemi/pandemi, atau kebijakan resmi pemerintah di bidang moneter/hukum.', 'sub_items' => []],
                    ['text' => 'Apabila terjadi Keadaan Kahar yang mengakibatkan salah satu PIHAK tidak dapat melaksanakan kewajibannya berdasarkan PERJANJIAN ini, maka PIHAK tersebut dibebaskan dari tuntutan ganti rugi atau wanprestasi.', 'sub_items' => []],
                    ['text' => 'PIHAK yang mengalami Keadaan Kahar berkewajiban memberitahukan secara tertulis kepada PIHAK lainnya paling lambat 7 (tujuh) hari kalender sejak terjadinya peristiwa tersebut disertai bukti resmi dari pihak berwenang.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 9,
                'title' => 'WANPRESTASI DAN PINALTI JANGKA WAKTU KONTRAK',
                'paragraphs' => [
                    ['text' => 'Dalam hal salah satu PIHAK melanggar atau gagal memenuhi kewajiban yang diatur dalam PERJANJIAN ini, maka PIHAK tersebut dinyatakan melakukan tindakan Wanprestasi.', 'sub_items' => []],
                    ['text' => 'Apabila PIHAK KEDUA memutus/mengakhiri PERJANJIAN secara sepihak sebelum berakhirnya Jangka Waktu Perjanjian sebagaimana dimaksud dalam Pasal 4, atau gagal memenuhi kewajiban jangka waktu kontrak yang telah disepakati, maka PIHAK KEDUA berkewajiban untuk membayarkan seluruh sisa nilai uang kontrak yang tersisa hingga berakhirnya masa perjanjian secara sekaligus dan seketika selambat-lambatnya 7 (tujuh) hari kerja sejak tanggal pemutusan/pengakhiran terjadi.', 'sub_items' => []],
                    ['text' => 'Pembayaran sisa nilai kontrak sebagaimana dimaksud pada ayat 2 Pasal ini bersifat mutlak sebagai pinalti dan ganti rugi atas pengalokasian sumber daya PIHAK PERTAMA, serta tidak dapat ditarik kembali oleh PIHAK KEDUA dengan alasan apapun.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 10,
                'title' => 'LARANGAN PEMBAJAKAN TENAGA KERJA DAN SABOTASE KLIEN (NON-SOLICITATION)',
                'paragraphs' => [
                    [
                        'text' => "Selama berlakunya PERJANJIAN ini hingga jangka waktu {$mou->non_solicitation_years} (".strtolower(IndonesianFormatter::terbilang($mou->non_solicitation_years)).') tahun setelah PERJANJIAN ini berakhir, PIHAK KEDUA dilarang keras, baik secara langsung maupun tidak langsung, untuk:',
                        'sub_items' => [
                            'Merekrut, mempekerjakan, menawarkan kerjasama individual, atau memindahkan tenaga kerja/karyawan/sub kontraktor milik PIHAK PERTAMA menjadi bagian dari tim/perusahaan PIHAK KEDUA.',
                            'Melakukan kerja sama secara personal (langsung) dengan karyawan/tenaga ahli PIHAK PERTAMA tanpa melalui persetujuan tertulis resmi dari manajemen PIHAK PERTAMA (sabotase/hijack karyawan/konsultan).',
                        ],
                    ],
                    ['text' => "Apabila PIHAK KEDUA terbukti melanggar ketentuan ayat 1 Pasal ini dalam bentuk kerja sama apapun, maka PIHAK KEDUA secara hukum wajib membayar pinalti/denda sebesar {$penaltyAmount} ({$penaltyWords}) kepada PIHAK PERTAMA untuk setiap bentuk pelanggaran/setiap individu yang dibajak.", 'sub_items' => []],
                    ['text' => "Pembayaran denda sebesar {$penaltyAmount} ({$penaltyWords}) tersebut wajib diselesaikan secara tunai dan seketika paling lambat 14 (empat belas) hari kerja sejak PIHAK PERTAMA menerbitkan surat klaim/teguran, tanpa mengurangi hak PIHAK PERTAMA untuk menuntut ganti rugi tambahan secara perdata maupun pidana.", 'sub_items' => []],
                ],
            ],
            [
                'number' => 11,
                'title' => 'PENGAKHIRAN PERJANJIAN',
                'paragraphs' => [
                    ['text' => 'PERJANJIAN ini berakhir demi hukum apabila Jangka Waktu Perjanjian sebagaimana dimaksud dalam Pasal 4 telah habis dan seluruh kewajiban telah dipenuhi oleh PARA PIHAK.', 'sub_items' => []],
                    ['text' => 'Sehubungan dengan pengakhiran PERJANJIAN ini, PARA PIHAK secara tegas sepakat untuk mengesampingkan ketentuan Pasal 1266 dan Pasal 1267 Kitab Undang-Undang Hukum Perdata (KUHPerdata), sejauh mengenai diperlukannya putusan atau penetapan hakim/pengadilan untuk mengakhiri suatu perjanjian.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 12,
                'title' => 'HUKUM YANG BERLAKU',
                'paragraphs' => [
                    ['text' => 'PERJANJIAN ini dibuat, ditafsirkan, dan dilaksanakan berdasarkan hukum serta peraturan perundang-undangan yang berlaku di Republik Indonesia.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 13,
                'title' => 'ADDENDUM DAN AMANDEMEN',
                'paragraphs' => [
                    ['text' => 'Hal-hal lain yang belum cukup diatur atau perubahan atas ketentuan dalam PERJANJIAN ini akan diatur kemudian berdasarkan musyawarah mufakat PARA PIHAK.', 'sub_items' => []],
                    ['text' => 'Perubahan tersebut wajib dituangkan secara tertulis dalam bentuk Addendum atau Amandemen yang ditandatangani oleh wakil sah PARA PIHAK dan menjadi satu kesatuan serta bagian yang tidak terpisahkan dari PERJANJIAN ini.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 14,
                'title' => 'PENYELESAIAN SENGKETA',
                'paragraphs' => [
                    ['text' => 'Setiap perselisihan atau perbedaan pendapat yang timbul dari atau sehubungan dengan PERJANJIAN ini akan diselesaikan secara musyawarah untuk mufakat oleh PARA PIHAK.', 'sub_items' => []],
                    ['text' => 'Apabila perselisihan tidak dapat diselesaikan secara musyawarah dalam waktu 30 (tiga puluh) hari kalender, maka PARA PIHAK sepakat untuk menyelesaikan sengketa tersebut melalui Badan Arbitrase Nasional Indonesia (BANI) sesuai dengan peraturan dan prosedur arbitrase yang berlaku di BANI.', 'sub_items' => []],
                ],
            ],
            [
                'number' => 15,
                'title' => 'PENUTUP',
                'paragraphs' => [
                    ['text' => 'PERJANJIAN ini dibuat dalam 2 (dua) rangkap asli bermaterai cukup, masing-masing mempunyai kekuatan hukum yang sama dan mengikat setelah ditandatangani oleh PARA PIHAK.', 'sub_items' => []],
                    ['text' => 'PERJANJIAN ini berlaku efektif sejak tanggal penandatanganan sebagaimana disebutkan pada bagian awal PERJANJIAN ini.', 'sub_items' => []],
                ],
            ],
        ];
    }
}
