import { sha256 } from '@noble/hashes/sha2.js';
import { bytesToHex } from '@noble/hashes/utils.js';

const SLICE = 8 * 1024 * 1024;

/** Streams the file through SHA-256 in slices so a 16 GB image never sits in memory; reports bytes hashed. */
export async function hashFile(
    file: Blob,
    onProgress: (done: number) => void = () => undefined,
    signal?: AbortSignal,
): Promise<string> {
    const hash = sha256.create();
    for (let offset = 0; offset < file.size; offset += SLICE) {
        signal?.throwIfAborted();
        hash.update(new Uint8Array(await file.slice(offset, offset + SLICE).arrayBuffer()));
        onProgress(Math.min(offset + SLICE, file.size));
    }
    return bytesToHex(hash.digest());
}
