<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Minimal Zoho Bigin client for writing SMS notes onto Contact/Account records.
 * Failures never throw to the caller so CRM hiccups never block SMS sending.
 */
class BiginService
{
    private const TOKEN_CACHE_KEY = 'bigin_access_token';

    /** @var array<int, string> */
    private const ALLOWED_MODULES = ['Contacts', 'Accounts'];

    private string $accountsDomain;

    private string $apiDomain;

    private string $clientId;

    private string $clientSecret;

    private string $refreshToken;

    public function __construct()
    {
        $this->accountsDomain = rtrim(trim((string) config('bigin.accounts_domain')), '/');
        $this->apiDomain = rtrim(trim((string) config('bigin.api_domain')), '/');
        $this->clientId = trim((string) config('bigin.client_id'));
        $this->clientSecret = trim((string) config('bigin.client_secret'));
        $this->refreshToken = trim((string) config('bigin.refresh_token'));
    }

    public function isConfigured(): bool
    {
        return $this->accountsDomain !== ''
            && $this->apiDomain !== ''
            && $this->clientId !== ''
            && $this->clientSecret !== ''
            && $this->refreshToken !== '';
    }

    /**
     * Log a sent SMS as a note in Zoho Bigin CRM.
     * Uses an explicit contact/record ID when supplied, or searches by phone number.
     *
     * @return array{
     *     status: 'saved'|'not_found'|'failed'|'not_configured',
     *     module: ?string,
     *     record_id: ?string,
     *     record_name: ?string,
     *     message: string
     * }
     */
    public function logSmsNote(string $destination, string $message, ?string $contactId = null): array
    {
        if (! $this->isConfigured()) {
            return [
                'status' => 'not_configured',
                'module' => null,
                'record_id' => null,
                'record_name' => null,
                'message' => 'Bigin CRM is not configured, so no CRM note was created.',
            ];
        }

        $title = $this->formatNoteTitle($destination);
        $content = $this->formatNoteContent($message);
        $recordId = trim((string) $contactId);

        if ($recordId !== '') {
            $writeResult = $this->writeNote('Contacts', $recordId, $title, $content);

            if ($writeResult['ok']) {
                return [
                    'status' => 'saved',
                    'module' => 'Contacts',
                    'record_id' => $recordId,
                    'record_name' => null,
                    'message' => 'SMS note saved to Bigin CRM.',
                ];
            }

            // If a Company/Account CRM ID was provided instead of a Contact ID, retry on Accounts once.
            if ($writeResult['not_found']) {
                $accountResult = $this->writeNote('Accounts', $recordId, $title, $content);

                if ($accountResult['ok']) {
                    return [
                        'status' => 'saved',
                        'module' => 'Accounts',
                        'record_id' => $recordId,
                        'record_name' => null,
                        'message' => 'SMS note saved to Bigin CRM.',
                    ];
                }
            }

            return [
                'status' => 'failed',
                'module' => 'Contacts',
                'record_id' => $recordId,
                'record_name' => null,
                'message' => 'SMS was sent, but could not add the note in Bigin CRM.',
            ];
        }

        $lookup = $this->findRecordByPhone($destination);

        if ($lookup['status'] === 'found' && $lookup['record'] !== null) {
            $record = $lookup['record'];
            $writeResult = $this->writeNote($record['module'], $record['id'], $title, $content);

            if ($writeResult['ok']) {
                $label = $record['name'] ? " ({$record['name']})" : '';

                return [
                    'status' => 'saved',
                    'module' => $record['module'],
                    'record_id' => $record['id'],
                    'record_name' => $record['name'],
                    'message' => "SMS note saved to Bigin CRM{$label}.",
                ];
            }

            return [
                'status' => 'failed',
                'module' => $record['module'],
                'record_id' => $record['id'],
                'record_name' => $record['name'],
                'message' => 'SMS was sent, but could not add the note in Bigin CRM.',
            ];
        }

        if ($lookup['status'] === 'scope_missing') {
            return [
                'status' => 'failed',
                'module' => null,
                'record_id' => null,
                'record_name' => null,
                'message' => 'SMS was sent, but Bigin CRM contact lookup by phone is missing search permission. Pass a Bigin Contact ID or enable search scope on the Bigin token.',
            ];
        }

        if ($lookup['status'] === 'failed') {
            return [
                'status' => 'failed',
                'module' => null,
                'record_id' => null,
                'record_name' => null,
                'message' => 'SMS was sent, but Bigin CRM could not be reached to add the note.',
            ];
        }

        return [
            'status' => 'not_found',
            'module' => null,
            'record_id' => null,
            'record_name' => null,
            'message' => 'SMS was sent, but no matching contact was found in Bigin CRM for this mobile number.',
        ];
    }

