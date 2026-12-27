<?php

namespace App\Services;

class WhatsAppOrderExtractor implements OrderExtractionProvider
{
    /**
     * Rule-based extraction for pasted WhatsApp messages.
     * Unrecognised fields stay empty so the merchant can fill them in.
     *
     * @return array{
     *     name: ?string,
     *     phone: ?string,
     *     address: ?string,
     *     city: ?string,
     *     items: array<int, array{quantity: int, color: ?string, size: ?string, product: string, label: string}>,
     *     missing: array<int, string>
     * }
     */
    public function extract(string $message): array
    {
        $name = $this->capture($message, '/(?:name|naam)\s*[:\-]\s*([A-Za-z][A-Za-z .]{1,80}?)(?=\s*[.,;]?\s*(?:mobile|phone|whatsapp|address|pata)\s*[:\-]|[.!?\r\n]|$)/i');
        $phone = $this->phone($message);
        $address = $this->address($message);
        $city = $this->city(trim(($address ?? '').' '.$message));
        $items = $this->items($message);

        if ($name !== null) {
            $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
            $name = trim($name, ' .,-');
        }

        $missing = [];

        foreach (['name' => $name, 'phone' => $phone, 'address' => $address] as $field => $value) {
            if ($value === null || $value === '') {
                $missing[] = $field;
            }
        }

        if ($items === []) {
            $missing[] = 'items';
        }

        return [
            'name' => $name,
            'phone' => $phone,
            'address' => $address,
            'city' => $city,
            'items' => $items,
            'missing' => $missing,
        ];
    }

    private function phone(string $message): ?string
    {
        $compact = preg_replace('/(?<=\d)[\s\-]+(?=\d)/', '', $message) ?? $message;

        if (preg_match('/(?:\+923|923|03)\d{9}/', $compact, $matches)) {
            return $matches[0];
        }

        return null;
    }

    private function address(string $message): ?string
    {
        if (! preg_match('/(?:address|pata)\s*[:\-]\s*(.+)/i', $message, $matches)) {
            return null;
        }

        $address = trim(preg_split('/(?:mobile|phone|whatsapp|name|naam)\s*[:\-]/i', $matches[1])[0] ?? '');
        $address = trim($address, " \t\n\r.");

        return $address !== '' ? $address : null;
    }

    private function city(string $text): ?string
    {
        foreach (config('socialorder.cities') as $city) {
            if (preg_match('/\b'.preg_quote($city, '/').'\b/i', $text)) {
                return $city;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{quantity: int, color: ?string, size: ?string, product: string, label: string}>
     */
    private function items(string $message): array
    {
        $colors = config('socialorder.color_aliases');
        $sizes = config('socialorder.size_aliases');
        $text = str_replace(["\r", "\n"], ' ', $message);
        $segments = preg_split('/\b(?:aur|and)\b/i', $text) ?: [];
        $found = [];

        foreach ($segments as $segment) {
            if (! preg_match_all('/(\d+)\s+([a-zA-Z]+)(?:\s+([a-zA-Z]+))?(?:\s+[a-zA-Z]+){0,4}?\s+size\s+([a-zA-Z0-9]+)/i', $segment, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $quantity = (int) $match[1];
                $first = strtolower($match[2]);
                $second = strtolower($match[3] ?? '');
                $sizeWord = strtolower($match[4]);
                $color = $colors[$first] ?? null;
                $product = $color ? $second : trim($first.' '.$second);

                if ($color === null && isset($colors[$second])) {
                    $color = $colors[$second];
                    $product = $first;
                }

                $product = trim((string) preg_replace('/\b(chahiye|chahie|please|mujhe)\b/i', '', $product));

                if ($quantity < 1 || $product === '') {
                    continue;
                }

                $size = $sizes[$sizeWord] ?? strtoupper($sizeWord);
                $found[] = [
                    'quantity' => $quantity,
                    'color' => $color,
                    'size' => $size,
                    'product' => ucfirst($product),
                    'label' => trim($quantity.' '.($color ? $color.' ' : '').$product.' / '.$size),
                ];
            }
        }

        return $found;
    }

    private function capture(string $message, string $pattern): ?string
    {
        if (! preg_match($pattern, $message, $matches)) {
            return null;
        }

        $value = trim($matches[1]);
        $value = preg_replace('/[.,;]?\s*(?:mobile|phone|whatsapp|address|pata|city)\s*[:\-].*$/i', '', $value) ?? $value;
        $value = trim($value, " \t\n\r\0\x0B.,;");

        return $value !== '' ? $value : null;
    }
}
