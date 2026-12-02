<?php

namespace App\Http\Requests;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMouRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageCompany() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('quotation_id') && ! $this->filled('client_id')) {
            $quotation = Quotation::query()
                ->where('company_id', $this->user()?->company_id)
                ->find($this->input('quotation_id'));

            if ($quotation) {
                $this->merge(['client_id' => $quotation->client_id]);
            }
        }
    }

    public function rules(): array
    {
        $companyId = $this->user()->company_id;
        $mou = $this->route('mou');

        return [
            'quotation_id' => [
                'nullable',
                Rule::exists('quotations', 'id')
                    ->where('company_id', $companyId)
                    ->whereIn('status', ['sent', 'approved', 'converted']),
            ],
            'client_id' => ['required', Rule::exists('clients', 'id')->where('company_id', $companyId)],
            'bank_account_id' => ['nullable', Rule::exists('bank_accounts', 'id')->where('company_id', $companyId)],
            'number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('mous', 'number')
                    ->where('company_id', $companyId)
                    ->ignore($mou?->id),
            ],
            'title' => ['required', 'string', 'max:255'],
            'attachment_ref' => ['nullable', 'string', 'max:100'],
            'signing_location' => ['nullable', 'string', 'max:100'],
            'signing_date' => ['required', 'date'],

            'first_party_name' => ['required', 'string', 'max:255'],
            'first_party_position' => ['required', 'string', 'max:255'],
            'first_party_company' => ['required', 'string', 'max:255'],
            'first_party_nib' => ['nullable', 'string', 'max:100'],
            'first_party_address' => ['nullable', 'string'],
            'first_party_business_field' => ['nullable', 'string', 'max:255'],

            'second_party_name' => ['required', 'string', 'max:255'],
            'second_party_position' => ['required', 'string', 'max:255'],
            'second_party_company' => ['required', 'string', 'max:255'],
            'second_party_nib' => ['nullable', 'string', 'max:100'],
            'second_party_address' => ['nullable', 'string'],
            'second_party_business_field' => ['nullable', 'string', 'max:255'],

            'contract_value' => ['required', 'numeric', 'min:0'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'quarterly', 'yearly', 'one_time', 'custom'])],
            'billing_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'auto_generate_invoice' => ['nullable', 'boolean'],
            'payment_schedules' => ['nullable', 'array'],
            'payment_schedules.*.label' => ['nullable', 'string', 'max:100'],
            'payment_schedules.*.issue_date' => ['required_with:payment_schedules', 'date'],
            'payment_schedules.*.due_date' => ['required_with:payment_schedules', 'date', 'after_or_equal:payment_schedules.*.issue_date'],
            'payment_schedules.*.amount' => ['required_with:payment_schedules', 'numeric', 'min:0'],

            'scope_items' => ['nullable'],
            'work_days_per_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'renewal_notice_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'non_solicitation_years' => ['nullable', 'integer', 'min:0', 'max:20'],
            'non_solicitation_penalty' => ['nullable', 'numeric', 'min:0'],

            'status' => ['nullable', Rule::in(['draft', 'sent', 'approved', 'completed', 'cancelled'])],
            'language' => ['nullable', Rule::in(['id', 'en'])],
            'notes' => ['nullable', 'string'],
        ];
    }
}
