<?php

use App\Models\BankAccount;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Mou;
use App\Models\Quotation;
use App\Models\User;
use App\Support\IndonesianFormatter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function mouTestUser(string $role = 'owner'): User
{
    $company = Company::factory()->create([
        'name' => 'PT Solusi Usaha Adijaya',
        'pic_name' => 'Adi Putra Rizkillah',
        'tax_number' => '2409240116649',
        'address' => 'Greenwich Business Park blok B1, Tangerang',
    ]);

    return User::factory()->create([
        'company_id' => $company->id,
        'role' => $role,
    ]);
}

it('displays MoU menu in sidebar and renders MoU index page with sent quotations', function () {
    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create(['name' => 'Budi Santoso', 'company_name' => 'PT Maju Jaya']);

    $sentQuotation = Quotation::factory()->for($user->company)->for($client)->create([
        'number' => 'QUO-SENT-001',
        'status' => 'sent',
        'total' => 24000000,
    ]);

    $draftQuotation = Quotation::factory()->for($user->company)->for($client)->create([
        'number' => 'QUO-DRAFT-001',
        'status' => 'draft',
        'total' => 5000000,
    ]);

    $this->actingAs($user)
        ->get(route('mous.index', ['modal' => 'create', 'quotation_id' => $sentQuotation->id]))
        ->assertOk()
        ->assertSee('MoU / Perjanjian')
        ->assertSee('/mous')
        ->assertSee('QUO-SENT-001')
        ->assertDontSee('QUO-DRAFT-001');
});

it('rejects draft quotations when generating an MoU and creates MoU from sent quotation', function () {
    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create(['name' => 'Siti Aminah', 'company_name' => 'PT Berkah Abadi']);
    $bank = BankAccount::factory()->for($user->company)->create([
        'bank_name' => 'Bank BCA',
        'account_name' => 'PT SOLUSI USAHA ADIJAYA',
        'account_number' => '0842730366',
        'is_active' => true,
    ]);

    $draftQuotation = Quotation::factory()->for($user->company)->for($client)->create(['status' => 'draft']);
    $sentQuotation = Quotation::factory()->for($user->company)->for($client)->create([
        'number' => 'QUO/2026/12/0001',
        'status' => 'sent',
        'total' => 24000000,
    ]);
    $sentQuotation->items()->create([
        'description' => 'Laporan Keuangan dan Perpajakan Rutin Bulanan',
        'quantity' => 1,
        'unit_price' => 24000000,
        'line_total' => 24000000,
    ]);

    $basePayload = [
        'client_id' => $client->id,
        'bank_account_id' => $bank->id,
        'title' => 'Kerjasama Penyedia Jasa Laporan Keuangan & Perpajakan',
        'signing_location' => 'Tangerang',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Adi Putra Rizkillah',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => 'PT Solusi Usaha Adijaya',
        'second_party_name' => 'Siti Aminah',
        'second_party_position' => 'Direktur',
        'second_party_company' => 'PT Berkah Abadi',
        'contract_value' => 24000000,
        'billing_cycle' => 'monthly',
        'billing_amount' => 2000000,
        'payment_due_days' => 7,
        'start_date' => '2026-12-01',
        'end_date' => '2027-11-30',
        'auto_generate_invoice' => true,
    ];

    $this->actingAs($user)
        ->post(route('mous.store'), $basePayload + ['quotation_id' => $draftQuotation->id])
        ->assertSessionHasErrors('quotation_id');

    $response = $this->actingAs($user)
        ->post(route('mous.store'), $basePayload + ['quotation_id' => $sentQuotation->id]);

    $mou = Mou::first();
    expect($mou)->not->toBeNull();
    $response->assertRedirect(route('mous.show', $mou));
    expect($mou->number)->toStartWith('MOU/');
    expect($mou->quotation_id)->toBe($sentQuotation->id);
    expect($mou->scope_items)->toBe(['Laporan Keuangan dan Perpajakan Rutin Bulanan']);
    expect($mou->status)->toBe('draft');
    expect(Invoice::where('mou_id', $mou->id)->count())->toBe(0);
});

