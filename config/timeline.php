<?php

declare(strict_types=1);

return [
    // Rows of one kind read at a time while a timeline page is filled.
    'chunk' => (int) env('TIMELINE_CHUNK', 200),
];