    /**
     * Add a note to a Bigin Contact. Returns true only on a confirmed SUCCESS.
     */
    public function addContactNote(string $contactId, string $title, string $content): bool
    {
        return $this->writeNote('Contacts', $contactId, $title, $content)['ok'];
    }

    public function formatNoteTitle(string $destination): string
    {
        return "SMS Sendt: {$destination}";
    }

    /**
     * The note body is the message itself, cut off after the "Mvh <Name>"
     * sign-off so Bigin does not hide it behind "Show more".
     */
    public function formatNoteContent(string $message): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $message) ?: [];

        foreach ($lines as $i => $line) {
            if (! preg_match('/^\s*Mvh\b(.*)$/ui', $line, $m)) {
                continue;
            }

            $keep = $i;

            // "Mvh" alone on its line: keep the name that follows it.
            if (trim($m[1]) === '') {
                for ($j = $i + 1; $j < count($lines); $j++) {
                    if (trim($lines[$j]) !== '') {
                        $keep = $j;
                        break;
                    }
                }
            }

            return rtrim(implode("\n", array_slice($lines, 0, $keep + 1)));
        }

        return rtrim($message);
    }

    /**
     * Build phone search candidates covering international digits, E.164 (+),
     * and Norwegian 8-digit local numbers.
     *
     * @return array<int, string>
     */
    public function phoneLookupCandidates(string $destination): array
    {
        $digits = preg_replace('/\D+/', '', $destination) ?? '';

        if ($digits === '') {
            return [];
        }

        $candidates = [$digits, '+'.$digits];

        if (preg_match('/^47(\d{8})$/', $digits, $m)) {
            $candidates[] = $m[1];
        } elseif (preg_match('/^\d{8}$/', $digits)) {
            $candidates[] = '47'.$digits;
            $candidates[] = '+47'.$digits;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @return array{ok: bool, not_found: bool}
     */
    private function writeNote(string $module, string $recordId, string $title, string $content): array
    {
        $recordId = trim($recordId);

        if (! $this->isConfigured() || $recordId === '' || ! in_array($module, self::ALLOWED_MODULES, true)) {
            return ['ok' => false, 'not_found' => false];
        }

        $response = $this->authorizedRequest(
            'POST',
            "{$this->apiDomain}/bigin/v1/{$module}/{$recordId}/Notes",
            [
                'data' => [[
                    'Note_Title' => mb_substr($title, 0, 120),
                    'Note_Content' => $content,
                ]],
            ]
        );

        if (! $response) {
            return ['ok' => false, 'not_found' => false];
        }

        $body = $response->json();
        $code = is_array($body) ? ($body['data'][0]['code'] ?? $body['code'] ?? null) : null;

        if ($code === 'SUCCESS') {
            return ['ok' => true, 'not_found' => false];
        }

        $notFound = $response->status() === 404
            || in_array($code, ['INVALID_DATA', 'INVALID_URL_PATTERN'], true);

        Log::warning('Bigin CRM note creation failed', [
            'module' => $module,
            'record_id' => $recordId,
            'http_status' => $response->status(),
            'code' => $code,
        ]);

        return ['ok' => false, 'not_found' => $notFound];
    }

    /**
     * Search Contacts first, then Accounts, by normalized phone candidates.
     *
     * @return array{
     *     status: 'found'|'not_found'|'scope_missing'|'failed',
     *     record: ?array{module: string, id: string, name: ?string}
     * }
     */
    private function findRecordByPhone(string $destination): array
    {
        $candidates = $this->phoneLookupCandidates($destination);

        if ($candidates === []) {
            return ['status' => 'not_found', 'record' => null];
        }

        foreach (self::ALLOWED_MODULES as $module) {
            foreach ($candidates as $candidate) {
                $response = $this->authorizedRequest(
                    'GET',
                    "{$this->apiDomain}/bigin/v1/{$module}/search",
                    ['phone' => $candidate]
                );

                if (! $response) {
                    return ['status' => 'failed', 'record' => null];
                }

                if ($response->status() === 204) {
                    continue;
                }

                $body = $response->json();
                $code = is_array($body) ? ($body['code'] ?? null) : null;

                if ($code === 'OAUTH_SCOPE_MISMATCH' || $response->status() === 403) {
                    Log::warning('Bigin CRM phone search blocked by OAuth scope', [
                        'module' => $module,
                        'http_status' => $response->status(),
                        'code' => $code,
                    ]);

                    if ($module === 'Contacts') {
                        return ['status' => 'scope_missing', 'record' => null];
                    }

                    break;
                }

                if (! $response->successful()) {
                    Log::warning('Bigin CRM phone search failed', [
                        'module' => $module,
                        'http_status' => $response->status(),
                        'code' => $code,
                    ]);

                    if ($module === 'Contacts') {
                        return ['status' => 'failed', 'record' => null];
                    }

                    break;
                }

                $records = is_array($body) ? ($body['data'] ?? null) : null;

                if (is_array($records) && isset($records[0]['id'])) {
                    return [
                        'status' => 'found',
                        'record' => [
                            'module' => $module,
                            'id' => (string) $records[0]['id'],
                            'name' => $this->extractRecordName($module, $records[0]),
                        ],
                    ];
                }
            }
        }

        return ['status' => 'not_found', 'record' => null];
    }

    /** @param array<string, mixed> $record */
    private function extractRecordName(string $module, array $record): ?string
    {
        if ($module === 'Accounts') {
            $name = trim((string) ($record['Account_Name'] ?? ''));

            return $name !== '' ? $name : null;
        }

        $fullName = trim((string) ($record['Full_Name'] ?? ''));

        if ($fullName !== '') {
            return $fullName;
        }

        $combined = trim(trim((string) ($record['First_Name'] ?? '')).' '.trim((string) ($record['Last_Name'] ?? '')));

        return $combined !== '' ? $combined : null;
    }

    /**
     * Send an authorized request to Bigin, refreshing the cached token once on 401 INVALID_TOKEN.
     *
     * @param array<string, mixed> $payload
     */
    private function authorizedRequest(string $method, string $url, array $payload): ?Response
    {
        $usedCachedToken = Cache::has(self::TOKEN_CACHE_KEY);
        $token = $this->accessToken();

        if (! $token) {
            return null;
        }

        $response = $this->sendHttp($method, $url, $token, $payload);

        if (! $response) {
            return null;
        }

        $code = is_array($response->json()) ? ($response->json('code') ?? null) : null;

        if ($usedCachedToken && $response->status() === 401 && $code !== 'OAUTH_SCOPE_MISMATCH') {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $freshToken = $this->accessToken(true);

            if (! $freshToken) {
                return $response;
            }

            return $this->sendHttp($method, $url, $freshToken, $payload);
        }

        return $response;
    }

    /** @param array<string, mixed> $payload */
    private function sendHttp(string $method, string $url, string $token, array $payload): ?Response
    {
        try {
            $request = Http::withHeaders([
                'Authorization' => "Zoho-oauthtoken {$token}",
            ])->acceptJson()->connectTimeout(5)->timeout(15);

            return strtoupper($method) === 'GET'
                ? $request->get($url, $payload)
                : $request->asJson()->post($url, $payload);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Cached OAuth access token refreshed via the long-lived refresh token.
     * Only successful tokens are cached, so a transient failure is not sticky.
     */
    private function accessToken(bool $forceRefresh = false): ?string
    {
        if (! $forceRefresh) {
            $cached = Cache::get(self::TOKEN_CACHE_KEY);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post("{$this->accountsDomain}/oauth/v2/token", [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'refresh_token' => $this->refreshToken,
                ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        $token = $response->json('access_token');

        if (! is_string($token) || trim($token) === '') {
            Log::warning('Bigin CRM OAuth token refresh failed', [
                'http_status' => $response->status(),
                'error' => $response->json('error'),
            ]);

            return null;
        }

        // Tokens last 3600s; cache a little under that to be safe.
        Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addMinutes(50));

        return $token;
    }
}
