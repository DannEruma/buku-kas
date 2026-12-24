<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\TransactionAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionApiTest extends TestCase
{
    use RefreshDatabase;

    private function jsonHeaders(array $extra = []): array
    {
        return array_merge([
            'Accept' => 'application/json',
        ], $extra);
    }

    private function transactionPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'expense',
            'title' => 'Makan siang',
            'amount' => 25000,
            'category' => 'Makanan',
            'transaction_date' => '2026-12-24',
            'notes' => 'Kantin',
        ], $overrides);
    }

    public function test_lists_transactions_with_pagination_structure(): void
    {
        $this->withHeaders($this->jsonHeaders())
            ->getJson('/api/transactions')
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
                'links' => ['prev', 'next'],
                'summary' => ['total_income', 'total_expense', 'balance', 'count'],
            ]);
    }

    public function test_requires_json_content_type_for_write_requests(): void
    {
        $this->post('/api/transactions', $this->transactionPayload())
            ->assertStatus(415)
            ->assertJson(['message' => 'Content-Type must be application/json.']);
    }

    public function test_validates_transaction_payload_and_category_whitelist(): void
    {
        $this->postJson('/api/transactions', [
            'type' => 'expense',
            'title' => '',
            'amount' => 0,
            'category' => 'Gaji',
            'transaction_date' => '24-12-2026',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'amount', 'category', 'transaction_date']);
    }

    public function test_paginates_transactions_and_returns_global_summary(): void
    {
        Transaction::create($this->transactionPayload([
            'type' => 'income',
            'title' => 'Gaji',
            'amount' => 100000,
            'category' => 'Gaji',
            'transaction_date' => '2026-12-20',
        ]));

        for ($day = 21; $day <= 24; $day++) {
            Transaction::create($this->transactionPayload([
                'title' => 'Transaksi '.$day,
                'amount' => 10000,
                'transaction_date' => sprintf('2026-12-%02d', $day),
            ]));
        }

        config(['api.per_page' => 2, 'api.max_per_page' => 100]);

        $this->getJson('/api/transactions?page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('summary.count', 5)
            ->assertJsonPath('summary.total_income', 100000)
            ->assertJsonPath('summary.total_expense', 40000)
            ->assertJsonPath('summary.balance', 60000)
            ->assertJsonCount(2, 'data');
    }

    public function test_records_audit_trail_with_real_client_ip_for_create_update_delete(): void
    {
        $server = ['REMOTE_ADDR' => '127.0.0.1'];
        $headers = $this->jsonHeaders(['X-Forwarded-For' => '203.0.113.10']);

        $create = $this->withServerVariables($server)
            ->withHeaders($headers)
            ->postJson('/api/transactions', $this->transactionPayload());

        $create->assertCreated();
        $transactionId = $create->json('data.id');

        $createdAudit = TransactionAudit::query()
            ->where('transaction_id', $transactionId)
            ->where('action', 'created')
            ->first();

        $this->assertNotNull($createdAudit);
        $this->assertSame('203.0.113.10', $createdAudit->ip_address);
        $this->assertSame('expense', $createdAudit->new_values['type']);
        $this->assertNull($createdAudit->old_values);

        $this->withServerVariables($server)
            ->withHeaders($headers)
            ->putJson('/api/transactions/'.$transactionId, $this->transactionPayload([
                'title' => 'Makan malam',
                'amount' => 30000,
            ]))
            ->assertOk();

        $updatedAudit = TransactionAudit::query()
            ->where('transaction_id', $transactionId)
            ->where('action', 'updated')
            ->first();

        $this->assertNotNull($updatedAudit);
        $this->assertSame('Makan siang', $updatedAudit->old_values['title']);
        $this->assertSame('Makan malam', $updatedAudit->new_values['title']);
        $this->assertSame('203.0.113.10', $updatedAudit->ip_address);

        $this->withServerVariables($server)
            ->withHeaders($headers)
            ->deleteJson('/api/transactions/'.$transactionId)
            ->assertNoContent();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_audits', 3);

        $deletedAudit = TransactionAudit::query()
            ->where('transaction_id', $transactionId)
            ->where('action', 'deleted')
            ->first();

        $this->assertNotNull($deletedAudit);
        $this->assertSame('Makan malam', $deletedAudit->old_values['title']);
        $this->assertNull($deletedAudit->new_values);
        $this->assertSame('203.0.113.10', $deletedAudit->ip_address);
    }

    public function test_adds_security_headers_and_no_store_cache(): void
    {
        $response = $this->withHeaders($this->jsonHeaders())
            ->getJson('/api/transactions');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringContainsString(
            "default-src 'none'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_allows_configured_cors_origin_only(): void
    {
        $allowed = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/transactions');

        $allowed->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

        $blocked = $this->withHeaders([
            'Origin' => 'https://evil.example',
            'Accept' => 'application/json',
        ])->getJson('/api/transactions');

        $blocked->assertOk();
        $this->assertNotSame('https://evil.example', $blocked->headers->get('Access-Control-Allow-Origin'));
    }
}
