<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmsSolutionTest extends TestCase
{
    private const ENDPOINT = 'https://smsgateway.example.test/smsgateway.php';

    private const BIGIN_ACCOUNTS = 'https://accounts.zoho.example.test';

    private const BIGIN_API = 'https://www.zohoapis.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config()->set('services.sms_gateway', [
            'client_id' => '5',
            'api_key' => 'server-only-test-key',
            'endpoint' => self::ENDPOINT,
            'sender' => 'Fabconcept',
        ]);

        config()->set('bigin', [
            'client_id' => '',
            'client_secret' => '',
            'refresh_token' => '',
            'accounts_domain' => self::BIGIN_ACCOUNTS,
            'api_domain' => self::BIGIN_API,
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function test_sms_page_requires_login(): void
    {
        $this->get(route('sms.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_sms_page(): void
    {
        $this->configureBigin();

        $this->actingAs($this->user())
            ->get(route('sms.index'))
            ->assertOk()
            ->assertSee('SMS Solution')
            ->assertDontSee('Bigin Contact ID')
            ->assertDontSee('server-only-test-key')
            ->assertDontSee('bigin-secret-key')
            ->assertDontSee('bigin-refresh-token');
    }

    public function test_sms_page_prefills_query_parameters_from_bigin_links(): void
    {
        $this->actingAs($this->user())
            ->get(route('sms.index', [
                'CustomerID' => '649472000001736018',
                'mobile' => '4791234567',
                'message' => 'Hei, ordren din er klar.',
            ]))
            ->assertOk()
            ->assertSee('value="649472000001736018"', false)
            ->assertSee('value="4791234567"', false)
            ->assertSee('Hei, ordren din er klar.');
    }

    public function test_sms_is_sent_server_side_with_normalized_destination(): void
    {
        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-123',
            ]),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '+47 912 34 567',
                'message' => 'Your order has been shipped',
            ])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHas('sms_result', fn (array $result) => $result['transaction_id'] === 'tx-123');

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), self::ENDPOINT.'?')
            && $request['key'] === 'server-only-test-key'
            && $request['avs'] === 'Fabconcept'
            && $request['dest'] === '4791234567'
            && $request['msg'] === 'Your order has been shipped');
    }

    public function test_invalid_destination_is_rejected_without_calling_gateway(): void
    {
        Http::fake();

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '123',
                'message' => 'Test',
            ])
            ->assertSessionHasErrors('destination');

        Http::assertNothingSent();
    }

    public function test_rejected_gateway_credentials_are_reported_as_an_error(): void
    {
        Http::fake([
            self::ENDPOINT.'*' => Http::response('Client not found.'),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '4791234567',
                'message' => 'Test',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('sms');
    }

    public function test_sms_with_explicit_bigin_contact_id_saves_trimmed_note_in_bigin(): void
    {
        $this->configureBigin();

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-456',
            ]),
            self::BIGIN_ACCOUNTS.'/oauth/v2/token' => Http::response([
                'access_token' => 'fresh-bigin-token',
                'expires_in' => 3600,
            ]),
            self::BIGIN_API.'/bigin/v1/Contacts/649472000001736018/Notes' => Http::response([
                'data' => [[
                    'code' => 'SUCCESS',
                    'details' => ['id' => 'note-1'],
                ]],
            ]),
        ]);

        $message = "Hei,\nOrdren din er klar for henting.\n\nMvh\nTheepan\nFabconcept AS\nTlf: 12345678";

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '+47 912 34 567',
                'bigin_contact_id' => '649472000001736018',
                'message' => $message,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'SMS sent and saved to Bigin CRM Notes.')
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'saved'
                && $note['module'] === 'Contacts'
                && $note['record_id'] === '649472000001736018');

        Http::assertSent(fn (Request $request) => $request->url() === self::BIGIN_API.'/bigin/v1/Contacts/649472000001736018/Notes'
            && $request->hasHeader('Authorization', 'Zoho-oauthtoken fresh-bigin-token')
            && $request['data'][0]['Note_Title'] === 'SMS Sendt: 4791234567'
            && $request['data'][0]['Note_Content'] === "Hei,\nOrdren din er klar for henting.\n\nMvh\nTheepan");
    }

    public function test_sms_with_company_bigin_id_falls_back_to_accounts_notes(): void
    {
        $this->configureBigin();

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-457',
            ]),
            self::BIGIN_ACCOUNTS.'/oauth/v2/token' => Http::response([
                'access_token' => 'fresh-bigin-token',
            ]),
            self::BIGIN_API.'/bigin/v1/Contacts/649472000000389346/Notes' => Http::response([
                'data' => [[
                    'code' => 'INVALID_DATA',
                    'message' => 'the related id given seems to be invalid',
                ]],
            ], 400),
            self::BIGIN_API.'/bigin/v1/Accounts/649472000000389346/Notes' => Http::response([
                'data' => [[
                    'code' => 'SUCCESS',
                    'details' => ['id' => 'note-company-1'],
                ]],
            ]),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '4791234567',
                'bigin_contact_id' => '649472000000389346',
                'message' => "Hei!\nMvh Ola\nFooter line",
            ])
            ->assertRedirect()
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'saved'
                && $note['module'] === 'Accounts'
                && $note['record_id'] === '649472000000389346');

        Http::assertSent(fn (Request $request) => $request->url() === self::BIGIN_API.'/bigin/v1/Accounts/649472000000389346/Notes'
            && $request['data'][0]['Note_Content'] === "Hei!\nMvh Ola");
    }

    public function test_sms_without_contact_id_looks_up_contact_by_phone_and_saves_note(): void
    {
        $this->configureBigin();

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-789',
            ]),
            self::BIGIN_ACCOUNTS.'/oauth/v2/token' => Http::response([
                'access_token' => 'fresh-bigin-token',
            ]),
            self::BIGIN_API.'/bigin/v1/Contacts/search*' => function (Request $request) {
                if ($request['phone'] === '91234567') {
                    return Http::response([
                        'data' => [[
                            'id' => '649472000001741613',
                            'Full_Name' => 'Ola Nordmann',
                        ]],
                    ]);
                }

                return Http::response('', 204);
            },
            self::BIGIN_API.'/bigin/v1/Contacts/649472000001741613/Notes' => Http::response([
                'data' => [[
                    'code' => 'SUCCESS',
                ]],
            ]),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '+47 912 34 567',
                'message' => 'Your paint order is ready for pickup.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'SMS sent and saved to Bigin CRM Notes (Ola Nordmann).')
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'saved'
                && $note['record_id'] === '649472000001741613'
                && $note['record_name'] === 'Ola Nordmann');

        Http::assertSent(fn (Request $request) => $request->url() === self::BIGIN_API.'/bigin/v1/Contacts/649472000001741613/Notes'
            && $request['data'][0]['Note_Title'] === 'SMS Sendt: 4791234567'
            && $request['data'][0]['Note_Content'] === 'Your paint order is ready for pickup.');
    }

    public function test_bigin_failure_does_not_fail_a_sent_sms(): void
    {
        $this->configureBigin();

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-999',
            ]),
            self::BIGIN_ACCOUNTS.'/oauth/v2/token' => Http::response([
                'access_token' => 'fresh-bigin-token',
            ]),
            self::BIGIN_API.'/bigin/v1/Contacts/search*' => Http::response([
                'code' => 'OAUTH_SCOPE_MISMATCH',
                'message' => 'invalid oauth scope to access this URL',
            ], 401),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '4791234567',
                'message' => 'Test message',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'The SMS gateway request completed.')
            ->assertSessionHas('sms_result', fn (array $result) => $result['transaction_id'] === 'tx-999')
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'failed'
                && str_contains($note['message'], 'search permission'));
    }

    public function test_gateway_delivery_error_skips_creating_bigin_note(): void
    {
        $this->configureBigin();

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'error',
                'error_code' => 400,
                'description' => 'Invalid destination number',
            ]),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '4791234567',
                'bigin_contact_id' => '649472000001736018',
                'message' => 'Test message',
            ])
            ->assertRedirect()
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'skipped');

        Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), self::BIGIN_ACCOUNTS)
            || str_starts_with($request->url(), self::BIGIN_API));
    }

    public function test_expired_cached_bigin_token_is_refreshed_and_retried(): void
    {
        $this->configureBigin();
        Cache::put('bigin_access_token', 'stale-token', now()->addMinutes(10));

        Http::fake([
            self::ENDPOINT.'*' => Http::response([
                'status' => 'success',
                'transaction_id' => 'tx-retry',
            ]),
            self::BIGIN_ACCOUNTS.'/oauth/v2/token' => Http::response([
                'access_token' => 'renewed-bigin-token',
            ]),
            self::BIGIN_API.'/bigin/v1/Contacts/649472000001736018/Notes' => Http::sequence()
                ->push(['code' => 'INVALID_TOKEN', 'message' => 'invalid oauth token'], 401)
                ->push(['data' => [['code' => 'SUCCESS']]], 201),
        ]);

        $this->actingAs($this->user())
            ->post(route('sms.send'), [
                'destination' => '4791234567',
                'bigin_contact_id' => '649472000001736018',
                'message' => 'Retry test',
            ])
            ->assertRedirect()
            ->assertSessionHas('crm_note', fn (array $note) => $note['status'] === 'saved');

        $this->assertSame('renewed-bigin-token', Cache::get('bigin_access_token'));
    }

    public function test_navbar_shows_sms_solution_and_login_to_guests(): void
    {
        $html = view('layouts.nav_bar')->render();

        $this->assertStringContainsString(route('sms.index'), $html);
        $this->assertStringContainsString('SMS Solution', $html);
        $this->assertStringContainsString(route('login'), $html);
        $this->assertStringNotContainsString(route('admin.users.index'), $html);
    }

    public function test_admin_can_add_staff_from_users_page_and_staff_can_use_sms(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('service_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id');
            $table->foreignId('user_id');
            $table->timestamps();
        });

        Service::create(['name' => 'Orders', 'slug' => 'orders']);

        $admin = User::create([
            'name' => 'Shop Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('unused-password'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Add Staff / Create User')
            ->assertSee('SMS Solution');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Store Staff',
                'email' => 'staff@example.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $staff = User::where('email', 'staff@example.com')->firstOrFail();

        $this->assertTrue($staff->is_active);
        $this->assertFalse($staff->is_admin);

        $this->actingAs($staff)
            ->get(route('sms.index'))
            ->assertOk()
            ->assertSee('SMS Solution');
    }

    public function test_admin_can_delete_staff_user_but_cannot_delete_own_account(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('service_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id');
            $table->foreignId('user_id');
            $table->timestamps();
        });

        $orders = Service::create(['name' => 'Orders', 'slug' => 'orders']);

        $admin = User::create([
            'name' => 'Shop Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('unused-password'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        $staff = User::create([
            'name' => 'Store Staff',
            'email' => 'staff@example.com',
            'password' => bcrypt('unused-password'),
            'is_admin' => false,
            'is_active' => true,
        ]);
        $staff->services()->attach($orders);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('id="deleteUserModal"', false)
            ->assertSee('data-delete-user-email="staff@example.com"', false)
            ->assertDontSee('data-delete-user-email="admin@example.com"', false)
            ->assertSee('Current account');

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertRedirect()
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $staff))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        $this->assertDatabaseMissing('service_user', ['user_id' => $staff->id]);
    }

    private function configureBigin(): void
    {
        config()->set('bigin', [
            'client_id' => 'bigin-client-id',
            'client_secret' => 'bigin-secret-key',
            'refresh_token' => 'bigin-refresh-token',
            'accounts_domain' => self::BIGIN_ACCOUNTS,
            'api_domain' => self::BIGIN_API,
        ]);
    }

    private function user(): User
    {
        return User::create([
            'name' => 'SMS User',
            'email' => 'sms-user@example.com',
            'password' => bcrypt('unused-password'),
            'is_active' => true,
        ]);
    }
}
