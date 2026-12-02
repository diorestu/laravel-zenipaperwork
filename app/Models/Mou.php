<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mou extends Model
{
    use BelongsToCompany;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'client_id',
        'quotation_id',
        'bank_account_id',
        'number',
        'title',
        'attachment_ref',
        'signing_location',
        'signing_date',
        'first_party_name',
        'first_party_position',
        'first_party_company',
        'first_party_nib',
        'first_party_address',
        'first_party_business_field',
        'second_party_name',
        'second_party_position',
        'second_party_company',
        'second_party_nib',
        'second_party_address',
        'second_party_business_field',
        'contract_value',
        'billing_cycle',
        'billing_amount',
        'payment_due_days',
        'start_date',
        'end_date',
        'next_invoice_date',
        'auto_generate_invoice',
        'scope_items',
        'clauses',
        'work_days_per_month',
        'renewal_notice_days',
        'non_solicitation_years',
        'non_solicitation_penalty',
        'status',
        'language',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'signing_date' => 'date',
            'start_date' => 'date',
            'end_date' => 'date',
            'next_invoice_date' => 'date',
            'approved_at' => 'datetime',
            'auto_generate_invoice' => 'boolean',
            'scope_items' => 'array',
            'clauses' => 'array',
            'contract_value' => 'decimal:2',
            'billing_amount' => 'decimal:2',
            'non_solicitation_penalty' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('mou_period_number');
    }

    public function paymentSchedules(): HasMany
    {
        return $this->hasMany(MouPaymentSchedule::class)->orderBy('period_number');
    }

    public function billingCycleLabel(): string
    {
        return match ($this->billing_cycle) {
            'monthly' => 'Bulanan',
            'quarterly' => 'Triwulanan (3 Bulan)',
            'yearly' => 'Tahunan',
            'one_time' => 'Sekaligus',
            'custom' => 'Custom Periode',
            default => ucfirst((string) $this->billing_cycle),
        };
    }

    public function billingCycleUnitLabel(): string
    {
        return match ($this->billing_cycle) {
            'monthly' => 'Bulan',
            'quarterly' => 'Triwulan',
            'yearly' => 'Tahun',
            'one_time' => 'Kontrak',
            'custom' => 'Termin',
            default => 'Periode',
        };
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
