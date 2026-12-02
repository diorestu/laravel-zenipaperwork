@php
    $selectedQuotationId = old('quotation_id', $mou?->quotation_id ?? $prefillQuotation?->id ?? '');
    $selectedClientId = old('client_id', $mou?->client_id ?? $prefillQuotation?->client_id ?? '');

    $quotationsPayload = $dealQuotations->map(function ($q) {
        $scope = $q->items->map(function ($item) {
            $desc = trim((string) ($item->description ?? ''));
            return $desc !== '' ? $desc : ($item->product?->name ?? 'Jasa sesuai penawaran');
        })->filter()->values()->all();

        return [
            'id' => (string) $q->id,
            'number' => $q->number,
            'status' => $q->status,
            'language' => $q->language ?? 'id',
            'total' => (float) $q->total,
            'client_id' => (string) $q->client_id,
            'client_name' => $q->client?->name ?? '',
            'client_company' => $q->client?->company_name ?: ($q->client?->name ?? ''),
            'client_nib' => $q->client?->tax_number ?? '',
            'client_address' => $q->client?->address ?? '',
            'scope_items' => $scope,
        ];
    })->values();

    $clientsPayload = $clients->map(fn ($c) => [
        'id' => (string) $c->id,
        'name' => $c->name,
        'company' => $c->company_name ?: $c->name,
        'nib' => $c->tax_number ?? '',
        'address' => $c->address ?? '',
    ])->values();

    $initialScope = old('scope_items', $mou?->scope_items ?? ($prefillQuotation ? $prefillQuotation->items->map(fn ($i) => trim((string) ($i->description ?: $i->product?->name)))->filter()->values()->all() : [
        'Laporan Keuangan dan Perpajakan Rutin Bulanan dan Tahunan',
        'Penyusunan Laporan Rutin Bulanan & Tahunan',
        'Konsultasi & Meeting Berkala',
    ]));
    if (empty($initialScope)) {
        $initialScope = ['Penyediaan Jasa sesuai Penawaran Terlampir'];
    }

    $defaultStart = optional($mou?->start_date)->format('Y-m-d') ?? now()->toDateString();
    $defaultEnd = optional($mou?->end_date)->format('Y-m-d') ?? now()->addYear()->subDay()->toDateString();
    $defaultContract = (float) old('contract_value', $mou?->contract_value ?? $prefillQuotation?->total ?? 0);
    $defaultCycle = old('billing_cycle', $mou?->billing_cycle ?? 'monthly');
    $defaultDueDays = (int) old('payment_due_days', $mou?->payment_due_days ?? 7);
    $defaultBillingAmount = (float) old('billing_amount', $mou?->billing_amount ?? ($defaultContract > 0 ? round($defaultContract / 12, 2) : 0));

    $rawSchedules = old('payment_schedules', $mou ? app(\App\Services\MouService::class)->computePeriods($mou)->map(fn ($p) => [
        'label' => $p['label'] ?? ('Periode '.$p['period_number']),
        'issue_date' => $p['issue_date']->format('Y-m-d'),
        'due_date' => $p['due_date']->format('Y-m-d'),
        'amount' => (float) $p['amount'],
    ])->values()->all() : []);
    $schedulesJson = array_values(array_map(fn ($s, $idx) => [
        'label' => $s['label'] ?? ('Periode '.($idx + 1)),
        'issue_date' => $s['issue_date'] ?? $defaultStart,
        'due_date' => $s['due_date'] ?? $defaultStart,
        'amount' => (float) ($s['amount'] ?? 0),
    ], $rawSchedules, array_keys($rawSchedules)));
@endphp

