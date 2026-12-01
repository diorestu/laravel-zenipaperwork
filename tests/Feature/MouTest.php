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
