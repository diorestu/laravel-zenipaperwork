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

it('validates fixed resolution for custom PDF header and footer images and renders MoU PDF', function () {
    Storage::fake('public');
    $user = mouTestUser();
    $client = Client::factory()->for($user->company)->create();

    // Reject wrong resolution
    $this->actingAs($user)
        ->put(route('settings.company.update'), [
            'name' => $user->company->name,
            'pdf_header' => UploadedFile::fake()->image('bad-header.png', 800, 100),
            'pdf_footer' => UploadedFile::fake()->image('bad-footer.png', 800, 100),
        ])
        ->assertSessionHasErrors(['pdf_header', 'pdf_footer']);

    // Accept exact required resolution (1200x200 and 1200x120)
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
