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
    $defaultBillingAmount = (float) old('billing_amount', $mou?->billing_amount ?? ($defaultContract > 0 ? round($defaultContract / 12, 2) : 0));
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
        billingAmount: {{ $defaultBillingAmount }},
        startDate: @js($defaultStart),
        endDate: @js($defaultEnd),
        scopeItems: @js(array_values($initialScope)),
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
            this.contractValue = Number(q.total) || 0;
            if (q.scope_items && q.scope_items.length > 0) {
                this.scopeItems = [...q.scope_items];
            }
            this.recalculateBillingAmount();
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
            if (end < start) return 0;
            if (this.billingCycle === 'one_time') return 1;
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
        recalculateBillingAmount() {
            const periods = this.estimatedPeriodsCount;
            if (periods > 0 && this.contractValue > 0) {
                this.billingAmount = Math.round((this.contractValue / periods) * 100) / 100;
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

    <!-- 4. Nilai Kontrak, Jangka Waktu & Jadwal Invoice -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900/40 space-y-4">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white/90">4. Jangka Waktu, Nilai Kontrak & Jadwal Invoice Otomatis</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Saat MoU disetujui, invoice akan terbit sesuai periode dan nominal di bawah ini.</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                Estimasi: <span class="mx-1" x-text="estimatedPeriodsCount"></span> periode • Rp <span class="ml-1" x-text="fmtMoney(billingAmount)"></span>/periode
            </span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Periode Mulai <span class="text-error-500">*</span></label>
                <input type="date" name="start_date" x-model="startDate" @change="recalculateBillingAmount()" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Periode Selesai <span class="text-error-500">*</span></label>
                <input type="date" name="end_date" x-model="endDate" @change="recalculateBillingAmount()" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Siklus Terbit Invoice <span class="text-error-500">*</span></label>
                <select name="billing_cycle" x-model="billingCycle" @change="recalculateBillingAmount()" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    <option value="monthly">Bulanan</option>
                    <option value="quarterly">Triwulanan (Per 3 Bulan)</option>
                    <option value="yearly">Tahunan</option>
                    <option value="one_time">Sekaligus (1x Kontrak)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Jatuh Tempo (Hari)</label>
                <input type="number" name="payment_due_days" min="0" max="365" value="{{ old('payment_due_days', $mou?->payment_due_days ?? 7) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Total Nilai Kontrak (Rp) <span class="text-error-500">*</span></label>
                <input type="number" step="0.01" min="0" name="contract_value" x-model.number="contractValue" @input="recalculateBillingAmount()" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Nominal Invoice per Periode (Rp) <span class="text-error-500">*</span></label>
                <input type="number" step="0.01" min="0" name="billing_amount" x-model.number="billingAmount" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 items-center">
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
            <label class="flex items-center gap-2.5 pt-4 cursor-pointer">
                <input type="hidden" name="auto_generate_invoice" value="0">
                <input type="checkbox" name="auto_generate_invoice" value="1" @checked((bool) old('auto_generate_invoice', $mou?->auto_generate_invoice ?? true)) class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span class="text-xs font-medium text-gray-700 dark:text-gray-300">Otomatis terbitkan invoice saat periode yang disetujui tiba</span>
            </label>
        </div>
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
                <input type="number" name="work_days_per_month" min="1" max="31" value="{{ old('work_days_per_month', $mou?->work_days_per_month ?? 30) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Pemberitahuan Perpanjangan (Hari)</label>
                <input type="number" name="renewal_notice_days" min="1" max="365" value="{{ old('renewal_notice_days', $mou?->renewal_notice_days ?? 30) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Non-Solicitation (Tahun)</label>
                <input type="number" name="non_solicitation_years" min="0" max="20" value="{{ old('non_solicitation_years', $mou?->non_solicitation_years ?? 2) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Denda Non-Solicitation (Rp)</label>
                <input type="number" name="non_solicitation_penalty" min="0" step="1" value="{{ old('non_solicitation_penalty', (int) ($mou?->non_solicitation_penalty ?? 100000000)) }}" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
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
