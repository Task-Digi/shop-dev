<?php

namespace App\Http\Controllers;

use App\Models\OrderImportFile;
use App\Models\OrderImportOrder;
use App\Services\OrderImport\OrderImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderImportController extends Controller
{
    public function __construct(private readonly OrderImportService $service)
    {
    }

    public function index()
    {
        // Products and customers may have been fixed since the last check.
        OrderImportOrder::where('status', 'review')->get()->each(fn (OrderImportOrder $order) => $this->service->check($order));

        $open = OrderImportOrder::with('file')->whereIn('status', OrderImportOrder::OPEN)->orderBy('id')->get();

        return view('order-import.index', [
            'ready' => $open->where('status', 'ready'),
            'review' => $open->where('status', 'review'),
            'productNames' => $this->service->productNames(
                $open->where('status', 'review')->flatMap(fn (OrderImportOrder $order) => array_column($order->lines, 'code'))->filter()->unique()->all()
            ),
            'files' => OrderImportFile::withCount([
                'orders',
                'orders as imported_count' => fn ($query) => $query->where('status', 'imported'),
                'orders as open_count' => fn ($query) => $query->whereIn('status', OrderImportOrder::OPEN),
            ])->latest('id')->limit(30)->get(),
            'autoSave' => config('order_import.auto_save'),
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'order_files' => ['required', 'array', 'max:5'],
            'order_files.*' => ['file', 'mimes:pdf', 'max:20480'],
            'location' => ['nullable', Rule::in(['ALNABRU', 'MAJORSTUEN'])],
        ]);

        // Reading a scan takes a while.
        set_time_limit(900);

        $messages = [];
        $errors = [];
        foreach ($request->file('order_files') as $upload) {
            $name = $upload->getClientOriginalName();
            $file = $this->service->receive($upload->get(), $name, 'upload', $request->input('location'));
            if (! $file) {
                $messages[] = "{$name} has already been read.";
            } elseif ($file->status === 'failed') {
                $errors[] = "{$name} could not be read: {$file->error}";
            } else {
                $messages[] = "{$name}: {$file->orders()->count()} orders read.";
            }
        }

        $redirect = redirect()->route('order-import.index')->with('success', implode(' ', $messages) ?: null);

        return $errors === [] ? $redirect : $redirect->withErrors($errors);
    }

    public function customers(Request $request)
    {
        $request->validate(['customer_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        $result = $this->service->importCustomers($request->file('customer_file')->get());

        return redirect()->route('order-import.index')->with(
            'success',
            "Customers: {$result['created']} created, {$result['named']} given their real name, {$result['unchanged']} unchanged, {$result['skipped']} skipped."
        );
    }

    public function importReady(Request $request)
    {
        $result = $this->service->importReady(null, $request->user()->id);

        $redirect = redirect()->route('order-import.index')->with('success', "{$result['imported']} orders saved.");

        return $result['failed'] === 0
            ? $redirect
            : $redirect->withErrors(["{$result['failed']} orders could not be saved and were moved to review."]);
    }

    public function update(Request $request, OrderImportOrder $order)
    {
        if (! in_array($order->status, OrderImportOrder::OPEN, true)) {
            throw ValidationException::withMessages(['order' => "Order {$order->order_id} has already been handled."]);
        }

        if ($request->input('action') === 'reject') {
            $order->update(['status' => 'rejected', 'handled_by' => $request->user()->id]);

            return redirect()->route('order-import.index')->with('success', "Order {$order->order_id} rejected. Nothing was saved.");
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['save', 'import'])],
            'order_id' => ['required', 'string', 'max:255'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'customer_id' => ['required', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'location' => ['required', Rule::in(['ALNABRU', 'MAJORSTUEN'])],
            'type' => ['required', Rule::in(['MalProff MPP', 'FARGERIKE'])],
            'payment' => ['required', Rule::in(['Invoice', 'Cash/Card'])],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.code' => ['nullable', 'string', 'max:255'],
            'lines.*.name' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'integer'],
        ]);

        // A line with an empty product number is removed.
        $lines = array_values(array_filter($data['lines'], fn (array $line): bool => trim((string) ($line['code'] ?? '')) !== ''));

        $order->fill([
            ...collect($data)->except(['action', 'lines'])->all(),
            'customer_id' => $this->service->customerNumber($data['customer_id']),
            'lines' => $this->service->mergeLines(array_map(fn (array $line): array => [
                'code' => trim($line['code']),
                'name' => (string) ($line['name'] ?? ''),
                'quantity' => isset($line['quantity']) ? (int) $line['quantity'] : null,
            ], $lines)),
        ])->save();

        if ($data['action'] === 'import') {
            $this->service->import($order, true, $request->user()->id);

            return redirect()->route('order-import.index')->with('success', "Order {$order->order_id} saved.");
        }

        $this->service->check($order);

        return redirect()->route('order-import.index')->with('success', "Changes to order {$order->order_id} kept.");
    }

    public function pdf(OrderImportFile $file)
    {
        return Storage::disk('local')->response($file->stored_path, 'order.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function csv(OrderImportFile $file)
    {
        return response()->streamDownload(function () use ($file): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Location', 'Type', 'Payment', 'Customer ID', 'Customer Name', 'Order ID', 'Product ID', 'Product Name', 'Count', 'Status']);
            foreach ($file->orders()->orderBy('id')->get() as $order) {
                foreach ($order->lines as $line) {
                    fputcsv($out, [
                        $order->order_date?->toDateString(), $order->location, $order->type, $order->payment,
                        $order->customer_id, $order->customer_name, $order->order_id,
                        $line['code'], $line['name'], $line['quantity'], $order->status,
                    ]);
                }
            }
            fclose($out);
        }, "order-import-{$file->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
