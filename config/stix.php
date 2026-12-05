<?php

declare(strict_types=1);

return [
    // Named as the author (`created_by_ref`) of everything in a STIX export, unless a Lead chooses to name individuals.
    'organisation' => env('STIX_ORGANISATION', env('APP_NAME', 'Imladris')),
];