<form
    method="POST"
    action="{{ $action }}"
    class="space-y-5"
    x-data="{
        quotations: @js($quotationsPayload),
        clients: @js($clientsPayload),
        selectedQuotationId: @js((string) $selectedQuotationId),
        selectedClientId: @js((string) $selectedClientId),
        language: @js((string) old('language', $mou?->language ?? $prefillQuotation?->language ?? 'id')),
        number: @js((string) old('number', $mou?->number ?? '')),
        title: @js((string) old('title', $mou?->title ?? 'Kerjasama Penyedia Jasa Laporan Keuangan & Perpajakan')),
        attachmentRef: @js((string) old('attachment_ref', $mou?->attachment_ref ?? $prefillQuotation?->number ?? '')),
        secondName: @js((string) old('second_party_name', $mou?->second_party_name ?? $prefillQuotation?->client?->name ?? '')),
        secondPosition: @js((string) old('second_party_position', $mou?->second_party_position ?? 'Direktur')),
        secondCompany: @js((string) old('second_party_company', $mou?->second_party_company ?? ($prefillQuotation?->client?->company_name ?: $prefillQuotation?->client?->name ?? ''))),
        secondNib: @js((string) old('second_party_nib', $mou?->second_party_nib ?? $prefillQuotation?->client?->tax_number ?? '')),
        secondAddress: @js((string) old('second_party_address', $mou?->second_party_address ?? $prefillQuotation?->client?->address ?? '')),
        secondBusinessField: @js((string) old('second_party_business_field', $mou?->second_party_business_field ?? 'Jasa / Perdagangan Umum')),
        contractValue: {{ $defaultContract }},
        billingCycle: @js($defaultCycle),
        paymentDueDays: {{ $defaultDueDays }},
        billingAmount: {{ $defaultBillingAmount }},
        startDate: @js($defaultStart),
        endDate: @js($defaultEnd),
        paymentCount: {{ max(1, count($schedulesJson) ?: 12) }},
        schedules: @js($schedulesJson),
        scopeItems: @js(array_values($initialScope)),
        init() {
            if (this.schedules.length === 0) {
                this.generateSchedulesFromCycle();
            } else {
                this.paymentCount = this.schedules.length;
                this.syncBillingAmount();
            }
        },
        addDaysStr(dateStr, days) {
            if (!dateStr) return '';
            const d = new Date(dateStr + 'T00:00:00');
            d.setDate(d.getDate() + (parseInt(days, 10) || 0));
            return d.toISOString().slice(0, 10);
        },
        addMonthsStr(dateStr, months) {
            if (!dateStr) return '';
            const d = new Date(dateStr + 'T00:00:00');
            const origDay = d.getDate();
            d.setMonth(d.getMonth() + months);
            if (d.getDate() !== origDay) d.setDate(0);
            return d.toISOString().slice(0, 10);
        },
        onSelectQuotation(qid) {
            this.selectedQuotationId = qid;
            const q = this.quotations.find(item => item.id === String(qid));
            if (!q) return;
            this.selectedClientId = q.client_id;
            this.secondName = q.client_name;
            this.secondCompany = q.client_company;
            this.secondNib = q.client_nib || '';
            this.secondAddress = q.client_address || '';
            this.attachmentRef = q.number;
            this.language = q.language || 'id';
            this.contractValue = Number(q.total) || 0;
            if (q.scope_items && q.scope_items.length > 0) {
                this.scopeItems = [...q.scope_items];
            }
            this.splitEvenly();
        },
        onSelectClient(cid) {
            this.selectedClientId = cid;
            const c = this.clients.find(item => item.id === String(cid));
            if (!c) return;
            this.secondName = c.name;
            this.secondCompany = c.company;
            this.secondNib = c.nib || '';
            this.secondAddress = c.address || '';
        },
        get estimatedPeriodsCount() {
            if (!this.startDate || !this.endDate) return 1;
            const start = new Date(this.startDate + 'T00:00:00');
            const end = new Date(this.endDate + 'T00:00:00');
            if (end < start) return 1;
            if (this.billingCycle === 'one_time') return 1;
            if (this.billingCycle === 'custom') return Math.max(1, parseInt(this.paymentCount, 10) || 1);
            const step = this.billingCycle === 'quarterly' ? 3 : (this.billingCycle === 'yearly' ? 12 : 1);
            let count = 0;
            let idx = 0;
            while (idx < 240) {
                const d = new Date(start);
                d.setMonth(d.getMonth() + idx * step);
                if (idx > 0 && d >= end) break;
                if (d > end) break;
                count++;
                idx++;
            }
            return Math.max(count, 1);
        },
        generateSchedulesFromCycle() {
            const count = this.estimatedPeriodsCount;
            this.paymentCount = count;
            this.buildSchedulesByCount(count);
        },
        buildSchedulesByCount(count) {
            const n = Math.max(1, Math.min(240, parseInt(count, 10) || 1));
            const step = this.billingCycle === 'quarterly' ? 3 : (this.billingCycle === 'yearly' ? 12 : 1);
            const total = Number(this.contractValue) || 0;
            const base = n > 0 ? Math.floor((total / n) * 100) / 100 : 0;
            const dueDays = parseInt(this.paymentDueDays, 10) || 0;

            const rows = [];
            let accumulated = 0;
            for (let i = 0; i < n; i++) {
                const issue = this.billingCycle === 'custom' && n > 1 && this.startDate && this.endDate
                    ? this.interpolateDate(this.startDate, this.endDate, i, n)
                    : this.addMonthsStr(this.startDate, i * step);
                const due = this.addDaysStr(issue, dueDays);
                const amt = i === n - 1 ? Math.max(0, Math.round((total - accumulated) * 100) / 100) : base;
                accumulated += amt;
                rows.push({
                    label: 'Periode ' + (i + 1),
                    issue_date: issue,
                    due_date: due,
                    amount: amt,
                });
            }
            this.schedules = rows;
            this.syncBillingAmount();
        },
        interpolateDate(startStr, endStr, idx, totalCount) {
            const start = new Date(startStr + 'T00:00:00').getTime();
            const end = new Date(endStr + 'T00:00:00').getTime();
            if (end <= start || totalCount <= 1) return startStr;
            const span = end - start;
            const t = start + Math.round((span * idx) / totalCount);
            return new Date(t).toISOString().slice(0, 10);
        },
        splitEvenly() {
            const n = this.schedules.length;
            if (n === 0) return;
            const total = Number(this.contractValue) || 0;
            const base = Math.floor((total / n) * 100) / 100;
            let accumulated = 0;
            this.schedules.forEach((row, idx) => {
                if (idx === n - 1) {
                    row.amount = Math.max(0, Math.round((total - accumulated) * 100) / 100);
                } else {
                    row.amount = base;
                    accumulated += base;
                }
            });
            this.syncBillingAmount();
        },
        addScheduleRow() {
            const nextIdx = this.schedules.length + 1;
            const last = this.schedules[this.schedules.length - 1];
            const nextIssue = last?.issue_date ? this.addMonthsStr(last.issue_date, 1) : this.startDate;
            const nextDue = this.addDaysStr(nextIssue, this.paymentDueDays);
            this.schedules.push({
                label: 'Periode ' + nextIdx,
                issue_date: nextIssue,
                due_date: nextDue,
                amount: 0,
            });
            this.paymentCount = this.schedules.length;
            this.billingCycle = 'custom';
            this.syncBillingAmount();
        },
        removeScheduleRow(idx) {
            if (this.schedules.length > 1) {
                this.schedules.splice(idx, 1);
                this.paymentCount = this.schedules.length;
                this.billingCycle = 'custom';
                this.syncBillingAmount();
            }
        },
        get totalScheduleAmount() {
            return this.schedules.reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
        },
        syncBillingAmount() {
            if (this.schedules.length > 0) {
                this.billingAmount = Math.round((this.totalScheduleAmount / this.schedules.length) * 100) / 100;
            }
        },
        addScope() {
            this.scopeItems.push('');
        },
        removeScope(idx) {
            if (this.scopeItems.length > 1) {
                this.scopeItems.splice(idx, 1);
            }
        },
        fmtMoney(v) {
            return new Intl.NumberFormat('id-ID').format(Math.round(Number(v) || 0));
        },
        parseMoneyInput(raw) {
            const digits = String(raw ?? '').replace(/[^0-9]/g, '');
            return digits === '' ? 0 : parseInt(digits, 10);
        },
        parseIntClamp(raw, min, max, fallback) {
            const digits = String(raw ?? '').replace(/[^0-9]/g, '');
            if (digits === '') return fallback;
            let val = parseInt(digits, 10);
            if (min !== null && val < min) val = min;
            if (max !== null && val > max) val = max;
            return val;
        }
    }"
