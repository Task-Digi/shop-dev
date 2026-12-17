<?php

namespace App\Services\OrderImport;

use App\Http\Requests\StoreSaleItemRequest;
use App\Models\Customer;
use App\Models\OrderImportFile;
use App\Models\OrderImportOrder;
use App\Models\Product;
use App\Services\SaleItemService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns what was read from a PDF into checked orders, and saves them through SaleItemService.
 *
 * Issues have two levels: "block" must be fixed first, "warn" needs a person to confirm.
 */
class OrderImportService
{
    public function __construct(
        private readonly OrderDocumentReader $reader,
        private readonly SaleItemService $saleItemService,
    ) {
    }

    /** Returns null when the same file has already been handled. */
    public function receive(string $content, string $filename, string $source, ?string $location = null): ?OrderImportFile
    {
        $hash = hash('sha256', $content);
        $file = OrderImportFile::where('sha256', $hash)->first();

        if ($file) {
            // A manual upload may always retry a failed file; the schedule gives up after max_attempts.
            $retry = $file->status === 'failed'
                && ($source === 'upload' || $file->attempts < config('order_import.max_attempts'));
            if (! $retry) {
                return null;
            }
        } else {
            $path = "order-imports/{$hash}.pdf";
            Storage::disk('local')->put($path, $content);
            $file = OrderImportFile::create([
                'filename' => Str::limit(basename($filename), 250, ''),
                'sha256' => $hash,
                'stored_path' => $path,
                'source' => $source,
                'status' => 'pending',
                'attempts' => 0,
            ]);
        }

        $file->update([
            'location' => $location ?: $file->location ?: $this->locationFrom($filename),
            'attempts' => $file->attempts + 1,
            'error' => null,
        ]);

        try {
            $documents = $this->reader->read($content);
            $this->storeDocuments($file, $documents, $this->countPages($content));
        } catch (\Throwable $exception) {
            Log::error('Order import failed', ['file' => $file->id, 'exception' => $exception]);
            $file->update(['status' => 'failed', 'error' => Str::limit($exception->getMessage(), 1000)]);

            return $file;
        }

        if (config('order_import.auto_save')) {
            $this->importReady($file);
        }

        return $file->refresh();
    }

    /** @param list<array<string, mixed>> $documents */
    private function storeDocuments(OrderImportFile $file, array $documents, int $pageCount): void
    {
        DB::transaction(function () use ($file, $documents, $pageCount): void {
            $notes = [];
            $pagesSeen = [];
            $orders = [];

            foreach ($documents as $document) {
                $pages = $document['pages'] ?? [];
                array_push($pagesSeen, ...$pages);
                $pageLabel = implode(', ', $pages);
                $kind = $document['document_type'];

                if ($kind === 'cover_sheet') {
                    if ($document['no_sales_ticked'] ?? false) {
                        $notes[] = 'The cover sheet says there were no sales. Record 0 sales on the Data Entry page if that is correct.';
                    }
                    if ($document['handwritten_note'] ?? null) {
                        $notes[] = "Cover sheet: {$document['handwritten_note']}";
                    }
                    continue;
                }

                if (! config("order_import.document_types.{$kind}")) {
                    $notes[] = "Page {$pageLabel} is not a known order type and was not imported.";
                    continue;
                }

                $orders[] = $file->orders()->create($this->toOrder($document, $file->location));
            }

            $missing = array_diff($pageCount > 0 ? range(1, $pageCount) : [], $pagesSeen);
            if ($missing !== []) {
                $notes[] = 'Not read: page '.implode(', ', $missing).'. Check the PDF.';
            }

            // Checked once all rows exist, so an order scanned twice is caught.
            foreach ($orders as $order) {
                $this->check($order);
            }

            $file->update(['status' => 'read', 'notes' => $notes, 'extraction' => $documents]);
        });
    }

