@php
    $isMobile = $compact ?? false;
    $docConfigs = [
        [
            'key' => 'invoice',
            'tabLabel' => 'Invoice',
            'heading' => 'Nomor Invoice Berikutnya',
            'defaultPrefix' => 'INV',
            'defaultFormat' => '{PREFIX}/{YYYY}/{MM}/{NUMBER}',
            'prefixPlaceholder' => 'misal: INV, FAKTUR',
            'prefixName' => 'invoice_number_prefix',
            'formatName' => 'invoice_number_format',
            'paddingName' => 'invoice_number_padding',
            'nextName' => 'invoice_next_number',
            'prefixValue' => old('invoice_number_prefix', $company?->invoice_number_prefix ?? 'INV'),
            'formatValue' => old('invoice_number_format', $company?->invoice_number_format ?? '{PREFIX}/{YYYY}/{MM}/{NUMBER}'),
            'paddingValue' => (int) old('invoice_number_padding', $company?->invoice_number_padding ?? 4),
            'nextValue' => (int) old('invoice_next_number', $company?->invoice_next_number ?? 1),
        ],
        [
            'key' => 'quotation',
            'tabLabel' => 'Quotation / Penawaran',
            'heading' => 'Nomor Quotation Berikutnya',
            'defaultPrefix' => 'QUO',
            'defaultFormat' => '{PREFIX}/{YYYY}/{MM}/{NUMBER}',
            'prefixPlaceholder' => 'misal: QUO, PNW',
            'prefixName' => 'quotation_number_prefix',
            'formatName' => 'quotation_number_format',
            'paddingName' => 'quotation_number_padding',
            'nextName' => 'quotation_next_number',
            'prefixValue' => old('quotation_number_prefix', $company?->quotation_number_prefix ?? 'QUO'),
            'formatValue' => old('quotation_number_format', $company?->quotation_number_format ?? '{PREFIX}/{YYYY}/{MM}/{NUMBER}'),
            'paddingValue' => (int) old('quotation_number_padding', $company?->quotation_number_padding ?? 4),
            'nextValue' => (int) old('quotation_next_number', $company?->quotation_next_number ?? 1),
        ],
        [
            'key' => 'mou',
            'tabLabel' => 'MoU / Perjanjian',
            'heading' => 'Nomor MoU Berikutnya',
            'defaultPrefix' => 'MOU',
            'defaultFormat' => '{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}',
            'prefixPlaceholder' => 'misal: MOU, PKS',
            'prefixName' => 'mou_number_prefix',
            'formatName' => 'mou_number_format',
            'paddingName' => 'mou_number_padding',
            'nextName' => 'mou_next_number',
            'prefixValue' => old('mou_number_prefix', $company?->mou_number_prefix ?? 'MOU'),
            'formatValue' => old('mou_number_format', $company?->mou_number_format ?? '{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}'),
            'paddingValue' => (int) old('mou_number_padding', $company?->mou_number_padding ?? 4),
            'nextValue' => (int) old('mou_next_number', $company?->mou_next_number ?? 1),
        ],
    ];

    $initialDocsState = [];
    foreach ($docConfigs as $cfg) {
        $initialDocsState[$cfg['key']] = [
            'prefix' => $cfg['prefixValue'],
            'format' => $cfg['formatValue'],
            'padding' => $cfg['paddingValue'],
            'nextNumber' => $cfg['nextValue'],
            'defaultPrefix' => $cfg['defaultPrefix'],
            'defaultFormat' => $cfg['defaultFormat'],
        ];
    }
@endphp

<div class="mt-6 border-t border-gray-200 {{ $isMobile ? 'pt-5 space-y-3' : 'pt-6' }} dark:border-gray-800"
     x-data="{
        activeTab: 'invoice',
        docs: @js($initialDocsState),
        previewNumber(key) {
            const doc = this.docs[key] || {};
            const num = String(doc.nextNumber || 1).padStart(parseInt(doc.padding) || 4, '0');
            const now = new Date();
            const yyyy = now.getFullYear();
            const yy = String(yyyy).slice(-2);
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            const romanMonths = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            const roman = romanMonths[now.getMonth()];

            let res = doc.format || doc.defaultFormat;
            res = res.replaceAll('{PREFIX}', doc.prefix || doc.defaultPrefix);
            res = res.replaceAll('{YYYY}', yyyy);
            res = res.replaceAll('{YY}', yy);
            res = res.replaceAll('{MM}', mm);
            res = res.replaceAll('{DD}', dd);
            res = res.replaceAll('{NUMBER}', num);
            res = res.replaceAll('{NUM}', num);
            res = res.replaceAll('{ROMAN}', roman);
            res = res.replaceAll('{ROMAN_MONTH}', roman);
            return res;
        }
     }"
