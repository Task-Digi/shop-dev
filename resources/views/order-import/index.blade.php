@extends('layouts.app')

@section('content')
<div class="container-fluid" style="max-width: 1200px;">
    <h2 class="mb-1">Order Import</h2>
    <p class="text-muted">
        Order scans are collected from the mailbox every 30 minutes, all day.
        {{ $autoSave ? 'Orders that pass every check are saved automatically.' : 'Trial mode: nothing is saved until you click Save.' }}
    </p>

    @if (session('success'))
        <div class="alert alert-success" role="alert">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <h4 class="mt-4">Ready to save ({{ $ready->count() }})</h4>
    @if ($ready->isNotEmpty())
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead>
                    <tr><th>Date</th><th>Order ID</th><th>Customer ID</th><th>Shop</th><th>Type</th><th>Payment</th><th>Product ID</th><th>Qty</th><th>Scan</th></tr>
                </thead>
                <tbody>
                    @foreach ($ready as $order)
                        <tr>
                            <td class="text-nowrap">{{ $order->order_date->toDateString() }}</td>
                            <td>{{ $order->order_id }}</td>
                            <td title="{{ $order->customer_name }}">{{ $order->customer_id }}</td>
                            <td>{{ $order->location }}</td>
                            <td>{{ $order->type }}</td>
                            <td>{{ $order->payment }}</td>
                            <td class="text-nowrap">
                                @foreach ($order->lines as $line)
                                    <div>{{ $line['code'] }}</div>
                                @endforeach
                            </td>
                            <td class="text-nowrap text-right">
                                @foreach ($order->lines as $line)
                                    <div>{{ $line['quantity'] }}</div>
                                @endforeach
                            </td>
                            <td class="text-nowrap"><a href="{{ route('order-import.pdf', $order->file) }}#page={{ (int) $order->pages }}" target="_blank" rel="noopener">Page {{ $order->pages }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('order-import.ready') }}">
            @csrf
            <button class="btn btn-primary">Save all {{ $ready->count() }} orders</button>
        </form>
    @else
        <p class="text-muted">No orders are waiting.</p>
    @endif

    <h4 class="mt-5">Needs review ({{ $review->count() }})</h4>
    @forelse ($review as $order)
        <form method="POST" action="{{ route('order-import.update', $order) }}" class="border rounded bg-white p-3 mb-3">
            @csrf
            @method('PUT')
            <div class="d-flex justify-content-between">
                <strong>Order {{ $order->order_id ?: '(no number)' }}: {{ $order->customer_name }}</strong>
                <a href="{{ route('order-import.pdf', $order->file) }}#page={{ (int) $order->pages }}" target="_blank" rel="noopener">Open scan, page {{ $order->pages }}</a>
            </div>
            <ul class="my-2 pl-3">
                @foreach ($order->issues ?? [] as $issue)
                    <li class="{{ $issue['level'] === 'block' ? 'text-danger' : '' }}">
                        <strong>{{ $issue['level'] === 'block' ? 'Must be fixed:' : 'Check:' }}</strong> {{ $issue['message'] }}
                    </li>
                @endforeach
            </ul>
            <div class="form-row">
                <div class="form-group col-6 col-md-2">
                    <label for="order_id_{{ $order->id }}">Order ID</label>
                    <input id="order_id_{{ $order->id }}" name="order_id" class="form-control form-control-sm" value="{{ $order->order_id }}">
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="order_date_{{ $order->id }}">Date</label>
                    <input id="order_date_{{ $order->id }}" type="date" name="order_date" class="form-control form-control-sm" value="{{ $order->order_date?->toDateString() }}">
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="customer_id_{{ $order->id }}">Customer ID</label>
                    <input id="customer_id_{{ $order->id }}" name="customer_id" class="form-control form-control-sm" value="{{ $order->customer_id }}">
                </div>
                <div class="form-group col-6 col-md-3">
                    <label for="customer_name_{{ $order->id }}">Customer name</label>
                    <input id="customer_name_{{ $order->id }}" name="customer_name" class="form-control form-control-sm" value="{{ $order->customer_name }}">
                </div>
                @foreach ([
                    'location' => ['Shop', ['MAJORSTUEN', 'ALNABRU']],
                    'type' => ['Type', ['MalProff MPP', 'FARGERIKE']],
                    'payment' => ['Payment', ['Invoice', 'Cash/Card']],
                ] as $field => [$label, $options])
                    <div class="form-group col-4 col-md-1" style="min-width: 130px;">
                        <label for="{{ $field }}_{{ $order->id }}">{{ $label }}</label>
                        <select id="{{ $field }}_{{ $order->id }}" name="{{ $field }}" class="form-control form-control-sm">
                            @if (! $order->{$field})<option value="">Choose</option>@endif
                            @foreach ($options as $option)
                                <option value="{{ $option }}" @selected($order->{$field} === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <table class="table table-sm mb-2">
                <thead><tr><th>Product ID or EAN</th><th>Name on the order</th><th>Name in your product list</th><th style="width: 110px;">Quantity</th></tr></thead>
                <tbody>
                    {{-- One spare row for a line that was missed. --}}
                    @foreach ([...$order->lines, ['code' => '', 'name' => '', 'quantity' => '']] as $index => $line)
                        <tr>
                            <td><input aria-label="Product ID" name="lines[{{ $index }}][code]" class="form-control form-control-sm" value="{{ $line['code'] }}"
                                oninput="this.closest('tr').querySelector('[data-registered]').textContent = 'Number changed: click Keep changes for later to see the name'"></td>
                            <td class="align-middle">{{ $line['name'] }}<input type="hidden" name="lines[{{ $index }}][name]" value="{{ $line['name'] }}"></td>
                            <td class="align-middle" data-registered>
                                @if ($line['code'])
                                    @if (isset($productNames[$line['code']]))
                                        {{ $productNames[$line['code']] ?: '(no name)' }}
                                    @else
                                        <span class="text-danger">Not registered</span>
                                    @endif
                                @endif
                            </td>
                            <td><input aria-label="Quantity" type="number" step="1" name="lines[{{ $index }}][quantity]" class="form-control form-control-sm" value="{{ $line['quantity'] }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <small class="text-muted d-block mb-2">Clear a product number to remove the line.</small>
            <button name="action" value="import" class="btn btn-primary btn-sm">Checked, save order</button>
            <button name="action" value="save" class="btn btn-outline-secondary btn-sm">Keep changes for later</button>
            <button name="action" value="reject" class="btn btn-outline-danger btn-sm">Reject order</button>
        </form>
    @empty
        <p class="text-muted">Nothing needs review.</p>
    @endforelse

    <div class="row mt-5">
        <div class="col-md-6">
            <h4>Upload order scans</h4>
            <form method="POST" action="{{ route('order-import.upload') }}" enctype="multipart/form-data"
                onsubmit="var b = this.querySelector('button'); b.disabled = true; b.textContent = 'Reading, this can take a few minutes';">
                @csrf
                <input type="file" name="order_files[]" accept="application/pdf" multiple required aria-label="Order PDFs" class="form-control-file mb-2">
                <select name="location" class="form-control form-control-sm mb-2" aria-label="Shop">
                    <option value="">Shop: find from the file</option>
                    <option value="MAJORSTUEN">MAJORSTUEN</option>
                    <option value="ALNABRU">ALNABRU</option>
                </select>
                <button class="btn btn-outline-primary btn-sm">Read orders</button>
            </form>
        </div>
        <div class="col-md-6">
            <h4>Upload customer file</h4>
            <form method="POST" action="{{ route('order-import.customers') }}" enctype="multipart/form-data">
                @csrf
                <input type="file" name="customer_file" accept=".csv,text/csv" required aria-label="Customer CSV" class="form-control-file mb-2">
                <small class="text-muted d-block mb-2">CSV with the columns Kundenr and Navn. Existing names are kept.</small>
                <button class="btn btn-outline-primary btn-sm">Import customers</button>
            </form>
        </div>
    </div>

    <h4 class="mt-5">Latest files</h4>
    <div class="table-responsive">
        <table class="table table-sm bg-white">
            <thead><tr><th>Received</th><th>File</th><th>From</th><th>Orders</th><th>Saved</th><th>Waiting</th><th>Notes</th><th></th></tr></thead>
            <tbody>
                @forelse ($files as $file)
                    <tr>
                        <td>{{ $file->created_at->timezone('Europe/Oslo')->format('Y-m-d H:i') }}</td>
                        <td><a href="{{ route('order-import.pdf', $file) }}" target="_blank" rel="noopener">{{ $file->filename }}</a></td>
                        <td>{{ $file->source }}</td>
                        <td>{{ $file->orders_count }}</td>
                        <td>{{ $file->imported_count }}</td>
                        <td>{{ $file->open_count }}</td>
                        <td>
                            @if ($file->status === 'failed')
                                <span class="text-danger">Not read: {{ $file->error }}</span>
                            @endif
                            @foreach ($file->notes ?? [] as $note)
                                <div>{{ $note }}</div>
                            @endforeach
                        </td>
                        <td><a href="{{ route('order-import.csv', $file) }}">CSV</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No files yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
