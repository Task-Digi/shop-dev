@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-4">
    @include('layouts.nav_bar')

    <div class="container px-0 mt-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h1 class="h3 mb-1">User Access</h1>
                <p class="text-muted small mb-0">
                    Add staff emails here so they can sign in with Shop Secure IVS and use SMS Solution. Enable Orders access if they also need Order Delivery.
                </p>
            </div>
            <a href="{{ route('order-delivery.index') }}" class="btn btn-outline-secondary">Back to Orders</a>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white font-weight-bold">Add Staff / Create User</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.users.store') }}">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="new-name">Name</label>
                            <input id="new-name" name="name" value="{{ old('name') }}" class="form-control" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="new-email">Email</label>
                            <input id="new-email" name="email" type="email" value="{{ old('email') }}" class="form-control" required>
                        </div>
                        <div class="form-group col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input name="orders_enabled" value="1" type="checkbox" id="new-orders" class="form-check-input" @checked(old('orders_enabled'))>
                                <label for="new-orders" class="form-check-label">Orders access</label>
                            </div>
                        </div>
                    </div>
                    <button class="btn btn-primary">Create user</button>
                </form>
            </div>
        </div>

        @foreach($users as $user)
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.users.update', $user) }}">
                        @csrf @method('PUT')
                        <div class="form-row align-items-end">
                            <div class="form-group col-md-4">
                                <label for="name-{{ $user->id }}">Name</label>
                                <input id="name-{{ $user->id }}" name="name" value="{{ $user->name }}" class="form-control" required>
                            </div>
                            <div class="form-group col-md-4">
                                <label for="email-{{ $user->id }}">Email</label>
                                <input id="email-{{ $user->id }}" name="email" value="{{ $user->email }}" type="email" class="form-control" required>
                            </div>
                            <div class="form-group col-md-4">
                                <div class="form-check">
                                    <input name="is_active" value="1" type="checkbox" id="active-{{ $user->id }}" class="form-check-input" @checked($user->is_active) @disabled($user->is_admin)>
                                    <label for="active-{{ $user->id }}" class="form-check-label">Active (can log in &amp; use SMS)</label>
                                </div>
                                <div class="form-check">
                                    <input name="orders_enabled" value="1" type="checkbox" id="orders-{{ $user->id }}" class="form-check-input" @checked($user->is_admin || $user->services->contains('slug', 'orders')) @disabled($user->is_admin)>
                                    <label for="orders-{{ $user->id }}" class="form-check-label">Orders access</label>
                                </div>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm">Save</button>
                        @if($user->is_admin)<span class="badge badge-dark ml-2">Administrator</span>@endif
                    </form>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
