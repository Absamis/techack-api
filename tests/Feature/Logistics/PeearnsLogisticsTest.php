<?php

namespace Tests\Feature\Logistics;

use App\Enums\ErrandStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\LogisticsErrand;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PeearnsLogisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.peearns.base_url' => 'https://peearns.test/api/bus/v1',
            'services.peearns.api_key' => 'prns_pktest_123',
            'services.peearns.api_secret' => 'prns_sktest_secret',
            'services.peearns.webhook_secret' => 'prns_sktest_secret',
        ]);
    }

    public function test_locations_and_quote_endpoints_cache_token_and_filter_active_locations(): void
    {
        Http::fake([
            'https://peearns.test/api/bus/v1/auth/token' => Http::response([
                'status' => '00',
                'message' => 'Access token generated',
                'data' => [
                    'access_token' => 'peearns-token-abc',
                    'expires_at' => time() + 3600,
                ],
                'errors' => [],
            ], 200),
            'https://peearns.test/api/bus/v1/utils/locations*' => Http::response([
                'status' => '00',
                'message' => 'Locations fetched',
                'data' => [
                    [
                        'id' => 1,
                        'name' => 'FUNAAB',
                        'type' => 'university',
                        'locations' => [
                            ['id' => 1, 'name' => 'Computer Science', 'status' => 1],
                            ['id' => 2, 'name' => 'Closed Gate', 'status' => 0],
                        ],
                    ],
                ],
                'errors' => [],
            ], 200),
            'https://peearns.test/api/bus/v1/errand-quote' => Http::response([
                'status' => '00',
                'message' => 'Errand quote fetched',
                'data' => [
                    'from_location' => 1,
                    'to_location' => 7,
                    'amount' => 1500,
                    'service_charge' => 100,
                    'charges' => 50,
                    'additional_options' => [],
                ],
                'errors' => [],
            ], 200),
        ]);

        $this->getJson('/api/logistics/locations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.locations')
            ->assertJsonPath('data.0.locations.0.name', 'Computer Science');

        $this->postJson('/api/logistics/quote', [
            'from_location_id' => 1,
            'to_location_id' => 7,
            'service_amount' => 1500,
        ])->assertOk()
            ->assertJsonPath('data.amount', 1500)
            ->assertJsonPath('data.service_charge', 100);

        // /auth/token should have been called only ONCE because the token is cached
        Http::assertSentCount(3);
    }

    public function test_customer_can_create_verify_payment_assign_runner_chat_and_topup_standalone_errand(): void
    {
        Http::fake([
            'https://peearns.test/api/bus/v1/auth/token' => Http::response([
                'status' => '00',
                'data' => ['access_token' => 'peearns-tok', 'expires_at' => time() + 3600],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errand-quote' => Http::response([
                'status' => '00',
                'data' => ['amount' => 2000, 'service_charge' => 100, 'charges' => 0],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/create-errand' => Http::response([
                'status' => '00',
                'message' => 'Errand successfully created',
                'data' => [
                    'errand_details' => [
                        'id' => 202,
                        'errand_id' => '955321',
                        'status' => 'pending',
                        'total_amount' => 2100,
                        'completion_code' => '8299',
                        'from_location' => ['id' => 1, 'name' => 'Computer Science'],
                        'to_location' => ['id' => 7, 'name' => 'School Gate'],
                    ],
                    'payment_details' => [
                        'payment_url' => 'https://checkout.paystack.com/test123',
                        'reference' => 'PRN-PAY-111',
                    ],
                ],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/verify-transaction/PRN-PAY-111' => Http::response([
                'status' => '00',
                'data' => ['status' => 'successful', 'transaction_id' => 'PRN-PAY-111'],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errands/955321' => Http::response([
                'status' => '00',
                'data' => [
                    'id' => 202,
                    'errand_id' => '955321',
                    'status' => 'confirmed',
                    'total_amount' => 2100,
                    'completion_code' => '8299',
                    'runner_requests' => [
                        ['id' => 44, 'status' => 'pending', 'user' => ['username' => 'kunle_runs']],
                    ],
                    'errand_runner' => null,
                ],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errands/955321/update-runner' => Http::response([
                'status' => '00',
                'data' => ['id' => 44, 'errand_run_status' => 'assigned'],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errands/955321/topup' => Http::response([
                'status' => '00',
                'data' => [
                    'errand_details' => [
                        'errand_id' => '955321',
                        'status' => 'confirmed',
                        'topup_amount' => 500,
                        'total_amount' => 2600,
                    ],
                    'payment_details' => ['payment_url' => 'https://checkout.paystack.com/topup'],
                ],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errands/955321/load-conversations/44' => Http::response([
                'status' => '00',
                'data' => ['unread_count' => 0, 'messages' => ['data' => []]],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errands/955321/send-chat/44' => Http::response([
                'status' => '00',
                'data' => ['id' => 605, 'message' => 'I am at the gate'],
                'errors' => [],
            ]),
        ]);

        $customer = User::factory()->create();
        $otherUser = User::factory()->create();

        Sanctum::actingAs($customer);

        $createRes = $this->postJson('/api/logistics/errands', [
            'from_location_id' => 1,
            'to_location_id' => 7,
            'description' => 'Deliver laptop charger',
            'note' => 'Call on arrival',
            'service_amount' => 2000,
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('errand.errand_id', '955321')
            ->assertJsonPath('errand.payment_url', 'https://checkout.paystack.com/test123')
            ->assertJsonPath('errand.completion_code', '8299')
            ->assertJsonPath('errand.amount_charge', 2100);

        $errandId = $createRes->json('errand.id');

        // Verify payment (errand now confirmed, runner_requests present, errand_runner is still null)
        $this->postJson('/api/logistics/errands/verify-payment', [
            'reference' => 'PRN-PAY-111',
        ])->assertOk()
            ->assertJsonPath('errand.payment_status', 'paid')
            ->assertJsonPath('errand.status', ErrandStatus::Confirmed->value)
            ->assertJsonPath('errand.errand_runner', null);

        // Chat is blocked before an errand_runner is assigned
        $this->getJson("/api/logistics/errands/{$errandId}/chat/44")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You can only chat after assigning a runner to this errand.');

        // Assign runner from runner_requests
        $this->putJson("/api/logistics/errands/{$errandId}/runner", [
            'request_id' => 44,
            'status' => 'assigned',
        ])->assertOk()
            ->assertJsonPath('errand.errand_runner.id', 44)
            ->assertJsonPath('errand.status', ErrandStatus::Assigned->value);

        // Topup
        $this->postJson("/api/logistics/errands/{$errandId}/topup", [
            'amount' => 500,
        ])->assertOk()
            ->assertJsonPath('errand.topup_amount', 500)
            ->assertJsonPath('payment_details.payment_url', 'https://checkout.paystack.com/topup');

        // Load & send chat
        $this->getJson("/api/logistics/errands/{$errandId}/chat/44")->assertOk();
        $this->postJson("/api/logistics/errands/{$errandId}/chat/44", [
            'message' => 'I am at the gate',
        ])->assertOk()
            ->assertJsonPath('data.message', 'I am at the gate');

        // Another user cannot view or manage this errand
        Sanctum::actingAs($otherUser);
        $this->getJson("/api/logistics/errands/{$errandId}")->assertForbidden();
        $this->postJson("/api/logistics/errands/{$errandId}/chat/44", ['message' => 'Hi'])->assertForbidden();
    }

    public function test_vendor_can_dispatch_order_via_peearns_and_webhook_syncs_order_status(): void
    {
        Http::fake([
            'https://peearns.test/api/bus/v1/auth/token' => Http::response([
                'status' => '00',
                'data' => ['access_token' => 'peearns-vendor-tok', 'expires_at' => time() + 3600],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/errand-quote' => Http::response([
                'status' => '00',
                'data' => ['amount' => 1200, 'service_charge' => 0, 'charges' => 0],
                'errors' => [],
            ]),
            'https://peearns.test/api/bus/v1/create-errand' => Http::response([
                'status' => '00',
                'data' => [
                    'errand_details' => [
                        'id' => 305,
                        'errand_id' => '712303',
                        'status' => 'pending',
                        'total_amount' => 1200,
                        'completion_code' => '4411',
                    ],
                    'payment_details' => [
                        'payment_url' => 'https://checkout.paystack.com/ord305',
                        'reference' => 'PRN-ORD-REF',
                    ],
                ],
                'errors' => [],
            ]),
        ]);

        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create([
            'user_id' => $vendorUser->id,
            'peearns_location_id' => 1,
            'peearns_location_name' => 'Computer Science',
        ]);
        $product = Product::factory()->forVendor($vendor)->create();
        $customer = User::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'peearns_location_id' => 7,
            'peearns_location_name' => 'Motion Ground',
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Paid,
        ]);
        $item = OrderItem::factory()->forProduct($product, 1)->create([
            'order_id' => $order->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $dispatchRes = $this->postJson("/api/vendor/orders/{$order->id}/dispatch-peearns");

        $dispatchRes->assertCreated()
            ->assertJsonPath('errand.errand_id', '712303')
            ->assertJsonPath('errand.from_location_id', 1)
            ->assertJsonPath('errand.to_location_id', 7);

        // Vendor does not receive recipient-only completion_code unless also customer
        $this->assertArrayNotHasKey('completion_code', $dispatchRes->json('errand'));

        $this->assertSame('Peearns', $item->fresh()->carrier);
        $this->assertSame('712303', $item->fresh()->tracking_number);

        // Invalid webhook signature is rejected
        $ongoingPayload = json_encode([
            'event' => 'errand.ongoing',
            'payload' => [
                '_id' => 'evt-ongoing-1',
                'timestamp' => '2026-12-12T10:00:00Z',
                'data' => [
                    'errand_id' => '712303',
                    'status' => 'ongoing',
                    'started_at' => '2026-12-12 10:00:00',
                ],
            ],
        ]);

        $this->call('POST', '/api/webhooks/peearns', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => 'invalid-sig',
        ], $ongoingPayload)->assertUnauthorized();

        // Valid HMAC-SHA256 webhook transitions order item to Shipped
        $validSig = hash_hmac('sha256', $ongoingPayload, 'prns_sktest_secret');
        $this->call('POST', '/api/webhooks/peearns', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $validSig,
        ], $ongoingPayload)->assertOk();

        $this->assertSame(ErrandStatus::Ongoing, LogisticsErrand::where('errand_id', '712303')->first()->status);
        $this->assertSame(OrderStatus::Shipped, $item->fresh()->fulfillment_status);
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);

        // Completed webhook transitions order item & order to Delivered
        $completedPayload = json_encode([
            'event' => 'errand.completed',
            'payload' => [
                '_id' => 'evt-complete-1',
                'timestamp' => '2026-12-12T11:00:00Z',
                'data' => [
                    'errand_id' => '712303',
                    'status' => 'completed',
                    'completed_at' => '2026-12-12 11:00:00',
                ],
            ],
        ]);
        $completedSig = hash_hmac('sha256', $completedPayload, 'prns_sktest_secret');

        $this->call('POST', '/api/webhooks/peearns', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $completedSig,
        ], $completedPayload)->assertOk();

        $this->assertSame(OrderStatus::Delivered, $item->fresh()->fulfillment_status);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);

        // Customer CAN see completion_code on their order's errand
        Sanctum::actingAs($customer);
        $this->getJson('/api/logistics/errands/712303')
            ->assertOk()
            ->assertJsonPath('data.completion_code', '4411');

        // Admin can inspect all platform logistics errands
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin, ['admin']);
        $this->getJson('/api/admin/logistics/errands')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_upstream_peearns_auth_failure_returns_502_instead_of_401(): void
    {
        Http::fake([
            'https://peearns.test/api/bus/v1/auth/token' => Http::response([
                'status' => '01',
                'message' => 'Invalid Api Key and Secret',
                'errors' => [],
            ], 401),
        ]);

        $vendorUser = User::factory()->vendor()->create();
        Vendor::factory()->create(['user_id' => $vendorUser->id]);
        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->getJson('/api/vendor/logistics/locations')
            ->assertStatus(502)
            ->assertJsonPath('message', 'Invalid Api Key and Secret')
            ->assertJsonPath('peearns_status', '01');
    }
}
