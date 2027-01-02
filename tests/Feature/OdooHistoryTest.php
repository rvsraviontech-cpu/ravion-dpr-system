<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\OdooEntry;
use App\Models\OdooImport;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountsService;
use App\Services\ProjectCostService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** All names and amounts here are made up. */
class OdooHistoryTest extends TestCase
{
    use CreatesSimpleTables;

    private const BILLS = ['Number', 'Partner', 'Journal', 'Invoice/Bill Date', 'Date', 'Reference', 'Tax Signed', 'Total in Currency Signed', 'Status In Payment'];

    private const PAYMENTS = ['Date', 'Number', 'Journal', 'Payment Method', 'Customer/Vendor', 'Amount Company Currency Signed', 'State'];

    private const JOURNAL = ['Date', 'Number', 'Partner', 'Reference', 'Journal', 'Total Signed', 'Status'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'client_name', 'status'], []],
            'vendors' => [['vendor_name', 'gst_number', 'pan_number'], ['credit_days']],
            'contractors' => [['contractor_name'], []],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'bill_number', 'received_date', 'status'], ['project_id', 'user_id', 'vendor_id', 'grand_total', 'tax_amount']],
            'material_received_charges' => [['name', 'paid_by'], ['material_received_id', 'paid_separately', 'amount']],
            'material_received_photos' => [['photo_type', 'file_path'], ['material_received_id']],
            'material_dispatches' => [['source_type', 'status', 'dispatch_date'], ['source_project_id', 'project_id']],
            'labours' => [['full_name', 'wage_basis'], ['current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
            'weekly_labour_payment_registers' => [['register_number', 'status', 'week_end_date', 'deleted_at'], []],
        ]);
        DB::table('roles')->insert([['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'Engineer']]);
        foreach (['2027_01_02_100000_create_accounts_tables', '2027_01_02_150000_create_contractor_work_tables', '2027_01_02_220000_create_vendor_releases',
            '2027_01_02_240000_send_every_expense_to_the_ceo', '2027_01_03_120000_create_odoo_history', '2027_01_03_140000_create_expense_types', '2027_01_03_160000_add_pay_by_and_sites_to_account_bills'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('projects')->insert([['project_name' => 'Lotus Villas', 'client_name' => 'Mr Anand Rao', 'status' => 'Active'], ['project_name' => 'Marigold Site', 'client_name' => null, 'status' => 'Active']]);
        DB::table('vendors')->insert(['vendor_name' => 'Sunrise Cement']);
        DB::table('contractors')->insert(['contractor_name' => 'Prakash Centering']);
        Storage::fake('local');
        $this->travelTo('2027-01-12 10:00:00');
        $this->actingAs($this->user('Accountant'));
    }

    public function test_every_entry_is_kept_once_and_counts_nowhere(): void
    {
        $this->addAll()->assertSessionHasNoErrors()->assertSessionHas('success');

        // Two different bills can have the same number in two journals. The identical journal row is left out.
        $this->assertSame(['bill' => 6, 'journal' => 2, 'payment' => 4, 'receipt' => 1, 'sale' => 1], OdooEntry::query()->selectRaw('kind, count(*) as n')->groupBy('kind')->orderBy('kind')->pluck('n', 'kind')->all());
        $this->assertEquals([5000, 700], OdooEntry::where('number', 'BILL/26-27/08/0001')->orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame(1, OdooImport::where('sheet', 'journal')->value('repeated'));

        // The journal gives a payment its text. A bill only in the journal is still a bill, and refunds are a minus.
        $payment = $this->entry('PBNK/26-27/0001');
        $this->assertSame(['BILL/26-27/08/0001', 'Posted', 'Paid'], [$payment->reference, $payment->journal_status, $payment->odoo_status]);
        $this->assertSame(['Customer/Vendor' => 'Sunrise  Cement', 'State' => 'Paid'], array_intersect_key($payment->sheets['payments'], ['Customer/Vendor' => 1, 'State' => 1]));
        $this->assertEquals(['bill', 900, null], [$this->entry('BILL/26-27/08/0009')->kind, $this->entry('BILL/26-27/08/0009')->amount, $this->entry('BILL/26-27/08/0009')->left]);
        $this->assertEquals(-200, $this->entry('RBILL/26-27/08/0001')->amount);
        $this->assertSame('Not needed', $this->entry('BILL/26-27/08/0004')->state);

        $this->assertSame(0, AccountBill::count());
        $this->assertTrue($this->cost()->isEmpty());

        // Adding the same sheets again adds nothing.
        $this->addAll();
        $this->assertSame(14, OdooEntry::count());
        $this->assertSame(0, (int) OdooImport::query()->latest('id')->take(3)->get()->sum('added'));

        $this->expectException(LogicException::class);
        OdooEntry::first()->delete();
    }

    public function test_payments_find_their_bill_and_repeats_are_only_marked(): void
    {
        $this->addAll();

        // By the number in the text and the name together: the other bill with this number is someone else's.
        $this->assertSame(['Paid a bill', 'Sunrise Cement'], [$this->entry('PBNK/26-27/0001')->state, $this->entry('PBNK/26-27/0001')->paidEntry->party]);

        $repeat = $this->entry('PBNK/26-27/0003');
        $this->assertSame(['To sort', 'PBNK/26-27/0002'], [$repeat->state, $repeat->looksLike->number]);
        $this->assertFalse($this->entry('PBNK/26-27/0002')->isPossibleRepeat());
        $this->get(route('accounts.odoo.show', $repeat))->assertOk()->assertSee('This may be a repeat')->assertDontSee('Still to be paid');
        $this->move($repeat, ['cost' => 'other', 'category' => 'Rent'])->assertSessionHasErrors('entries');

        $this->sort($repeat, 'not_a_repeat');
        $this->move($repeat, ['cost' => 'other', 'category' => 'Rent'], [[0, 3000]])->assertSessionHasNoErrors();
        $this->assertSame('Head Office', $repeat->bills()->sole()->place);
    }

    public function test_a_paid_bill_becomes_a_cost_without_anything_to_pay_or_approve(): void
    {
        $this->addAll();
        $entry = $this->entry('BILL/26-27/08/0001', 'Sunrise Cement');
        // The site is in the text with a spelling mistake, and the vendor has the same name.
        $this->get(route('accounts.odoo.show', $entry))->assertOk()
            ->assertViewHas('project', fn ($project): bool => $project->project_name === 'Lotus Villas')->assertViewHas('payee', 'vendor-1');

        $this->move($entry, ['cost' => 'materials', 'payee' => 'vendor-1'], [[1, 3000], [2, 1000]])->assertSessionHasErrors('entries');
        $this->move($entry, ['cost' => 'materials', 'payee' => 'vendor-1'], [[1, 3000], ['', 2000]])->assertSessionHasErrors('parts');
        $this->move($entry, ['cost' => 'materials', 'payee' => 'vendor-1'], [[1, 3000], [2, 2000]])->assertSessionHasNoErrors();

        $this->assertSame([['Paid', 'Not needed', 1], ['Paid', 'Not needed', 1]], AccountBill::all()->map(fn ($bill) => [$bill->state, $bill->approval, $bill->vendor_id])->all());
        $this->assertSame([0, 0], [AccountBill::query()->unpaid()->count(), AccountBill::query()->forCeo()->count()]);
        $this->assertEquals([1 => 3000, 2 => 2000], $this->cost()->mapWithKeys(fn ($row) => [$row['project_id'] => $row['amount']])->all());
        $this->get(route('accounts.bills.show', AccountBill::first()))->assertOk()->assertSee('Brought in from Odoo')->assertSee('was paid while Odoo was used');

        // Never twice, and only undone from Odoo History.
        $this->move($entry, ['cost' => 'materials'], [[1, 5000]])->assertSessionHasErrors('entries');
        $this->patch(route('accounts.bills.cancel', AccountBill::first()), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->get(route('accounts.bills.edit', AccountBill::first()))->assertStatus(422);

        $this->sort($entry, 'undo')->assertSessionHas('success');
        $this->assertSame('To sort', $entry->fresh()->state);
        $this->assertTrue($this->cost()->isEmpty());
        $this->move($entry, ['cost' => 'materials'], [[1, 5000]])->assertSessionHasNoErrors();
        $this->assertEquals(5000, $this->cost()->sum('amount'));
    }

    public function test_only_what_is_really_unpaid_comes_to_bills_to_pay(): void
    {
        $this->addAll();
        $part = $this->entry('BILL/26-27/08/0003');
        $this->move($part, ['cost' => 'contractor', 'payee' => 'contractor-1', 'left' => ''], [[2, 10000]])->assertSessionHasErrors('entries');
        $this->move($part, ['cost' => 'contractor', 'payee' => 'contractor-1', 'left' => 4000], [[1, 7500], [2, 2500]])->assertSessionHasNoErrors();

        $bills = AccountBill::orderBy('id')->get();
        $this->assertEquals([[3000, 'Waiting'], [1000, 'Waiting']], $bills->map(fn ($bill) => [$bill->balance, $bill->approval])->all());
        $this->assertEquals(4000, AccountBill::query()->toApprove()->get()->sum('to_release'));

        // Once it is paid here, it cannot be undone.
        $accounts = app(AccountsService::class);
        $accounts->approve($bills[0], User::first());
        $this->sort($part, 'undo')->assertSessionHasErrors('entries');
        $accounts->pay([$bills[0]->id => 3000], ['paid_on' => '2027-01-12', 'method' => 'Cash', 'money_account_id' => 1]);
        $this->sort($part, 'undo')->assertSessionHasErrors('entries');
        $this->assertSame('Moved', $part->fresh()->state);
    }

    public function test_several_are_moved_together_and_doubtful_ones_are_left(): void
    {
        $this->addAll();
        // A bill typed into the ERP that is also in Odoo.
        AccountBill::create(['kind' => 'Vendor bill', 'vendor_id' => 1, 'payee_name' => 'Sunrise Cement', 'bill_number' => 'S-9', 'amount' => 5000, 'bill_date' => '2026-08-03', 'due_date' => '2026-08-10']);
        $entries = OdooEntry::where('kind', 'bill')->where('state', 'To sort')->pluck('id')->all();

        $this->post(route('accounts.odoo.move-several'), ['entries' => $entries, 'cost' => 'materials', 'project' => '', 'payee' => 'each'])->assertSessionHasErrors('project');
        $this->post(route('accounts.odoo.move-several'), ['entries' => $entries, 'cost' => 'materials', 'project' => 'named', 'payee' => 'each'])->assertSessionHasNoErrors();

        // Only the bill that names one site, is clear and is not in the ERP yet.
        $this->assertSame(['BILL/26-27/08/0001'], AccountBill::whereNotNull('odoo_entry_id')->pluck('bill_number')->all());
        $this->assertSame([2, 'Corner Hardware'], [AccountBill::latest('id')->first()->project_id, AccountBill::latest('id')->first()->payee_name]);
        $message = session('success');
        foreach (['may already be in the ERP', 'not clear how much', 'no single site named'] as $why) {
            $this->assertStringContainsString($why, $message);
        }
    }

    public function test_pages_sheets_and_who_may_use_them(): void
    {
        $this->get(route('accounts.odoo.index'))->assertOk()->assertSee('Nothing here');
        $this->addAll();
        foreach (array_keys(OdooEntry::KINDS) as $kind) {
            $this->get(route('accounts.odoo.index', ['kind' => $kind, 'state' => 'all']))->assertOk()->assertSee('Odoo History');
            $this->get(route('accounts.odoo.show', OdooEntry::where('kind', $kind)->first()))->assertOk();
        }
        $this->assertSame(1, $this->get(route('accounts.odoo.index', ['state' => 'all', 'search' => '5,000']))['found']['count']);
        $this->get(route('accounts.odoo.export', ['state' => 'all']))->assertOk();

        // A sheet with the lines of entries is another list, and is refused as a whole.
        $this->add([$this->sheet(['Date', 'Number', 'Journal', 'Debit', 'Total'], [])])->assertSessionHasErrors('files');
        $this->add([UploadedFile::fake()->create('photo.jpg', 10)])->assertSessionHasErrors('files.0');

        $entry = $this->entry('BILL/26-27/08/0001', 'Sunrise Cement');
        $this->actingAs($this->user('CEO'))->get(route('accounts.odoo.show', $entry))->assertOk()->assertDontSee('Move into the ERP');
        $this->move($entry, ['cost' => 'materials'], [[1, 5000]])->assertForbidden();
        $this->actingAs($this->user('Engineer'))->get(route('accounts.odoo.index'))->assertForbidden();
    }

    public function test_in_testing_mode_a_deleted_bill_puts_the_entry_back_to_sort(): void
    {
        $this->testingMode();
        $this->addAll();
        $entry = $this->entry('BILL/26-27/08/0003');
        $this->move($entry, ['cost' => 'contractor', 'payee' => 'contractor-1', 'left' => 4000], [[1, 7500], [2, 2500]])->assertSessionHasNoErrors();
        $bills = AccountBill::orderBy('id')->get();
        $accounts = app(AccountsService::class);
        $accounts->approve($bills[0], User::first());
        $accounts->pay([$bills[0]->id => 3000], ['paid_on' => '2027-01-12', 'method' => 'Cash', 'money_account_id' => 1]);

        $this->get(route('accounts.bills.show', $bills[1]))->assertOk()->assertSee('testing-delete');
        $this->delete(route('accounts.bills.destroy', $bills[1]))->assertSessionHas('success', "{$bills[1]->number} and 1 more bill made with it are deleted.");
        $this->assertSame(['To sort', 0], [$entry->fresh()->state, AccountBill::count()]);
        $this->move($entry, ['cost' => 'contractor', 'payee' => 'contractor-1', 'left' => 4000], [[2, 10000]])->assertSessionHasNoErrors();
    }

    private function testingMode(): void
    {
        config(['accounts.testing_mode' => true]);
        $this->createSimpleTables(['departments' => [['name'], []], 'employee_designations' => [['name'], []]]);
        (require database_path('migrations/2027_01_03_200000_create_hr_tables.php'))->up();
    }

    private function addAll(): TestResponse
    {
        $bills = $this->sheet(self::BILLS, [
            ['BILL/26-27/08/0001', 'Sunrise Cement', 'Purchases', '2026-08-01', '2026-08-05', 'Cement for lotos site', -500, -5000, 'Paid'],
            ['BILL/26-27/08/0001', 'Corner Hardware', 'Office Expenses', '2026-08-02', '2026-08-05', 'Nails for Marigold', 0, -700, 'Paid'],
            ['BILL/26-27/08/0003', 'Prakash Centering', 'Purchases', '2026-08-03', '2026-08-05', 'Slab for lotus and marigold', 0, -10000, 'Partially Paid'],
            ['BILL/26-27/08/0004', 'Corner Hardware', 'Purchases', '2026-08-03', '2026-08-05', 'Wrong', 0, -50, 'Cancelled'],
            ['RBILL/26-27/08/0001', 'Corner Hardware', 'Purchases', '2026-08-04', '2026-08-05', 'Returned', 0, 200, 'Paid'],
            ['INV/26-27/0001', 'Mr Anand Rao', 'Sales', '2026-08-04', '2026-08-05', 'Stage 1', 0, 50000, 'Paid'],
        ]);
        $payments = $this->sheet(self::PAYMENTS, [
            ['2026-08-06', 'PBNK/26-27/0001', 'Bank', 'Manual', 'Sunrise  Cement', -5000, 'Paid'],
            ['2026-08-07', 'PBNK/26-27/0002', 'Bank', 'Manual', 'Shop owner', -3000, 'Paid'],
            ['2026-08-09', 'PBNK/26-27/0003', 'Bank', 'Manual', 'Shop owner', -3000, 'Paid'],
            ['2026-08-09', null, 'Cash', 'Manual', 'Driver', -300, 'Draft'],
            ['2026-08-10', 'PBNK/26-27/0005', 'Bank', 'Manual', 'Mr Anand Rao', 50000, 'Paid'],
        ]);
        $wages = ['2026-08-08', 'Helper', null, 'Helper', 'Salary', 1500, 'Draft'];
        $journal = $this->sheet(self::JOURNAL, [
            ['2026-08-06', 'PBNK/26-27/0001', 'Sunrise  Cement', 'BILL/26-27/08/0001', 'Bank', 5000, 'Posted'],
            ['2026-08-07', 'PBNK/26-27/0002', 'Shop owner', 'Rent August', 'Bank', 3000, 'Posted'],
            ['2026-08-09', 'PBNK/26-27/0003', 'Shop owner', 'Rent', 'Bank', 3000, 'Draft'],
            ['2026-08-05', 'BILL/26-27/08/0009', 'Corner Hardware', 'Only in the journal', 'Purchases', -900, 'Posted'],
            $wages, $wages,
            ['2026-08-08', 'Helper', null, 'Another helper', 'Misc', 1500, 'Posted'],
        ]);

        return $this->add([$journal, $payments, $bills]);
    }

    private function add(array $files): TestResponse
    {
        return $this->post(route('accounts.odoo.import'), ['files' => $files]);
    }

    private function sheet(array $headings, array $rows): UploadedFile
    {
        $dates = array_keys(array_filter($headings, fn (string $heading): bool => str_contains($heading, 'Date')));
        $rows = array_map(fn (array $row): array => array_replace($row, array_map(fn (int $at) => Date::stringToExcel($row[$at]), array_combine($dates, $dates))), $rows);
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([$headings, ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'odoo').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'sheet.xlsx', null, null, true);
    }

    private function entry(string $number, ?string $party = null): OdooEntry
    {
        return OdooEntry::where('number', $number)->when($party, fn ($query) => $query->where('party', $party))->sole();
    }

    private function move(OdooEntry $entry, array $choices, array $parts = [[1, 3000]]): TestResponse
    {
        return $this->post(route('accounts.odoo.move', $entry), $choices + [
            'payee' => 'name', 'date' => $entry->cost_date->format('Y-m-d'), 'left' => $entry->left,
            'parts' => array_map(fn (array $part): array => ['project_id' => $part[0], 'amount' => $part[1]], $parts),
        ]);
    }

    private function sort(OdooEntry $entry, string $action): TestResponse
    {
        return $this->patch(route('accounts.odoo.sort'), ['entries' => [$entry->id], 'action' => $action]);
    }

    private function cost()
    {
        return app(ProjectCostService::class)->entries('2026-01-01', '2027-01-12');
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => $role.'@example.test', 'password' => 'x', 'role_id' => Role::where('name', $role)->value('id'), 'account_status' => 'Active', 'must_change_password' => 0]);
    }
}
