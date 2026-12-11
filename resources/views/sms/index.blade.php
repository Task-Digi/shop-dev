@extends('layouts.app')

@push('styles')
<style>
    .sms-page-shell {
        max-width: 720px;
        margin: 0 auto;
    }

    .sms-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        overflow: hidden;
    }

    .sms-card-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 20px 24px;
        border-bottom: 1px solid #e2e8f0;
        background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
    }

    .sms-title-wrap {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .sms-icon-badge {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }

    .sms-title {
        font-size: 20px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 2px;
        line-height: 1.25;
    }

    .sms-subtitle {
        font-size: 13px;
        color: #64748b;
        margin: 0;
        line-height: 1.4;
    }

    .sms-crm-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .sms-card-body {
        padding: 22px 24px 24px;
    }

    .sms-alert {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        border-radius: 11px;
        padding: 12px 14px;
        font-size: 14px;
        line-height: 1.45;
        margin-bottom: 16px;
        border: 1px solid transparent;
    }

    .sms-alert i {
        margin-top: 2px;
        flex-shrink: 0;
    }

    .sms-alert-success {
        background: #f0fdf4;
        border-color: #bbf7d0;
        color: #166534;
    }

    .sms-alert-warning {
        background: #fffbeb;
        border-color: #fde68a;
        color: #92400e;
    }

    .sms-alert-danger {
        background: #fef2f2;
        border-color: #fecaca;
        color: #991b1b;
    }

    .sms-field {
        margin-bottom: 18px;
    }

    .sms-label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        color: #334155;
        margin-bottom: 6px;
    }

    .sms-input-group {
        position: relative;
    }

    .sms-input-icon {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 15px;
        pointer-events: none;
    }

    .sms-input,
    .sms-textarea {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        color: #0f172a;
        font-size: 15px;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .sms-input {
        min-height: 46px;
        padding: 10px 14px 10px 40px;
    }

    .sms-textarea {
        padding: 12px 14px;
        min-height: 148px;
        line-height: 1.5;
        resize: vertical;
    }

    .sms-input:focus,
    .sms-textarea:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    .sms-hint-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 6px;
        font-size: 12px;
        color: #64748b;
    }

    .sms-counter-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        background: #f1f5f9;
        color: #475569;
        font-weight: 600;
        white-space: nowrap;
    }

    .sms-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        margin-top: 6px;
    }

    .sms-submit-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 46px;
        padding: 10px 24px;
        border: 1px solid #2563eb;
        border-radius: 10px;
        background: #2563eb;
        color: #fff;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        margin: 0;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.22);
        transition: background-color .15s ease, transform .15s ease, box-shadow .15s ease;
    }

    .sms-submit-btn:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
        transform: translateY(-1px);
    }

    .sms-submit-btn:disabled {
        opacity: 0.7;
        cursor: not-allowed;
        transform: none;
    }

    .sms-response-box {
        margin-top: 22px;
        padding-top: 18px;
        border-top: 1px solid #e2e8f0;
    }

    .sms-response-title {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 8px;
    }

    .sms-response-pre {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 12px 14px;
        margin: 0;
        font-size: 12px;
        color: #334155;
        overflow-x: auto;
        white-space: pre-wrap;
        word-break: break-word;
    }

    @media (max-width: 575.98px) {
        .sms-card {
            border-radius: 14px;
        }

        .sms-card-header {
            flex-direction: column;
            padding: 16px;
        }

        .sms-card-body {
            padding: 16px;
        }

        .sms-title {
            font-size: 18px;
        }

        .sms-input,
        .sms-textarea {
            font-size: 16px;
        }

        .sms-submit-btn {
            width: 100%;
            font-size: 15px;
        }

        .sms-hint-row {
            flex-wrap: wrap;
        }
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-2 px-sm-3 px-md-4 py-3 py-md-4">
    @include('layouts.nav_bar')

    @php($activeContactId = old('bigin_contact_id', $prefillContactId ?? ''))

    <div class="sms-page-shell mt-3 mt-md-4">
        <div class="sms-card">
            <div class="sms-card-header">
                <div class="sms-title-wrap">
                    <span class="sms-icon-badge" aria-hidden="true">
                        <i class="fa fa-commenting-o"></i>
                    </span>
                    <div>
                        <h1 class="sms-title">SMS Solution</h1>
                        <p class="sms-subtitle">Send SMS via Fabconcept and save message text automatically to Bigin CRM Notes.</p>
                    </div>
                </div>
                @if($activeContactId !== '')
                    <span class="sms-crm-pill">
                        <i class="fa fa-link" aria-hidden="true"></i>
                        CRM Linked
                    </span>
                @endif
            </div>

            <div class="sms-card-body">
                @if(session('success'))
                    <div class="sms-alert sms-alert-success" role="status">
                        <i class="fa fa-check-circle" aria-hidden="true"></i>
                        <div>{{ session('success') }}</div>
                    </div>
                @endif

                @php($crmNote = session('crm_note'))
                @if(is_array($crmNote) && ($crmNote['status'] ?? null) !== 'saved' && ! empty($crmNote['message']))
                    <div class="sms-alert sms-alert-warning" role="status">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                        <div>{{ $crmNote['message'] }}</div>
                    </div>
                @endif

                @if($errors->any())
                    <div class="sms-alert sms-alert-danger" role="alert">
                        <i class="fa fa-times-circle" aria-hidden="true"></i>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                <form id="smsSendForm" method="POST" action="{{ route('sms.send') }}">
                    @csrf
                    <input type="hidden" name="bigin_contact_id" value="{{ $activeContactId }}">

                    <div class="sms-field">
                        <label for="destination" class="sms-label">Mobile number</label>
                        <div class="sms-input-group">
                            <i class="fa fa-phone sms-input-icon" aria-hidden="true"></i>
                            <input
                                id="destination"
                                name="destination"
                                value="{{ old('destination', $prefillDestination ?? '') }}"
                                class="sms-input"
                                inputmode="tel"
                                autocomplete="tel"
                                placeholder="e.g. 4791234567"
                                required
                            >
                        </div>
                        <div class="sms-hint-row">
                            <span>Include country code (e.g. 47 for Norway).</span>
                        </div>
                    </div>

                    <div class="sms-field">
                        <label for="message" class="sms-label">Message</label>
                        <textarea
                            id="message"
                            name="message"
                            class="sms-textarea"
                            rows="5"
                            maxlength="1000"
                            placeholder="Write your SMS message..."
                            required
                        >{{ old('message', $prefillMessage ?? '') }}</textarea>
                        <div class="sms-hint-row">
                            <span id="smsCharCount">0 / 1000 characters</span>
                            <span id="smsSegmentBadge" class="sms-counter-badge">0 SMS</span>
                        </div>
                    </div>

                    <div class="sms-actions">
                        <button type="submit" id="smsSubmitBtn" class="sms-submit-btn">
                            <i class="fa fa-paper-plane" aria-hidden="true"></i>
                            <span>Send SMS</span>
                        </button>
                    </div>
                </form>

                @if(session('sms_result'))
                    <div class="sms-response-box">
                        <div class="sms-response-title">Gateway response</div>
                        <pre class="sms-response-pre">{{ json_encode(session('sms_result'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var messageEl = document.getElementById('message');
        var countEl = document.getElementById('smsCharCount');
        var segmentEl = document.getElementById('smsSegmentBadge');
        var formEl = document.getElementById('smsSendForm');
        var submitBtn = document.getElementById('smsSubmitBtn');

        function updateCounter() {
            if (!messageEl || !countEl || !segmentEl) {
                return;
            }
            var len = messageEl.value.length;
            var segments = len === 0 ? 0 : (len <= 160 ? 1 : Math.ceil(len / 153));
            countEl.textContent = len + ' / 1000 characters';
            segmentEl.textContent = segments + ' SMS';
        }

        if (messageEl) {
            messageEl.addEventListener('input', updateCounter);
            updateCounter();
        }

        if (formEl && submitBtn) {
            formEl.addEventListener('submit', function () {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i><span>Sending...</span>';
            });
        }
    })();
</script>
@endpush
