/** The server picks NDJSON from the content type, so the file name decides it. */
export function bundleType(name: string): string {
    return name.toLowerCase().endsWith('.ndjson') ? 'application/x-ndjson' : 'application/json';
}
