<?php

namespace App\Services\Rochi;

use Carbon\CarbonImmutable;

readonly class AttentionItem
{
    public function __construct(
        public string $type,
        public int $id,
        public string $label,
        public string $title,
        public string $detail,
        public CarbonImmutable $date,
        public bool $isLate,
        public string $url,
        public ?int $userId = null,
    ) {}

    /**
     * Tanggal ikut menjadi kunci supaya jadwal yang diubah diingatkan lagi.
     */
    public function key(): string
    {
        return implode(':', [$this->type, $this->id, $this->date->format('YmdHi'), $this->isLate ? 'late' : 'soon']);
    }
}
