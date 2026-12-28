<?php

namespace Storno\Laravel\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Storno\Laravel\DTOs\Client;
use Storno\Laravel\DTOs\Invoice;
use Storno\Laravel\DTOs\InvoiceLine;
use Storno\Laravel\Exceptions\StornoApiException;
use Storno\Laravel\StornoClient;
use Storno\Laravel\Tests\TestCase;

class StornoClientTest extends TestCase
{
    private StornoClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = $this->app->make(StornoClient::class);
    }

    // -----------------------------------------------------------------------
    // listCompanies
    // -----------------------------------------------------------------------

    public function test_list_companies_sends_correct_headers(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/companies' => Http::response(
                [['id' => 'comp-1', 'name' => 'My Company']],
                200
            ),
        ]);

        $result = $this->client->listCompanies();

        $this->assertCount(1, $result);
        $this->assertSame('comp-1', $result[0]['id']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://invoices.example.com/api/v1/companies'
                && $request->header('Authorization')[0] === 'test-api-key'
                && $request->header('X-Company')[0] === 'test-company-uuid';
        });
    }

    // -----------------------------------------------------------------------
    // createClient
    // -----------------------------------------------------------------------

    public function test_create_client_posts_correct_payload(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/clients' => Http::response([
                'client' => ['id' => 'client-123', 'name' => 'Acme SRL'],
                'existing' => false,
            ], 201),
        ]);

        $dto = new Client(
            name: 'Acme SRL',
            type: 'company',
            email: 'billing@acme.ro',
            country: 'RO',
            cui: '12345678',
        );

        $result = $this->client->createClient($dto);

        $this->assertSame('client-123', $result['client']['id']);
        $this->assertFalse($result['existing']);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://invoices.example.com/api/v1/clients'
                && $body['name'] === 'Acme SRL'
                && $body['cui'] === '12345678';
        });
    }

    // -----------------------------------------------------------------------
    // getClient
    // -----------------------------------------------------------------------

    public function test_get_client_builds_correct_url(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/clients/client-456' => Http::response([
                'id' => 'client-456',
                'name' => 'Test SRL',
            ], 200),
        ]);

        $result = $this->client->getClient('client-456');

        $this->assertSame('client-456', $result['id']);
    }

    // -----------------------------------------------------------------------
    // updateClient
    // -----------------------------------------------------------------------

    public function test_update_client_patches_only_given_fields(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/clients/client-456' => Http::response([
                'client' => ['id' => 'client-456', 'city' => 'Cluj-Napoca'],
                'invoicesUpdated' => 0,
            ], 200),
        ]);

        $result = $this->client->updateClient('client-456', ['city' => 'Cluj-Napoca']);

        $this->assertSame('Cluj-Napoca', $result['client']['city']);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'PATCH'
                && $request->url() === 'https://invoices.example.com/api/v1/clients/client-456'
                && $request->data() === ['city' => 'Cluj-Napoca'];
        });
    }

    // -----------------------------------------------------------------------
    // anafLookup
    // -----------------------------------------------------------------------

    public function test_anaf_lookup_sends_cui_as_query_param(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/clients/anaf-lookup*' => Http::response([
                'name' => 'ACME SA',
                'vatCode' => 'RO12345678',
            ], 200),
        ]);

        $result = $this->client->anafLookup('12345678');

        $this->assertSame('ACME SA', $result['name']);

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), 'anaf-lookup')
                && str_contains($request->url(), 'cui=12345678');
        });
    }

    // -----------------------------------------------------------------------
    // createInvoice
    // -----------------------------------------------------------------------

    public function test_create_invoice_posts_correct_payload(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices' => Http::response([
                'invoice' => [
                    'id' => 'inv-789',
                    'number' => 'FAC-2026-001',
                    'status' => 'draft',
                ],
            ], 201),
        ]);

        $dto = new Invoice(
            clientId: 'client-123',
            lines: [
                new InvoiceLine('Widget', 2, 100.0, 21.0),
            ],
            currency: 'RON',
            orderNumber: 'ORD-001',
        );

        $result = $this->client->createInvoice($dto);

        $this->assertSame('inv-789', $result['invoice']['id']);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://invoices.example.com/api/v1/invoices'
                && $body['clientId'] === 'client-123'
                && $body['currency'] === 'RON'
                && count($body['lines']) === 1
                && $body['lines'][0]['description'] === 'Widget';
        });
    }

    // -----------------------------------------------------------------------
    // issueInvoice
    // -----------------------------------------------------------------------

    public function test_issue_invoice_posts_to_correct_endpoint(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/inv-789/issue' => Http::response([
                'invoice' => ['id' => 'inv-789', 'status' => 'issued'],
            ], 200),
        ]);

        $result = $this->client->issueInvoice('inv-789');

        $this->assertSame('issued', $result['invoice']['status']);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://invoices.example.com/api/v1/invoices/inv-789/issue';
        });
    }

    // -----------------------------------------------------------------------
    // submitInvoice
    // -----------------------------------------------------------------------

    public function test_submit_invoice_posts_to_correct_endpoint(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/inv-789/submit' => Http::response([
                'invoice' => ['id' => 'inv-789', 'status' => 'submitted'],
            ], 200),
        ]);

        $result = $this->client->submitInvoice('inv-789');

        $this->assertSame('submitted', $result['invoice']['status']);
    }

    // -----------------------------------------------------------------------
    // syncInvoiceClient
    // -----------------------------------------------------------------------

    public function test_sync_invoice_client_posts_to_correct_endpoint(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/inv-abc/sync-client' => Http::response([
                'id' => 'inv-abc',
                'status' => 'rejected',
            ], 200),
        ]);

        $result = $this->client->syncInvoiceClient('inv-abc');

        $this->assertSame('inv-abc', $result['id']);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://invoices.example.com/api/v1/invoices/inv-abc/sync-client';
        });
    }

    // -----------------------------------------------------------------------
    // getInvoice
    // -----------------------------------------------------------------------

    public function test_get_invoice_builds_correct_url(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/inv-789' => Http::response([
                'id' => 'inv-789',
                'number' => 'FAC-2026-001',
            ], 200),
        ]);

        $result = $this->client->getInvoice('inv-789');

        $this->assertSame('FAC-2026-001', $result['number']);
    }

    // -----------------------------------------------------------------------
    // downloadPdf
    // -----------------------------------------------------------------------

    public function test_download_pdf_returns_binary_content(): void
    {
        $fakePdf = '%PDF-1.4 fake content';

        Http::fake([
            'https://invoices.example.com/api/v1/invoices/inv-789/pdf' => Http::response(
                $fakePdf,
                200,
                ['Content-Type' => 'application/pdf']
            ),
        ]);

        $content = $this->client->downloadPdf('inv-789');

        $this->assertSame($fakePdf, $content);
    }

    // -----------------------------------------------------------------------
    // listDocumentSeries
    // -----------------------------------------------------------------------

    public function test_list_document_series(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/document-series' => Http::response([
                ['id' => 'series-1', 'name' => 'Default', 'prefix' => 'FAC'],
            ], 200),
        ]);

        $result = $this->client->listDocumentSeries();

        $this->assertCount(1, $result);
        $this->assertSame('FAC', $result[0]['prefix']);
    }

    // -----------------------------------------------------------------------
    // listVatRates
    // -----------------------------------------------------------------------

    public function test_list_vat_rates(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/vat-rates' => Http::response([
                ['rate' => 21, 'label' => 'Standard'],
                ['rate' => 9, 'label' => 'Reduced'],
                ['rate' => 5, 'label' => 'Super Reduced'],
                ['rate' => 0, 'label' => 'Zero'],
            ], 200),
        ]);

        $result = $this->client->listVatRates();

        $this->assertCount(4, $result);
        $this->assertSame(21, $result[0]['rate']);
    }

    // -----------------------------------------------------------------------
    // createWebhook
    // -----------------------------------------------------------------------

    public function test_create_webhook_posts_correct_payload(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/webhooks' => Http::response([
                'uuid' => 'wh-abc',
                'secret' => 'wh-secret-xyz',
            ], 201),
        ]);

        $result = $this->client->createWebhook(
            'https://myapp.com/storno/webhook',
            ['invoice.issued', 'invoice.paid'],
            'My app webhook'
        );

        $this->assertSame('wh-abc', $result['uuid']);
        $this->assertSame('wh-secret-xyz', $result['secret']);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://invoices.example.com/api/v1/webhooks'
                && $body['url'] === 'https://myapp.com/storno/webhook'
                && in_array('invoice.issued', $body['events'])
                && $body['isActive'] === true;
        });
    }

    // -----------------------------------------------------------------------
    // deleteWebhook
    // -----------------------------------------------------------------------

    public function test_delete_webhook(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/webhooks/wh-abc' => Http::response('', 204),
        ]);

        // Should not throw
        $this->client->deleteWebhook('wh-abc');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'DELETE'
                && $request->url() === 'https://invoices.example.com/api/v1/webhooks/wh-abc';
        });
    }

    // -----------------------------------------------------------------------
    // Error handling
    // -----------------------------------------------------------------------

    public function test_api_exception_thrown_on_4xx(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/bad-id' => Http::response(
                ['message' => 'Invoice not found'],
                404
            ),
        ]);

        $this->expectException(StornoApiException::class);
        $this->expectExceptionMessage('API error 404');

        $this->client->getInvoice('bad-id');
    }

    public function test_api_exception_reads_reason_from_error_key(): void
    {
        Http::fake([
            'https://invoices.example.com/*' => Http::response(['error' => 'Invoice not found.'], 404),
        ]);

        foreach (['getInvoice', 'downloadPdf', 'deleteWebhook'] as $method) {
            try {
                $this->client->{$method}('bad-id');
                $this->fail('Expected StornoApiException');
            } catch (StornoApiException $e) {
                $this->assertSame('API error 404: Invoice not found.', $e->getMessage());
                $this->assertSame(['error' => 'Invoice not found.'], $e->getResponseBody());
            }
        }
    }

    public function test_api_exception_prefers_message_over_error_code(): void
    {
        Http::fake([
            'https://invoices.example.com/*' => Http::response(
                ['error' => 'some_code', 'message' => 'Readable reason.'],
                409
            ),
        ]);

        $this->expectException(StornoApiException::class);
        $this->expectExceptionMessage('API error 409: Readable reason.');

        $this->client->getInvoice('bad-id');
    }

    public function test_api_exception_contains_status_code(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/bad-id' => Http::response(
                ['message' => 'Unauthorized'],
                401
            ),
        ]);

        try {
            $this->client->getInvoice('bad-id');
            $this->fail('Expected StornoApiException');
        } catch (StornoApiException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
    }

    public function test_api_exception_contains_response_body(): void
    {
        Http::fake([
            'https://invoices.example.com/api/v1/invoices/bad-id' => Http::response(
                ['message' => 'Not found', 'errors' => ['id' => 'Invalid']],
                422
            ),
        ]);

        try {
            $this->client->getInvoice('bad-id');
            $this->fail('Expected StornoApiException');
        } catch (StornoApiException $e) {
            $body = $e->getResponseBody();
            $this->assertArrayHasKey('message', $body);
        }
    }
}
