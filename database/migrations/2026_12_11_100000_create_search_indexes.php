<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// These expressions are frozen here; `App\Search\SearchVector` repeats them and `SearchIndexTest` fails if a query stops matching its index.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            create index observations_search_index on observations using gin ((
                setweight(to_tsvector('simple', coalesce(summary, '') || ' ' || regexp_replace(coalesce(summary, ''), '[^[:alnum:]]+', ' ', 'g')), 'A')
                || setweight(jsonb_to_tsvector('simple', coalesce(event, '{}'::jsonb), '["string", "numeric"]'), 'B')
                || setweight(jsonb_to_tsvector('simple', source_fields, '["string", "numeric"]'), 'C')
            ))
            SQL);
        DB::statement(<<<'SQL'
            create index assertion_revisions_search_index on assertion_revisions using gin (
                to_tsvector('simple', coalesce(payload->>'statement', '') || ' ' || regexp_replace(coalesce(payload->>'statement', ''), '[^[:alnum:]]+', ' ', 'g'))
            )
            SQL);
        DB::statement(<<<'SQL'
            create index evidence_items_search_index on evidence_items using gin (
                to_tsvector('simple', original_path || ' ' || regexp_replace(original_path, '[^[:alnum:]]+', ' ', 'g') || ' ' || source || ' ' || collector)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('drop index if exists observations_search_index');
        DB::statement('drop index if exists assertion_revisions_search_index');
        DB::statement('drop index if exists evidence_items_search_index');
    }
};