    /** @param array<string, mixed> $document */
    private function toOrder(array $document, ?string $fileLocation): array
    {
        $mapping = config("order_import.document_types.{$document['document_type']}");
        $isReturn = $mapping['return'] ?? false;
        $issues = [];

        foreach ($document['uncertain'] ?? [] as $uncertain) {
            $issues[] = $this->warn("Hard to read: {$uncertain}");
        }
        if ($document['handwritten_note'] ?? null) {
            $issues[] = $this->warn("Handwritten on the order: {$document['handwritten_note']}");
        }

        // The AI can miscount identical lines below each other (6 read as 5) without noticing.
        foreach (array_count_values(array_filter(array_column($document['lines'], 'product_code'))) as $code => $times) {
            if ($times >= 3) {
                $issues[] = $this->warn("Product {$code} was read on {$times} separate lines. Count them on the scan.");
            }
        }

        $sum = 0.0;
        $allAmounts = true;
        foreach ($document['lines'] as $line) {
            $name = trim("{$line['product_code']} {$line['product_name']}");
            if ($line['quantity'] === null) {
                $issues[] = $this->warn("No quantity is printed for {$name}. ".($isReturn ? '-1' : '1').' is filled in; check it.');
            }
            if ($line['line_amount'] === null) {
                $allAmounts = false;
                continue;
            }
            $sum += $line['line_amount'];

            if ($line['unit_price'] !== null && $line['quantity'] !== null) {
                $expected = $line['unit_price'] * $line['quantity'];
                foreach ($line['discount_percents'] as $percent) {
                    $expected *= 1 - $percent / 100;
                }
                if (abs($expected - $line['line_amount']) > 0.03) {
                    $issues[] = $this->warn("Quantity and price do not match the amount for {$name}.");
                }
            }
        }
        if ($allAmounts && $document['total'] !== null && abs($sum - $document['total']) > 0.05) {
            $issues[] = $this->warn('The lines do not add up to the printed total. A line may be missing or misread.');
        }

        $printedLocation = $this->locationFrom((string) $document['store_reference']);
        if ($fileLocation && $printedLocation && $fileLocation !== $printedLocation) {
            $issues[] = $this->warn("The file is from {$fileLocation}, but the order says {$printedLocation}.");
        }

        return [
            'pages' => implode(', ', $document['pages'] ?? []),
            'document_type' => $document['document_type'],
            'type' => $mapping['type'],
            'payment' => $mapping['payment'],
            'location' => $printedLocation ?: $fileLocation,
            'order_date' => $this->date($document['order_date']),
            'order_id' => $this->clean($document['order_number']),
            'customer_id' => $this->customerNumber($document['customer_number']),
            'customer_name' => $this->clean($document['customer_name']),
            'lines' => $this->mergeLines(array_map(fn (array $line): array => [
                'code' => $this->clean($line['product_code']),
                'name' => ltrim((string) $line['product_name'], ' *'),
                // The minus on a return note is easy to misread, so it never depends on the reading.
                'quantity' => $isReturn ? -abs($line['quantity'] ?? 1) : ($line['quantity'] ?? 1),
            ], $document['lines'])),
            'reading_issues' => $issues,
            'status' => 'review',
        ];
    }

    /** Re-runs every check against the current database and updates the status. */
    public function check(OrderImportOrder $order): void
    {
        $issues = $order->reading_issues ?? [];

        foreach (['order_id' => 'order number', 'order_date' => 'date', 'customer_id' => 'customer number', 'location' => 'shop'] as $field => $label) {
            if (! $order->{$field}) {
                $issues[] = $this->block("The {$label} is missing.");
            }
        }

        if ($order->order_id) {
            if (DB::table('sales_lists')->where('orderid', $order->order_id)->exists()
                || DB::table('sale_data')->where('orderid', $order->order_id)->exists()) {
                $issues[] = $this->block("Order {$order->order_id} is already registered.");
            }
            if (OrderImportOrder::where('order_id', $order->order_id)->whereKeyNot($order->id)->whereIn('status', OrderImportOrder::OPEN)->exists()) {
                $issues[] = $this->block("Order {$order->order_id} is in the import list more than once. Reject the copy.");
            }
        }

        if ($order->order_date) {
            $date = CarbonImmutable::parse($order->order_date)->startOfDay();
            if ($date->isFuture()) {
                $issues[] = $this->block('The date is in the future.');
            } elseif ($date->lt(now()->subDays(31)->startOfDay())) {
                $issues[] = $this->warn('The order is more than a month old.');
            }
        }

        array_push($issues, ...$this->customerIssues($order), ...$this->lineIssues($order));

        $order->update(['issues' => $issues, 'status' => $issues === [] ? 'ready' : 'review']);
    }