it('generates invoices automatically for approved MoU periods when period arrives', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0));

    $user = mouTestUser();
    $user->company->update([
        'active_plan' => 'business',
        'subscription_ends_at' => Carbon::create(2028, 1, 1),
    ]);
    $client = Client::factory()->for($user->company)->create(['company_name' => 'PT Klien Hebat']);
    $sentQuotation = Quotation::factory()->for($user->company)->for($client)->create([
        'status' => 'sent',
        'total' => 12000000,
    ]);

    $this->actingAs($user)->post(route('mous.store'), [
        'quotation_id' => $sentQuotation->id,
        'client_id' => $client->id,
        'number' => 'MOU/001/TEST/XII/2026',
        'title' => 'Kerjasama Jasa Akuntansi Bulanan',
        'signing_location' => 'Tangerang',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Adi Putra Rizkillah',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => 'PT Solusi Usaha Adijaya',
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => 'PT Klien Hebat',
        'contract_value' => 12000000,
        'billing_cycle' => 'monthly',
        'billing_amount' => 1000000,
        'payment_due_days' => 7,
        'start_date' => '2026-12-01',
        'end_date' => '2027-11-30',
        'auto_generate_invoice' => true,
        'scope_items' => ['Laporan Keuangan Bulanan', 'Laporan PPh & PPN'],
    ]);

    $mou = Mou::firstOrFail();

    // Approve MoU on 2026-12-01 -> Period 1 invoice should immediately appear
    $this->actingAs($user)
        ->patch(route('mous.status', $mou), ['status' => 'approved'])
        ->assertRedirect(route('mous.show', $mou));

    $mou->refresh();
    expect($mou->status)->toBe('approved');
    expect($mou->approved_at)->not->toBeNull();
    expect($mou->next_invoice_date->toDateString())->toBe('2027-01-01');

    $invoices = Invoice::where('mou_id', $mou->id)->orderBy('mou_period_number')->get();
    expect($invoices)->toHaveCount(1);
    expect($invoices[0]->mou_period_number)->toBe(1);
    expect($invoices[0]->issue_date->toDateString())->toBe('2026-12-01');
    expect($invoices[0]->due_date->toDateString())->toBe('2026-12-08');
    expect((float) $invoices[0]->total)->toBe(1000000.0);
    expect($invoices[0]->status)->toBe('sent');

    // Advance clock to 2027-01-01 -> Period 2 should appear via command or visiting invoices index
    Carbon::setTestNow(Carbon::create(2027, 1, 1, 9, 0, 0));

    $this->artisan('mous:generate-invoices')->assertExitCode(0);

    $invoicesAfterJan = Invoice::where('mou_id', $mou->id)->orderBy('mou_period_number')->get();
    expect($invoicesAfterJan)->toHaveCount(2);
    expect($invoicesAfterJan[1]->mou_period_number)->toBe(2);
    expect($invoicesAfterJan[1]->issue_date->toDateString())->toBe('2027-01-01');

    // Running again is idempotent (no duplicates)
    $this->actingAs($user)->get(route('invoices.index'))->assertOk();
    expect(Invoice::where('mou_id', $mou->id)->count())->toBe(2);

    // Invoices index datatable and Mou datatable show the generated invoice & MoU
    $this->actingAs($user)
        ->getJson(route('mous.index', ['datatable' => 1]))
        ->assertOk()
        ->assertJsonFragment(['recordsTotal' => 1]);

    // Manual trigger for Period 3 works cleanly
    $this->actingAs($user)
        ->post(route('mous.generate-invoice', $mou), ['period_number' => 3])
        ->assertRedirect(route('mous.show', $mou));
    expect(Invoice::where('mou_id', $mou->id)->count())->toBe(3);

    Carbon::setTestNow();
});

