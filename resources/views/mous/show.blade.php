@extends('layouts.app')

@section('content')
@php
    use App\Support\IndonesianFormatter;

    $isEn = ($mou->language ?? 'id') === 'en';
    $lang = $mou->language ?? 'id';
    $bankName = $mou->bankAccount?->bank_name ?: ($mou->company?->bank_name ?: '-');
    $bankAccountName = $mou->bankAccount?->account_name ?: ($mou->company?->bank_account_name ?: $mou->first_party_company);
    $bankAccountNumber = $mou->bankAccount?->account_number ?: ($mou->company?->bank_account_number ?: '-');
    $picName = $mou->company?->pic_name ?: $mou->first_party_name;
    $picPhone = $mou->company?->pic_phone ?: $mou->company?->phone;
    $picEmail = $mou->company?->pic_email ?: $mou->company?->email;
@endphp

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('mous.index') }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">← Kembali</a>
        <a href="{{ route('mous.pdf', $mou) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Unduh PDF MoU</a>
        <a href="{{ route('mous.edit', $mou) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Edit Data MoU</a>
        <a href="{{ route('mous.clauses.edit', $mou) }}" class="rounded-md border border-brand-300 bg-brand-50 px-3 py-2 text-sm font-medium text-brand-700 hover:bg-brand-100 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-300">Edit Pasal &amp; Ayat</a>

        @if ($mou->status === 'draft')
            <form method="POST" action="{{ route('mous.status', $mou) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="sent">
                <button class="rounded-md border border-brand-300 bg-brand-50 px-3 py-2 text-sm font-medium text-brand-700 hover:bg-brand-100">Tandai Terkirim</button>
            </form>
        @endif

        @if (in_array($mou->status, ['draft', 'sent'], true))
            <form method="POST" action="{{ route('mous.status', $mou) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="approved">
                <button class="rounded-md bg-brand-500 px-3.5 py-2 text-sm font-semibold text-white shadow-theme-xs hover:bg-brand-600">✓ Setujui MoU & Aktifkan Invoice</button>
            </form>
        @endif

        @if ($mou->status === 'approved')
            <form method="POST" action="{{ route('mous.status', $mou) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="completed">
                <button class="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100">Tandai Selesai</button>
            </form>
        @endif

        @if (!in_array($mou->status, ['cancelled', 'completed'], true))
            <form method="POST" action="{{ route('mous.status', $mou) }}" onsubmit="return confirm('Batalkan MoU ini?')">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="cancelled">
                <button class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">Batalkan</button>
            </form>
        @endif

        <form method="POST" action="{{ route('mous.destroy', $mou) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus MoU {{ $mou->number }}?')">
            @csrf @method('DELETE')
            <button type="submit" class="rounded-md border border-error-200 bg-error-50 px-3 py-2 text-sm font-medium text-error-600 hover:bg-error-100 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400">Hapus MoU</button>
        </form>
    </div>

    @if ($mou->quotation)
        <a href="{{ route('quotations.show', $mou->quotation) }}" class="inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100">
            Referensi Penawaran: {{ $mou->quotation->number }}
        </a>
    @endif
</div>

