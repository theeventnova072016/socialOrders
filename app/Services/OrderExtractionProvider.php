<?php

namespace App\Services;

interface OrderExtractionProvider
{
    /**
     * @return array{name: ?string, phone: ?string, address: ?string, city: ?string, items: array<int, array{quantity: int, color: ?string, size: ?string, product: string, label: string}>, missing: array<int, string>}
     */
    public function extract(string $message): array;
}