it('downloads MoU PDF and enforces company isolation', function () {
    $user = mouTestUser();
    $otherUser = mouTestUser();
    $client = Client::factory()->for($user->company)->create();

    $mou = Mou::create([
        'company_id' => $user->company_id,
        'client_id' => $client->id,
        'number' => 'MOU/0219PKS/KONSULIN/XI/2026',
        'title' => 'Kerjasama Penyedia Jasa Laporan Keuangan & Perpajakan',
        'signing_location' => 'Tangerang',
        'signing_date' => '2026-11-24',
        'first_party_name' => 'Adi Putra Rizkillah',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => 'PT Solusi Usaha Adijaya',
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => $client->company_name ?: $client->name,
        'contract_value' => 24000000,
        'billing_cycle' => 'monthly',
        'billing_amount' => 2000000,
        'start_date' => '2026-12-01',
        'end_date' => '2027-11-30',
        'scope_items' => ['Laporan Keuangan Bulanan'],
        'status' => 'draft',
    ]);

    $pdfResponse = $this->actingAs($user)->get(route('mous.pdf', $mou));
    $pdfResponse->assertOk();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');

    $this->actingAs($otherUser)->get(route('mous.show', $mou))->assertForbidden();
    $this->actingAs($otherUser)->get(route('mous.pdf', $mou))->assertForbidden();
});

it('formats Indonesian terbilang numbers and agreement dates accurately', function () {
    expect(IndonesianFormatter::terbilangRupiah(24000000))->toBe('Dua Puluh Empat Juta Rupiah');
    expect(IndonesianFormatter::terbilangRupiah(100000000))->toBe('Seratus Juta Rupiah');
    expect(IndonesianFormatter::tanggalPerjanjian(Carbon::create(2026, 11, 24)))
        ->toBe('Selasa tanggal 24 (Dua Puluh Empat) bulan November tahun 2026 (Dua Ribu Dua Puluh Enam)');
});

it('force-resizes mismatched custom PDF header and footer images and renders MoU PDF', function () {
    Storage::fake('public');
    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create();

    // Upload mismatched dimensions: force-resize to exact required resolution
    $this->actingAs($user)
        ->put(route('settings.company.update'), [
            'name' => $user->company->name,
            'pdf_header' => UploadedFile::fake()->image('small-header.png', 800, 100),
            'pdf_footer' => UploadedFile::fake()->image('large-footer.jpg', 1600, 300),
        ])
        ->assertRedirect(route('settings.company'))
        ->assertSessionHasNoErrors();

    $user->company->refresh();
    expect($user->company->pdf_header_path)->not->toBeNull();
    expect($user->company->pdf_footer_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->company->pdf_header_path);
    Storage::disk('public')->assertExists($user->company->pdf_footer_path);

    $resizedHeaderInfo = getimagesizefromstring(Storage::disk('public')->get($user->company->pdf_header_path));
    $resizedFooterInfo = getimagesizefromstring(Storage::disk('public')->get($user->company->pdf_footer_path));
    expect($resizedHeaderInfo[0])->toBe(Company::PDF_HEADER_WIDTH)
        ->and($resizedHeaderInfo[1])->toBe(Company::PDF_HEADER_HEIGHT)
        ->and($resizedFooterInfo[0])->toBe(Company::PDF_FOOTER_WIDTH)
        ->and($resizedFooterInfo[1])->toBe(Company::PDF_FOOTER_HEIGHT);

    // Upload exact required resolution (1200x200 and 1200x120)
    $this->actingAs($user)
        ->put(route('settings.company.update'), [
            'name' => $user->company->name,
            'pdf_header' => UploadedFile::fake()->image('header.png', Company::PDF_HEADER_WIDTH, Company::PDF_HEADER_HEIGHT),
            'pdf_footer' => UploadedFile::fake()->image('footer.png', Company::PDF_FOOTER_WIDTH, Company::PDF_FOOTER_HEIGHT),
        ])
        ->assertRedirect(route('settings.company'));

    $user->company->refresh();
    expect($user->company->pdf_header_path)->not->toBeNull();
    expect($user->company->pdf_footer_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->company->pdf_header_path);
    Storage::disk('public')->assertExists($user->company->pdf_footer_path);

    $mou = Mou::create([
        'company_id' => $user->company_id,
        'client_id' => $client->id,
        'number' => 'MOU/CUSTOM-HF/001',
        'title' => 'Kerjasama Jasa Konsultansi',
        'signing_location' => 'Tangerang',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Adi Putra Rizkillah',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => $user->company->name,
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => $client->company_name ?: $client->name,
        'contract_value' => 12000000,
        'billing_cycle' => 'monthly',
        'billing_amount' => 1000000,
        'start_date' => '2026-12-01',
        'end_date' => '2027-11-30',
        'scope_items' => ['Laporan Keuangan Bulanan'],
        'status' => 'draft',
    ]);

    $this->actingAs($user)->get(route('mous.show', $mou))
        ->assertOk()
        ->assertSee($user->company->pdf_header_path)
        ->assertSee($user->company->pdf_footer_path);

    $pdfResponse = $this->actingAs($user)->get(route('mous.pdf', $mou));
    $pdfResponse->assertOk();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');

    // Remove custom header and footer
    $oldHeader = $user->company->pdf_header_path;
    $oldFooter = $user->company->pdf_footer_path;
    $this->actingAs($user)
        ->put(route('settings.company.update'), [
            'name' => $user->company->name,
            'remove_pdf_header' => 1,
            'remove_pdf_footer' => 1,
        ])
        ->assertRedirect(route('settings.company'));

    $user->company->refresh();
    expect($user->company->pdf_header_path)->toBeNull();
    expect($user->company->pdf_footer_path)->toBeNull();
    Storage::disk('public')->assertMissing($oldHeader);
    Storage::disk('public')->assertMissing($oldFooter);
});

