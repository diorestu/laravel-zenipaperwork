@props(['document'])
@php
    $isQuotation = $document instanceof \App\Models\Quotation;
    $lang = $document->language ?? 'id';
    $isEn = $lang === 'en';
    $title = $isQuotation
        ? ($isEn ? 'QUOTATION' : 'SURAT PENAWARAN')
        : ($document->invoice_type === 'down_payment'
            ? ($isEn ? 'DOWN PAYMENT INVOICE' : 'INVOICE UANG MUKA (DP)')
            : ($document->invoice_type === 'settlement'
                ? ($isEn ? 'SETTLEMENT INVOICE' : 'INVOICE PELUNASAN')
                : 'INVOICE'));
    $company = $document->company;
    $client = $document->client;
@endphp

<section class="rounded-xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03]">
    @if (!$isQuotation && $document->parentInvoice)
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-800 dark:border-emerald-800/40 dark:bg-emerald-950/30 dark:text-emerald-300">
            <span class="font-bold">🔗 {{ $isEn ? 'Down Payment Invoice Reference:' : 'Referensi Invoice Uang Muka (DP):' }}</span>
            <a href="{{ route('invoices.show', $document->parentInvoice) }}" class="font-semibold underline hover:text-emerald-900 dark:hover:text-emerald-200">{{ $document->parentInvoice->number }}</a>
            — {{ $isEn ? 'DP Amount:' : 'Nominal DP:' }} <span class="font-bold"><x-money :amount="$document->parentInvoice->total" /></span>
        </div>
    @endif
    @if (!$isQuotation && $document->mou)
        <div class="mb-4 rounded-lg border border-brand-200 bg-brand-50/70 p-3 text-xs text-brand-800 dark:border-brand-800/40 dark:bg-brand-950/30 dark:text-brand-300">
            <span class="font-bold">📄 {{ $isEn ? 'MoU Period Invoice:' : 'Tagihan Periode MoU:' }}</span>
            <a href="{{ route('mous.show', $document->mou) }}" class="font-semibold underline hover:text-brand-900 dark:hover:text-brand-200">{{ $document->mou->number }}</a>
            @if ($document->mou_period_number)
                — {{ $isEn ? 'Period' : 'Periode' }} {{ $document->mou_period_number }}
                @if ($document->mou_period_start && $document->mou_period_end)
                    ({{ $document->mou_period_start->format('d M Y') }} – {{ $document->mou_period_end->format('d M Y') }})
                @endif
            @endif
        </div>
    @endif
    <!-- Top Header: Logo & Company Info vs Doc Title & Metadata -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between border-b border-gray-100 pb-5 dark:border-gray-800">
        <!-- Company Logo & Details -->
        <div class="space-y-3">
            @if ($company->logo_path)
                <img src="{{ Storage::disk('public')->url($company->logo_path) }}" alt="{{ $company->name }}" class="h-12 w-auto object-contain">
            @else
                <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-gray-100 font-bold text-gray-700 text-lg uppercase dark:bg-white/5 dark:text-gray-300">
                    {{ substr($company->name, 0, 2) }}
                </div>
            @endif

            <div class="text-xs space-y-0.5">
                <h3 class="font-semibold text-gray-900 dark:text-white text-sm">{{ $company->name }}</h3>
                @if ($company->address)<p class="text-gray-500 dark:text-gray-400 max-w-xs leading-relaxed">{{ $company->address }}</p>@endif
                @if ($company->email || $company->phone)
                    <p class="text-gray-400 dark:text-gray-500">
                        {{ $company->email }} {{ $company->email && $company->phone ? '|' : '' }} {{ $company->phone }}
                    </p>
                @endif
            </div>
        </div>

        <!-- Document Title, Number & Dates -->
        <div class="sm:text-right space-y-2">
            <div class="space-y-0.5">
                <h1 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $title }}</h1>
                <p class="text-xs font-medium text-brand-600 dark:text-brand-400">{{ $document->number }}</p>
                <div class="inline-block mt-0.5">
                    <x-status-badge :status="$document->status" :lang="$lang" />
                </div>
            </div>

            <div class="grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs sm:flex sm:flex-col sm:items-end">
                <div class="sm:flex sm:gap-2">
                    <span class="text-gray-400 dark:text-gray-500">{{ $isEn ? 'Date:' : 'Tanggal:' }}</span>
                    <span class="font-medium text-gray-700 dark:text-gray-300"><x-date-display :date="$document->issue_date" /></span>
                </div>
                @if ($isQuotation && $document->valid_until)
                    <div class="sm:flex sm:gap-2">
                        <span class="text-gray-400 dark:text-gray-500">{{ $isEn ? 'Valid Until:' : 'Berlaku Hingga:' }}</span>
                        <span class="font-medium text-gray-700 dark:text-gray-300"><x-date-display :date="$document->valid_until" /></span>
                    </div>
                @elseif (!$isQuotation && $document->due_date)
                    <div class="sm:flex sm:gap-2">
                        <span class="text-gray-400 dark:text-gray-500">{{ $isEn ? 'Due Date:' : 'Jatuh Tempo:' }}</span>
                        <span class="font-medium text-gray-700 dark:text-gray-300"><x-date-display :date="$document->due_date" /></span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Client Info -->
    <div class="mt-5 border-b border-gray-100 pb-5 dark:border-gray-800">
        <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">
            {{ $isEn ? ($isQuotation ? 'Prepared For' : 'Billed To') : 'Ditujukan Kepada' }}
        </p>
        <div class="text-xs space-y-0.5">
            <h4 class="font-bold text-gray-900 dark:text-white text-sm">{{ $client->name }}</h4>
            @if ($client->company_name)<p class="font-medium text-gray-700 dark:text-gray-300">{{ $client->company_name }}</p>@endif
            @if ($client->address)<p class="text-gray-500 dark:text-gray-400 max-w-sm leading-relaxed">{{ $client->address }}</p>@endif
            @if ($client->email || $client->phone)
                <p class="text-gray-400 dark:text-gray-500">
                    {{ $client->email }} {{ $client->email && $client->phone ? '|' : '' }} {{ $client->phone }}
                </p>
            @endif
        </div>
    </div>

    <!-- Item Lines Table -->
    <div class="mt-5">
        <x-document.item-lines :items="$document->items" :is-quotation="$isQuotation" :lang="$lang" />
    </div>

    <!-- Payment Terms Card Box (if document has payment terms) -->
    @if ($document->paymentTerms && $document->paymentTerms->isNotEmpty())
        <div class="mt-5 rounded-xl border border-gray-200 bg-gray-50/50 p-4 dark:border-gray-800 dark:bg-white/[0.02]">
            <h4 class="text-xs font-bold uppercase tracking-wider text-gray-900 dark:text-white mb-3">{{ $isEn ? 'Payment Terms' : 'Termin Pembayaran' }}</h4>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-gray-200 text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="py-1.5 font-semibold">{{ $isEn ? 'Term' : 'Termin' }}</th>
                            <th class="py-1.5 font-semibold w-32">{{ $isEn ? 'Due Date' : 'Jatuh Tempo' }}</th>
                            <th class="py-1.5 font-semibold text-right w-32">{{ $isEn ? 'Amount' : 'Nominal' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($document->paymentTerms as $term)
                            <tr class="text-gray-800 dark:text-gray-200">
                                <td class="py-2">
                                    <span class="font-semibold text-gray-900 dark:text-white block">{{ $term->label }}</span>
                                    <span class="text-[10px] text-gray-400">{{ $isEn ? 'Term' : 'Termin' }} {{ $term->term_number }}</span>
                                </td>
                                <td class="py-2 text-gray-600 dark:text-gray-400">{{ $term->due_date ? $term->due_date->format('d M Y') : '-' }}</td>
                                <td class="py-2 text-right font-semibold text-gray-900 dark:text-white"><x-money :amount="$term->amount" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Summary / Totals & Notes -->
    <div class="mt-5 flex flex-col sm:flex-row sm:justify-between gap-4 pt-4 border-t border-gray-100 dark:border-gray-800">
        <!-- Notes Card Box (if any) -->
        <div class="flex-1 max-w-md">
            @if ($document->notes)
                <div class="rounded-xl border border-gray-200 bg-gray-50/50 p-4 dark:border-gray-800 dark:bg-white/[0.02]">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-gray-900 dark:text-white mb-1.5">{{ $isEn ? 'Notes' : 'Catatan' }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">{!! nl2br(e($document->notes)) !!}</p>
                </div>
            @endif
        </div>

        <!-- Totals breakdown -->
        <div class="w-full sm:w-60 space-y-2 text-xs">
            <div class="flex justify-between text-gray-500 dark:text-gray-400">
                <span>Subtotal</span>
                <span class="font-medium text-gray-900 dark:text-white"><x-money :amount="$document->subtotal" /></span>
            </div>
            @if ($document->discount_amount > 0)
                <div class="flex justify-between text-rose-600 dark:text-rose-400">
                    <span>{{ $isEn ? 'Discount' : 'Diskon' }} {{ $document->discount_type === 'percentage' && $document->discount_rate > 0 ? '('.(float)$document->discount_rate.'%)' : '' }}</span>
                    <span class="font-medium">(<x-money :amount="$document->discount_amount" />)</span>
                </div>
            @endif
            @foreach ($document->normalized_custom_taxes as $tax)
                @if ($tax['rate'] > 0 || $tax['amount'] > 0)
                    <div class="flex justify-between text-gray-500 dark:text-gray-400">
                        <span>{{ $tax['name'] }} ({{ $tax['rate'] }}%)</span>
                        <span class="font-medium {{ $tax['type'] === 'deduction' ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-white' }}">
                            @if ($tax['type'] === 'deduction')
                                (<x-money :amount="$tax['amount']" />)
                            @else
                                <x-money :amount="$tax['amount']" />
                            @endif
                        </span>
                    </div>
                @endif
            @endforeach
            <div class="flex justify-between border-t border-gray-200 pt-2 text-sm font-bold text-gray-900 dark:text-white dark:border-gray-800">
                <span>Total</span>
                <span><x-money :amount="$document->total" /></span>
            </div>
        </div>
    </div>
</section>
