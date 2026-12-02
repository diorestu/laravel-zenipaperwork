@php
    use App\Support\IndonesianFormatter;

    $isEn = ($mou->language ?? 'id') === 'en';
    $company = $mou->company;
    $bankName = $mou->bankAccount?->bank_name ?: ($company?->bank_name ?: '-');
    $bankAccountName = $mou->bankAccount?->account_name ?: ($company?->bank_account_name ?: $mou->first_party_company);
    $bankAccountNumber = $mou->bankAccount?->account_number ?: ($company?->bank_account_number ?: '-');
    $picName = $company?->pic_name ?: $mou->first_party_name;
    $picPhone = $company?->pic_phone ?: ($company?->phone ?: '-');
    $picEmail = $company?->pic_email ?: ($company?->email ?: '-');

    $contractAmountFormatted = 'Rp ' . number_format((float) $mou->contract_value, 0, ',', '.');
    $contractTerbilang = $isEn ? IndonesianFormatter::englishRupiahWords($mou->contract_value) : IndonesianFormatter::terbilangRupiah($mou->contract_value);
    $billingAmountFormatted = 'Rp ' . number_format((float) $mou->billing_amount, 0, ',', '.');
    $billingTerbilang = $isEn ? IndonesianFormatter::englishRupiahWords($mou->billing_amount) : IndonesianFormatter::terbilangRupiah($mou->billing_amount);
    $penaltyFormatted = 'Rp ' . number_format((float) $mou->non_solicitation_penalty, 0, ',', '.') . ',-';
    $penaltyTerbilang = $isEn ? IndonesianFormatter::englishRupiahWords($mou->non_solicitation_penalty) : IndonesianFormatter::terbilangRupiah($mou->non_solicitation_penalty);

    $periodRange = $isEn
        ? IndonesianFormatter::englishLongDate($mou->start_date) . ' – ' . IndonesianFormatter::englishLongDate($mou->end_date)
        : IndonesianFormatter::tanggalPanjang($mou->start_date) . ' – ' . IndonesianFormatter::tanggalPanjang($mou->end_date);
    $cycleUnit = $isEn ? match ($mou->billing_cycle) {
        'monthly' => 'Month',
        'quarterly' => 'Quarter',
        'yearly' => 'Year',
        'one_time' => 'Contract',
        'custom' => 'Installment',
        default => 'Period',
    } : $mou->billingCycleUnitLabel();
    $scopeItems = $mou->scope_items ?: [$isEn ? 'Services as specified in the attached Quotation' : 'Penyediaan Jasa sesuai Penawaran Terlampir'];
    $clauses = array_values($clauses ?? app(\App\Services\MouService::class)->resolveClauses($mou));

    $closingClauseIndex = null;
    if (count($clauses) > 1) {
        foreach ($clauses as $idx => $c) {
            $titleUpper = strtoupper(trim((string) ($c['title'] ?? '')));
            if (in_array($titleUpper, ['PENUTUP', 'CLOSING'], true) || str_contains($titleUpper, 'PENUTUP') || str_contains($titleUpper, 'CLOSING')) {
                $closingClauseIndex = $idx;
            }
        }
        if ($closingClauseIndex === null) {
            foreach ($clauses as $idx => $c) {
                if ((int) ($c['number'] ?? ($idx + 1)) === 15) {
                    $closingClauseIndex = $idx;
                    break;
                }
            }
        }
        if ($closingClauseIndex === null) {
            $closingClauseIndex = count($clauses) - 1;
        }
        if ($closingClauseIndex === 0) {
            $closingClauseIndex = null;
        }
    }

    $customHeaderPath = ($company?->pdf_header_path && file_exists(storage_path('app/public/' . $company->pdf_header_path)))
        ? storage_path('app/public/' . $company->pdf_header_path)
        : null;
    $customFooterPath = ($company?->pdf_footer_path && file_exists(storage_path('app/public/' . $company->pdf_footer_path)))
        ? storage_path('app/public/' . $company->pdf_footer_path)
        : null;
    $pageMarginTop = $customHeaderPath ? '138px' : '40px';
    $pageMarginBottom = $customFooterPath ? '92px' : '60px';