it('supports custom invoice count, custom nominal, and custom expired date per period on MoU', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0));

    $user = mouTestUser();
    $user->company->update([
        'active_plan' => 'business',
        'subscription_ends_at' => Carbon::create(2028, 1, 1),
    ]);
    $client = Client::factory()->for($user->company)->create(['company_name' => 'PT Termin Custom']);
    $sentQuotation = Quotation::factory()->for($user->company)->for($client)->create([
        'status' => 'sent',
        'total' => 24000000,
    ]);

    // Reject due_date earlier than issue_date
    $this->actingAs($user)
        ->post(route('mous.store'), [
            'quotation_id' => $sentQuotation->id,
            'client_id' => $client->id,
            'title' => 'Kerjasama Termin Custom',
            'signing_date' => '2026-12-01',
            'first_party_name' => 'Adi Putra',
            'first_party_position' => 'Direktur Utama',
            'first_party_company' => $user->company->name,
            'second_party_name' => $client->name,
            'second_party_position' => 'Direktur',
            'second_party_company' => 'PT Termin Custom',
            'contract_value' => 24000000,
            'billing_cycle' => 'custom',
            'start_date' => '2026-12-01',
            'end_date' => '2027-06-30',
            'payment_schedules' => [
                ['label' => 'Termin 1 (DP)', 'issue_date' => '2026-12-10', 'due_date' => '2026-12-05', 'amount' => 10000000],
            ],
        ])
        ->assertSessionHasErrors('payment_schedules.0.due_date');

    // Store valid 3-period custom schedule with different nominals & expired dates
    $this->actingAs($user)
        ->post(route('mous.store'), [
            'quotation_id' => $sentQuotation->id,
            'client_id' => $client->id,
            'title' => 'Kerjasama Termin Custom',
            'signing_date' => '2026-12-01',
            'first_party_name' => 'Adi Putra',
            'first_party_position' => 'Direktur Utama',
            'first_party_company' => $user->company->name,
            'second_party_name' => $client->name,
            'second_party_position' => 'Direktur',
            'second_party_company' => 'PT Termin Custom',
            'contract_value' => 24000000,
            'billing_cycle' => 'custom',
            'start_date' => '2026-12-01',
            'end_date' => '2027-06-30',
            'auto_generate_invoice' => true,
            'payment_schedules' => [
                ['label' => 'Termin 1 (DP)', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15', 'amount' => 10000000],
                ['label' => 'Termin 2 (Progress)', 'issue_date' => '2027-02-01', 'due_date' => '2027-02-20', 'amount' => 8000000],
                ['label' => 'Termin 3 (Pelunasan)', 'issue_date' => '2027-05-01', 'due_date' => '2027-05-31', 'amount' => 6000000],
            ],
        ])
        ->assertRedirect();

    $mou = Mou::firstOrFail();
    expect($mou->paymentSchedules)->toHaveCount(3);

    // Approve MoU -> Period 1 (2026-12-01) auto-generates with custom nominal 10jt & custom expired date 2026-12-15
    $this->actingAs($user)->patch(route('mous.status', $mou), ['status' => 'approved'])->assertRedirect();

    $inv1 = Invoice::where('mou_id', $mou->id)->where('mou_period_number', 1)->firstOrFail();
    expect((float) $inv1->total)->toBe(10000000.0);
    expect($inv1->issue_date->toDateString())->toBe('2026-12-01');
    expect($inv1->due_date->toDateString())->toBe('2026-12-15');
    expect($mou->refresh()->next_invoice_date->toDateString())->toBe('2027-02-01');

    // Move clock to 2027-02-01 -> Period 2 auto-generates with custom nominal 8jt & custom expired date 2027-02-20
    Carbon::setTestNow(Carbon::create(2027, 2, 1, 9, 0, 0));
    $this->artisan('mous:generate-invoices')->assertExitCode(0);

    $inv2 = Invoice::where('mou_id', $mou->id)->where('mou_period_number', 2)->firstOrFail();
    expect((float) $inv2->total)->toBe(8000000.0);
    expect($inv2->issue_date->toDateString())->toBe('2027-02-01');
    expect($inv2->due_date->toDateString())->toBe('2027-02-20');
    expect($mou->refresh()->next_invoice_date->toDateString())->toBe('2027-05-01');

    // Manual trigger Period 3 -> 6jt & expired 2027-05-31
    $this->actingAs($user)
        ->post(route('mous.generate-invoice', $mou), ['period_number' => 3])
        ->assertRedirect();

    $inv3 = Invoice::where('mou_id', $mou->id)->where('mou_period_number', 3)->firstOrFail();
    expect((float) $inv3->total)->toBe(6000000.0);
    expect($inv3->issue_date->toDateString())->toBe('2027-05-01');
    expect($inv3->due_date->toDateString())->toBe('2027-05-31');
    expect($mou->refresh()->next_invoice_date)->toBeNull();

    Carbon::setTestNow();
});