<div class="grid gap-6 lg:grid-cols-[1fr_26rem]">
    <!-- Left: Legal Document Preview -->
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] space-y-6 text-sm text-gray-700 dark:text-gray-300">
        <!-- Kop & Judul (mengikuti kop surat eksisting atau custom header jika diunggah) -->
        @if ($mou->company?->pdf_header_path)
            <div class="border-b border-gray-100 pb-5 dark:border-gray-800 space-y-4">
                <img src="{{ Storage::disk('public')->url($mou->company->pdf_header_path) }}" alt="Header Kop Surat" class="w-full max-h-28 object-contain rounded">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between pt-2">
                    <div>
                        <h1 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white font-serif">{{ $isEn ? 'COOPERATION AGREEMENT' : 'PERJANJIAN KERJASAMA' }}</h1>
                        <p class="text-xs font-medium text-brand-600 dark:text-brand-400">No: {{ $mou->number }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <x-status-badge :status="$mou->status" :lang="$lang" />
                        <span class="text-gray-500">{{ $isEn ? 'Date:' : 'Tanggal:' }} <strong class="text-gray-700 dark:text-gray-300"><x-date-display :date="$mou->signing_date" /></strong></span>
                        <span class="text-gray-500">{{ $isEn ? 'Period:' : 'Periode:' }} <strong class="text-gray-700 dark:text-gray-300">{{ $mou->start_date->format('d M Y') }} – {{ $mou->end_date->format('d M Y') }}</strong></span>
                    </div>
                </div>
            </div>
        @else
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between border-b border-gray-100 pb-5 dark:border-gray-800">
            <div class="space-y-3">
                @if ($mou->company?->logo_path)
                    <img src="{{ Storage::disk('public')->url($mou->company->logo_path) }}" alt="{{ $mou->company->name }}" class="h-12 w-auto object-contain">
                @else
                    <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-gray-100 font-bold text-gray-700 text-lg uppercase dark:bg-white/5 dark:text-gray-300">
                        {{ substr($mou->company?->name ?? $mou->first_party_company, 0, 2) }}
                    </div>
                @endif

                <div class="text-xs space-y-0.5">
                    <h3 class="font-semibold text-gray-900 dark:text-white text-sm">{{ $mou->company?->name ?? $mou->first_party_company }}</h3>
                    @if ($mou->company?->address)<p class="text-gray-500 dark:text-gray-400 max-w-xs leading-relaxed">{{ $mou->company->address }}</p>@endif
                    @if ($mou->company?->email || $mou->company?->phone)
                        <p class="text-gray-400 dark:text-gray-500">
                            {{ $mou->company->email }} {{ $mou->company->email && $mou->company->phone ? '|' : '' }} {{ $mou->company->phone }}
                        </p>
                    @endif
                </div>
            </div>

            <div class="sm:text-right space-y-2">
                <div class="space-y-0.5">
                    <h1 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $isEn ? 'COOPERATION AGREEMENT' : 'PERJANJIAN KERJASAMA' }}</h1>
                    <p class="text-xs font-medium text-brand-600 dark:text-brand-400">{{ $mou->number }}</p>
                    <div class="inline-block mt-0.5">
                        <x-status-badge :status="$mou->status" :lang="$lang" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs sm:flex sm:flex-col sm:items-end">
                    <div class="sm:flex sm:gap-2">
                        <span class="text-gray-400 dark:text-gray-500">{{ $isEn ? 'Date:' : 'Tanggal:' }}</span>
                        <span class="font-medium text-gray-700 dark:text-gray-300"><x-date-display :date="$mou->signing_date" /></span>
                    </div>
                    <div class="sm:flex sm:gap-2">
                        <span class="text-gray-400 dark:text-gray-500">{{ $isEn ? 'Period:' : 'Periode:' }}</span>
                        <span class="font-medium text-gray-700 dark:text-gray-300">{{ $mou->start_date->format('d M Y') }} – {{ $mou->end_date->format('d M Y') }}</span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="font-serif space-y-6">
        <div class="border-b border-gray-100 pb-4 dark:border-gray-800">
            <div class="grid gap-1 text-xs sm:max-w-lg">
                <div class="grid grid-cols-[100px_1fr]"><span class="text-gray-500">{{ $isEn ? 'Subject' : 'Perihal' }}</span><span class="font-semibold text-gray-900 dark:text-white">: {{ $mou->title }}</span></div>
                <div class="grid grid-cols-[100px_1fr]"><span class="text-gray-500">{{ $isEn ? 'Attachment' : 'Lampiran' }}</span><span>: {{ $mou->attachment_ref ?: $mou->number }}</span></div>
            </div>
        </div>

        <!-- Pembuka & Para Pihak -->
        <div class="space-y-4 leading-relaxed">
            @if ($isEn)
                <p>
                    This COOPERATION AGREEMENT (the <strong>“AGREEMENT”</strong>) is made in <strong>{{ $mou->signing_location ?: 'Indonesia' }}</strong> on
                    <strong>{{ IndonesianFormatter::englishAgreementDate($mou->signing_date) }}</strong> by and between:
                </p>
            @else
                <p>
                    PERJANJIAN KERJASAMA (<strong>“PERJANJIAN”</strong>) ini dibuat di <strong>{{ $mou->signing_location ?: 'Indonesia' }}</strong> pada hari ini
                    <strong>{{ IndonesianFormatter::tanggalPerjanjian($mou->signing_date) }}</strong> oleh dan antara:
                </p>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-white/[0.02]">
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-600 mb-2">{{ $isEn ? '1. FIRST PARTY' : '1. PIHAK PERTAMA' }}</p>
                    <dl class="space-y-1 text-xs">
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Name' : 'Nama' }}</dt><dd class="font-semibold text-right">{{ $mou->first_party_name }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Position' : 'Jabatan' }}</dt><dd class="text-right">{{ $mou->first_party_position }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Company' : 'Perusahaan' }}</dt><dd class="font-semibold text-right">{{ $mou->first_party_company }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">NIB</dt><dd class="text-right">{{ $mou->first_party_nib ?: '-' }}</dd></div>
                        <div class="pt-1 border-t border-gray-200 dark:border-gray-700"><dt class="text-gray-500">{{ $isEn ? 'Address' : 'Alamat' }}</dt><dd class="mt-0.5">{{ $mou->first_party_address ?: '-' }}</dd></div>
                    </dl>
                </div>

                <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-white/[0.02]">
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-600 mb-2">{{ $isEn ? '2. SECOND PARTY' : '2. PIHAK KEDUA' }}</p>
                    <dl class="space-y-1 text-xs">
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Name' : 'Nama' }}</dt><dd class="font-semibold text-right">{{ $mou->second_party_name }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Position' : 'Jabatan' }}</dt><dd class="text-right">{{ $mou->second_party_position }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $isEn ? 'Company' : 'Perusahaan' }}</dt><dd class="font-semibold text-right">{{ $mou->second_party_company }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">NIB</dt><dd class="text-right">{{ $mou->second_party_nib ?: '-' }}</dd></div>
                        <div class="pt-1 border-t border-gray-200 dark:border-gray-700"><dt class="text-gray-500">{{ $isEn ? 'Address' : 'Alamat' }}</dt><dd class="mt-0.5">{{ $mou->second_party_address ?: '-' }}</dd></div>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Daftar Pasal & Ayat -->
        <div class="space-y-5 border-t border-gray-200 pt-5 dark:border-gray-800">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-sans font-semibold uppercase tracking-wider text-gray-400">
                    {{ $isEn ? 'Agreement Articles & Clauses' : 'Isi Pasal & Ayat Perjanjian' }}
                    @if (!empty($mou->clauses))
                        <span class="ml-1.5 rounded bg-brand-50 px-1.5 py-0.5 text-[10px] text-brand-700">Custom</span>
                    @endif
                </span>
                <a href="{{ route('mous.clauses.edit', $mou) }}" class="font-sans text-xs font-semibold text-brand-600 hover:underline">
                    {{ $isEn ? 'Edit Articles & Clauses →' : 'Edit Pasal & Ayat →' }}
                </a>
            </div>

            @foreach ($clauses as $clause)
                <div class="space-y-1.5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-gray-900 dark:text-white">
                        {{ $isEn ? 'ARTICLE' : 'PASAL' }} {{ $clause['number'] ?? $loop->iteration }} — {{ $clause['title'] }}
                    </h3>
                    <ol class="list-decimal pl-5 text-xs space-y-1.5 leading-relaxed">
                        @foreach ($clause['paragraphs'] ?? [] as $paragraph)
                            <li>
                                @if (!empty($paragraph['text']))
                                    <span>{{ $paragraph['text'] }}</span>
                                @endif
                                @if (!empty($paragraph['sub_items']))
                                    <ol class="mt-1 list-[lower-alpha] pl-5 space-y-1">
                                        @foreach ($paragraph['sub_items'] as $sub)
                                            <li>{{ $sub }}</li>
                                        @endforeach
                                    </ol>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>
        </div>

        @if ($mou->company?->pdf_footer_path)
            <div class="border-t border-gray-100 pt-4 dark:border-gray-800">
                <img src="{{ Storage::disk('public')->url($mou->company->pdf_footer_path) }}" alt="Footer PDF" class="w-full max-h-20 object-contain rounded">
            </div>
        @endif
    </section>

    <!-- Right: Jadwal Periode & Invoice Otomatis -->
    <aside class="space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03]">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3 dark:border-gray-800">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Jadwal & Invoice Periode</h2>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $mou->billingCycleLabel() }} • {{ $periods->count() }} periode</p>
                </div>
                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    {{ $mou->invoices->count() }}/{{ $periods->count() }} Terbit
                </span>
            </div>

            @if ($mou->status !== 'approved' && $mou->status !== 'completed')
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    Setujui MoU ini terlebih dahulu agar invoice otomatis muncul pada periode yang disetujui.
                </div>
            @endif

            <div class="mt-4 space-y-2.5 max-h-[34rem] overflow-y-auto pr-1">
                @foreach ($periods as $period)
                    @php
                        /** @var \App\Models\Invoice|null $inv */
                        $inv = $period['invoice'];
                    @endphp
                    <div class="rounded-lg border {{ $inv ? 'border-emerald-200 bg-emerald-50/40 dark:border-emerald-500/20 dark:bg-emerald-500/5' : 'border-gray-200 bg-gray-50/50 dark:border-gray-800 dark:bg-white/[0.02]' }} p-3 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $period['label'] ?? ('Periode ' . $period['period_number']) }}</p>
                                <p class="text-[11px] text-gray-500">
                                    Terbit: <strong>{{ $period['issue_date']->format('d M Y') }}</strong> • Expired: <strong>{{ $period['due_date']->format('d M Y') }}</strong>
                                </p>
                            </div>
                            <p class="font-bold text-gray-900 dark:text-white">
                                Rp {{ number_format($period['amount'], 0, ',', '.') }}
                            </p>
                        </div>

                        <div class="mt-2.5 flex items-center justify-between gap-2 border-t border-gray-200/70 pt-2 dark:border-gray-700/70">
                            @if ($inv)
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('invoices.show', $inv) }}" class="font-semibold text-brand-600 hover:underline">{{ $inv->number }}</a>
                                    <x-status-badge :status="$inv->status" />
                                </div>
                                <a href="{{ route('invoices.pdf', $inv) }}" class="text-[11px] font-medium text-gray-600 hover:text-gray-900 dark:text-gray-400">PDF</a>
                            @else
                                <span class="text-[11px] text-gray-500">
                                    Jadwal terbit: <strong>{{ $period['issue_date']->format('d M Y') }}</strong>
                                </span>
                                @if ($mou->status === 'approved')
                                    <form method="POST" action="{{ route('mous.generate-invoice', $mou) }}">
                                        @csrf
                                        <input type="hidden" name="period_number" value="{{ $period['period_number'] }}">
                                        <button type="submit" class="rounded bg-brand-500 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-brand-600">
                                            Terbitkan Invoice
                                        </button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-theme-sm dark:border-gray-800 dark:bg-white/[0.03] text-xs space-y-2">
            <h3 class="font-semibold text-gray-900 dark:text-white">Ringkasan Penagihan</h3>
            <div class="flex justify-between"><span class="text-gray-500">Total Nilai Kontrak</span><span class="font-semibold">Rp {{ number_format((float) $mou->contract_value, 0, ',', '.') }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Tagihan / Periode</span><span class="font-semibold">Rp {{ number_format((float) $mou->billing_amount, 0, ',', '.') }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Auto-Generate Invoice</span><span class="font-semibold">{{ $mou->auto_generate_invoice ? 'Aktif' : 'Manual' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Terbit Berikutnya</span><span class="font-semibold">{{ $mou->next_invoice_date ? $mou->next_invoice_date->format('d M Y') : '-' }}</span></div>
            @if ($mou->approved_at)
                <div class="flex justify-between"><span class="text-gray-500">Disetujui Pada</span><span class="font-semibold">{{ $mou->approved_at->format('d M Y H:i') }}</span></div>
            @endif
        </div>
    </aside>
</div>
@endsection
