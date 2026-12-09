<?php

declare(strict_types=1);

namespace App\Search;

/**
 * The `to_tsvector` expression each full-text GIN index is built on (migration `create_search_indexes`) and each query must repeat
 * verbatim for PostgreSQL to use the index. `simple` keeps identifiers (IP addresses, hashes, host names) whole and unstemmed. PostgreSQL's
 * parser makes a whole file path one token, so the text columns are also indexed with punctuation turned into spaces: `/var/log/kerberoast-dump.txt`
 * then matches `kerberoast`. Words inside paths in JSON fields are not split.
 * Expression indexes, not stored columns, so no model, audit row or Purge ever sees a `search` attribute. `SearchIndexTest` fails
 * if a query stops matching its index.
 */
final class SearchVector
{
    public const string OBSERVATIONS = <<<'SQL'
        (setweight(to_tsvector('simple', coalesce(observations.summary, '') || ' ' || regexp_replace(coalesce(observations.summary, ''), '[^[:alnum:]]+', ' ', 'g')), 'A')
        || setweight(jsonb_to_tsvector('simple', coalesce(observations.event, '{}'::jsonb), '["string", "numeric"]'), 'B')
        || setweight(jsonb_to_tsvector('simple', observations.source_fields, '["string", "numeric"]'), 'C'))
        SQL;

    public const string ASSERTIONS = <<<'SQL'
        to_tsvector('simple', coalesce(assertion_revisions.payload->>'statement', '') || ' ' || regexp_replace(coalesce(assertion_revisions.payload->>'statement', ''), '[^[:alnum:]]+', ' ', 'g'))
        SQL;

    public const string EVIDENCE = <<<'SQL'
        to_tsvector('simple', evidence_items.original_path || ' ' || regexp_replace(evidence_items.original_path, '[^[:alnum:]]+', ' ', 'g') || ' ' || evidence_items.source || ' ' || evidence_items.collector)
        SQL;

    public const string VULNERABILITIES = <<<'SQL'
        to_tsvector('simple', coalesce(vulnerability_revisions.payload->>'identifier', '') || ' ' || regexp_replace(coalesce(vulnerability_revisions.payload->>'identifier', ''), '[^[:alnum:]]+', ' ', 'g') || ' ' || coalesce(vulnerability_revisions.payload->>'title', '') || ' ' || regexp_replace(coalesce(vulnerability_revisions.payload->>'title', ''), '[^[:alnum:]]+', ' ', 'g'))
        SQL;

    /** The query PostgreSQL ranks and matches against, from what a person typed (never a syntax error). */
    public const string QUERY = "websearch_to_tsquery('simple', ?)";
}
