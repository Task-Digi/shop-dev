@extends('layouts.app')

@push('styles')
<style>
    .users-page-shell {
        max-width: 1080px;
        margin: 0 auto;
    }

    .users-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
        margin-bottom: 18px;
    }

    .users-heading-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 4px;
    }

    .users-title {
        font-size: 24px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        line-height: 1.2;
    }

    .users-count-pill {
        display: inline-flex;
        align-items: center;
        padding: 3px 10px;
        border-radius: 999px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 600;
    }

    .users-subtitle {
        font-size: 13px;
        color: #64748b;
        margin: 0;
        line-height: 1.45;
    }

    .users-back-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 40px;
        padding: 8px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none !important;
        white-space: nowrap;
        flex-shrink: 0;
        transition: border-color .15s ease, background-color .15s ease, color .15s ease;
    }

    .users-back-btn:hover {
        border-color: #93c5fd;
        background: #eff6ff;
        color: #1d4ed8;
    }

    .users-alert {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        border-radius: 11px;
        padding: 12px 14px;
        font-size: 14px;
        margin-bottom: 16px;
        border: 1px solid transparent;
    }

    .users-alert i {
        margin-top: 2px;
        flex-shrink: 0;
    }

    .users-alert-success {
        background: #f0fdf4;
        border-color: #bbf7d0;
        color: #166534;
    }

    .users-alert-danger {
        background: #fef2f2;
        border-color: #fecaca;
        color: #991b1b;
    }

    .users-card {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
        margin-bottom: 16px;
        overflow: hidden;
    }

    .users-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 14px 20px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
    }

    .users-card-title {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 15px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
    }

    .users-card-title i {
        color: #2563eb;
    }

    .users-card-body {
        padding: 18px 20px;
    }

    .users-create-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr) auto;
        gap: 14px;
        align-items: end;
    }

    .users-edit-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr) minmax(220px, 0.95fr);
        gap: 14px;
        align-items: start;
    }

    .users-label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        margin-bottom: 5px;
    }

    .users-input {
        width: 100%;
        min-height: 42px;
        padding: 9px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        background: #fff;
        color: #0f172a;
        font-size: 14px;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .users-input:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    .users-check-pill {
        display: flex;
        align-items: center;
        gap: 9px;
        min-height: 42px;
        padding: 8px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #f8fafc;
        color: #334155;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        margin: 0;
        user-select: none;
    }

    .users-check-pill input[type="checkbox"] {
        width: 16px;
        height: 16px;
        margin: 0;
        flex-shrink: 0;
        cursor: pointer;
    }

    .users-check-stack {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .users-identity {
        display: flex;
        align-items: center;
        gap: 11px;
        min-width: 0;
    }

    .users-avatar {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        text-transform: uppercase;
    }

    .users-avatar.is-admin {
        background: #0f172a;
        border-color: #0f172a;
        color: #fff;
    }

    .users-meta {
        min-width: 0;
    }

    .users-name-preview {
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        word-break: break-word;
    }

    .users-submeta {
        font-size: 12px;
        color: #64748b;
        word-break: break-all;
    }

    .users-badges {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
    }

    .users-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .users-badge-admin {
        background: #0f172a;
        color: #fff;
    }

    .users-badge-active {
        background: #dcfce7;
        color: #166534;
    }

    .users-badge-inactive {
        background: #f1f5f9;
        color: #475569;
    }

    .users-badge-you {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
    }

    .users-card-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px 20px;
        border-top: 1px solid #f1f5f9;
        background: #fcfdff;
    }

    .users-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 40px;
        padding: 8px 16px;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        margin: 0;
        border: 1px solid transparent;
        transition: background-color .15s ease, border-color .15s ease, color .15s ease;
    }

    .users-btn-primary {
        background: #2563eb;
        border-color: #2563eb;
        color: #fff;
        box-shadow: 0 3px 10px rgba(37, 99, 235, 0.2);
    }

    .users-btn-primary:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
    }

    .users-btn-danger {
        background: #fff;
        border-color: #fecaca;
        color: #dc2626;
    }

    .users-btn-danger:hover {
        background: #fef2f2;
        border-color: #ef4444;
        color: #b91c1c;
    }

    .users-protected-note {
        font-size: 12px;
        color: #94a3b8;
        font-weight: 500;
    }

    .users-section-label {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin: 22px 0 10px;
    }

    .users-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1060;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(3px);
    }

    .users-modal-backdrop.is-open {
        display: flex;
    }

    .users-modal-dialog {
        width: 100%;
        max-width: 420px;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.24);
        overflow: hidden;
        animation: usersModalIn .16s ease-out;
    }

    @keyframes usersModalIn {
        from {
            opacity: 0;
            transform: translateY(8px) scale(0.98);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .users-modal-body {
        padding: 24px 24px 18px;
        text-align: center;
    }

    .users-modal-icon {
        width: 52px;
        height: 52px;
        margin: 0 auto 14px;
        border-radius: 999px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #dc2626;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    .users-modal-title {
        font-size: 18px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 8px;
    }

    .users-modal-text {
        font-size: 14px;
        color: #475569;
        line-height: 1.5;
        margin: 0 0 14px;
    }

    .users-modal-target {
        padding: 10px 12px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        text-align: left;
    }

    .users-modal-target-name {
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }

    .users-modal-target-email {
        font-size: 13px;
        color: #64748b;
        word-break: break-all;
    }

    .users-modal-footer {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        padding: 14px 20px;
        border-top: 1px solid #f1f5f9;
        background: #f8fafc;
    }

    .users-btn-cancel {
        background: #fff;
        border-color: #cbd5e1;
        color: #334155;
    }

    .users-btn-cancel:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
    }

    .users-btn-danger-solid {
        background: #dc2626;
        border-color: #dc2626;
        color: #fff;
        box-shadow: 0 3px 10px rgba(220, 38, 38, 0.22);
    }

    .users-btn-danger-solid:hover {
        background: #b91c1c;
        border-color: #b91c1c;
    }

    .users-btn-danger-solid:disabled {
        opacity: 0.7;
        cursor: not-allowed;
    }

    @media (max-width: 575.98px) {
        .users-modal-body {
            padding: 20px 18px 16px;
        }

        .users-modal-footer {
            flex-direction: column-reverse;
            padding: 14px 16px;
        }

        .users-modal-footer .users-btn {
            width: 100%;
            min-height: 44px;
            font-size: 14px;
        }
    }

    @media (max-width: 991.98px) {
        .users-create-grid,
        .users-edit-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .users-create-grid .users-check-wrap,
        .users-edit-grid .users-permissions-wrap {
            grid-column: 1 / -1;
        }
    }

    @media (max-width: 575.98px) {
        .users-header {
            flex-direction: column;
            align-items: stretch;
        }

        .users-title {
            font-size: 20px;
        }

        .users-back-btn {
            width: 100%;
        }

        .users-card-header {
            flex-direction: column;
            align-items: flex-start;
            padding: 14px 16px;
        }

        .users-card-body {
            padding: 16px;
        }

        .users-card-footer {
            padding: 12px 16px;
            flex-wrap: wrap;
        }

        .users-create-grid,
        .users-edit-grid {
            grid-template-columns: 1fr;
        }

        .users-input {
            font-size: 16px;
            min-height: 44px;
        }

        .users-btn-create {
            width: 100%;
            min-height: 44px;
            font-size: 14px;
        }

        .users-card-footer > .users-btn,
        .users-card-footer > form,
        .users-card-footer > form > .users-btn {
            flex: 1 1 120px;
            width: 100%;
            min-height: 44px;
        }
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-2 px-sm-3 px-md-4 py-3 py-md-4">
    @include('layouts.nav_bar')

    @php($activeAdminCount = $users->where('is_admin', true)->where('is_active', true)->count())

    <div class="users-page-shell mt-3 mt-md-4">
        <div class="users-header">
            <div>
                <div class="users-heading-row">
                    <h1 class="users-title">User Access</h1>
                    <span class="users-count-pill">{{ $users->count() }} {{ $users->count() === 1 ? 'user' : 'users' }}</span>
                </div>
                <p class="users-subtitle">
                    Add or remove staff accounts for Shop Secure IVS and SMS Solution. Enable Orders access if they also need Order Delivery.
                </p>
            </div>
            <a href="{{ route('order-delivery.index') }}" class="users-back-btn">
                <i class="fa fa-arrow-left" aria-hidden="true"></i>
                <span>Back to Orders</span>
            </a>
        </div>

        @if(session('success'))
            <div class="users-alert users-alert-success" role="status">
                <i class="fa fa-check-circle" aria-hidden="true"></i>
                <div>{{ session('success') }}</div>
            </div>
        @endif

        @if($errors->any())
            <div class="users-alert users-alert-danger" role="alert">
                <i class="fa fa-times-circle" aria-hidden="true"></i>
                <div>{{ $errors->first() }}</div>
            </div>
        @endif

        <div class="users-card">
            <div class="users-card-header">
                <h2 class="users-card-title">
                    <i class="fa fa-user-plus" aria-hidden="true"></i>
                    <span>Add Staff / Create User</span>
                </h2>
            </div>
            <div class="users-card-body">
                <form method="POST" action="{{ route('admin.users.store') }}">
                    @csrf
                    <div class="users-create-grid">
                        <div>
                            <label for="new-name" class="users-label">Name</label>
                            <input id="new-name" name="name" value="{{ old('name') }}" class="users-input" placeholder="e.g. Ola Nordmann" required>
                        </div>
                        <div>
                            <label for="new-email" class="users-label">Email</label>
                            <input id="new-email" name="email" type="email" value="{{ old('email') }}" class="users-input" placeholder="name@company.no" required>
                        </div>
                        <div class="users-check-wrap">
                            <label class="users-check-pill" for="new-orders">
                                <input name="orders_enabled" value="1" type="checkbox" id="new-orders" @checked(old('orders_enabled'))>
                                <span>Orders access</span>
                            </label>
                        </div>
                    </div>

                    <div class="mt-3">
                        <button type="submit" class="users-btn users-btn-primary users-btn-create">
                            <i class="fa fa-plus" aria-hidden="true"></i>
                            <span>Create user</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="users-section-label">Registered Users</div>

        @foreach($users as $user)
            @php($isCurrentUser = auth()->id() === $user->id)
            @php($canDelete = ! $isCurrentUser && ! ($user->is_admin && $activeAdminCount <= 1))
            @php($initials = collect(preg_split('/\s+/', trim($user->name)) ?: [])->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') ?: 'U')

            <div class="users-card">
                <div class="users-card-header">
                    <div class="users-identity">
                        <span class="users-avatar {{ $user->is_admin ? 'is-admin' : '' }}" aria-hidden="true">{{ $initials }}</span>
                        <div class="users-meta">
                            <div class="users-name-preview">{{ $user->name }}</div>
                            <div class="users-submeta">
                                {{ $user->email }}
                                @if($user->last_login_at)
                                    · Last login {{ $user->last_login_at->format('d M Y, H:i') }}
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="users-badges">
                        @if($isCurrentUser)
                            <span class="users-badge users-badge-you">You</span>
                        @endif
                        @if($user->is_admin)
                            <span class="users-badge users-badge-admin">Administrator</span>
                        @endif
                        <span class="users-badge {{ $user->is_active ? 'users-badge-active' : 'users-badge-inactive' }}">
                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>

                <div class="users-card-body">
                    <form id="update-user-{{ $user->id }}" method="POST" action="{{ route('admin.users.update', $user) }}">
                        @csrf
                        @method('PUT')
                        <div class="users-edit-grid">
                            <div>
                                <label for="name-{{ $user->id }}" class="users-label">Name</label>
                                <input id="name-{{ $user->id }}" name="name" value="{{ $user->name }}" class="users-input" required>
                            </div>
                            <div>
                                <label for="email-{{ $user->id }}" class="users-label">Email</label>
                                <input id="email-{{ $user->id }}" name="email" value="{{ $user->email }}" type="email" class="users-input" required>
                            </div>
                            <div class="users-permissions-wrap">
                                <span class="users-label">Permissions</span>
                                <div class="users-check-stack">
                                    <label class="users-check-pill" for="active-{{ $user->id }}">
                                        <input name="is_active" value="1" type="checkbox" id="active-{{ $user->id }}" @checked($user->is_active) @disabled($user->is_admin)>
                                        <span>Active (login &amp; SMS)</span>
                                    </label>
                                    <label class="users-check-pill" for="orders-{{ $user->id }}">
                                        <input name="orders_enabled" value="1" type="checkbox" id="orders-{{ $user->id }}" @checked($user->is_admin || $user->services->contains('slug', 'orders')) @disabled($user->is_admin)>
                                        <span>Orders access</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="users-card-footer">
                    <button type="submit" form="update-user-{{ $user->id }}" class="users-btn users-btn-primary">
                        <i class="fa fa-check" aria-hidden="true"></i>
                        <span>Save</span>
                    </button>

                    @if($canDelete)
                        <form
                            id="delete-user-{{ $user->id }}"
                            method="POST"
                            action="{{ route('admin.users.destroy', $user) }}"
                            class="m-0"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="button"
                                class="users-btn users-btn-danger js-open-delete-modal"
                                data-delete-form="delete-user-{{ $user->id }}"
                                data-delete-user-name="{{ $user->name }}"
                                data-delete-user-email="{{ $user->email }}"
                            >
                                <i class="fa fa-trash" aria-hidden="true"></i>
                                <span>Delete</span>
                            </button>
                        </form>
                    @else
                        <span class="users-protected-note">
                            {{ $isCurrentUser ? 'Current account' : 'Protected admin' }}
                        </span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>

<div id="deleteUserModal" class="users-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle" aria-hidden="true">
    <div class="users-modal-dialog">
        <div class="users-modal-body">
            <div class="users-modal-icon" aria-hidden="true">
                <i class="fa fa-trash"></i>
            </div>
            <h2 id="deleteModalTitle" class="users-modal-title">Delete user?</h2>
            <p class="users-modal-text">
                They will immediately lose access to SHOP. This action cannot be undone.
            </p>
            <div class="users-modal-target">
                <div id="deleteModalUserName" class="users-modal-target-name"></div>
                <div id="deleteModalUserEmail" class="users-modal-target-email"></div>
            </div>
        </div>
        <div class="users-modal-footer">
            <button type="button" id="deleteModalCancelBtn" class="users-btn users-btn-cancel">Cancel</button>
            <button type="button" id="deleteModalConfirmBtn" class="users-btn users-btn-danger-solid">
                <i class="fa fa-trash" aria-hidden="true"></i>
                <span>Yes, Delete</span>
            </button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var modal = document.getElementById('deleteUserModal');
        var nameEl = document.getElementById('deleteModalUserName');
        var emailEl = document.getElementById('deleteModalUserEmail');
        var cancelBtn = document.getElementById('deleteModalCancelBtn');
        var confirmBtn = document.getElementById('deleteModalConfirmBtn');
        var activeFormId = null;

        if (!modal || !nameEl || !emailEl || !cancelBtn || !confirmBtn) {
            return;
        }

        function openModal(formId, userName, userEmail) {
            activeFormId = formId;
            nameEl.textContent = userName || '';
            emailEl.textContent = userEmail || '';
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<i class="fa fa-trash" aria-hidden="true"></i><span>Yes, Delete</span>';
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            cancelBtn.focus();
        }

        function closeModal() {
            activeFormId = null;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        document.querySelectorAll('.js-open-delete-modal').forEach(function (button) {
            button.addEventListener('click', function () {
                openModal(
                    button.getAttribute('data-delete-form'),
                    button.getAttribute('data-delete-user-name'),
                    button.getAttribute('data-delete-user-email')
                );
            });
        });

        cancelBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                closeModal();
            }
        });

        confirmBtn.addEventListener('click', function () {
            if (!activeFormId) {
                return;
            }
            var form = document.getElementById(activeFormId);
            if (!form) {
                closeModal();
                return;
            }
            confirmBtn.disabled = true;
            confirmBtn.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i><span>Deleting...</span>';
            form.submit();
        });
    })();
</script>
@endpush
