from imladris.server.features.observations.merge_parts.citations import CITATIONS
from imladris.server.features.observations.merge_parts.hosts import EXPOSURES, REFERENCES
from imladris.server.features.observations.merge_parts.links import LINKS
from imladris.server.features.observations.merge_parts.relationships import RELATIONSHIPS
from imladris.server.features.observations.merge_parts.verdicts import VERDICTS
from imladris.server.features.observations.merge_registry import MergeContribution

MERGE = MergeContribution((RELATIONSHIPS, REFERENCES, EXPOSURES, VERDICTS, LINKS, CITATIONS))