    /** @return list<array{level: string, message: string}> */
    private function customerIssues(OrderImportOrder $order): array
    {
        if (! $order->customer_id) {
            return [];
        }

        // customers.customer_id is a number column.
        if (! preg_match('/^[0-9]{1,9}$/', $order->customer_id)) {
            return [$this->block("Customer number {$order->customer_id} must contain only digits.")];
        }

        $customer = Customer::where('customer_id', $order->customer_id)->first();
        if ($customer) {
            if ($order->customer_name && ! $this->isPlaceholder($customer) && ! $this->similar($customer->customer_name, $order->customer_name, 70)) {
                return [$this->warn("Customer {$order->customer_id} is registered as \"{$customer->customer_name}\", but the order says \"{$order->customer_name}\".")];
            }

            return [];
        }

        if (! $order->customer_name) {
            return [$this->block("Customer {$order->customer_id} is new, but the name is missing.")];
        }

        // A misread digit looks like a new customer, so a person confirms every new one.
        $issues = [$this->warn("New customer: {$order->customer_id} {$order->customer_name} will be created.")];

        $sameName = $this->customerNumbersNamed($order->customer_name);
        if ($sameName !== []) {
            $issues[] = $this->warn('A customer with the same name already exists: '.implode(', ', $sameName).'. Check the number. Fargerike and MPP use different numbers for the same company.');
        }

        return $issues;
    }

    /** @return list<string> */
    private function customerNumbersNamed(string $name): array
    {
        $wanted = $this->normalize($name);
        if ($wanted === '') {
            return [];
        }

        return Customer::orderBy('customer_id')->get(['customer_id', 'customer_name'])
            ->filter(function (Customer $customer) use ($wanted): bool {
                similar_text($wanted, $this->normalize($customer->customer_name), $percent);

                return $percent >= 90;
            })
            ->take(5)->map(fn (Customer $customer): string => (string) $customer->customer_id)->values()->all();
    }

    /** @return list<array{level: string, message: string}> */
    private function lineIssues(OrderImportOrder $order): array
    {
        if ($order->lines === []) {
            return [$this->block('The order has no product lines.')];
        }

        $issues = [];
        $isReturn = config("order_import.document_types.{$order->document_type}.return", false);
        if ($isReturn || array_filter($order->lines, fn (array $line): bool => is_numeric($line['quantity']) && $line['quantity'] < 0) !== []) {
            $issues[] = $this->warn('This is a return. Quantities with a minus are taken off the sales. Compare them with the scan.');
        }

        foreach ($order->lines as $line) {
            $label = trim("{$line['code']} {$line['name']}");
            $quantity = $line['quantity'];

            if (! is_numeric($quantity) || (float) $quantity != (int) $quantity || (int) $quantity === 0) {
                $issues[] = $this->block("The quantity for {$label} must be a whole number other than 0.");
            } elseif ($isReturn && $quantity > 0) {
                $issues[] = $this->block("The quantity for {$label} must have a minus, because this is a return note.");
            }

            $product = $this->product($line['code']);
            if (! $product) {
                $issues[] = $this->block("Product {$label} is not registered.");
                continue;
            }
            if ((float) $product->price == 0.0) {
                $issues[] = $this->warn("Product {$label} has no price, so it counts as 0 in the reports.");
            }
            $registered = (string) $product->product_name;
            if ($registered !== '' && $line['name'] !== '' && ! str_starts_with($registered, 'product_') && ! $this->similar($registered, $line['name'], 45)) {
                $issues[] = $this->warn("Product {$line['code']} is registered as \"{$registered}\", but the order says \"{$line['name']}\".");
            }
        }

        return $issues;
    }

