<?php

return [
    'sources' => [
        'name' => env('FERIA_NOMBRE'),
        'faculty' => env('FERIA_FACULTAD'),
        'registrations' => env('FERIA_ENLACE_INSCRIPCIONES'),
        'catalog' => env('FERIA_ENLACE_CATALOGO'),
    ],
    'google_credentials' => env('GOOGLE_SHEETS_CREDENTIALS'),
    'fingerprint_key' => env('FERIA_FINGERPRINT_KEY'),
    'sharepoint' => [
        'tenant' => env('SHAREPOINT_TENANT_ID'),
        'client' => env('SHAREPOINT_CLIENT_ID'),
        'secret' => env('SHAREPOINT_CLIENT_SECRET'),
        'drive' => env('SHAREPOINT_DRIVE_ID'),
        'item' => env('SHAREPOINT_ITEM_ID'),
        'download_hosts' => env('SHAREPOINT_DOWNLOAD_HOSTS', 'uthhn-my.sharepoint.com,uthhn.sharepoint.com'),
    ],
    'sms' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM'),
    ],
    'rubric' => [
        'Claridad y profesionalismo de la presentación',
        'Dominio técnico y conceptual de los expositores',
        'Usabilidad, accesibilidad y experiencia del usuario',
        'Calidad de evidencias digitales y documentación',
        'Calidad de implementación, consistencia y confiabilidad',
        'Aplicación de conocimientos y herramientas tecnológicas',
        'Innovación y creatividad de la propuesta',
        'Funcionalidad y resultados demostrables',
        'Diseño, estructura y organización del producto digital',
        'Pertinencia del problema y calidad de la solución',
    ],
];

