@extends('layouts.app')

@section('content')
@php
    $isEn = ($mou->language ?? 'id') === 'en';
    $clauseLabel = $isEn ? 'ARTICLE' : 'PASAL';
    $initialClauses = old('clauses', $clauses);
@endphp

<div class="max-w-5xl space-y-6"
     x-data="{
        clauses: @js(array_values($initialClauses)),
        addClause() {
            this.clauses.push({
                number: this.clauses.length + 1,
                title: '',
                paragraphs: [{ text: '', sub_items: [] }],
            });
        },
        removeClause(cIdx) {
            if (this.clauses.length > 1) {
                this.clauses.splice(cIdx, 1);
            }
        },
        addParagraph(cIdx) {
            this.clauses[cIdx].paragraphs.push({ text: '', sub_items: [] });
        },
        removeParagraph(cIdx, pIdx) {
            if (this.clauses[cIdx].paragraphs.length > 1) {
                this.clauses[cIdx].paragraphs.splice(pIdx, 1);
            }
        },
        addSubItem(cIdx, pIdx) {
            if (!Array.isArray(this.clauses[cIdx].paragraphs[pIdx].sub_items)) {
                this.clauses[cIdx].paragraphs[pIdx].sub_items = [];
            }
            this.clauses[cIdx].paragraphs[pIdx].sub_items.push('');
        },
        removeSubItem(cIdx, pIdx, sIdx) {
            this.clauses[cIdx].paragraphs[pIdx].sub_items.splice(sIdx, 1);
        }
     }"
>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2 text-xs text-gray-500">
                <a href="{{ route('mous.show', $mou) }}" class="hover:text-brand-600">← Kembali ke Detail MoU</a>
                <span>/</span>
                <span class="font-medium text-gray-700 dark:text-gray-300">{{ $mou->number }}</span>
            </div>
            <h1 class="mt-1 text-xl font-semibold text-gray-900 dark:text-white/90">Edit Pasal &amp; Ayat MoU</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Sesuaikan isi setiap pasal, ayat, dan poin turunan MoU setelah dokumen ter-generate. Perubahan akan langsung muncul pada preview dan PDF MoU.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if (!empty($mou->clauses))
                <form method="POST" action="{{ route('mous.clauses.reset', $mou) }}" onsubmit="return confirm('Kembalikan seluruh pasal dan ayat ke template default?')">
                    @csrf
                    <button type="submit" class="rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">
                        Reset ke Template Default
                    </button>
                </form>
            @endif
            <button type="button" @click="addClause()" class="rounded-lg border border-brand-300 bg-brand-50 px-3.5 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-100">
                + Tambah {{ $clauseLabel }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-error-200 bg-error-50 p-4 text-xs text-error-700">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('mous.clauses.update', $mou) }}" class="space-y-4">
        @csrf
        @method('PUT')

        <template x-for="(clause, cIdx) in clauses" :key="cIdx">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03] space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-gray-100 pb-3 dark:border-gray-800">
                    <div class="flex items-center gap-3 flex-1">
                        <span class="inline-flex shrink-0 items-center rounded-md bg-brand-50 px-2.5 py-1 text-xs font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300" x-text="'{{ $clauseLabel }} ' + (cIdx + 1)"></span>
                        <input
                            type="text"
                            :name="'clauses[' + cIdx + '][title]'"
                            x-model="clause.title"
                            required
                            placeholder="Judul Pasal (misal: MAKSUD DAN TUJUAN)"
                            class="w-full rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-900 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                        >
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" @click="addParagraph(cIdx)" class="rounded border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">
                            + Tambah Ayat
                        </button>
                        <button type="button" @click="removeClause(cIdx)" x-show="clauses.length > 1" class="rounded border border-error-200 px-2.5 py-1 text-xs font-medium text-error-600 hover:bg-error-50">
                            Hapus {{ ucfirst(strtolower($clauseLabel)) }}
                        </button>
                    </div>
                </div>

                <div class="space-y-3">
                    <template x-for="(paragraph, pIdx) in clause.paragraphs" :key="pIdx">
                        <div class="rounded-lg border border-gray-200 bg-gray-50/50 p-3.5 dark:border-gray-800 dark:bg-gray-900/40 space-y-2.5">
                            <div class="flex items-start gap-2.5">
                                <span class="mt-2 w-6 shrink-0 text-xs font-bold text-gray-500" x-text="'Ayat ' + (pIdx + 1)"></span>
                                <textarea
                                    rows="2"
                                    :name="'clauses[' + cIdx + '][paragraphs][' + pIdx + '][text]'"
                                    x-model="paragraph.text"
                                    placeholder="Isi ayat..."
                                    class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-xs leading-relaxed text-gray-800 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                ></textarea>
                                <div class="flex flex-col gap-1 shrink-0">
                                    <button type="button" @click="addSubItem(cIdx, pIdx)" class="rounded border border-gray-300 bg-white px-2 py-1 text-[11px] font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300" title="Tambah sub-poin (a, b, c)">
                                        + Poin
                                    </button>
                                    <button type="button" @click="removeParagraph(cIdx, pIdx)" x-show="clause.paragraphs.length > 1" class="rounded border border-error-200 bg-white px-2 py-1 text-[11px] font-medium text-error-600 hover:bg-error-50">
                                        Hapus
                                    </button>
                                </div>
                            </div>

                            <div x-show="paragraph.sub_items && paragraph.sub_items.length > 0" class="ml-8 space-y-2 border-l-2 border-gray-200 pl-3 dark:border-gray-700">
                                <template x-for="(sub, sIdx) in paragraph.sub_items" :key="sIdx">
                                    <div class="flex items-center gap-2">
                                        <span class="w-5 shrink-0 text-xs font-semibold text-gray-500" x-text="String.fromCharCode(97 + (sIdx % 26)) + '.'"></span>
                                        <input
                                            type="text"
                                            :name="'clauses[' + cIdx + '][paragraphs][' + pIdx + '][sub_items][' + sIdx + ']'"
                                            x-model="paragraph.sub_items[sIdx]"
                                            placeholder="Isi sub-poin..."
                                            class="w-full rounded border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-800 focus:border-brand-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                        >
                                        <button type="button" @click="removeSubItem(cIdx, pIdx, sIdx)" class="text-gray-400 hover:text-error-600 px-1" title="Hapus poin">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <div class="sticky bottom-4 z-10 flex items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white/95 p-4 shadow-lg backdrop-blur dark:border-gray-800 dark:bg-gray-900/95">
            <a href="{{ route('mous.show', $mou) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">
                Batal
            </a>
            <button type="submit" class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-theme-xs hover:bg-brand-600">
                Simpan Pasal &amp; Ayat
            </button>
        </div>
    </form>
</div>
@endsection
