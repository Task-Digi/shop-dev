<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OrderImportFile;
use App\Models\OrderImportOrder;
use App\Models\Product;
use App\Models\SaleData;
use App\Models\SalesList;
use App\Models\User;
use App\Services\OrderImport\OrderDocumentReader;
use App\Services\OrderImport\OrderImportService;
use App\Services\OrderImport\OrderMailbox;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderImportTest extends TestCase
{
    private const FILENAME = 'Scan Fargerike MAJORSTUEN-1.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 08:00:00');
        Storage::fake('local');

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_id')->unique();
            $table->string('customer_name');
            $table->integer('crm_exists')->default(0);
            $table->string('crm_link')->nullable();
            $table->string('crm_id')->nullable();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('product_id');
            $table->string('product_name')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('retail', 14, 2)->nullable();
            $table->string('ean_code')->nullable();
        });
        Schema::create('sales_lists', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            foreach (['location', 'type', 'payment', 'customerid', 'orderid', 'productid', 'count'] as $column) {
                $table->string($column);
            }
            $table->string('original_orderid')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_data', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            foreach (['location', 'type', 'payment', 'customer_id', 'customer_name', 'crm_link', 'crm_id', 'orderid', 'original_orderid', 'product_id', 'product_name'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('crm_exists')->default(0);
            $table->integer('count');
            $table->decimal('price', 14, 4)->nullable();
            $table->decimal('retail', 14, 2)->nullable();
            $table->unsignedBigInteger('sales_list_id')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_15_000000_create_order_import_tables.php'))->up();

        foreach ([
            ['264971', 'LADY 03 SUPREME FINISH A 2,7L', null],
            ['286672', 'JOTUN PRIMA WALL 05 A 9L', null],
            ['476754', 'ARDEX A828 VEGGSPARKEL', null],
            ['264970', 'LADY 15 SUPREME FIN HVIT 0,68 LTR', '7029350207573'],
        ] as [$id, $name, $ean]) {
            Product::create(['product_id' => $id, 'product_name' => $name, 'price' => 100, 'retail' => 200, 'ean_code' => $ean]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_delivery_note_adds_up_repeated_lines(): void
    {
        $this->existingCustomers();
        $this->receive([$this->document()]);

        $order = OrderImportOrder::sole();
        $this->assertSame([], $order->issues);
        $this->assertSame('ready', $order->status);
        $this->assertSame(0, SaleData::count(), 'Trial mode must not write anything.');

        $this->assertSame(['imported' => 1, 'failed' => 0], $this->service()->importReady());

        $this->assertEquals(['264971' => 3, '286672' => 1], SaleData::pluck('count', 'product_id')->all());
        $this->assertSame(2, SalesList::count());
        $sale = SaleData::first();
        $this->assertSame(['MalProff MPP', 'Invoice', 'MAJORSTUEN', '967974', '2026-12-04'], [$sale->type, $sale->payment, $sale->location, $sale->orderid, (string) $sale->date]);
    }

    public function test_cash_note_is_mpp_cash(): void
    {
        $this->existingCustomers();
        $this->receive([$this->cashNote()]);

        $order = OrderImportOrder::sole();
        $this->assertSame(['ready', 'MalProff MPP', 'Cash/Card'], [$order->status, $order->type, $order->payment]);
    }

    public function test_cash_note_with_misread_quantity_goes_to_review(): void
    {
        $document = $this->cashNote();
        $document['lines'][0]['quantity'] = 5;
        $this->receive([$document]);

        $this->assertIssue('Quantity and price do not match');
    }

    public function test_missing_line_is_caught_by_the_printed_total(): void
    {
        $document = $this->cashNote();
        $document['total'] = 603.28;
        $this->receive([$document]);

        $this->assertIssue('do not add up');
    }

    public function test_fargerike_order_is_matched_on_ean_and_customer_zeros_are_dropped(): void
    {
        $this->existingCustomers();
        $this->receive([$this->fargerikeOrder()]);
        $this->service()->importReady();

        $sale = SaleData::sole();
        $this->assertSame(['FARGERIKE', '1717', '264970', 1], [$sale->type, $sale->customer_id, $sale->product_id, (int) $sale->count]);
    }

    public function test_fargerike_customer_is_kept_apart_from_the_same_company_in_mpp(): void
    {
        Customer::create(['customer_id' => '44709', 'customer_name' => 'EXAMPLE MALING AS']);
        $this->receive([$this->fargerikeOrder()]);

        $this->assertIssue('A customer with the same name already exists: 44709.');
        $this->service()->import(OrderImportOrder::sole(), true);
        $this->assertSame('Cash/Card', SaleData::sole()->payment);
        $this->assertSame(2, Customer::count());
    }

    public function test_new_customer_is_never_created_without_confirmation(): void
    {
        config(['order_import.auto_save' => true]);
        Customer::create(['customer_id' => '500', 'customer_name' => 'SOMETHING ELSE AS']);
        $this->receive([$this->document(), $this->document(['order_number' => '967975'])]);

        $this->assertSame(['review', 'review'], OrderImportOrder::pluck('status')->all());
        $first = OrderImportOrder::orderBy('id')->first();
        $this->assertSame(['New customer: 31269 Example Bygg AS will be created.'], array_column($first->issues, 'message'));
        $this->assertSame(1, Customer::count());

        $this->service()->import($first, true);
        $this->assertSame('Example Bygg AS', Customer::where('customer_id', '31269')->value('customer_name'));

        // The second order no longer needs confirming: the customer now exists.
        $second = OrderImportOrder::orderByDesc('id')->first();
        $this->service()->check($second);
        $this->assertSame('ready', $second->status);
    }

    public function test_misread_customer_number_points_to_the_existing_customer(): void
    {
        $this->existingCustomers();
        $this->receive([$this->document(['customer_number' => '31289', 'customer_name' => 'EXAMPLE  BYGG'])]);

        $this->assertIssue('New customer: 31289');
        $this->assertIssue('A customer with the same name already exists: 31269.');
    }

    public function test_customer_number_with_letters_is_blocked(): void
    {
        $this->receive([$this->document(['customer_number' => '31Z69'])]);

        $this->assertIssue('must contain only digits');
    }

    public function test_receipt_without_printed_quantity_needs_review(): void
    {
        $document = $this->document([
            'document_type' => 'fargerike_receipt',
            'order_number' => '97521',
            'lines' => [$this->line('264971', 'LADY 03 SUPREME', null, 1451.40)],
            'total' => 1451.40,
        ]);
        $this->receive([$document]);

        $this->assertIssue('No quantity is printed');
        $order = OrderImportOrder::sole();
        $this->assertSame(['FARGERIKE', 'Cash/Card', 1], [$order->type, $order->payment, $order->lines[0]['quantity']]);
    }

    public function test_unknown_product_blocks_even_when_confirmed_and_saves_nothing(): void
    {
        $this->receive([$this->document(['lines' => [$this->line('999999', 'UNKNOWN', 1)]])]);

        try {
            $this->service()->import(OrderImportOrder::sole(), true);
            $this->fail('The order should have been blocked.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('not registered', $exception->getMessage());
        }
        $this->assertSame([0, 0, 0], [Customer::count(), SaleData::count(), SalesList::count()]);
    }

    public function test_registered_order_and_order_scanned_twice_are_blocked(): void
    {
        $this->existingCustomers();
        $this->receive([$this->document(), $this->document()]);
        $this->assertSame(2, OrderImportOrder::where('status', 'review')->count());

        OrderImportOrder::query()->delete();
        OrderImportFile::query()->delete();
        $this->receive([$this->document()]);
        $this->service()->importReady();
        $this->receive([$this->document()], '%PDF another scan');

        $this->assertStringContainsString('already registered', json_encode(OrderImportOrder::latest('id')->first()->issues));
    }

    public function test_placeholder_customer_gets_its_real_name_but_a_different_name_is_flagged(): void
    {
        $customer = Customer::create(['customer_id' => '31269', 'customer_name' => 'customer_31269']);
        $this->receive([$this->document()]);
        $this->service()->importReady();
        $this->assertSame('Example Bygg AS', $customer->refresh()->customer_name);

        $customer->update(['customer_name' => 'Helt Annet Firma']);
        $this->receive([$this->document(['order_number' => '2'])], '%PDF second');
        $this->assertStringContainsString('is registered as', json_encode(OrderImportOrder::latest('id')->first()->issues));
    }

    public function test_auto_save_saves_clean_orders_and_leaves_the_rest(): void
    {
        $this->existingCustomers();
        config(['order_import.auto_save' => true]);
        $this->receive([$this->document(), $this->document(['order_number' => '5', 'lines' => [$this->line('999999', 'UNKNOWN', 1)]])]);

        $this->assertSame(['imported', 'review'], OrderImportOrder::orderBy('id')->pluck('status')->all());
    }

    public function test_cover_sheet_and_unread_pages_become_notes(): void
    {
        $file = $this->receive(
            [$this->document(['document_type' => 'cover_sheet', 'pages' => [1], 'no_sales_ticked' => true])],
            '%PDF /Type /Page /Type/Page /Type /Pages'
        );

        $this->assertSame(0, OrderImportOrder::count());
        $this->assertStringContainsString('no sales', $file->notes[0]);
        $this->assertStringContainsString('page 2', $file->notes[1]);
    }

    public function test_same_file_is_read_once_and_failures_stop_after_three_tries(): void
    {
        $this->receive([$this->document()]);
        $this->assertNull($this->receive([$this->document()]));

        $this->mock(OrderDocumentReader::class)->shouldReceive('read')->times(3)->andThrow(new \RuntimeException('down'));
        foreach ([1, 2, 3] as $attempt) {
            $this->assertSame('failed', $this->service()->receive('%PDF broken', self::FILENAME, 'email')->status);
        }
        $this->assertNull($this->service()->receive('%PDF broken', self::FILENAME, 'email'));
    }

    public function test_command_reads_the_mailbox(): void
    {
        $this->existingCustomers();
        $this->mock(OrderMailbox::class)->shouldReceive('attachments')
            ->andReturnUsing(fn () => yield ['filename' => self::FILENAME, 'content' => '%PDF mail']);
        $this->mock(OrderDocumentReader::class)->shouldReceive('read')->once()->andReturn([$this->document()]);

        $this->artisan('orders:import')->expectsOutputToContain('1 ready')->assertSuccessful();
        $this->artisan('orders:import')->expectsOutputToContain('already handled')->assertSuccessful();
    }

    public function test_return_note_is_always_saved_as_minus_after_review(): void
    {
        config(['order_import.auto_save' => true]);
        $this->existingCustomers();
        // One line read without its minus, one with it, and one without a quantity.
        $this->receive([$this->document(['document_type' => 'mpp_return_note', 'lines' => [
            $this->line('264971', 'LADY 03 SUPREME FINISH A', 2),
            $this->line('286672', 'JOTUN PRIMA WALL 05 A', -1),
            $this->line('476754', 'ARDEX A828 VEGGSPARKEL', null),
        ]])]);

        $this->assertIssue('This is a return');
        $this->assertIssue('-1 is filled in');
        $order = OrderImportOrder::sole();
        $this->assertSame(['MalProff MPP', 'Invoice'], [$order->type, $order->payment]);
        $this->assertSame(0, SaleData::count());

        $this->service()->import($order, true);
        $this->assertEquals(['264971' => -2, '286672' => -1, '476754' => -1], SaleData::pluck('count', 'product_id')->all());
        $this->assertEquals(-4, SalesList::sum('count'));
    }

    public function test_order_goes_to_review_when_lines_may_be_miscounted(): void
    {
        $this->existingCustomers();
        $tape = $this->line('457614', 'MASK.TAPE GUL 4334 PROFF', 1);
        $this->receive([$this->document(['lines' => [$tape, $tape, $tape]])]);

        $this->assertIssue('Product 457614 was read on 3 separate lines');
        $this->assertSame('review', OrderImportOrder::sole()->status);
    }

    public function test_return_note_changed_to_plus_is_blocked(): void
    {
        $this->existingCustomers();
        $this->receive([$this->document(['document_type' => 'mpp_return_note'])]);
        $order = OrderImportOrder::sole();
        $order->update(['lines' => [['code' => '264971', 'name' => 'LADY 03 SUPREME FINISH A', 'quantity' => 1]]]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->service()->import($order, true);
    }

    public function test_encoded_attachment_names_are_decoded(): void
    {
        $this->assertSame('Scan Fargerike MAJORSTUEN.pdf', OrderMailbox::decodeName('=?UTF-8?b?U2NhbiBGYXJnZXJpa2UgTUFKT1JTVFVFTi5wZGY=?='));
        $this->assertSame('Scan Fargerike MAJORSTUEN.pdf', OrderMailbox::decodeName("=?UTF-8?B?U2NhbiBGYXJnZXJpa2Ug?=\r\n =?UTF-8?Q?MAJORSTUEN.pdf?="));
        $this->assertSame('Håndverker Fargerike.pdf', OrderMailbox::decodeName('Håndverker Fargerike.pdf'));
    }

    public function test_customer_file(): void
    {
        Customer::create(['customer_id' => '1', 'customer_name' => 'Kept Name']);
        $csv = mb_convert_encoding("Kundenr;Navn\n1;Other\n0002;Håndverker AS\n;No number\n", 'Windows-1252', 'UTF-8');

        $this->assertSame(['created' => 1, 'named' => 0, 'unchanged' => 1, 'skipped' => 1], $this->service()->importCustomers($csv));
        $this->assertSame('Håndverker AS', Customer::where('customer_id', '2')->value('customer_name'));
        $this->assertSame('Kept Name', Customer::where('customer_id', '1')->value('customer_name'));
    }

    public function test_page_requires_login(): void
    {
        $this->get('/order-import')->assertRedirect('/login');
        $this->post('/order-import/ready')->assertRedirect('/login');
    }

    public function test_review_page_shows_the_registered_product_name_and_never_changes_it(): void
    {
        $this->actingAs(User::forceCreate(['name' => 'Test', 'email' => 'names@example.com', 'password' => 'x']));
        $this->receive([$this->document(['lines' => [$this->line('264971', 'LADY 03 SUPREME', null)]])]);
        $order = OrderImportOrder::sole();
        $code = $order->lines[0]['code'];
        $product = \App\Models\Product::where('product_id', $code)->orWhere('ean_code', $code)->firstOrFail();
        $product->forceFill(['product_name' => $order->lines[0]['name'].' FULL NAME'])->save();

        $this->get('/order-import')->assertOk()
            ->assertSee('Name in your product list')
            ->assertSee($product->product_name);

        $this->put("/order-import/orders/{$order->id}", [
            ...$order->only(['order_id', 'customer_id', 'customer_name', 'location', 'type', 'payment']),
            'order_date' => $order->order_date->toDateString(),
            'action' => 'import',
            'lines' => array_map(fn (array $line): array => [...$line, 'name' => 'CHANGED'], $order->lines),
        ])->assertSessionHasNoErrors();

        $this->assertSame('imported', $order->refresh()->status);
        $this->assertDatabaseMissing('products', ['product_name' => 'CHANGED']);
        $this->assertDatabaseMissing('sale_data', ['product_name' => 'CHANGED']);
    }

    public function test_review_page_upload_fix_and_save(): void
    {
        $user = User::forceCreate(['name' => 'Test', 'email' => 'test@example.com', 'password' => 'x']);
        $this->mock(OrderDocumentReader::class)->shouldReceive('read')->once()
            ->andReturn([$this->document(['lines' => [$this->line('26497', 'LADY 03 SUPREME', 2)]])]);

        $upload = UploadedFile::fake()->createWithContent(self::FILENAME, "%PDF-1.4\n%%EOF");
        $this->actingAs($user)->post('/order-import/upload', ['order_files' => [$upload]])->assertSessionHasNoErrors()->assertRedirect('/order-import');
        $this->get('/order-import')->assertOk()->assertSee('is not registered')->assertSee('Must be fixed');

        $order = OrderImportOrder::sole();
        $this->put("/order-import/orders/{$order->id}", [
            'action' => 'import', 'order_id' => '967974', 'order_date' => '2026-12-04', 'customer_id' => '31269',
            'customer_name' => 'Example Bygg AS', 'location' => 'MAJORSTUEN', 'type' => 'MalProff MPP', 'payment' => 'Invoice',
            'lines' => [['code' => '264971', 'name' => 'LADY', 'quantity' => '2'], ['code' => '', 'name' => '', 'quantity' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, (int) SaleData::sole()->count);
        $this->assertSame($user->id, $order->refresh()->handled_by);
        $this->get("/order-import/files/{$order->order_import_file_id}/pdf")->assertOk();
        $this->assertStringContainsString('967974', $this->get("/order-import/files/{$order->order_import_file_id}/csv")->streamedContent());
    }

    private function existingCustomers(): void
    {
        Customer::create(['customer_id' => '31269', 'customer_name' => 'EXAMPLE BYGG AS']);
        Customer::create(['customer_id' => '1717', 'customer_name' => 'EXAMPLE MALING AS']);
    }

    private function service(): OrderImportService
    {
        return $this->app->make(OrderImportService::class);
    }

    private function receive(array $documents, string $content = '%PDF sample'): ?OrderImportFile
    {
        $this->mock(OrderDocumentReader::class)->shouldReceive('read')->andReturn($documents);

        return $this->service()->receive($content, self::FILENAME, 'email');
    }

    private function assertIssue(string $text): void
    {
        $order = OrderImportOrder::sole();
        $this->assertSame('review', $order->status);
        $this->assertStringContainsString($text, json_encode($order->issues));
    }

    private function line(string $code, string $name, ?float $quantity, ?float $amount = null, ?float $price = null, array $discounts = []): array
    {
        return ['product_code' => $code, 'product_name' => $name, 'quantity' => $quantity, 'unit_price' => $price, 'discount_percents' => $discounts, 'line_amount' => $amount];
    }

    private function document(array $overrides = []): array
    {
        return [...[
            'pages' => [1],
            'document_type' => 'mpp_delivery_note',
            'order_number' => '967974',
            'order_date' => '2026-12-04',
            'customer_number' => '31269',
            'customer_name' => 'Example Bygg AS',
            'store_reference' => 'MPP 515 Fargeri',
            'lines' => [
                $this->line('264971', 'LADY 03 SUPREME FINISH A', 2),
                $this->line('286672', 'JOTUN PRIMA WALL 05 A', 1),
                $this->line('264971', 'LADY 03 SUPREME FINISH A', 1),
            ],
            'total' => null,
            'no_sales_ticked' => false,
            'handwritten_note' => null,
            'uncertain' => [],
        ], ...$overrides];
    }

    private function cashNote(): array
    {
        return $this->document([
            'document_type' => 'mpp_cash_note',
            'order_number' => '968737',
            'lines' => [$this->line('476754', 'ARDEX A828 VEGGSPARKEL', 1, 239.67, 274.79, [2, 11])],
            'total' => 239.67,
        ]);
    }

    private function fargerikeOrder(): array
    {
        return $this->document([
            'document_type' => 'fargerike_order',
            'order_number' => '4076',
            'customer_number' => '00001717',
            'customer_name' => 'Example Maling as',
            'store_reference' => 'Example Shop AS, majorstuen@example.test',
            'lines' => [$this->line('7029350207573', 'LADY 15 SUPREME FIN HVIT 0,68 LTR', 1, 208.09)],
            'total' => 208.09,
        ]);
    }
}
