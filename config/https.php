<?php

$proxies = trim((string) env('FERIA_PROXIES_HTTPS', ''));

return [
    'encrypt_responses' => env('FERIA_ENCRYPT_RESPONSES', false),
    'required' => env('FERIA_EXIGIR_HTTPS', false),
    'proxies' => $proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))),
];
