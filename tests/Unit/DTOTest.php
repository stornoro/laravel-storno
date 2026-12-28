<?php

namespace Storno\Laravel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Storno\Laravel\DTOs\Client;
use Storno\Laravel\DTOs\Invoice;
use Storno\Laravel\DTOs\InvoiceLine;
use Storno\Laravel\DTOs\WebhookPayload;

class DTOTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Client DTO
    // -----------------------------------------------------------------------

    public function test_client_dto_required_fields_only(): void
    {
        $client = new Client(name: 'Acme SRL');

        $this->assertSame('Acme SRL', $client->name);
        $this->assertSame('company', $client->type);
        $this->assertNull($client->email);
    }

    public function test_client_dto_to_array_omits_nulls(): void
    {
        $client = new Client(
            name: 'Acme SRL',
            type: 'company',
            email: 'billing@acme.ro',
            country: 'RO',
        );

        $array = $client->toArray();

        $this->assertArrayHasKey('name', $array);
        $this->assertArrayHasKey('email', $array);
        $this->assertArrayHasKey('country', $array);
        $this->assertArrayNotHasKey('cui', $array);
        $this->assertArrayNotHasKey('vatCode', $array);
        $this->assertArrayNotHasKey('phone', $array);
    }

    public function test_client_dto_to_array_with_all_fields(): void
    {
        $client = new Client(
            name: 'Acme SRL',
            type: 'company',
            email: 'billing@acme.ro',
            address: 'Str. Test 1',
            city: 'București',
            county: 'Ilfov',
            country: 'RO',
            postalCode: '012345',
            phone: '+40700000000',
            cui: '12345678',
            vatCode: 'RO12345678',
            isVatPayer: true,
            registrationNumber: 'J40/1234/2020',
            bankName: 'BCR',
            bankAccount: 'RO49AAAA1B31007593840000',
            contactPerson: 'Ion Popescu',
            notes: 'VIP client',
        );

        $array = $client->toArray();

        $this->assertSame('Acme SRL', $array['name']);
        $this->assertSame('RO12345678', $array['vatCode']);
        $this->assertTrue($array['isVatPayer']);
    }

    public function test_client_individual_type(): void
    {
        $client = new Client(name: 'John Doe', type: 'individual');

        $this->assertSame('individual', $client->type);
        $this->assertSame('individual', $client->toArray()['type']);
    }

    // -----------------------------------------------------------------------
    // InvoiceLine DTO
    // -----------------------------------------------------------------------

    public function test_invoice_line_to_array(): void
    {
        $line = new InvoiceLine(
            description: 'Widget Pro',
            quantity: 3.0,
            unitPrice: 100.0,
            vatRate: 19.0,
        );

        $array = $line->toArray();

        $this->assertSame('Widget Pro', $array['description']);
        $this->assertSame(3.0, $array['quantity']);
        $this->assertSame(100.0, $array['unitPrice']);
        $this->assertSame(19.0, $array['vatRate']);
        $this->assertSame('buc', $array['unitOfMeasure']);
        $this->assertArrayNotHasKey('productCode', $array);
        $this->assertArrayNotHasKey('vatCategoryCode', $array);
    }

    public function test_invoice_line_with_product_code(): void
    {
        $line = new InvoiceLine(
            description: 'Widget Pro',
            quantity: 1,
            unitPrice: 50.0,
            vatRate: 21.0,
            unitOfMeasure: 'pcs',
            productCode: 'SKU-001',
        );

        $array = $line->toArray();

        $this->assertSame('pcs', $array['unitOfMeasure']);
        $this->assertSame('SKU-001', $array['productCode']);
    }

    public function test_invoice_line_with_vat_category_code(): void
    {
        $line = new InvoiceLine('Service', 1, 100, 0, vatCategoryCode: 'O');

        $this->assertSame('O', $line->toArray()['vatCategoryCode']);
    }

    // -----------------------------------------------------------------------
    // Invoice DTO
    // -----------------------------------------------------------------------

    public function test_invoice_dto_required_fields(): void
    {
        $invoice = new Invoice(
            clientId: 'client-uuid-123',
            lines: [
                new InvoiceLine('Service', 1, 500, 21),
            ],
        );

        $this->assertSame('client-uuid-123', $invoice->clientId);
        $this->assertSame('RON', $invoice->currency);
        $this->assertSame('bank_transfer', $invoice->paymentMethod);
    }

    public function test_invoice_to_array_includes_lines(): void
    {
        $invoice = new Invoice(
            clientId: 'client-uuid-123',
            lines: [
                new InvoiceLine('Service A', 1, 100, 21),
                new InvoiceLine('Service B', 2, 50, 19),
            ],
            currency: 'EUR',
        );

        $array = $invoice->toArray();

        $this->assertSame('client-uuid-123', $array['clientId']);
        $this->assertSame('EUR', $array['currency']);
        $this->assertCount(2, $array['lines']);
        $this->assertSame('Service A', $array['lines'][0]['description']);
        $this->assertSame('Service B', $array['lines'][1]['description']);
    }

    public function test_invoice_to_array_omits_null_fields(): void
    {
        $invoice = new Invoice(
            clientId: 'abc',
            lines: [new InvoiceLine('X', 1, 10, 21)],
        );

        $array = $invoice->toArray();

        $this->assertArrayNotHasKey('issueDate', $array);
        $this->assertArrayNotHasKey('dueDate', $array);
        $this->assertArrayNotHasKey('orderNumber', $array);
        $this->assertArrayNotHasKey('internalNote', $array);
        $this->assertArrayNotHasKey('idempotencyKey', $array);
        $this->assertArrayNotHasKey('documentSeriesId', $array);
        $this->assertArrayNotHasKey('language', $array);
        $this->assertArrayNotHasKey('notes', $array);
        $this->assertArrayNotHasKey('collect', $array);
        $this->assertArrayNotHasKey('platitorTva', $array);
    }

    public function test_invoice_to_array_with_all_optional_fields(): void
    {
        $invoice = new Invoice(
            clientId: 'abc',
            lines: [new InvoiceLine('X', 1, 10, 21)],
            currency: 'USD',
            paymentMethod: 'cash',
            issueDate: '2026-04-04',
            dueDate: '2026-05-04',
            orderNumber: 'ORD-001',
            internalNote: '#ORD-001',
            idempotencyKey: 'unique-key',
            autoApplyVatRules: true,
            documentSeriesId: 'series-uuid',
            language: 'ro',
            notes: 'Thank you',
            collect: ['type' => 'card', 'issueDate' => '2026-04-04'],
            platitorTva: false,
        );

        $array = $invoice->toArray();

        $this->assertSame('2026-04-04', $array['issueDate']);
        $this->assertSame('2026-05-04', $array['dueDate']);
        $this->assertSame('ORD-001', $array['orderNumber']);
        $this->assertTrue($array['autoApplyVatRules']);
        $this->assertSame('series-uuid', $array['documentSeriesId']);
        $this->assertSame('ro', $array['language']);
        $this->assertSame('Thank you', $array['notes']);
        $this->assertSame(['type' => 'card', 'issueDate' => '2026-04-04'], $array['collect']);
        $this->assertFalse($array['platitorTva']);
    }

    // -----------------------------------------------------------------------
    // WebhookPayload DTO
    // -----------------------------------------------------------------------

    public function test_webhook_payload_parsing(): void
    {
        $raw = [
            'event' => 'invoice.issued',
            'id' => 'evt-uuid-001',
            'data' => ['invoiceId' => 'inv-uuid-123', 'number' => 'FAC-2026-001'],
            'occurredAt' => '2026-04-04T10:00:00Z',
        ];

        $payload = new WebhookPayload($raw);

        $this->assertSame('invoice.issued', $payload->event);
        $this->assertSame('evt-uuid-001', $payload->id);
        $this->assertSame('inv-uuid-123', $payload->data['invoiceId']);
        $this->assertSame('2026-04-04T10:00:00Z', $payload->occurredAt);
        $this->assertSame($raw, $payload->toArray());
    }

    public function test_webhook_payload_defaults_for_missing_fields(): void
    {
        $payload = new WebhookPayload([]);

        $this->assertSame('', $payload->event);
        $this->assertSame('', $payload->id);
        $this->assertSame([], $payload->data);
        $this->assertNull($payload->occurredAt);
    }
}
