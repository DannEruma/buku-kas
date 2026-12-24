<?php

return [

    'runtime_token' => env('VERIFIER_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    'per_page' => (int) env('API_PER_PAGE', 50),

    'max_per_page' => (int) env('API_MAX_PER_PAGE', 100),

];