>
    @csrf
    @method($method)

    <!-- 1. Referensi Penawaran Terkirim & Klien -->
    <div class="rounded-xl border border-brand-200 bg-brand-50/40 p-4 dark:border-brand-500/30 dark:bg-brand-500/5 space-y-3">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">1. Penawaran Terkirim / Deal Klien</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Pilih penawaran yang sudah terkirim atau deal untuk otomatis mengisi data klien, nilai kontrak, dan ruang lingkup MoU.</p>
            </div>
        </div>

        @if ($dealQuotations->isEmpty())
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                Belum ada penawaran berstatus <strong>Terkirim</strong> atau <strong>Disetujui</strong>. Anda tetap dapat memilih klien langsung di bawah, atau <a href="{{ route('quotations.index') }}" class="font-semibold underline">buat & kirim penawaran terlebih dahulu</a>.
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Penawaran Referensi (Terkirim / Deal)</label>
                <select name="quotation_id" x-model="selectedQuotationId" @change="onSelectQuotation($event.target.value)" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="">— Pilih Penawaran Terkirim / Deal —</option>
                    @foreach ($dealQuotations as $q)
                        <option value="{{ $q->id }}" @selected((string) $selectedQuotationId === (string) $q->id)>
                            {{ $q->number }} — {{ $q->client?->name }} ({{ $q->client?->company_name ?: 'Personal' }}) • Rp {{ number_format((float) $q->total, 0, ',', '.') }} [{{ strtoupper($q->status) }}]
                        </option>
                    @endforeach
                </select>
                @error('quotation_id')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Klien <span class="text-error-500">*</span></label>
                <select name="client_id" x-model="selectedClientId" @change="onSelectClient($event.target.value)" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="">— Pilih Klien —</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c->id }}" @selected((string) $selectedClientId === (string) $c->id)>
                            {{ $c->name }}{{ $c->company_name ? ' (' . $c->company_name . ')' : '' }}
                        </option>
                    @endforeach
                </select>
                @error('client_id')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
            </div>
        </div>
    </div>

    <!-- 2. Metadata Surat Perjanjian -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-4">
        <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">2. Informasi Surat Perjanjian</h3>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Nomor MoU {{ $mou ? '' : '(Otomatis jika dikosongkan)' }}</label>
                <input type="text" name="number" x-model="number" placeholder="Contoh: MOU/0219PKS/KONSULIN/XI/2026" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                @error('number')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Perihal Perjanjian <span class="text-error-500">*</span></label>
                <input type="text" name="title" x-model="title" required placeholder="Kerjasama Penyedia Jasa Laporan Keuangan & Perpajakan" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                @error('title')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Lampiran / Referensi</label>
                <input type="text" name="attachment_ref" x-model="attachmentRef" placeholder="Nomor Penawaran / Lampiran" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Kota Penandatanganan</label>
                    <input type="text" name="signing_location" value="{{ old('signing_location', $mou?->signing_location ?? 'Tangerang') }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Tanggal Perjanjian <span class="text-error-500">*</span></label>
                    <input type="date" name="signing_date" value="{{ old('signing_date', optional($mou?->signing_date)->format('Y-m-d') ?? now()->toDateString()) }}" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Bahasa Dokumen (MoU &amp; Invoice)</label>
                <select name="language" x-model="language" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="id">Bahasa Indonesia (ID)</option>
                    <option value="en">English (EN)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- 3. Identitas Para Pihak -->
    <div class="grid gap-4 lg:grid-cols-2">
        <!-- Pihak Pertama -->
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-3">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">3A. Pihak Pertama (Penyedia Jasa)</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Nama Penandatangan <span class="text-error-500">*</span></label>
                    <input type="text" name="first_party_name" value="{{ old('first_party_name', $mou?->first_party_name ?? $company?->pic_name ?? auth()->user()->name) }}" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jabatan <span class="text-error-500">*</span></label>
                    <input type="text" name="first_party_position" value="{{ old('first_party_position', $mou?->first_party_position ?? 'Direktur Utama') }}" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Perusahaan <span class="text-error-500">*</span></label>
                    <input type="text" name="first_party_company" value="{{ old('first_party_company', $mou?->first_party_company ?? $company?->name) }}" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">NIB / NPWP</label>
                    <input type="text" name="first_party_nib" value="{{ old('first_party_nib', $mou?->first_party_nib ?? $company?->tax_number) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Bidang Usaha Pihak Pertama</label>
                <input type="text" name="first_party_business_field" value="{{ old('first_party_business_field', $mou?->first_party_business_field ?? 'Konsultan Bisnis, Konsultan Keuangan & Konsultan Perpajakan') }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Alamat</label>
                <textarea name="first_party_address" rows="2" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">{{ old('first_party_address', $mou?->first_party_address ?? $company?->address) }}</textarea>
            </div>
        </div>

        <!-- Pihak Kedua -->
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-3">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">3B. Pihak Kedua (Klien)</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Nama Penandatangan <span class="text-error-500">*</span></label>
                    <input type="text" name="second_party_name" x-model="secondName" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jabatan <span class="text-error-500">*</span></label>
                    <input type="text" name="second_party_position" x-model="secondPosition" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Perusahaan <span class="text-error-500">*</span></label>
                    <input type="text" name="second_party_company" x-model="secondCompany" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">NIB / NPWP</label>
                    <input type="text" name="second_party_nib" x-model="secondNib" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Bidang Usaha Pihak Kedua</label>
                <input type="text" name="second_party_business_field" x-model="secondBusinessField" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Alamat</label>
                <textarea name="second_party_address" rows="2" x-model="secondAddress" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white"></textarea>
            </div>
        </div>
    </div>

    <!-- 4. Nilai Kontrak, Jangka Waktu & Jadwal Invoice Custom -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-4">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">4. Jangka Waktu, Nilai Kontrak & Pengaturan Invoice</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Atur jumlah periode pembayaran, nominal masing-masing invoice, dan tanggal terbit / expired (jatuh tempo) per invoice.</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                <span x-text="schedules.length"></span>&nbsp;periode • Total: Rp&nbsp;<span x-text="fmtMoney(totalScheduleAmount)"></span>
            </span>
        </div>

        <input type="hidden" name="billing_amount" :value="billingAmount">

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Periode Mulai <span class="text-error-500">*</span></label>
                <input type="date" name="start_date" x-model="startDate" @change="generateSchedulesFromCycle()" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Periode Selesai <span class="text-error-500">*</span></label>
                <input type="date" name="end_date" x-model="endDate" @change="generateSchedulesFromCycle()" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Siklus Pembayaran <span class="text-error-500">*</span></label>
                <select name="billing_cycle" x-model="billingCycle" @change="generateSchedulesFromCycle()" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="monthly">Bulanan</option>
                    <option value="quarterly">Triwulanan (Per 3 Bulan)</option>
                    <option value="yearly">Tahunan</option>
                    <option value="one_time">Sekaligus (1x Kontrak)</option>
                    <option value="custom">Custom Periode</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Berapa Kali Pembayaran</label>
                <div class="flex gap-1.5">
                    <input
                        type="text"
                        inputmode="numeric"
                        data-numeric-input
                        data-min="1"
                        data-max="240"
                        :value="paymentCount"
                        @input="paymentCount = parseIntClamp($event.target.value, 1, 240, 1)"
                        @change="paymentCount = parseIntClamp($event.target.value, 1, 240, 1); $event.target.value = paymentCount; billingCycle = 'custom'; buildSchedulesByCount(paymentCount)"
                        class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                    >
                    <button type="button" @click="billingCycle = 'custom'; buildSchedulesByCount(paymentCount)" class="shrink-0 rounded-md border border-gray-300 px-2.5 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300" title="Buat jadwal sesuai jumlah periode">Set</button>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Default Expired (Hari)</label>
                <input
                    type="text"
                    name="payment_due_days"
                    inputmode="numeric"
                    data-numeric-input
                    data-min="0"
                    data-max="365"
                    :value="paymentDueDays"
                    @input="paymentDueDays = parseIntClamp($event.target.value, 0, 365, 0)"
                    @change="paymentDueDays = parseIntClamp($event.target.value, 0, 365, 0); $event.target.value = paymentDueDays; generateSchedulesFromCycle()"
                    class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                >
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Total Nilai Kontrak (Rp) <span class="text-error-500">*</span></label>
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-semibold text-gray-500">Rp</span>
                        <input type="hidden" name="contract_value" :value="contractValue">
                        <input
                            type="text"
                            inputmode="numeric"
                            :value="fmtMoney(contractValue)"
                            @input="contractValue = parseMoneyInput($event.target.value); $event.target.value = fmtMoney(contractValue); splitEvenly()"
                            @blur="$event.target.value = fmtMoney(contractValue)"
                            required
                            class="w-full rounded-md border border-gray-300 bg-white pl-9 pr-3 py-2 text-sm text-right font-medium dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                        >
                    </div>
                    <button type="button" @click="splitEvenly()" class="shrink-0 rounded-md border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">Bagi Rata</button>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Rekening Pembayaran (Pasal 5 & Invoice)</label>
                <select name="bank_account_id" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="">— Gunakan Rekening Default Perusahaan —</option>
                    @foreach ($bankAccounts as $account)
                        <option value="{{ $account->id }}" @selected((string) old('bank_account_id', $mou?->bank_account_id) === (string) $account->id)>
                            {{ $account->bank_name }} - {{ $account->account_number }} (a/n {{ $account->account_name }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Custom Invoice Schedule Table -->
        <div class="rounded-lg border border-gray-200 dark:border-gray-800 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-gray-50 px-3 py-2.5 dark:bg-white/[0.03] border-b border-gray-200 dark:border-gray-800">
                <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">Rincian Jadwal, Nominal & Tanggal Expired Tiap Invoice</span>
                <button type="button" @click="addScheduleRow()" class="rounded-md border border-brand-300 bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-700 hover:bg-brand-100">+ Tambah Periode</button>
            </div>
            <div class="overflow-x-auto max-h-80 overflow-y-auto">
                <table class="min-w-full text-left text-xs">
                    <thead class="bg-gray-50/70 text-gray-500 dark:bg-gray-900 dark:text-gray-400 border-b border-gray-200 dark:border-gray-800">
                        <tr>
                            <th class="px-3 py-2 font-semibold w-10">#</th>
                            <th class="px-3 py-2 font-semibold">Nama / Termin</th>
                            <th class="px-3 py-2 font-semibold w-40">Tanggal Terbit</th>
                            <th class="px-3 py-2 font-semibold w-40">Tanggal Expired</th>
                            <th class="px-3 py-2 font-semibold w-44">Nominal Invoice (Rp)</th>
                            <th class="px-3 py-2 font-semibold w-10"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        <template x-for="(row, idx) in schedules" :key="idx">
                            <tr>
                                <td class="px-3 py-2 font-semibold text-gray-500" x-text="idx + 1"></td>
                                <td class="px-3 py-2">
                                    <input type="text" :name="'payment_schedules[' + idx + '][label]'" x-model="row.label" placeholder="Periode / Termin" class="w-full rounded border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="date" :name="'payment_schedules[' + idx + '][issue_date]'" x-model="row.issue_date" required class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="date" :name="'payment_schedules[' + idx + '][due_date]'" x-model="row.due_date" required class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                </td>
                                <td class="px-3 py-2">
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2 text-[11px] font-semibold text-gray-500">Rp</span>
                                        <input type="hidden" :name="'payment_schedules[' + idx + '][amount]'" :value="row.amount">
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            :value="fmtMoney(row.amount)"
                                            @input="row.amount = parseMoneyInput($event.target.value); $event.target.value = fmtMoney(row.amount); syncBillingAmount()"
                                            @blur="$event.target.value = fmtMoney(row.amount)"
                                            required
                                            class="w-full rounded border border-gray-300 bg-white pl-7 pr-2.5 py-1.5 text-xs text-right font-medium dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                        >
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeScheduleRow(idx)" x-show="schedules.length > 1" class="text-gray-400 hover:text-error-600" title="Hapus periode">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 bg-gray-50/70 px-3 py-2 text-xs border-t border-gray-200 dark:border-gray-800 dark:bg-white/[0.02]">
                <span class="text-gray-500">
                    Selisih terhadap Nilai Kontrak:
                    <strong :class="Math.abs(totalScheduleAmount - contractValue) < 1 ? 'text-emerald-600' : 'text-amber-600'" x-text="'Rp ' + fmtMoney(totalScheduleAmount - contractValue)"></strong>
                </span>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="auto_generate_invoice" value="0">
                    <input type="checkbox" name="auto_generate_invoice" value="1" @checked((bool) old('auto_generate_invoice', $mou?->auto_generate_invoice ?? true)) class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    <span class="font-medium text-gray-700 dark:text-gray-300">Otomatis terbitkan invoice saat periode tiba</span>
                </label>
            </div>
        </div>
        @error('payment_schedules')<span class="block text-xs text-error-600">{{ $message }}</span>@enderror
        @error('payment_schedules.*')<span class="block text-xs text-error-600">{{ $message }}</span>@enderror
    </div>

    <!-- 5. Ruang Lingkup Pekerjaan (Pasal 2) -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-3">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">5. Ruang Lingkup Pekerjaan (Pasal 2)</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Daftar jasa yang tercantum dalam Pasal 2 MoU.</p>
            </div>
            <button type="button" @click="addScope()" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">+ Tambah Poin</button>
        </div>

        <div class="space-y-2">
            <template x-for="(scope, idx) in scopeItems" :key="idx">
                <div class="flex items-center gap-2">
                    <span class="w-6 text-xs font-semibold text-gray-500" x-text="String.fromCharCode(97 + (idx % 26)) + '.'"></span>
                    <input type="text" name="scope_items[]" x-model="scopeItems[idx]" placeholder="Deskripsi ruang lingkup jasa..." class="w-full rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <button type="button" @click="removeScope(idx)" x-show="scopeItems.length > 1" class="text-gray-400 hover:text-error-600 px-1" title="Hapus">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </template>
        </div>
    </div>

    <!-- 6. Klausul Hukum & Status -->
    <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-white/[0.02] space-y-4">
        <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">6. Parameter Klausul Hukum & Status MoU</h3>
        <div class="grid gap-3 sm:grid-cols-4">
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Hari Kerja / Bulan (Pasal 4)</label>
                <input type="text" name="work_days_per_month" inputmode="numeric" data-numeric-input data-min="1" data-max="31" value="{{ old('work_days_per_month', $mou?->work_days_per_month ?? 30) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Pemberitahuan Perpanjangan (Hari)</label>
                <input type="text" name="renewal_notice_days" inputmode="numeric" data-numeric-input data-min="1" data-max="365" value="{{ old('renewal_notice_days', $mou?->renewal_notice_days ?? 30) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Non-Solicitation (Tahun)</label>
                <input type="text" name="non_solicitation_years" inputmode="numeric" data-numeric-input data-min="0" data-max="20" value="{{ old('non_solicitation_years', $mou?->non_solicitation_years ?? 2) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Denda Non-Solicitation (Rp)</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-semibold text-gray-500">Rp</span>
                    <input type="text" name="non_solicitation_penalty" inputmode="numeric" data-money-input data-allow-zero="true" value="{{ old('non_solicitation_penalty', (int) ($mou?->non_solicitation_penalty ?? 100000000)) }}" class="w-full rounded-md border border-gray-300 bg-white pl-9 pr-3 py-2 text-sm text-right dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </div>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Status MoU</label>
                <select name="status" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="draft" @selected(old('status', $mou?->status ?? 'draft') === 'draft')>Draft</option>
                    <option value="sent" @selected(old('status', $mou?->status) === 'sent')>Terkirim ke Klien</option>
                    <option value="approved" @selected(old('status', $mou?->status) === 'approved')>Disetujui (Aktifkan Jadwal Invoice)</option>
                    @if ($mou)
                        <option value="completed" @selected(old('status', $mou?->status) === 'completed')>Selesai</option>
                        <option value="cancelled" @selected(old('status', $mou?->status) === 'cancelled')>Dibatalkan</option>
                    @endif
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Catatan Internal (Opsional)</label>
                <input type="text" name="notes" value="{{ old('notes', $mou?->notes) }}" placeholder="Catatan tambahan perjanjian..." class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-3 pt-2">
        <button type="submit" class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-medium text-white shadow-theme-xs hover:bg-brand-600">
            {{ $mou ? 'Simpan Perubahan MoU' : 'Simpan & Generate MoU' }}
        </button>
    </div>
</form>
