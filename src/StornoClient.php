<?php

namespace Storno\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Storno\Laravel\DTOs\Client;
use Storno\Laravel\DTOs\Invoice;
use Storno\Laravel\Exceptions\StornoApiException;
use Storno\Laravel\Exceptions\StornoConnectionException;

class StornoClient
{
    private string $apiUrl;
    private string $apiKey;
    private string $companyId;
    private int $timeout;
    private int $retryTimes;
    private int $retrySleep;

    public function __construct(array $config)
    {
        $this->apiUrl = rtrim($config['api_url'] ?? '', '/');
        $this->apiKey = $config['api_key'] ?? '';
        $this->companyId = $config['company_id'] ?? '';
        $this->timeout = (int) ($config['timeout'] ?? 30);
        $this->retryTimes = (int) ($config['retry']['times'] ?? 3);
        $this->retrySleep = (int) ($config['retry']['sleep'] ?? 1000);
    }

    // -------------------------------------------------------------------------
    // Companies
    // -------------------------------------------------------------------------

    public function listCompanies(): array
    {
        return $this->get('/api/v1/companies');
    }

    // -------------------------------------------------------------------------
    // Clients
    // -------------------------------------------------------------------------

    public function createClient(Client $client): array
    {
        return $this->post('/api/v1/clients', $client->toArray());
    }

    public function getClient(string $id): array
    {
        return $this->get("/api/v1/clients/{$id}");
    }

    /**
     * Update a client. Send only the fields you want to change.
     */
    public function updateClient(string $id, array $data): array
    {
        return $this->patch("/api/v1/clients/{$id}", $data);
    }

    public function anafLookup(string $cui): array
    {
        return $this->get('/api/v1/clients/anaf-lookup', ['cui' => $cui]);
    }

    // -------------------------------------------------------------------------
    // Invoices
    // -------------------------------------------------------------------------

    public function createInvoice(Invoice $invoice): array
    {
        return $this->post('/api/v1/invoices', $invoice->toArray());
    }

    public function getInvoice(string $id): array
    {
        return $this->get("/api/v1/invoices/{$id}");
    }

    public function issueInvoice(string $id): array
    {
        return $this->post("/api/v1/invoices/{$id}/issue");
    }

    public function submitInvoice(string $id): array
    {
        return $this->post("/api/v1/invoices/{$id}/submit");
    }

    /**
     * Refresh the invoice with the current data of its client.
     * Works until the invoice is uploaded to ANAF, or after ANAF rejects it.
     */
    public function syncInvoiceClient(string $id): array
    {
        return $this->post("/api/v1/invoices/{$id}/sync-client");
    }

    /**
     * Download invoice PDF. Returns raw binary content.
     */
    public function downloadPdf(string $id): string
    {
        try {
            $response = $this->buildClient()
                ->accept('application/pdf')
                ->get($this->url("/api/v1/invoices/{$id}/pdf"));

            if ($response->failed()) {
                throw $this->apiException($response);
            }

            return $response->body();
        } catch (ConnectionException $e) {
            throw new StornoConnectionException("Connection failed: {$e->getMessage()}", $e);
        }
    }

    // -------------------------------------------------------------------------
    // Document Series
    // -------------------------------------------------------------------------

    public function listDocumentSeries(): array
    {
        return $this->get('/api/v1/document-series');
    }

    // -------------------------------------------------------------------------
    // VAT Rates
    // -------------------------------------------------------------------------

    public function listVatRates(): array
    {
        return $this->get('/api/v1/vat-rates');
    }

    // -------------------------------------------------------------------------
    // Webhooks
    // -------------------------------------------------------------------------

    public function createWebhook(string $url, array $events, string $description = ''): array
    {
        return $this->post('/api/v1/webhooks', [
            'url' => $url,
            'events' => $events,
            'description' => $description,
            'isActive' => true,
        ]);
    }

    public function deleteWebhook(string $id): void
    {
        try {
            $response = $this->buildClient()
                ->delete($this->url("/api/v1/webhooks/{$id}"));

            if ($response->failed()) {
                throw $this->apiException($response);
            }
        } catch (ConnectionException $e) {
            throw new StornoConnectionException("Connection failed: {$e->getMessage()}", $e);
        }
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private function buildClient(): PendingRequest
    {
        return Http::withHeaders([
            'Authorization' => $this->apiKey,
            'X-Company' => $this->companyId,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])
            ->timeout($this->timeout)
            ->retry($this->retryTimes, $this->retrySleep, function (\Throwable $e) {
                // Only retry on connection errors or 5xx responses
                if ($e instanceof ConnectionException) {
                    return true;
                }
                if (method_exists($e, 'response') && $e->response !== null) {
                    return $e->response->status() >= 500;
                }

                return false;
            }, throw: false);
    }

    private function url(string $path): string
    {
        return $this->apiUrl . $path;
    }

    private function get(string $path, array $query = []): array
    {
        try {
            $response = $this->buildClient()->get($this->url($path), $query);

            return $this->handleResponse($response);
        } catch (ConnectionException $e) {
            throw new StornoConnectionException("Connection failed: {$e->getMessage()}", $e);
        }
    }

    private function post(string $path, array $data = []): array
    {
        try {
            $response = $this->buildClient()->post($this->url($path), $data);

            return $this->handleResponse($response);
        } catch (ConnectionException $e) {
            throw new StornoConnectionException("Connection failed: {$e->getMessage()}", $e);
        }
    }

    private function patch(string $path, array $data = []): array
    {
        try {
            $response = $this->buildClient()->patch($this->url($path), $data);

            return $this->handleResponse($response);
        } catch (ConnectionException $e) {
            throw new StornoConnectionException("Connection failed: {$e->getMessage()}", $e);
        }
    }

    private function handleResponse(\Illuminate\Http\Client\Response $response): array
    {
        if ($response->failed()) {
            throw $this->apiException($response);
        }

        return $response->json() ?? [];
    }

    /**
     * The API sends the reason in `error`; a few endpoints send `message`, sometimes next to an error code.
     */
    private function apiException(\Illuminate\Http\Client\Response $response): StornoApiException
    {
        $body = $this->safeJson($response->body());
        $message = $body['message'] ?? $body['error'] ?? null;

        if (! is_string($message)) {
            $message = $response->body();
        }

        return new StornoApiException("API error {$response->status()}: {$message}", $response->status(), $body);
    }

    private function safeJson(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            return [];
        }
    }
}
