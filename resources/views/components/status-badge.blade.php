@props(['status', 'lang' => 'id'])
@php
    $classes = [
        'paid' => 'bg-success-50 text-success-700 border-success-200',
        'partial' => 'bg-warning-50 text-warning-700 border-warning-200',
        'approved' => 'bg-success-50 text-success-700 border-success-200',
        'rejected' => 'bg-error-50 text-error-700 border-error-200',
        'pending' => 'bg-warning-50 text-warning-700 border-warning-200',
        'confirmed' => 'bg-success-50 text-success-700 border-success-200',
        'stopped' => 'bg-gray-100 text-gray-600 border-gray-200',
        'overdue' => 'bg-error-50 text-error-700 border-error-200',
        'void' => 'bg-gray-100 text-gray-500 border-gray-200',
        'draft' => 'bg-gray-50 text-gray-600 border-gray-200',
        'sent' => 'bg-brand-50 text-brand-700 border-brand-200',
        'applied' => 'bg-brand-50 text-brand-700 border-brand-200',
        'converted' => 'bg-success-50 text-success-700 border-success-200',
        'completed' => 'bg-success-50 text-success-700 border-success-200',
        'cancelled' => 'bg-gray-100 text-gray-500 border-gray-200',
    ][$status] ?? 'bg-gray-50 text-gray-700 border-gray-200';

    $labelsId = [
        'paid' => 'Lunas',
        'partial' => 'Sebagian',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'pending' => 'Menunggu',
        'confirmed' => 'Aktif',
        'stopped' => 'Dihentikan',
        'overdue' => 'Jatuh Tempo',
        'void' => 'Batal',
        'draft' => 'Draft',
        'sent' => 'Terkirim',
        'applied' => 'Diterapkan',
        'converted' => 'Dikonversi',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
    ];

    $labelsEn = [
        'paid' => 'Paid',
        'partial' => 'Partial',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'pending' => 'Pending',
        'confirmed' => 'Active',
        'stopped' => 'Stopped',
        'overdue' => 'Overdue',
        'void' => 'Void',
        'draft' => 'Draft',
        'sent' => 'Sent',
        'applied' => 'Applied',
        'converted' => 'Converted',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];

    $labels = $lang === 'en' ? $labelsEn : $labelsId;
@endphp
<span class="inline-flex rounded-full border px-2 py-1 text-xs font-medium {{ $classes }}">{{ $labels[$status] ?? str($status)->headline() }}</span>
