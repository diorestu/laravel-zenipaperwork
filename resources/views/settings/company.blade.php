@extends('layouts.app')

@section('content')
<div class="max-w-4xl space-y-6">
    @include('settings.partials.settings-nav')

    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
        <h1 class="text-lg font-semibold text-gray-900 dark:text-white/90">Profil Perusahaan</h1>
        <form method="POST" action="{{ route('settings.company.update') }}" enctype="multipart/form-data" class="mt-4 grid gap-4">
            @csrf
            @method('PUT')
            <div
                x-data="{
                    preview: @js($company?->logo_path ? asset('storage/'.$company->logo_path) : null),
                    fileName: '',
                    choose(event) {
                        const [file] = event.target.files || [];
                        if (!file) return;
                        this.fileName = file.name;
                        this.preview = URL.createObjectURL(file);
                    }
                }"
            >
                <div class="grid gap-2 sm:grid-cols-[30%_1fr] sm:items-start">
                    <span class="pt-2 text-sm font-medium text-gray-700 dark:text-gray-300">Logo Perusahaan</span>
                    <div>
                        <label class="flex cursor-pointer items-center gap-4 rounded-lg border border-dashed border-gray-300 bg-gray-50 p-4 transition hover:border-brand-300 hover:bg-brand-50/50 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-brand-500/50 dark:hover:bg-brand-500/10">
                            <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-white/[0.03]">
                                <template x-if="preview">
                                    <img :src="preview" alt="Pratinjau logo perusahaan" class="h-full w-full object-contain p-2">
                                </template>
                                <template x-if="!preview">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" class="text-gray-400" aria-hidden="true">
                                        <path d="M4 16.5V18C4 19.1046 4.89543 20 6 20H18C19.1046 20 20 19.1046 20 18V16.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                                        <path d="M12 4V15M12 4L8 8M12 4L16 8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </template>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-gray-900 dark:text-white/90">Unggah logo</span>
                                <span class="mt-1 block truncate text-xs text-gray-500 dark:text-gray-400" x-text="fileName || 'PNG, JPG, atau SVG'"></span>
                            </span>
                            <input name="logo" type="file" accept="image/*" class="sr-only" @change="choose">
                        </label>
                        @error('logo')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <x-form.input name="name" label="Nama" :value="$company?->name" />
            <x-form.input name="email" label="Email" :value="$company?->email" />
            <x-form.input name="phone" label="Telepon" :value="$company?->phone" />
            <x-form.input name="pic_name" label="Nama PIC" :value="$company?->pic_name" />
            <x-form.input name="pic_email" label="PIC Email" type="email" :value="$company?->pic_email" />
            <x-form.input name="pic_phone" label="Telepon PIC" :value="$company?->pic_phone" />
            <x-form.input name="tax_number" label="Nomor Pajak" :value="$company?->tax_number" />
            <label class="grid gap-2 sm:grid-cols-[30%_1fr] sm:items-start">
                <span class="pt-2 text-sm font-medium text-gray-700 dark:text-gray-300">Alamat</span>
                <span class="block">
                    <textarea name="address" rows="3" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-gray-900 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:focus:border-gray-500">{{ old('address', $company?->address) }}</textarea>
                    @error('address')<span class="mt-1 block text-xs text-error-600">{{ $message }}</span>@enderror
                </span>
            </label>

            <!-- Section Custom PDF Header & Footer Image -->
            <div class="mt-6 border-t border-gray-200 pt-6 dark:border-gray-800 space-y-5">
                <div>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white/90">Header & Footer PDF Custom (Opsional)</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        Unggah gambar kop surat (Header) dan Footer khusus untuk dokumen PDF (MoU, Penawaran, dan Invoice). Jika kosong, sistem tetap memakai kop surat bawaan.
                    </p>
                </div>

                <!-- Custom Header Image -->
                <div
                    x-data="{
                        preview: @js($company?->pdf_header_path ? asset('storage/'.$company->pdf_header_path) : null),
                        fileName: '',
                        dimText: '',
                        dimValid: true,
                        reqW: {{ \App\Models\Company::PDF_HEADER_WIDTH }},
                        reqH: {{ \App\Models\Company::PDF_HEADER_HEIGHT }},
                        choose(event) {
                            const [file] = event.target.files || [];
                            if (!file) return;
                            this.fileName = file.name;
                            const url = URL.createObjectURL(file);
                            this.preview = url;
                            const img = new Image();
                            img.onload = () => {
                                this.dimText = img.naturalWidth + ' × ' + img.naturalHeight + ' px';
                                this.dimValid = (img.naturalWidth === this.reqW && img.naturalHeight === this.reqH);
                            };
                            img.src = url;
                        }
                    }"
                    class="grid gap-2 sm:grid-cols-[30%_1fr] sm:items-start"
                >
                    <div class="pt-1">
                        <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">Header PDF (Kop Surat)</span>
                        <span class="mt-0.5 block text-[11px] text-gray-500 dark:text-gray-400">
                            Ukuran target: <strong>{{ \App\Models\Company::PDF_HEADER_WIDTH }} × {{ \App\Models\Company::PDF_HEADER_HEIGHT }} px</strong> (PNG/JPG, maks. 2 MB). Jika berbeda, otomatis di-resize saat disimpan.
                        </span>
                    </div>
                    <div class="space-y-2">
                        <label class="block cursor-pointer rounded-lg border border-dashed border-gray-300 bg-gray-50 p-3 transition hover:border-brand-300 hover:bg-brand-50/50 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-brand-500/50">
                            <template x-if="preview">
                                <img :src="preview" alt="Pratinjau Header PDF" class="mb-2 w-full max-h-24 rounded border border-gray-200 bg-white object-contain dark:border-gray-700">
                            </template>
                            <div class="flex items-center justify-between gap-3">
                                <span class="truncate text-xs font-medium text-gray-700 dark:text-gray-300" x-text="fileName || 'Pilih gambar Header ({{ \App\Models\Company::PDF_HEADER_WIDTH }} × {{ \App\Models\Company::PDF_HEADER_HEIGHT }} px)'"></span>
                                <span x-show="dimText" class="shrink-0 rounded px-2 py-0.5 text-[11px] font-semibold" :class="dimValid ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" x-text="dimText + (dimValid ? ' ✓' : ' → resize ke {{ \App\Models\Company::PDF_HEADER_WIDTH }}×{{ \App\Models\Company::PDF_HEADER_HEIGHT }}')"></span>
                            </div>
                            <input name="pdf_header" type="file" accept="image/png,image/jpeg" class="sr-only" @change="choose">
                        </label>
                        @if ($company?->pdf_header_path)
                            <label class="inline-flex items-center gap-2 text-xs text-error-600 cursor-pointer">
                                <input type="checkbox" name="remove_pdf_header" value="1" class="rounded border-gray-300 text-error-600 focus:ring-error-500">
                                <span>Hapus Header custom (kembali ke kop surat bawaan)</span>
                            </label>
                        @endif
                        @error('pdf_header')<span class="block text-xs text-error-600">{{ $message }}</span>@enderror
                    </div>
                </div>

                <!-- Custom Footer Image -->
                <div
                    x-data="{
                        preview: @js($company?->pdf_footer_path ? asset('storage/'.$company->pdf_footer_path) : null),
                        fileName: '',
                        dimText: '',
                        dimValid: true,
                        reqW: {{ \App\Models\Company::PDF_FOOTER_WIDTH }},
                        reqH: {{ \App\Models\Company::PDF_FOOTER_HEIGHT }},
                        choose(event) {
                            const [file] = event.target.files || [];
                            if (!file) return;
                            this.fileName = file.name;
                            const url = URL.createObjectURL(file);
                            this.preview = url;
                            const img = new Image();
                            img.onload = () => {
                                this.dimText = img.naturalWidth + ' × ' + img.naturalHeight + ' px';
                                this.dimValid = (img.naturalWidth === this.reqW && img.naturalHeight === this.reqH);
                            };
                            img.src = url;
                        }
                    }"
                    class="grid gap-2 sm:grid-cols-[30%_1fr] sm:items-start"
                >
                    <div class="pt-1">
                        <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">Footer PDF</span>
                        <span class="mt-0.5 block text-[11px] text-gray-500 dark:text-gray-400">
                            Ukuran target: <strong>{{ \App\Models\Company::PDF_FOOTER_WIDTH }} × {{ \App\Models\Company::PDF_FOOTER_HEIGHT }} px</strong> (PNG/JPG, maks. 2 MB). Jika berbeda, otomatis di-resize saat disimpan.
                        </span>
                    </div>
                    <div class="space-y-2">
                        <label class="block cursor-pointer rounded-lg border border-dashed border-gray-300 bg-gray-50 p-3 transition hover:border-brand-300 hover:bg-brand-50/50 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-brand-500/50">
                            <template x-if="preview">
                                <img :src="preview" alt="Pratinjau Footer PDF" class="mb-2 w-full max-h-16 rounded border border-gray-200 bg-white object-contain dark:border-gray-700">
                            </template>
                            <div class="flex items-center justify-between gap-3">
                                <span class="truncate text-xs font-medium text-gray-700 dark:text-gray-300" x-text="fileName || 'Pilih gambar Footer ({{ \App\Models\Company::PDF_FOOTER_WIDTH }} × {{ \App\Models\Company::PDF_FOOTER_HEIGHT }} px)'"></span>
                                <span x-show="dimText" class="shrink-0 rounded px-2 py-0.5 text-[11px] font-semibold" :class="dimValid ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" x-text="dimText + (dimValid ? ' ✓' : ' → resize ke {{ \App\Models\Company::PDF_FOOTER_WIDTH }}×{{ \App\Models\Company::PDF_FOOTER_HEIGHT }}')"></span>
                            </div>
                            <input name="pdf_footer" type="file" accept="image/png,image/jpeg" class="sr-only" @change="choose">
                        </label>
                        @if ($company?->pdf_footer_path)
                            <label class="inline-flex items-center gap-2 text-xs text-error-600 cursor-pointer">
                                <input type="checkbox" name="remove_pdf_footer" value="1" class="rounded border-gray-300 text-error-600 focus:ring-error-500">
                                <span>Hapus Footer custom (kembali ke footer bawaan)</span>
                            </label>
                        @endif
                        @error('pdf_footer')<span class="block text-xs text-error-600">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <!-- Section Customize Template Numbering (Invoice, Quotation & MoU) -->
            @include('settings.partials.document-numbering', ['company' => $company, 'compact' => false])

            <div class="grid gap-2 sm:grid-cols-[30%_1fr] mt-4">
                <span class="hidden sm:block"></span>
                <div class="flex justify-end">
                    <button class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-theme-xs hover:bg-brand-600 transition">Simpan Perubahan</button>
                </div>
            </div>
        </form>
    </section>
</div>
@endsection
