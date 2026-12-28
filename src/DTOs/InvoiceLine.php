<?php

namespace Storno\Laravel\DTOs;

class InvoiceLine
{
    public function __construct(
        public string $description,
        public float $quantity,
        public float $unitPrice,
        public float $vatRate,
        public string $unitOfMeasure = 'buc',
        public ?string $productCode = null,
        public ?string $vatCategoryCode = null, // 'S'|'Z'|'E'|'AE'|'K'|'G'|'O'
    ) {}

    public function toArray(): array
    {
        $data = [
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unitPrice' => $this->unitPrice,
            'vatRate' => $this->vatRate,
            'unitOfMeasure' => $this->unitOfMeasure,
        ];

        if ($this->productCode !== null) {
            $data['productCode'] = $this->productCode;
        }

        if ($this->vatCategoryCode !== null) {
            $data['vatCategoryCode'] = $this->vatCategoryCode;
        }

        return $data;
    }
}
