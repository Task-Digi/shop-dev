<?php

namespace App\Http\Controllers;

use App\Services\BiginService;
use App\Services\SmsGatewayService;
use Illuminate\Http\Request;
use Throwable;

class SmsController extends Controller
{
    public function index(Request $request)
    {
        $prefillContactId = trim((string) $request->query(
            'CustomerID',
            $request->query('customer_id', $request->query('contact_id', ''))
        ));

        $prefillDestination = trim((string) $request->query(
            'mobile',
            $request->query('mobil', $request->query('recipient', $request->query('destination', '')))
        ));

        $prefillMessage = (string) $request->query('message', $request->query('text', ''));

        return view('sms.index', [
            'prefillContactId' => $prefillContactId,
            'prefillDestination' => $prefillDestination,
            'prefillMessage' => $prefillMessage,
        ]);
    }

    public function send(Request $request, SmsGatewayService $smsGateway, BiginService $bigin)
    {
        $biginContactId = trim((string) $request->input('bigin_contact_id', ''));

        $request->merge([
            'destination' => preg_replace('/\D+/', '', (string) $request->input('destination')),
            'bigin_contact_id' => $biginContactId !== '' ? $biginContactId : null,
        ]);

        $data = $request->validate([
            'destination' => ['required', 'digits_between:8,15'],
            'message' => ['required', 'string', 'max:1000'],
            'bigin_contact_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        try {
            $result = $smsGateway->send($data['destination'], $data['message']);
        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput()
                ->withErrors(['sms' => $exception->getMessage()]);
        }

        // Write an "SMS Sendt" note back to Bigin CRM (confirmed send only).
        // Never let a CRM failure interrupt or undo the SMS that already went out.
        if (! $smsGateway->isDeliveryConfirmed($result)) {
            $crmNote = [
                'status' => 'skipped',
                'module' => null,
                'record_id' => null,
                'record_name' => null,
                'message' => 'CRM note was skipped because the SMS gateway reported a delivery error.',
            ];
        } else {
            try {
                $crmNote = $bigin->logSmsNote(
                    $data['destination'],
                    $data['message'],
                    $data['bigin_contact_id'] ?? null
                );
            } catch (Throwable $exception) {
                report($exception);

                $crmNote = [
                    'status' => 'failed',
                    'module' => null,
                    'record_id' => $data['bigin_contact_id'] ?? null,
                    'record_name' => null,
                    'message' => 'SMS was sent, but could not add the note in Bigin CRM.',
                ];
            }
        }

        $successMessage = $crmNote['status'] === 'saved'
            ? ($crmNote['record_name']
                ? "SMS sent and saved to Bigin CRM Notes ({$crmNote['record_name']})."
                : 'SMS sent and saved to Bigin CRM Notes.')
            : 'The SMS gateway request completed.';

        return back()
            ->with('success', $successMessage)
            ->with('sms_result', $result)
            ->with('crm_note', $crmNote);
    }
}