@endphp
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'id' }}">
<head>
    <meta charset="utf-8">
    <title>MoU {{ $mou->number }}</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600;700;800;900&display=swap');

        @page {
            margin: {{ $pageMarginTop }} 45px {{ $pageMarginBottom }} 45px;
        }

        header.custom-header {
            position: fixed;
            top: -112px;
            left: 0;
            right: 0;
            height: 98px;
        }

        .custom-header img {
            width: 100%;
            height: auto;
            max-height: 98px;
            display: block;
        }

        body, .mou-content, .mou-content h1, .mou-content h2, .mou-content h3, .mou-content table, .mou-content th, .mou-content td, .mou-content span, .mou-content div, .mou-content p, .mou-content li, footer, footer td {
            font-family: 'DejaVu Serif', 'Times New Roman', Times, serif;
        }

        .header-table, .header-table h1, .header-table td, .header-table div, .header-table span {
            font-family: 'Barlow', Helvetica, Arial, sans-serif !important;
        }

        body {
            font-size: 12px;
            color: #111111;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            border-bottom: 1px solid #e5e7eb;
        }

        .header-table td {
            padding: 0 0 12px 0;
            vertical-align: top;
        }

        .text-right {
            text-align: right;
        }

        .company-name {
            font-size: 14px;
            font-weight: 600;
            margin-top: 5px;
            margin-bottom: 2px;
        }

        .company-address {
            color: #6b7280;
            max-width: 280px;
            line-height: 1.25;
        }

        .company-contact {
            color: #9ca3af;
            font-size: 11px;
            margin-top: 2px;
        }

        .doc-title {
            font-size: 20px;
            font-weight: 700;
            margin: 0 0 2px 0;
            color: #111111;
        }

        .doc-number {
            font-size: 12px;
            font-weight: 500;
            color: #4f46e5;
            margin: 0 0 6px 0;
        }

        .metadata-label {
            color: #9ca3af;
        }

        .metadata-value {
            font-weight: 500;
            color: #374151;
        }

        .watermark {
            position: fixed;
            top: 38%;
            left: 5%;
            width: 90%;
            text-align: center;
            opacity: 0.12;
            font-size: 46px;
            font-weight: 800;
            color: #000000;
            transform: rotate(-30deg);
            transform-origin: 50% 50%;
            z-index: -1000;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        footer {
            position: fixed;
            bottom: {{ $customFooterPath ? '-74px' : '-35px' }};
            left: 0;
            right: 0;
            height: {{ $customFooterPath ? '64px' : '24px' }};
            font-size: 10px;
            color: #6b7280;
        }

        .custom-footer-img {
            width: 100%;
            height: auto;
            max-height: 48px;
            display: block;
            margin-bottom: 3px;
        }

        .doc-heading-centered {
            text-align: center;
            margin: 4px 0 16px 0;
        }

        .doc-heading-centered .doc-title {
            font-size: 16px;
            font-weight: 700;
            color: #111111;
            margin: 0 0 2px 0;
        }

        .doc-heading-centered .doc-number {
            font-size: 12px;
            font-weight: 700;
            color: #111111;
            margin: 0;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .page-num:after {
            content: counter(page);
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .meta-table td {
            padding: 2px 0;
            vertical-align: top;
        }

        .party-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 8px 18px;
        }

        .party-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .pasal-title {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin: 16px 0 8px 0;
            page-break-after: avoid;
        }

        ol.numbered {
            margin: 5px 0 8px 0;
            padding-left: 20px;
        }

        ol.numbered > li {
            margin-bottom: 5px;
            text-align: justify;
        }

        ol.alpha {
            margin: 4px 0 5px 0;
            padding-left: 20px;
            list-style-type: lower-alpha;
        }

        ol.alpha > li {
            margin-bottom: 3px;
            text-align: justify;
        }

        .justify {
            text-align: justify;
        }

        .bank-table {
            width: 85%;
            border-collapse: collapse;
            margin: 8px 0 8px 20px;
        }

        .bank-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .signature-block {
            margin-top: 24px;
            page-break-inside: avoid;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
        }

        .signature-table td {
            width: 50%;
            vertical-align: top;
            padding: 0 12px;
        }

        .signature-space {
            height: 70px;
        }

        .avoid-break {
            page-break-inside: avoid;
        }

        .closing-page {
            page-break-before: always;
        }

        .closing-page-compact {
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    @if ($company?->getActivePlanSlug() === 'trial')
        <div class="watermark">PAPERWORK TRIAL</div>
    @elseif ($company?->getActivePlanSlug() === 'free')
        <div class="watermark">PAPERWORK FREE</div>
    @endif

    <footer>
        @if ($customFooterPath)
            <img src="{{ $customFooterPath }}" class="custom-footer-img" alt="Footer">
        @endif
        <table class="footer-table">
            <tr>
                <td>{{ $isEn ? 'Document Classification:' : 'Kategori Dokumen:' }} <strong>{{ $isEn ? 'CONFIDENTIAL' : 'RAHASIA' }}</strong></td>
                <td class="text-right">{{ $isEn ? 'Page' : 'Halaman' }} <span class="page-num"></span></td>
            </tr>
        </table>
    </footer>

    @if ($customHeaderPath)
        <header class="custom-header">
            <img src="{{ $customHeaderPath }}" alt="Kop Surat">
        </header>

        <div class="mou-content">
    @else
        <!-- Existing Kop Surat (sama seperti Invoice & Penawaran) -->
        <table class="header-table">
            <tr>
                <td>
                    @if ($company?->logo_path && file_exists(storage_path('app/public/' . $company->logo_path)))
                        <img src="{{ storage_path('app/public/' . $company->logo_path) }}" style="height: 56px; max-width: 200px; object-fit: contain;">
                    @else
                        <div style="background-color: #f3f4f6; color: #374151; font-weight: bold; font-size: 18px; width: 56px; height: 56px; line-height: 56px; text-align: center; border-radius: 8px; text-transform: uppercase;">
                            {{ substr($company?->name ?? $mou->first_party_company, 0, 2) }}
                        </div>
                    @endif

                    <div class="company-name">{{ $company?->name ?? $mou->first_party_company }}</div>
                    @if ($company?->address)
                        <div class="company-address">{{ $company->address }}</div>
                    @endif
                    @if ($company?->email || $company?->phone)
                        <div class="company-contact">
                            {{ $company->email }}{{ $company->email && $company->phone ? ' | ' : '' }}{{ $company->phone }}
                        </div>
                    @endif
                </td>

                <td class="text-right" style="width: 280px;">
                    <h1 class="doc-title">{{ $isEn ? 'COOPERATION AGREEMENT' : 'PERJANJIAN KERJASAMA' }}</h1>
                    <div class="doc-number">{{ $mou->number }}</div>

                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td class="text-right metadata-label" style="padding: 2px 0; font-size: 11px;">{{ $isEn ? 'Date:' : 'Tanggal:' }}</td>
                            <td class="text-right metadata-value" style="padding: 2px 0; width: 135px; font-size: 11px;">
                                <x-date-display :date="$mou->signing_date" />
                            </td>
                        </tr>
                        <tr>
                            <td class="text-right metadata-label" style="padding: 2px 0; font-size: 11px;">{{ $isEn ? 'Period:' : 'Periode:' }}</td>
                            <td class="text-right metadata-value" style="padding: 2px 0; font-size: 11px;">
                                {{ $mou->start_date->format('d M Y') }} – {{ $mou->end_date->format('d M Y') }}
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="mou-content">
    @endif
    <div class="doc-heading-centered">
        <h1 class="doc-title">{{ $isEn ? 'COOPERATION AGREEMENT' : 'PERJANJIAN KERJASAMA' }}</h1>
        <div class="doc-number">No: {{ $mou->number }}</div>
    </div>
    @if ($isEn)
        <table class="meta-table">
            <tr>
                <td style="width: 85px;">Subject</td>
                <td style="width: 14px;">:</td>
                <td><strong>{{ $mou->title }}</strong></td>
            </tr>
            <tr>
                <td>Attachment</td>
                <td>:</td>
                <td>{{ $mou->attachment_ref ?: $mou->number }}</td>
            </tr>
        </table>

        <p class="justify">
            This COOPERATION AGREEMENT (the <strong>“AGREEMENT”</strong>) is made in {{ $mou->signing_location ?: 'Tangerang' }} on
            <strong>{{ IndonesianFormatter::englishAgreementDate($mou->signing_date) }}</strong> by and between:
        </p>

        <div class="avoid-break">
            <p style="margin-bottom: 4px;"><strong>1.</strong></p>
            <table class="party-table">
                <tr><td style="width: 115px;">Name</td><td style="width: 14px;">:</td><td>{{ $mou->first_party_name }}</td></tr>
                <tr><td>Position</td><td>:</td><td>{{ $mou->first_party_position }}</td></tr>
                <tr><td>Company</td><td>:</td><td>{{ $mou->first_party_company }}</td></tr>
                <tr><td>NIB</td><td>:</td><td>{{ $mou->first_party_nib ?: '-' }}</td></tr>
                <tr><td>Address</td><td>:</td><td>{{ $mou->first_party_address ?: '-' }}</td></tr>
            </table>
            <p class="justify">
                Acting for and on behalf of <strong>{{ $mou->first_party_company }}</strong>
                @if ($mou->first_party_nib) with NIB {{ $mou->first_party_nib }} @endif
                @if ($mou->first_party_address) domiciled at {{ $mou->first_party_address }}@endif.
                Hereinafter referred to as <strong>“THE FIRST PARTY”</strong>.
            </p>
        </div>

        <div class="avoid-break">
            <p style="margin-bottom: 4px;"><strong>2.</strong></p>
            <table class="party-table">
                <tr><td style="width: 115px;">Name</td><td style="width: 14px;">:</td><td>{{ $mou->second_party_name }}</td></tr>
                <tr><td>Position</td><td>:</td><td>{{ $mou->second_party_position }}</td></tr>
                <tr><td>Company</td><td>:</td><td>{{ $mou->second_party_company }}</td></tr>
                <tr><td>NIB</td><td>:</td><td>{{ $mou->second_party_nib ?: '-' }}</td></tr>
                <tr><td>Address</td><td>:</td><td>{{ $mou->second_party_address ?: '-' }}</td></tr>
            </table>
            <p class="justify">
                Acting for and on behalf of <strong>{{ $mou->second_party_company }}</strong>
                @if ($mou->second_party_nib) with NIB {{ $mou->second_party_nib }} @endif
                @if ($mou->second_party_address) domiciled at {{ $mou->second_party_address }}@endif.
                Hereinafter referred to as <strong>“THE SECOND PARTY”</strong>.
            </p>
        </div>

        <p class="justify">
            Individually referred to as a <strong>PARTY</strong> and collectively referred to as the <strong>PARTIES</strong>.
        </p>

        <p class="justify">THE PARTIES hereby recite as follows:</p>
        <ol class="numbered">
            <li>Whereas THE FIRST PARTY is a company engaged in {{ $mou->first_party_business_field ?: 'Business, Financial & Tax Consulting' }};</li>
            <li>Whereas THE SECOND PARTY is a company engaged in {{ $mou->second_party_business_field ?: 'General Trading & Services' }};</li>
            <li>Whereas THE PARTIES agree to bind themselves and cooperate in managing this AGREEMENT in good faith.</li>
        </ol>

        <p class="justify">
            Based on the foregoing, THE PARTIES hereby agree to enter into a business cooperation under the following terms and conditions:
        </p>
    @else
    <table class="meta-table">
        <tr>
            <td style="width: 85px;">Perihal</td>
            <td style="width: 14px;">:</td>
            <td><strong>{{ $mou->title }}</strong></td>
        </tr>
        <tr>
            <td>Lampiran</td>
            <td>:</td>
            <td>{{ $mou->attachment_ref ?: $mou->number }}</td>
        </tr>
    </table>

    <p class="justify">
        PERJANJIAN KERJASAMA (<strong>“PERJANJIAN”</strong>) ini dibuat di {{ $mou->signing_location ?: 'Tangerang' }} pada hari ini
        <strong>{{ IndonesianFormatter::tanggalPerjanjian($mou->signing_date) }}</strong> oleh dan antara:
    </p>

    <div class="avoid-break">
        <p style="margin-bottom: 4px;"><strong>1.</strong></p>
        <table class="party-table">
            <tr><td style="width: 115px;">Nama</td><td style="width: 14px;">:</td><td>{{ $mou->first_party_name }}</td></tr>
            <tr><td>Jabatan</td><td>:</td><td>{{ $mou->first_party_position }}</td></tr>
            <tr><td>Perusahaan</td><td>:</td><td>{{ $mou->first_party_company }}</td></tr>
            <tr><td>NIB</td><td>:</td><td>{{ $mou->first_party_nib ?: '-' }}</td></tr>
            <tr><td>Alamat</td><td>:</td><td>{{ $mou->first_party_address ?: '-' }}</td></tr>
        </table>
        <p class="justify">
            Dalam hal ini bertindak untuk dan atas nama <strong>{{ $mou->first_party_company }}</strong>
            @if ($mou->first_party_nib) dengan NIB {{ $mou->first_party_nib }} @endif
            @if ($mou->first_party_address) berkedudukan di {{ $mou->first_party_address }}@endif.
            Selanjutnya disebut sebagai <strong>“PIHAK PERTAMA”</strong>.
        </p>
    </div>

    <div class="avoid-break">
        <p style="margin-bottom: 4px;"><strong>2.</strong></p>
        <table class="party-table">
            <tr><td style="width: 115px;">Nama</td><td style="width: 14px;">:</td><td>{{ $mou->second_party_name }}</td></tr>
            <tr><td>Jabatan</td><td>:</td><td>{{ $mou->second_party_position }}</td></tr>
            <tr><td>Perusahaan</td><td>:</td><td>{{ $mou->second_party_company }}</td></tr>
            <tr><td>NIB</td><td>:</td><td>{{ $mou->second_party_nib ?: '-' }}</td></tr>
            <tr><td>Alamat</td><td>:</td><td>{{ $mou->second_party_address ?: '-' }}</td></tr>
        </table>
        <p class="justify">
            Dalam hal ini bertindak untuk dan atas nama <strong>{{ $mou->second_party_company }}</strong>
            @if ($mou->second_party_nib) dengan NIB {{ $mou->second_party_nib }} @endif
            @if ($mou->second_party_address) berkedudukan di {{ $mou->second_party_address }}@endif.
            Selanjutnya disebut sebagai <strong>“PIHAK KEDUA”</strong>.
        </p>
    </div>

    <p class="justify">
        Selanjutnya <strong>PIHAK PERTAMA</strong> dan <strong>PIHAK KEDUA</strong> secara sendiri-sendiri disebut <strong>PIHAK</strong> dan secara bersama-sama disebut <strong>PARA PIHAK</strong>.
    </p>

    <p class="justify">PARA PIHAK terlebih dahulu menerangkan sebagai berikut:</p>
    <ol class="numbered">
        <li>Bahwa PIHAK PERTAMA adalah suatu perusahaan yang memiliki kegiatan usaha di bidang {{ $mou->first_party_business_field ?: 'Konsultan Bisnis, Konsultan Keuangan & Konsultan Perpajakan' }};</li>
        <li>Bahwa PIHAK KEDUA adalah suatu perusahaan yang memiliki kegiatan {{ $mou->second_party_business_field ?: 'Usaha / Perdagangan & Jasa' }};</li>
        <li>Bahwa PARA PIHAK setuju untuk saling mengikat diri dan bekerjasama dalam mengelola PERJANJIAN dengan sebaik-baiknya.</li>
    </ol>

    <p class="justify">
        Berdasarkan hal-hal tersebut diatas, PARA PIHAK telah sepakat untuk mengadakan suatu kerjasama usaha, dengan ketentuan-ketentuan dan syarat-syarat sebagai berikut:
    </p>
    @endif

    @foreach ($clauses as $clause)
        @php
            $isClosingClause = $closingClauseIndex !== null && $loop->index === $closingClauseIndex;
            $keepClosingTogether = $isClosingClause && count($clause['paragraphs'] ?? []) <= 4;
            $wrapsEndOfDoc = $isClosingClause && $loop->last;
        @endphp

        @if ($isClosingClause)
            <div class="closing-page {{ $keepClosingTogether ? 'closing-page-compact' : '' }}">
        @endif

        <div class="pasal-title">
            {{ $isEn ? 'ARTICLE' : 'PASAL' }} {{ $clause['number'] ?? $loop->iteration }}<br>{{ strtoupper($clause['title']) }}
        </div>
        <ol class="numbered">
            @foreach ($clause['paragraphs'] ?? [] as $paragraph)
                <li>
                    @if (!empty($paragraph['text']))
                        {{ $paragraph['text'] }}
                    @endif
                    @if (!empty($paragraph['sub_items']))
                        <ol class="alpha">
                            @foreach ($paragraph['sub_items'] as $sub)
                                <li>{{ $sub }}</li>
                            @endforeach
                        </ol>
                    @endif
                </li>
            @endforeach
        </ol>

        @if ($isClosingClause && !$wrapsEndOfDoc)
            </div>
        @endif
    @endforeach

    <p class="justify">
        @if ($isEn)
            IN WITNESS WHEREOF, this AGREEMENT has been executed by THE PARTIES freely and without coercion from any party.
        @else
            Demikian PERJANJIAN ini dibuat dan ditandatangani oleh PARA PIHAK secara sadar, tanpa ada paksaan dari pihak manapun.
        @endif
    </p>

    <div class="signature-block">
        <table class="signature-table">
            <tr>
                <td><strong>{{ $isEn ? 'THE FIRST PARTY' : 'PIHAK PERTAMA' }}</strong></td>
                <td><strong>{{ $isEn ? 'THE SECOND PARTY' : 'PIHAK KEDUA' }}</strong></td>
            </tr>
            <tr>
                <td class="signature-space"></td>
                <td class="signature-space"></td>
            </tr>
            <tr>
                <td>
                    <strong>{{ $mou->first_party_name }}</strong><br>
                    {{ $mou->first_party_position }}<br>
                    {{ $mou->first_party_company }}
                </td>
                <td>
                    <strong>{{ $mou->second_party_name }}</strong><br>
                    {{ $mou->second_party_position }}<br>
                    {{ $mou->second_party_company }}
                </td>
            </tr>
        </table>
    </div>

    @if ($closingClauseIndex !== null && $closingClauseIndex === count($clauses) - 1)
        </div>
    @endif
    </div>
</body>
</html>
