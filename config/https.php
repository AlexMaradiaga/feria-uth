<?php

$proxies = trim((string) env('FERIA_PROXIES_HTTPS', ''));

return [
    'required' => env('FERIA_EXIGIR_HTTPS', false),
    'proxies' => $proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))),
];