it('allows deleting single and bulk MoUs and enforces company isolation', function () {
    $user = mouTestUser();
    $otherUser = mouTestUser();
    $client = Client::factory()->for($user->company)->create();

    $mou1 = Mou::create([
        'company_id' => $user->company_id,
        'client_id' => $client->id,
        'number' => 'MOU/DEL/001',
        'title' => 'MoU Hapus Satu',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Adi Putra',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => $user->company->name,
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => $client->company_name ?: $client->name,
        'contract_value' => 1000000,
        'billing_cycle' => 'one_time',
        'billing_amount' => 1000000,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'status' => 'draft',
    ]);

    $mou2 = Mou::create([
        'company_id' => $user->company_id,
        'client_id' => $client->id,
        'number' => 'MOU/DEL/002',
        'title' => 'MoU Hapus Massal',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Adi Putra',
        'first_party_position' => 'Direktur Utama',
        'first_party_company' => $user->company->name,
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => $client->company_name ?: $client->name,
        'contract_value' => 1000000,
        'billing_cycle' => 'one_time',
        'billing_amount' => 1000000,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'status' => 'draft',
    ]);

    $this->actingAs($user)->get(route('mous.show', $mou1))
        ->assertOk()
        ->assertSee('Hapus MoU');

    $this->actingAs($user)->getJson(route('mous.index', ['datatable' => 1]))
        ->assertOk()
        ->assertSee('Hapus MoU')
        ->assertSee('mous-bulk-delete-form');

    $this->actingAs($otherUser)
        ->delete(route('mous.destroy', $mou1))
        ->assertForbidden();

    $this->actingAs($user)
        ->delete(route('mous.destroy', $mou1))
        ->assertRedirect(route('mous.index'));

    expect(Mou::find($mou1->id))->toBeNull();
    expect(Mou::withTrashed()->find($mou1->id))->not->toBeNull();

    $this->actingAs($user)
        ->post(route('mous.bulk-delete'), ['ids' => [$mou2->id]])
        ->assertRedirect();

    expect(Mou::find($mou2->id))->toBeNull();
    expect(Mou::withTrashed()->find($mou2->id))->not->toBeNull();
});

