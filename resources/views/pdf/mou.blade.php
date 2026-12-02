@php
    use App\Support\IndonesianFormatter;

    $company = $mou->company;
    $bankName = $mou->bankAccount?->bank_name ?: ($company?->bank_name ?: '-');
    $bankAccountName = $mou->bankAccount?->account_name ?: ($company?->bank_account_name ?: $mou->first_party_company);
    $bankAccountNumber = $mou->bankAccount?->account_number ?: ($company?->bank_account_number ?: '-');
    $picName = $company?->pic_name ?: $mou->first_party_name;
    $picPhone = $company?->pic_phone ?: ($company?->phone ?: '-');
    $picEmail = $company?->pic_email ?: ($company?->email ?: '-');

    $contractAmountFormatted = 'Rp ' . number_format((float) $mou->contract_value, 0, ',', '.');
    $contractTerbilang = IndonesianFormatter::terbilangRupiah($mou->contract_value);
    $billingAmountFormatted = 'Rp ' . number_format((float) $mou->billing_amount, 0, ',', '.');
    $billingTerbilang = IndonesianFormatter::terbilangRupiah($mou->billing_amount);
    $penaltyFormatted = 'Rp ' . number_format((float) $mou->non_solicitation_penalty, 0, ',', '.') . ',-';
    $penaltyTerbilang = IndonesianFormatter::terbilangRupiah($mou->non_solicitation_penalty);

    $periodRange = IndonesianFormatter::tanggalPanjang($mou->start_date) . ' – ' . IndonesianFormatter::tanggalPanjang($mou->end_date);
    $cycleUnit = $mou->billingCycleUnitLabel();
    $scopeItems = $mou->scope_items ?: ['Penyediaan Jasa sesuai Penawaran Terlampir'];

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
<html lang="id">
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
            margin: 4px 0 14px 0;
        }

        .doc-heading-centered .doc-title {
            text-decoration: underline;
            font-size: 17px;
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
                <td>Kategori Dokumen: <strong>RAHASIA</strong></td>
                <td class="text-right">Halaman <span class="page-num"></span></td>
            </tr>
        </table>
    </footer>

    @if ($customHeaderPath)
        <header class="custom-header">
            <img src="{{ $customHeaderPath }}" alt="Kop Surat">
        </header>

        <div class="mou-content">
        <div class="doc-heading-centered">
            <h1 class="doc-title">PERJANJIAN KERJASAMA</h1>
            <div class="doc-number">No: {{ $mou->number }}</div>
        </div>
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
                    <h1 class="doc-title">PERJANJIAN KERJASAMA</h1>
                    <div class="doc-number">{{ $mou->number }}</div>

                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td class="text-right metadata-label" style="padding: 2px 0; font-size: 11px;">Tanggal:</td>
                            <td class="text-right metadata-value" style="padding: 2px 0; width: 135px; font-size: 11px;">
                                <x-date-display :date="$mou->signing_date" />
                            </td>
                        </tr>
                        <tr>
                            <td class="text-right metadata-label" style="padding: 2px 0; font-size: 11px;">Periode:</td>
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

    <!-- PASAL 1 -->
    <div class="pasal-title">PASAL 1<br>MAKSUD DAN TUJUAN</div>
    <ol class="numbered">
        <li>
            PIHAK PERTAMA telah melakukan penawaran harga untuk memberikan {{ $mou->title }} kepada PIHAK KEDUA sebesar
            <strong>{{ $contractAmountFormatted }} ({{ $contractTerbilang }})</strong>@if($mou->billing_cycle !== 'one_time') dengan skema penagihan per {{ $cycleUnit }} sebesar <strong>{{ $billingAmountFormatted }} ({{ $billingTerbilang }})</strong>@endif.
        </li>
        <li>
            PIHAK KEDUA menyetujui surat penawaran serta biaya yang ditawarkan dari PIHAK PERTAMA dengan Jasa yang dilampirkan pada PASAL 2 perihal “RUANG LINGKUP” dan Surat Perjanjian Kerjasama dengan nomor
            @if($mou->quotation) penawaran <strong>{{ $mou->quotation->number }}</strong> dan nomor perjanjian @endif
            <strong>{{ $mou->number }}</strong>.
        </li>
    </ol>

    <!-- PASAL 2 -->
    <div class="pasal-title">PASAL 2<br>RUANG LINGKUP</div>
    <ol class="numbered">
        <li>
            Dalam pelaksanaan perjanjian ini, PIHAK PERTAMA melakukan {{ $mou->title }} kepada PIHAK KEDUA sebesar
            <strong>{{ $contractAmountFormatted }} ({{ $contractTerbilang }})</strong> dimulai dari periode
            <strong>{{ $periodRange }}</strong> dan PIHAK PERTAMA dengan ini sepakat melakukan pekerjaan sesuai dengan jasa yang terlampir pada
            @if($mou->quotation) penawaran nomor <strong>{{ $mou->quotation->number }}</strong> @else perjanjian nomor <strong>{{ $mou->number }}</strong> @endif
            dengan sebaik-baiknya terhadap pembayaran yang dilakukan.
        </li>
        <li>
            Ruang lingkup jasa meliputi:
            <ol class="alpha">
                @foreach ($scopeItems as $scope)
                    <li>{{ $scope }};</li>
                @endforeach
            </ol>
        </li>
        <li>
            PIHAK PERTAMA dengan ini sepakat mengikatkan diri untuk melaksanakan segala aspek pekerjaan sebagaimana dimaksud pada ayat 2 yang berlaku setelah ditandatanganinya PERJANJIAN ini.
        </li>
    </ol>

    <!-- PASAL 3 -->
    <div class="pasal-title">PASAL 3<br>HAK DAN KEWAJIBAN PARA PIHAK</div>
    <ol class="numbered">
        <li>
            Hak dan Kewajiban PIHAK KEDUA:
            <ol class="alpha">
                <li>PIHAK KEDUA berhak menerima hasil pengerjaan {{ $mou->title }} secara berkala sesuai ketentuan PERJANJIAN ini;</li>
                <li>PIHAK KEDUA berkewajiban membayar biaya jasa kepada PIHAK PERTAMA sebesar <strong>{{ $contractAmountFormatted }} ({{ $contractTerbilang }})</strong> ({{ $billingAmountFormatted }} per {{ $cycleUnit }}) secara tepat waktu dimulai dari <strong>{{ $periodRange }}</strong>;</li>
                <li>PIHAK KEDUA berkewajiban memberikan data, dokumen, bukti transaksi, serta akses informasi yang akurat, valid, dan lengkap yang dibutuhkan oleh PIHAK PERTAMA guna mempermudah proses penginputan dan penyusunan pekerjaan;</li>
                <li>PIHAK KEDUA menjamin keabsahan dan kebenaran seluruh dokumen yang diserahkan. Keterlambatan penyerahan dokumen oleh PIHAK KEDUA yang mengakibatkan keterlambatan penyusunan laporan sepenuhnya menjadi tanggung jawab PIHAK KEDUA.</li>
            </ol>
        </li>
        <li>
            Hak dan Kewajiban PIHAK PERTAMA:
            <ol class="alpha">
                <li>PIHAK PERTAMA menerima pembayaran jasa sebesar <strong>{{ $contractAmountFormatted }} ({{ $contractTerbilang }})</strong> dimulai dari <strong>{{ $periodRange }}</strong>, sebagaimana diatur dalam PERJANJIAN ini;</li>
                <li>PIHAK PERTAMA wajib untuk melakukan pengerjaan sebagaimana penawaran yang diberikan dan dibutuhkan oleh PIHAK KEDUA;</li>
                <li>PIHAK PERTAMA akan menghadiri pertemuan langsung atau diwakilkan melalui pertemuan virtual apabila ada salah satu PIHAK yang berhalangan hadir.</li>
            </ol>
        </li>
    </ol>

    <!-- PASAL 4 -->
    <div class="pasal-title">PASAL 4<br>JANGKA WAKTU</div>
    <ol class="numbered">
        <li>PERJANJIAN ini berlaku efektif mulai tanggal <strong>{{ IndonesianFormatter::tanggalPanjang($mou->start_date) }}</strong> sampai dengan tanggal <strong>{{ IndonesianFormatter::tanggalPanjang($mou->end_date) }}</strong>;</li>
        <li>PARA PIHAK wajib menyelesaikan dan memenuhi seluruh hak dan kewajiban masing-masing selama {{ $mou->work_days_per_month }} ({{ strtolower(IndonesianFormatter::terbilang($mou->work_days_per_month)) }}) hari kerja pada setiap bulannya dalam periode PERJANJIAN ini.</li>
        <li>Perpanjangan Jangka Waktu Perjanjian dapat dilakukan atas kesepakatan tertulis PARA PIHAK selambat-lambatnya {{ $mou->renewal_notice_days }} ({{ strtolower(IndonesianFormatter::terbilang($mou->renewal_notice_days)) }}) hari kalender sebelum Jangka Waktu Perjanjian berakhir.</li>
    </ol>

    <!-- PASAL 5 -->
    <div class="pasal-title">PASAL 5<br>PEMBAYARAN</div>
    <ol class="numbered">
        <li>
            Transaksi pembayaran atas Jasa wajib dilakukan oleh PIHAK KEDUA melalui transfer bank ke rekening resmi PIHAK PERTAMA sebagai berikut:
            <table class="bank-table">
                <tr><td style="width: 140px;"><strong>Nama Rekening</strong></td><td style="width: 14px;">:</td><td>{{ $bankAccountName }}</td></tr>
                <tr><td><strong>Nomor Rekening</strong></td><td>:</td><td>{{ $bankAccountNumber }}</td></tr>
                <tr><td><strong>Nama Bank</strong></td><td>:</td><td>{{ $bankName }}</td></tr>
                <tr><td><strong>Nama PIC</strong></td><td>:</td><td>{{ $picName }}</td></tr>
                <tr><td><strong>No Hp dan Email</strong></td><td>:</td><td>{{ $picPhone }} dan {{ $picEmail }}</td></tr>
            </table>
        </li>
        <li>Pembayaran dinyatakan sah apabila dana telah efektif diterima di rekening bank PIHAK PERTAMA tersebut di atas.</li>
    </ol>

    <!-- PASAL 6 -->
    <div class="pasal-title">PASAL 6<br>PERPAJAKAN</div>
    <p class="justify">
        Segala bentuk kewajiban perpajakan yang timbul dari pelaksanaan PERJANJIAN ini (termasuk namun tidak terbatas pada PPh dan PPN) akan dipotong, disetor, dan dilaporkan sesuai dengan ketentuan peraturan perundang-undangan perpajakan yang berlaku di Republik Indonesia.
    </p>

    <!-- PASAL 7 -->
    <div class="pasal-title">PASAL 7<br>KERAHASIAAN INFORMASI (<em>CONFIDENTIALITY</em>)</div>
    <ol class="numbered">
        <li>PARA PIHAK berkewajiban untuk menjaga kerahasiaan seluruh data, dokumen, informasi keuangan, strategi bisnis, gagasan, serta data internal lainnya milik pihak lain yang diperoleh dalam rangka pelaksanaan PERJANJIAN ini.</li>
        <li>Ketentuan kerahasiaan ini diatur lebih lanjut dan mengikat PARA PIHAK sesuai dengan Perjanjian Kerahasiaan (<em>Non-Disclosure Agreement / NDA</em>) yang disepakati dan ditandatangani oleh PARA PIHAK, serta tetap berlaku meskipun PERJANJIAN ini telah berakhir.</li>
    </ol>

    <!-- PASAL 8 -->
    <div class="pasal-title">PASAL 8<br>KEADAAN KAHAR (<em>FORCE MAJEURE</em>)</div>
    <ol class="numbered">
        <li>Yang dimaksud dengan Keadaan Kahar (<em>Force Majeure</em>) adalah kejadian atau peristiwa di luar kekuasaan dan kemampuan wajar PARA PIHAK untuk mencegahnya, termasuk namun tidak terbatas pada bencana alam (gempa bumi, banjir, tanah longsor), kebakaran, perang, huru-hara, epidemi/pandemi, atau kebijakan resmi pemerintah di bidang moneter/hukum.</li>
        <li>Apabila terjadi Keadaan Kahar yang mengakibatkan salah satu PIHAK tidak dapat melaksanakan kewajibannya berdasarkan PERJANJIAN ini, maka PIHAK tersebut dibebaskan dari tuntutan ganti rugi atau wanprestasi.</li>
        <li>PIHAK yang mengalami Keadaan Kahar berkewajiban memberitahukan secara tertulis kepada PIHAK lainnya paling lambat 7 (tujuh) hari kalender sejak terjadinya peristiwa tersebut disertai bukti resmi dari pihak berwenang.</li>
    </ol>

    <!-- PASAL 9 -->
    <div class="pasal-title">PASAL 9<br>WANPRESTASI DAN PINALTI JANGKA WAKTU KONTRAK</div>
    <ol class="numbered">
        <li>Dalam hal salah satu PIHAK melanggar atau gagal memenuhi kewajiban yang diatur dalam PERJANJIAN ini, maka PIHAK tersebut dinyatakan melakukan tindakan Wanprestasi.</li>
        <li>Apabila PIHAK KEDUA memutus/mengakhiri PERJANJIAN secara sepihak sebelum berakhirnya Jangka Waktu Perjanjian sebagaimana dimaksud dalam Pasal 4, atau gagal memenuhi kewajiban jangka waktu kontrak yang telah disepakati, maka <strong>PIHAK KEDUA berkewajiban untuk membayarkan seluruh sisa nilai uang kontrak yang tersisa hingga berakhirnya masa perjanjian</strong> secara sekaligus dan seketika selambat-lambatnya 7 (tujuh) hari kerja sejak tanggal pemutusan/pengakhiran terjadi.</li>
        <li>Pembayaran sisa nilai kontrak sebagaimana dimaksud pada ayat 2 Pasal ini bersifat mutlak sebagai pinalti dan ganti rugi atas pengalokasian sumber daya PIHAK PERTAMA, serta tidak dapat ditarik kembali oleh PIHAK KEDUA dengan alasan apapun.</li>
    </ol>

    <!-- PASAL 10 -->
    <div class="pasal-title">PASAL 10<br>LARANGAN PEMBAJAKAN TENAGA KERJA DAN SABOTASE KLIEN (<em>NON-SOLICITATION</em>)</div>
    <ol class="numbered">
        <li>
            Selama berlakunya PERJANJIAN ini hingga jangka waktu {{ $mou->non_solicitation_years }} ({{ strtolower(IndonesianFormatter::terbilang($mou->non_solicitation_years)) }}) tahun setelah PERJANJIAN ini berakhir, PIHAK KEDUA dilarang keras, baik secara langsung maupun tidak langsung, untuk:
            <ol class="alpha">
                <li>Merekrut, mempekerjakan, menawarkan kerjasama individual, atau memindahkan tenaga kerja/karyawan/sub kontraktor milik PIHAK PERTAMA menjadi bagian dari tim/perusahaan PIHAK KEDUA;</li>
                <li>Melakukan kerja sama secara personal (langsung) dengan karyawan/tenaga ahli PIHAK PERTAMA tanpa melalui persetujuan tertulis resmi dari manajemen PIHAK PERTAMA (sabotase/<em>hijack</em> karyawan/konsultan).</li>
            </ol>
        </li>
        <li>Apabila PIHAK KEDUA terbukti melanggar ketentuan ayat 1 Pasal ini dalam bentuk kerja sama apapun, maka PIHAK KEDUA secara hukum wajib membayar pinalti/denda sebesar <strong>{{ $penaltyFormatted }} ({{ strtolower($penaltyTerbilang) }})</strong> kepada PIHAK PERTAMA untuk setiap bentuk pelanggaran/setiap individu yang dibajak.</li>
        <li>Pembayaran denda sebesar {{ $penaltyFormatted }} ({{ strtolower($penaltyTerbilang) }}) tersebut wajib diselesaikan secara tunai dan seketika paling lambat 14 (empat belas) hari kerja sejak PIHAK PERTAMA menerbitkan surat klaim/teguran, tanpa mengurangi hak PIHAK PERTAMA untuk menuntut ganti rugi tambahan secara perdata maupun pidana.</li>
    </ol>

    <!-- PASAL 11 -->
    <div class="pasal-title">PASAL 11<br>PENGAKHIRAN PERJANJIAN</div>
    <ol class="numbered">
        <li>PERJANJIAN ini berakhir demi hukum apabila Jangka Waktu Perjanjian sebagaimana dimaksud dalam Pasal 4 telah habis dan seluruh kewajiban telah dipenuhi oleh PARA PIHAK.</li>
        <li>Sehubungan dengan pengakhiran PERJANJIAN ini, PARA PIHAK secara tegas sepakat untuk mengesampingkan ketentuan Pasal 1266 dan Pasal 1267 Kitab Undang-Undang Hukum Perdata (KUHPerdata), sejauh mengenai diperlukannya putusan atau penetapan hakim/pengadilan untuk mengakhiri suatu perjanjian.</li>
    </ol>

    <!-- PASAL 12 -->
    <div class="pasal-title">PASAL 12<br>HUKUM YANG BERLAKU</div>
    <p class="justify">
        PERJANJIAN ini dibuat, ditafsirkan, dan dilaksanakan berdasarkan hukum serta peraturan perundang-undangan yang berlaku di Republik Indonesia.
    </p>

    <!-- PASAL 13 -->
    <div class="pasal-title">PASAL 13<br>ADDENDUM DAN AMANDEMEN</div>
    <ol class="numbered">
        <li>Hal-hal lain yang belum cukup diatur atau perubahan atas ketentuan dalam PERJANJIAN ini akan diatur kemudian berdasarkan musyawarah mufakat PARA PIHAK.</li>
        <li>Perubahan tersebut wajib dituangkan secara tertulis dalam bentuk Addendum atau Amandemen yang ditandatangani oleh wakil sah PARA PIHAK dan menjadi satu kesatuan serta bagian yang tidak terpisahkan dari PERJANJIAN ini.</li>
    </ol>

    <!-- PASAL 14 -->
    <div class="pasal-title">PASAL 14<br>PENYELESAIAN SENGKETA</div>
    <ol class="numbered">
        <li>Setiap perselisihan atau perbedaan pendapat yang timbul dari atau sehubungan dengan PERJANJIAN ini akan diselesaikan secara musyawarah untuk mufakat oleh PARA PIHAK.</li>
        <li>Apabila perselisihan tidak dapat diselesaikan secara musyawarah dalam waktu 30 (tiga puluh) hari kalender, maka PARA PIHAK sepakat untuk menyelesaikan sengketa tersebut melalui Badan Arbitrase Nasional Indonesia (BANI) sesuai dengan peraturan dan prosedur arbitrase yang berlaku di BANI.</li>
    </ol>

    <!-- PASAL 15 & TANDA TANGAN -->
    <div class="pasal-title">PASAL 15<br>PENUTUP</div>
    <ol class="numbered">
        <li>PERJANJIAN ini dibuat dalam 2 (dua) rangkap asli bermaterai cukup, masing-masing mempunyai kekuatan hukum yang sama dan mengikat setelah ditandatangani oleh PARA PIHAK.</li>
        <li>PERJANJIAN ini berlaku efektif sejak tanggal penandatanganan sebagaimana disebutkan pada bagian awal PERJANJIAN ini.</li>
    </ol>

    <p class="justify">
        Demikian PERJANJIAN ini dibuat dan ditandatangani oleh PARA PIHAK secara sadar, tanpa ada paksaan dari pihak manapun.
    </p>

    <div class="signature-block">
        <table class="signature-table">
            <tr>
                <td><strong>PIHAK PERTAMA</strong></td>
                <td><strong>PIHAK KEDUA</strong></td>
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
    </div>
</body>
</html>