    /** Saves one order. Warnings must have been confirmed by a person. */
    public function import(OrderImportOrder $order, bool $warningsConfirmed = false, ?int $userId = null): void
    {
        DB::transaction(function () use ($order, $warningsConfirmed, $userId): void {
            $order = OrderImportOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, OrderImportOrder::OPEN, true)) {
                throw ValidationException::withMessages(['order' => "Order {$order->order_id} has already been handled."]);
            }

            $this->check($order);
            $stopping = array_filter($order->issues, fn (array $issue): bool => $issue['level'] === 'block' || ! $warningsConfirmed);
            if ($stopping !== []) {
                throw ValidationException::withMessages(['order' => array_column($stopping, 'message')]);
            }

            $this->saveCustomer($order->customer_id, $order->customer_name);

            $quantities = [];
            foreach ($order->lines as $line) {
                $productId = (string) $this->product($line['code'])->product_id;
                $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $line['quantity'];
            }

            $data = [
                'date' => $order->order_date->toDateString(),
                'location' => $order->location,
                'type' => $order->type,
                'payment' => $order->payment,
                'customerid' => $order->customer_id,
                'orderid' => $order->order_id,
                'productid' => array_map('strval', array_keys($quantities)),
                'count' => array_values($quantities),
            ];

            // Same rules as the Data Entry form.
            $request = new StoreSaleItemRequest();
            $this->saleItemService->create(Validator::make($data, $request->rules(), $request->messages())->validate());

            $order->update(['status' => 'imported', 'issues' => [], 'imported_at' => now(), 'handled_by' => $userId]);
        });
    }

    /** @return array{imported: int, failed: int} */
    public function importReady(?OrderImportFile $file = null, ?int $userId = null): array
    {
        $result = ['imported' => 0, 'failed' => 0];
        $orders = OrderImportOrder::where('status', 'ready')
            ->when($file, fn ($query) => $query->where('order_import_file_id', $file->id))
            ->orderBy('id')->get();

        foreach ($orders as $order) {
            try {
                $this->import($order, false, $userId);
                $result['imported']++;
            } catch (\Throwable $exception) {
                $result['failed']++;
                $expected = $exception instanceof ValidationException;
                if (! $expected) {
                    Log::error('Saving an imported order failed', ['order' => $order->id, 'exception' => $exception]);
                }
                $message = $expected ? $exception->getMessage() : 'The order could not be saved. See the log.';
                $order->update(['status' => 'review', 'issues' => [$this->block($message)]]);
            }
        }

        return $result;
    }

    /** Creates a missing customer, or replaces an automatic "customer_123" name with the real one. */
    public function saveCustomer(string $number, ?string $name): string
    {
        $customer = Customer::where('customer_id', $number)->first();
        if (! $customer) {
            Customer::create(['customer_id' => $number, 'customer_name' => $name]);

            return 'created';
        }
        if ($name && $this->isPlaceholder($customer)) {
            $customer->update(['customer_name' => $name]);
            DB::table('sale_data')->where('customer_id', $number)->update(['customer_name' => $name]);

            return 'named';
        }

        return 'unchanged';
    }

    /**
     * Imports a customer CSV with a number column and a name column.
     *
     * @return array{created: int, named: int, unchanged: int, skipped: int}
     */
    public function importCustomers(string $csv): array
    {
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $delimiter = str_contains(strtok($csv, "\n") ?: '', ';') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $header = array_map(fn ($value) => Str::lower(trim((string) $value)), fgetcsv($stream, null, $delimiter) ?: []);
        $column = fn (array $names) => array_key_first(array_intersect($header, $names));
        $number = $column(['customer_id', 'customer id', 'kundenr', 'kundenr.', 'kundenummer']);
        $name = $column(['customer_name', 'customer name', 'navn', 'kundenavn', 'kunde']);
        if ($number === null || $name === null) {
            throw ValidationException::withMessages(['customer_file' => 'The file needs the columns customer_id and customer_name (or Kundenr and Navn).']);
        }

        $result = ['created' => 0, 'named' => 0, 'unchanged' => 0, 'skipped' => 0];
        DB::transaction(function () use ($stream, $delimiter, $number, $name, &$result): void {
            while (($row = fgetcsv($stream, null, $delimiter)) !== false) {
                $customerNumber = $this->customerNumber($row[$number] ?? null);
                $customerName = $this->clean($row[$name] ?? null);
                $result[$customerNumber && ctype_digit($customerNumber) && $customerName ? $this->saveCustomer($customerNumber, $customerName) : 'skipped']++;
            }
        });
        fclose($stream);

        return $result;
    }

    /**
     * Adds up repeated products, because an order may hold each product only once.
     *
     * @param list<array{code: ?string, name: string, quantity: mixed}> $lines
     * @return list<array{code: ?string, name: string, quantity: mixed}>
     */
    public function mergeLines(array $lines): array
    {
        $merged = [];
        foreach ($lines as $index => $line) {
            $key = $line['code'] ?: "line-{$index}";
            if (isset($merged[$key]) && is_numeric($line['quantity']) && is_numeric($merged[$key]['quantity'])) {
                $merged[$key]['quantity'] += $line['quantity'];
            } else {
                $merged[$key] = $line;
            }
        }

        return array_values($merged);
    }

    /** Fargerike prints 00001717 on orders and plain numbers on receipts, so leading zeros are dropped. */
    public function customerNumber(mixed $value): ?string
    {
        return $this->clean(ltrim(trim((string) $value), '0'));
    }

    /**
     * Registered names by the code on the order. Codes that are not registered are left out.
     *
     * @param array<string> $codes
     * @return array<string, string>
     */
    public function productNames(array $codes): array
    {
        $names = [];
        foreach ($codes as $code) {
            if ($product = $this->product($code)) {
                $names[$code] = (string) $product->product_name;
            }
        }

        return $names;
    }

    private function product(?string $code): ?Product
    {
        if (! $code) {
            return null;
        }

        return Product::where('product_id', $code)->first() ?? Product::where('ean_code', $code)->first();
    }

    private function locationFrom(string $text): ?string
    {
        foreach (config('order_import.locations') as $needle => $location) {
            if (Str::contains($text, (string) $needle, ignoreCase: true)) {
                return $location;
            }
        }

        return null;
    }

    private function date(?string $value): ?string
    {
        return $value && Validator::make(['date' => $value], ['date' => 'date_format:Y-m-d'])->passes() ? $value : null;
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, 250, '');
    }

    private function isPlaceholder(Customer $customer): bool
    {
        return in_array((string) $customer->customer_name, ['', "customer_{$customer->customer_id}"], true);
    }

    private function normalize(?string $value): string
    {
        $value = preg_replace('/\b(as|ans|da|enk)\b/', '', Str::lower(Str::ascii((string) $value)));

        return preg_replace('/[^a-z0-9]/', '', $value);
    }

    private function similar(?string $a, ?string $b, int $minimumPercent): bool
    {
        [$a, $b] = [$this->normalize($a), $this->normalize($b)];
        if ($a === $b || ($a !== '' && $b !== '' && (str_contains($a, $b) || str_contains($b, $a)))) {
            return true;
        }
        similar_text($a, $b, $percent);

        return $percent >= $minimumPercent;
    }

    /** 0 when the PDF stores its page list compressed and cannot be counted this way. */
    private function countPages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $pdf) ?: 0;
    }

    private function warn(string $message): array
    {
        return ['level' => 'warn', 'message' => $message];
    }

    private function block(string $message): array
    {
        return ['level' => 'block', 'message' => $message];
    }
}
