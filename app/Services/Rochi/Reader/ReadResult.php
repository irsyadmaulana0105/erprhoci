<?php

namespace App\Services\Rochi\Reader;

readonly class ReadResult
{
    /**
     * @param  array<string, array{value: string, sure: bool, note: ?string}>  $fields
     * @param  list<array{code: ?string, description: string, quantity: ?float, unit: ?string, unit_price: ?float, remark: ?string, problem: ?string}>  $items
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $fields,
        public array $items,
        public array $warnings,
        public bool $usedOcr,
        public bool $hasDoubtfulItems = false,
    ) {}

    public function value(string $field): ?string
    {
        return $this->fields[$field]['value'] ?? null;
    }

    public function isSure(string $field): bool
    {
        return $this->fields[$field]['sure'] ?? false;
    }
}