>
    <div class="{{ $isMobile ? '' : 'mb-4' }}">
        <h2 class="{{ $isMobile ? 'text-xs font-bold uppercase tracking-wider' : 'text-base font-semibold' }} text-gray-900 dark:text-white/90">
            Format & Penomoran Dokumen (Invoice, Quotation & MoU)
        </h2>
        <p class="{{ $isMobile ? 'text-[11px] mt-0.5' : 'text-xs mt-1' }} text-gray-500 dark:text-gray-400">
            Kustomisasi penomoran otomatis untuk Invoice, Quotation (Penawaran), dan MoU menggunakan tag dinamis.
        </p>
    </div>

    <!-- Tab Selector -->
    <div class="mb-4 flex flex-wrap gap-2 border-b border-gray-200 pb-3 dark:border-gray-800">
        @foreach ($docConfigs as $cfg)
            <button
                type="button"
                @click="activeTab = '{{ $cfg['key'] }}'"
                :class="activeTab === '{{ $cfg['key'] }}'
                    ? 'bg-brand-500 text-white shadow-theme-xs'
                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
            >
                {{ $cfg['tabLabel'] }}
            </button>
        @endforeach
    </div>

    <!-- Tab Panels (all stay mounted so every field submits on Save) -->
    @foreach ($docConfigs as $cfg)
        <div x-show="activeTab === '{{ $cfg['key'] }}'" x-cloak>
            <div class="rounded-xl border border-brand-100 bg-brand-50/50 {{ $isMobile ? 'p-3 mb-3' : 'p-4 mb-4' }} dark:border-brand-500/20 dark:bg-brand-500/10">
                <span class="{{ $isMobile ? 'text-[10px] mb-0.5' : 'text-xs mb-1' }} font-semibold text-brand-700 dark:text-brand-300 block">
                    🔍 Pratinjau {{ $cfg['heading'] }}:
                </span>
                <span class="{{ $isMobile ? 'text-sm' : 'text-lg' }} font-bold font-mono text-brand-600 dark:text-brand-400" x-text="previewNumber('{{ $cfg['key'] }}')"></span>
            </div>

            <div class="grid {{ $isMobile ? 'gap-3' : 'gap-4 sm:grid-cols-2' }}">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Prefix {{ $cfg['tabLabel'] }}</label>
                    <input type="text" name="{{ $cfg['prefixName'] }}" x-model="docs.{{ $cfg['key'] }}.prefix"
                           class="w-full rounded-lg border {{ $isMobile ? 'border-gray-200 bg-transparent shadow-theme-xs' : 'border-gray-300 bg-white' }} px-3 py-2 text-sm text-gray-800 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                           placeholder="{{ $cfg['prefixPlaceholder'] }}">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Digit Pading Nomor Urut</label>
                    <select name="{{ $cfg['paddingName'] }}" x-model="docs.{{ $cfg['key'] }}.padding"
                            class="w-full rounded-lg border {{ $isMobile ? 'border-gray-200 bg-white shadow-theme-xs' : 'border-gray-300 bg-white' }} px-3 py-2 text-sm text-gray-800 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        <option value="3">3 Digit (001, 002)</option>
                        <option value="4">4 Digit (0001, 0002)</option>
                        <option value="5">5 Digit (00001, 00002)</option>
                        <option value="6">6 Digit (000001, 000002)</option>
                    </select>
                </div>
                <div class="{{ $isMobile ? '' : 'sm:col-span-2' }}">
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Format Template Penomoran</label>
                    <input type="text" name="{{ $cfg['formatName'] }}" x-model="docs.{{ $cfg['key'] }}.format"
                           class="w-full rounded-lg border {{ $isMobile ? 'border-gray-200 bg-transparent shadow-theme-xs' : 'border-gray-300 bg-white' }} px-3 py-2 text-sm text-gray-800 font-mono focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                           placeholder="{{ $cfg['defaultFormat'] }}">

                    <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                        <span class="text-gray-500 dark:text-gray-400">Template Cepat:</span>
                        <button type="button" @click="docs.{{ $cfg['key'] }}.format = '{PREFIX}/{YYYY}/{MM}/{NUMBER}'" class="rounded border border-gray-200 px-2 py-0.5 font-mono text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{PREFIX}/{YYYY}/{MM}/{NUMBER}</button>
                        <button type="button" @click="docs.{{ $cfg['key'] }}.format = '{PREFIX}-{YYYY}{MM}-{NUMBER}'" class="rounded border border-gray-200 px-2 py-0.5 font-mono text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{PREFIX}-{YYYY}{MM}-{NUMBER}</button>
                        <button type="button" @click="docs.{{ $cfg['key'] }}.format = '{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}'" class="rounded border border-gray-200 px-2 py-0.5 font-mono text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}</button>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Nomor Urut Berikutnya</label>
                    <input type="text" name="{{ $cfg['nextName'] }}" inputmode="numeric" data-numeric-input data-min="1" x-model="docs.{{ $cfg['key'] }}.nextNumber"
                           class="w-full rounded-lg border {{ $isMobile ? 'border-gray-200 bg-transparent shadow-theme-xs' : 'border-gray-300 bg-white' }} px-3 py-2 text-sm text-gray-800 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
            </div>
        </div>
    @endforeach

    <div class="mt-3 rounded-lg bg-gray-50 p-3 text-[11px] text-gray-500 dark:bg-gray-900/50 dark:text-gray-400 leading-relaxed">
        <strong>Tag Dinamis Tersedia:</strong> <code class="text-brand-600 dark:text-brand-400">{PREFIX}</code> (Prefix), <code class="text-brand-600 dark:text-brand-400">{YYYY}</code> (Tahun 4 digit), <code class="text-brand-600 dark:text-brand-400">{YY}</code> (Tahun 2 digit), <code class="text-brand-600 dark:text-brand-400">{MM}</code> (Bulan 2 digit), <code class="text-brand-600 dark:text-brand-400">{DD}</code> (Tanggal), <code class="text-brand-600 dark:text-brand-400">{ROMAN}</code> (Bulan Romawi: I..XII), <code class="text-brand-600 dark:text-brand-400">{NUMBER}</code> (Nomor Urut Padded).
    </div>
</div>
