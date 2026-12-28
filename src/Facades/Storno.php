<?php

namespace Storno\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Storno\Laravel\StornoClient;

/**
 * @method static array listCompanies()
 * @method static array createClient(\Storno\Laravel\DTOs\Client $client)
 * @method static array getClient(string $id)
 * @method static array updateClient(string $id, array $data)
 * @method static array anafLookup(string $cui)
 * @method static array createInvoice(\Storno\Laravel\DTOs\Invoice $invoice)
 * @method static array getInvoice(string $id)
 * @method static array issueInvoice(string $id)
 * @method static array submitInvoice(string $id)
 * @method static array syncInvoiceClient(string $id)
 * @method static string downloadPdf(string $id)
 * @method static array listDocumentSeries()
 * @method static array listVatRates()
 * @method static array createWebhook(string $url, array $events, string $description = '')
 * @method static void deleteWebhook(string $id)
 *
 * @see \Storno\Laravel\StornoClient
 */
class Storno extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return StornoClient::class;
    }
}
