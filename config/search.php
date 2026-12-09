<?php

declare(strict_types=1);

return [
    // Rows of one kind read at a time while a search page is filled; a filter applied in PHP may skip some, so the next chunk is read.
    'chunk' => (int) env('SEARCH_CHUNK', 100),
];
