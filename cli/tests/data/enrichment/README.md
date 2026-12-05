Response bodies for the Enrichment Agent tests. No live lookups are made in tests and no keys are
needed.

Recorded from the live services on 2026-12-04 (targets that are public and safe to look up:
8.8.8.8, example.com, and the documentation address 203.0.113.9), unedited:

- `rdap_ip.json`: rdap.org/ip/8.8.8.8
- `rdap_domain.json`: rdap.org/domain/example.com
- `internetdb.json`: internetdb.shodan.io/8.8.8.8
- `mnemonic.json`: api.mnemonic.no/pdns/v3/8.8.8.8
- `greynoise_not_observed.json`: api.greynoise.io/v3/community/203.0.113.9 (a 404 with this body)

Hand-written to each service's documented response shape, because they need a key or describe a
malicious address (198.51.100.7 is TEST-NET-2, RFC 5737):

- `abuseipdb_malicious.json`, `abuseipdb_clean.json`: AbuseIPDB v2 `check` (key required)
- `virustotal_domain.json`: VirusTotal v3 domain (key required)
- `greynoise_malicious.json`, `internetdb_c2.json`: a malicious classification and a `c2` tag,
  which no safe target returns

Hand-written to the NVD CVE API 2.0 response shape (no key needed live, but no safe real target
reports a vulnerable OpenSSH), for `enrich software`:

- `nvd_openssh.json`: one direct match (CVE-2023-38408), one match through an AND configuration
  that also requires a Debian 11 platform (CVE-2023-48795) and one `Rejected` CVE
- `nvd_openssh_page1.json`, `nvd_openssh_page2.json`: the same three CVEs split over two pages
- `nvd_none.json`: no CVE applies
