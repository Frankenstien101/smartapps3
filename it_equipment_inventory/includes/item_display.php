<?php
if (!function_exists('inventory_compose_item_label')) {
    function inventory_compose_item_label(array $row, array $categoryLabels = []): string
    {
        $brand = trim((string)($row['brand'] ?? $row['item_brand'] ?? ''));
        $model = trim((string)($row['model'] ?? $row['item_model'] ?? ''));
        $itemName = trim((string)($row['item_name'] ?? ''));
        $category = strtolower(trim((string)($row['category'] ?? 'general')));

        if ($brand !== '' && $model !== '') {
            return trim($brand . ' ' . $model);
        }

        if ($itemName !== '') {
            return $itemName;
        }

        if ($brand !== '' || $model !== '') {
            return trim($brand . ' ' . $model);
        }

        if ($category !== '' && isset($categoryLabels[$category]) && trim((string)$categoryLabels[$category]) !== '') {
            return trim((string)$categoryLabels[$category]) . ' Request';
        }

        return 'General Request';
    }
}

if (!function_exists('inventory_extract_serial')) {
    function inventory_extract_serial(array $row): string
    {
        $serial = trim((string)($row['serial_number'] ?? $row['item_serial'] ?? ''));
        return $serial;
    }
}

if (!function_exists('inventory_compose_item_label_readable')) {
    function inventory_compose_item_label_readable(array $row, array $categoryLabels = [], array $options = []): string
    {
        $label = trim(inventory_compose_item_label($row, $categoryLabels));
        $serial = inventory_extract_serial($row);
        $withSerial = (bool)($options['with_serial'] ?? false);

        if ($withSerial && $serial !== '') {
            $normalizedLabel = strtoupper(str_replace([' ', '-', '_'], '', $label));
            $normalizedSerial = strtoupper(str_replace([' ', '-', '_'], '', $serial));
            if ($normalizedSerial !== '' && strpos($normalizedLabel, $normalizedSerial) === false) {
                $label .= ' (' . $serial . ')';
            }
        }

        return $label !== '' ? $label : 'General Request';
    }
}