it('supports English language option for quotation, invoice, and MoU including PDFs', function () {
    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create(['company_name' => 'Global Tech Ltd']);

    // 1. Create English Quotation
    $this->actingAs($user)->post(route('quotations.store'), [
        'client_id' => $client->id,
        'number' => 'QUO-EN-001',
        'issue_date' => '2026-12-01',
        'valid_until' => '2026-12-15',
        'status' => 'sent',
        'language' => 'en',
        'items' => [
            ['description' => 'Tax Advisory Service', 'quantity' => 1, 'unit_price' => 10000000],
        ],
    ])->assertRedirect();

    $quotation = Quotation::where('number', 'QUO-EN-001')->firstOrFail();
    expect($quotation->language)->toBe('en');

    $this->actingAs($user)->get(route('quotations.show', $quotation))
        ->assertOk()
        ->assertSee('QUOTATION')
        ->assertSee('Prepared For')
        ->assertSee('Valid Until:');

    $this->actingAs($user)->get(route('quotations.pdf', $quotation))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // 2. Create English Invoice directly
    $this->actingAs($user)->post(route('invoices.store'), [
        'client_id' => $client->id,
        'number' => 'INV-EN-001',
        'issue_date' => '2026-12-01',
        'due_date' => '2026-12-10',
        'status' => 'sent',
        'language' => 'en',
        'items' => [
            ['description' => 'Consulting Fee', 'quantity' => 1, 'unit_price' => 5000000],
        ],
    ])->assertRedirect();

    $invoice = Invoice::where('number', 'INV-EN-001')->firstOrFail();
    expect($invoice->language)->toBe('en');

    $this->actingAs($user)->get(route('invoices.show', $invoice))
        ->assertOk()
        ->assertSee('Billed To')
        ->assertSee('Due Date:')
        ->assertSee('Price')
        ->assertSee('Sent');

    $this->get(route('public.invoices.show', $invoice->public_token))
        ->assertOk()
        ->assertSee('Unpaid Invoice')
        ->assertSee('Pay Now');

    $this->actingAs($user)->get(route('invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // 3. Create English MoU from English Quotation & approve -> generated invoice inherits 'en'
    $this->actingAs($user)->post(route('mous.store'), [
        'quotation_id' => $quotation->id,
        'client_id' => $client->id,
        'number' => 'MOU-EN-001',
        'title' => 'Financial & Tax Consulting Cooperation',
        'signing_location' => 'Jakarta',
        'signing_date' => '2026-12-01',
        'language' => 'en',
        'first_party_name' => 'Adi Putra',
        'first_party_position' => 'Managing Director',
        'first_party_company' => $user->company->name,
        'second_party_name' => $client->name,
        'second_party_position' => 'Director',
        'second_party_company' => 'Global Tech Ltd',
        'contract_value' => 10000000,
        'billing_cycle' => 'one_time',
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'payment_schedules' => [
            ['label' => 'Full Payment', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15', 'amount' => 10000000],
        ],
        'status' => 'approved',
    ])->assertRedirect();

    $mou = Mou::where('number', 'MOU-EN-001')->firstOrFail();
    expect($mou->language)->toBe('en');

    $this->actingAs($user)->get(route('mous.show', $mou))
        ->assertOk()
        ->assertSee('COOPERATION AGREEMENT')
        ->assertSee('FIRST PARTY')
        ->assertSee('ARTICLE 1');

    $this->actingAs($user)->get(route('mous.pdf', $mou))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $mouInvoice = Invoice::where('mou_id', $mou->id)->firstOrFail();
    expect($mouInvoice->language)->toBe('en');
    expect($mouInvoice->notes)->toContain('Cooperation Agreement (MoU)');

    expect(IndonesianFormatter::englishRupiahWords(24000000))->toBe('Twenty-Four Million Rupiah');
    expect(IndonesianFormatter::englishAgreementDate(Carbon::create(2026, 11, 24)))->toBe('Tuesday, November 24, 2026');
});

it('allows editing and resetting MoU clauses and paragraphs after MoU creation', function () {
    $company = \App\Models\Company::factory()->create([
        'name' => 'PT Clause Tech',
        'email' => 'clause@tech.test',
    ]);
    $user = \App\Models\User::factory()->create([
        'company_id' => $company->id,
        'role' => 'owner',
    ]);
    $client = \App\Models\Client::factory()->for($company)->create([
        'name' => 'PT Klien Pasal',
        'email' => 'klien@pasal.test',
    ]);

    $otherCompany = \App\Models\Company::factory()->create([
        'name' => 'PT Lainnya',
        'email' => 'lain@tech.test',
    ]);
    $otherUser = \App\Models\User::factory()->create([
        'company_id' => $otherCompany->id,
        'role' => 'owner',
    ]);

    $mou = \App\Models\Mou::create([
        'company_id' => $company->id,
        'client_id' => $client->id,
        'number' => 'MOU/2026/CLAUSE-01',
        'title' => 'Perjanjian Kerja Sama Aplikasi Web',
        'signing_location' => 'Jakarta',
        'signing_date' => '2026-12-01',
        'first_party_name' => 'Budi Santoso',
        'first_party_company' => 'PT Clause Tech',
        'second_party_name' => 'Andi Wijaya',
        'second_party_company' => 'PT Klien Pasal',
        'start_date' => '2026-12-01',
        'end_date' => '2027-02-28',
        'contract_value' => 15000000,
        'billing_amount' => 5000000,
        'billing_cycle' => 'monthly',
        'status' => 'draft',
        'language' => 'id',
        'scope_items' => ['Pengembangan Aplikasi Web'],
    ]);

    expect($mou->clauses)->toBeNull();

    $this->actingAs($user)
        ->get(route('mous.show', $mou))
        ->assertOk()
        ->assertSee('Edit Pasal & Ayat')
        ->assertSee('MAKSUD DAN TUJUAN');

    $this->actingAs($user)
        ->get(route('mous.clauses.edit', $mou))
        ->assertOk()
        ->assertSee('MAKSUD DAN TUJUAN');

    $customClauses = [
        [
            'title' => 'RUANG LINGKUP KHUSUS',
            'paragraphs' => [
                [
                    'text' => 'Para Pihak menyepakati klausul kustom pasca-pembuatan MoU.',
                    'sub_items' => [
                        'Sub poin pertama hasil suntingan.',
                        'Sub poin kedua hasil suntingan.',
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($user)
        ->put(route('mous.clauses.update', $mou), [
            'clauses' => $customClauses,
        ])
        ->assertRedirect(route('mous.show', $mou));

    $mou->refresh();
    expect($mou->clauses)->toHaveCount(1)
        ->and($mou->clauses[0]['number'])->toBe(1)
        ->and($mou->clauses[0]['title'])->toBe('RUANG LINGKUP KHUSUS')
        ->and($mou->clauses[0]['paragraphs'])->toBe($customClauses[0]['paragraphs']);

    $this->actingAs($user)
        ->get(route('mous.show', $mou))
        ->assertOk()
        ->assertSee('RUANG LINGKUP KHUSUS')
        ->assertSee('Para Pihak menyepakati klausul kustom pasca-pembuatan MoU.')
        ->assertSee('Sub poin pertama hasil suntingan.');

    $pdfResponse = $this->actingAs($user)->get(route('mous.pdf', $mou));
    $pdfResponse->assertOk();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');

    // Cross-company authorization check
    $this->actingAs($otherUser)
        ->get(route('mous.clauses.edit', $mou))
        ->assertForbidden();
    $this->actingAs($otherUser)
        ->put(route('mous.clauses.update', $mou), ['clauses' => $customClauses])
        ->assertForbidden();
    $this->actingAs($otherUser)
        ->post(route('mous.clauses.reset', $mou))
        ->assertForbidden();

    // Reset back to default clauses
    $this->actingAs($user)
        ->post(route('mous.clauses.reset', $mou))
        ->assertRedirect(route('mous.clauses.edit', $mou));

    $mou->refresh();
    expect($mou->clauses)->toBeNull();

    $this->actingAs($user)
        ->get(route('mous.show', $mou))
        ->assertOk()
        ->assertSee('MAKSUD DAN TUJUAN')
        ->assertSee('PERJANJIAN KERJASAMA')
        ->assertSee('No: MOU/2026/CLAUSE-01');

    $html = view('pdf.mou', [
        'mou' => $mou->fresh(['company', 'client', 'quotation', 'bankAccount']),
    ])->render();

    expect($html)
        ->toContain('<div class="doc-heading-centered">')
        ->toContain('<h1 class="doc-title">PERJANJIAN KERJASAMA</h1>')
        ->toContain('<div class="doc-number">No: MOU/2026/CLAUSE-01</div>')
        ->toContain('page-break-before: always;')
        ->toContain('page-break-inside: avoid;')
        ->toContain('<div class="closing-page closing-page-compact">');

    $closingWrapperPos = strpos($html, '<div class="closing-page closing-page-compact">');
    $pasal15Pos = strpos($html, 'PASAL 15<br>PENUTUP');
    $pasal14Pos = strpos($html, 'PASAL 14<br>PENYELESAIAN SENGKETA');
    $signaturePos = strpos($html, '<div class="signature-block">');

    expect($closingWrapperPos)->not->toBeFalse()
        ->and($pasal14Pos)->not->toBeFalse()
        ->and($pasal15Pos)->not->toBeFalse()
        ->and($signaturePos)->not->toBeFalse()
        ->and($closingWrapperPos)->toBeGreaterThan($pasal14Pos)
        ->and($closingWrapperPos)->toBeLessThan($pasal15Pos)
        ->and($signaturePos)->toBeGreaterThan($pasal15Pos);

    $defaultPdfResponse = $this->actingAs($user)->get(route('mous.pdf', $mou));
    $defaultPdfResponse->assertOk();
    expect($defaultPdfResponse->headers->get('content-type'))->toContain('application/pdf');
});

it('customizes quotation and MoU numbering templates and auto-generates sequential numbers', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0));

    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create(['company_name' => 'PT Klien Nomor']);

    $this->actingAs($user)
        ->get(route('settings.company'))
        ->assertOk()
        ->assertSee('Quotation / Penawaran')
        ->assertSee('MoU / Perjanjian')
        ->assertSee('quotation_number_format', false)
        ->assertSee('mou_number_format', false);

    $this->actingAs($user)
        ->put(route('settings.company.update'), [
            'name' => $user->company->name,
            'invoice_number_prefix' => 'INV',
            'invoice_number_format' => '{PREFIX}/{YYYY}/{MM}/{NUMBER}',
            'invoice_number_padding' => 4,
            'invoice_next_number' => 1,
            'quotation_number_prefix' => 'PNW',
            'quotation_number_format' => '{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}',
            'quotation_number_padding' => 3,
            'quotation_next_number' => 7,
            'mou_number_prefix' => 'PKS',
            'mou_number_format' => '{PREFIX}-{YYYY}{MM}-{NUMBER}',
            'mou_number_padding' => 5,
            'mou_next_number' => 12,
        ])
        ->assertRedirect(route('settings.company'));

    // Auto-generate Quotation number from configured template
    $this->actingAs($user)->post(route('quotations.store'), [
        'client_id' => $client->id,
        'number' => '',
        'issue_date' => '2026-12-02',
        'status' => 'sent',
        'items' => [
            ['description' => 'Jasa Konsultasi', 'quantity' => 1, 'unit_price' => 5000000],
        ],
    ]);

    $quotation = Quotation::where('company_id', $user->company_id)->latest('id')->firstOrFail();
    expect($quotation->number)->toBe('PNW/XII/2026/007');
    expect($user->company->refresh()->quotation_next_number)->toBe(8);

    // Auto-generate MoU number from configured template
    $this->actingAs($user)->post(route('mous.store'), [
        'quotation_id' => $quotation->id,
        'client_id' => $client->id,
        'number' => '',
        'title' => 'Perjanjian Jasa Konsultasi',
        'signing_location' => 'Jakarta',
        'signing_date' => '2026-12-02',
        'first_party_name' => 'Budi Santoso',
        'first_party_position' => 'Direktur',
        'first_party_company' => $user->company->name,
        'second_party_name' => $client->name,
        'second_party_position' => 'Direktur',
        'second_party_company' => 'PT Klien Nomor',
        'contract_value' => 5000000,
        'billing_cycle' => 'one_time',
        'billing_amount' => 5000000,
        'start_date' => '2026-12-02',
        'end_date' => '2027-01-02',
    ]);

    $mou = Mou::where('company_id', $user->company_id)->latest('id')->firstOrFail();
    expect($mou->number)->toBe('PKS-202612-00012');
    expect($user->company->refresh()->mou_next_number)->toBe(13);

    Carbon::setTestNow();
});
