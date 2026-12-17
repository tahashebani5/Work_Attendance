<?php

return [

    /*
    | The backend server (Laravel API + database) that the Flutter app also uses.
    | The dashboard calls its admin API: {url}/api/v1/admin/...
    */
    'sijil_api' => [
        'url' => rtrim((string) env('SIJIL_API_URL', 'http://127.0.0.1:8000'), '/'),
        'prefix' => '/api/v1/admin',
        'timeout' => (int) env('SIJIL_API_TIMEOUT', 20),
        'language' => 'ar',
    ],

];
