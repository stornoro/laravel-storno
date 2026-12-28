<?php

namespace Storno\Laravel\DTOs;

class Invoice
{
    /**
     * @param  InvoiceLine[]  $lines
     * @param  array{value?: float, type?: string, issueDate?: string, documentNumber?: string, mentions?: string}|null  $collect  Records a payment when the invoice is created
     */
    public function __construct(
        public string $clientId,
        public array $lines,
        public string $currency = 'RON',
        public string $paymentMethod = 'bank_transfer', // 'bank_transfer'|'cash'|'card'|'cheque'|'other'
        public ?string $issueDate = null,
        public ?string $dueDate = null,
        public ?string $orderNumber = null,
        public ?string $internalNote = null,
        public ?string $idempotencyKey = null,
        public ?bool $autoApplyVatRules = null,
        public ?string $documentSeriesId = null,
        public ?string $language = null,
        public ?string $notes = null,
        public ?array $collect = null,
        public ?bool $platitorTva = null,
    ) {}

    public function toArray(): array
    {
        $data = [
            'clientId' => $this->clientId,
            'lines' => array_map(fn (InvoiceLine $line) => $line->toArray(), $this->lines),
            'currency' => $this->currency,
            'paymentMethod' => $this->paymentMethod,
        ];

        if ($this->issueDate !== null) {
            $data['issueDate'] = $this->issueDate;
        }

        if ($this->dueDate !== null) {
            $data['dueDate'] = $this->dueDate;
        }

        if ($this->orderNumber !== null) {
            $data['orderNumber'] = $this->orderNumber;
        }

        if ($this->internalNote !== null) {
            $data['internalNote'] = $this->internalNote;
        }

        if ($this->idempotencyKey !== null) {
            $data['idempotencyKey'] = $this->idempotencyKey;
        }

        if ($this->autoApplyVatRules !== null) {
            $data['autoApplyVatRules'] = $this->autoApplyVatRules;
        }

        if ($this->documentSeriesId !== null) {
            $data['documentSeriesId'] = $this->documentSeriesId;
        }

        if ($this->language !== null) {
            $data['language'] = $this->language;
        }

        if ($this->notes !== null) {
            $data['notes'] = $this->notes;
        }

        if ($this->collect !== null) {
            $data['collect'] = $this->collect;
        }

        if ($this->platitorTva !== null) {
            $data['platitorTva'] = $this->platitorTva;
        }

        return $data;
    }
}
