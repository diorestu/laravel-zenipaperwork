<?php

namespace App\Models;

use App\Support\IndonesianFormatter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const PDF_HEADER_WIDTH = 1200;
    public const PDF_HEADER_HEIGHT = 200;
    public const PDF_FOOTER_WIDTH = 1200;
    public const PDF_FOOTER_HEIGHT = 120;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'tax_number',
        'logo_path',
        'pdf_header_path',
        'pdf_footer_path',
        'pic_name',
        'pic_email',
        'pic_phone',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'trial_ends_at',
        'active_plan',
        'subscription_ends_at',
        'pakasir_project_id',
        'pakasir_api_key',
        'invoice_number_prefix',
        'invoice_number_format',
        'invoice_number_padding',
        'invoice_next_number',
        'quotation_number_prefix',
        'quotation_number_format',
        'quotation_number_padding',
        'quotation_next_number',
        'mou_number_prefix',
        'mou_number_format',
        'mou_number_padding',
        'mou_next_number',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function getActivePlanSlug(): string
    {
        if ($this->active_plan && $this->subscription_ends_at && $this->subscription_ends_at->isFuture()) {
            return $this->active_plan;
        }
        if ($this->onTrial()) {
            return 'trial';
        }

        return 'free';
    }

    public function hasReachedClientLimit(): bool
    {
        $plan = $this->getActivePlanSlug();
        $limit = match ($plan) {
            'free' => 10,
            'basic', 'starter' => 50,
            'plus', 'business', 'trial' => 200,
            default => -1, // Unlimited for enterprise or others
        };

        if ($limit === -1) {
            return false;
        }

        return $this->clients()->count() >= $limit;
    }

    public function hasReachedProductLimit(): bool
    {
        $plan = $this->getActivePlanSlug();
        $limit = match ($plan) {
            'free' => 10,
            'basic', 'starter' => 50,
            'plus', 'business', 'trial' => 200,
            default => -1,
        };

        if ($limit === -1) {
            return false;
        }

        return $this->products()->count() >= $limit;
    }

    public function hasReachedInvoiceLimit(): bool
    {
        $plan = $this->getActivePlanSlug();
        if ($plan === 'free') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 10;
        }

        if ($plan === 'basic' || $plan === 'starter') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 50;
        }

        if ($plan === 'plus' || $plan === 'business' || $plan === 'trial') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 200;
        }

        return false;
    }

    public function hasReachedQuotationLimit(): bool
    {
        $plan = $this->getActivePlanSlug();
        if ($plan === 'free') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 10;
        }

        if ($plan === 'basic' || $plan === 'starter') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 50;
        }

        if ($plan === 'plus' || $plan === 'business' || $plan === 'trial') {
            $startOfMonth = now()->startOfMonth();
            $invoicesCount = $this->invoices()->where('created_at', '>=', $startOfMonth)->count();
            $quotationsCount = $this->quotations()->where('created_at', '>=', $startOfMonth)->count();

            return ($invoicesCount + $quotationsCount) >= 200;
        }

        return false;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function mous(): HasMany
    {
        return $this->hasMany(Mou::class);
    }

    public function generateNextDocumentNumber(string $type, ?\Carbon\Carbon $date = null, bool $increment = false): string
    {
        $defaults = [
            'invoice' => ['prefix' => 'INV', 'format' => '{PREFIX}/{YYYY}/{MM}/{NUMBER}'],
            'quotation' => ['prefix' => 'QUO', 'format' => '{PREFIX}/{YYYY}/{MM}/{NUMBER}'],
            'mou' => ['prefix' => 'MOU', 'format' => '{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}'],
        ];

        $cfg = $defaults[$type] ?? $defaults['invoice'];
        $prefixField = "{$type}_number_prefix";
        $formatField = "{$type}_number_format";
        $paddingField = "{$type}_number_padding";
        $nextField = "{$type}_next_number";

        $date = $date ?? now();
        $prefix = $this->{$prefixField} ?: $cfg['prefix'];
        $format = $this->{$formatField} ?: $cfg['format'];
        $padding = max(1, (int) ($this->{$paddingField} ?: 4));
        $nextNumber = max(1, (int) ($this->{$nextField} ?: 1));

        $paddedNumber = str_pad((string) $nextNumber, $padding, '0', STR_PAD_LEFT);
        $romanMonth = IndonesianFormatter::romanMonth($date->month);

        $replacements = [
            '{PREFIX}' => $prefix,
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{DD}' => $date->format('d'),
            '{NUMBER}' => $paddedNumber,
            '{NUM}' => $paddedNumber,
            '{ROMAN}' => $romanMonth,
            '{ROMAN_MONTH}' => $romanMonth,
        ];

        $generatedNumber = str_replace(array_keys($replacements), array_values($replacements), $format);

        if ($increment) {
            $this->increment($nextField);
        }

        return $generatedNumber;
    }

    public function generateNextInvoiceNumber(?\Carbon\Carbon $date = null, bool $increment = false): string
    {
        return $this->generateNextDocumentNumber('invoice', $date, $increment);
    }

    public function generateNextQuotationNumber(?\Carbon\Carbon $date = null, bool $increment = false): string
    {
        return $this->generateNextDocumentNumber('quotation', $date, $increment);
    }

    public function generateNextMouNumber(?\Carbon\Carbon $date = null, bool $increment = false): string
    {
        return $this->generateNextDocumentNumber('mou', $date, $increment);
    }
}
