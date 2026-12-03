"""Content-addressed byte store for Evidence: one object per SHA-256, shared by all Incidents."""

import contextlib
import hashlib
import os
import re
import tempfile
from collections.abc import Iterator
from pathlib import Path
from typing import TYPE_CHECKING, BinaryIO, Protocol

import boto3
import sqlalchemy as sa
from botocore.exceptions import ClientError
from sqlalchemy.orm import Session

from imladris.server.config import Settings

if TYPE_CHECKING:
    from mypy_boto3_s3 import S3Client

CHUNK = 1024 * 1024
SHA256_PATTERN = r"^[0-9a-f]{64}$"
_SHA256 = re.compile(SHA256_PATTERN)


def hash_stream(fp: BinaryIO) -> tuple[str, int]:
    """SHA-256 and byte count of everything from the start of `fp`; leaves it rewound."""
    fp.seek(0)
    digest = hashlib.sha256()
    size = 0
    while chunk := fp.read(CHUNK):
        digest.update(chunk)
        size += len(chunk)
    fp.seek(0)
    return digest.hexdigest(), size


def lock_blob(session: Session, sha256: str) -> None:
    """Hold a transaction-scoped lock on one content hash.

    Uploads take it before `put` and Purge before deleting, so Purge never removes bytes that a
    concurrent upload in another Incident is about to reference.
    """
    session.execute(sa.select(sa.func.pg_advisory_xact_lock(sa.func.hashtextextended(sha256, 0))))


class BlobStore(Protocol):
    def put(self, fp: BinaryIO, sha256: str) -> None:
        """Store `fp` under `sha256`; a no-op when that content is already held."""
        ...

    def open(self, sha256: str) -> Iterator[bytes]:
        """Stream the stored bytes; raises KeyError when they are not held."""
        ...

    def delete(self, sha256: str) -> None:
        """Remove the stored bytes; a no-op when they are not held."""
        ...


def _checked(sha256: str) -> str:
    if not _SHA256.fullmatch(sha256):
        raise ValueError("Not a lowercase SHA-256 hex digest")
    return sha256


class FileBlobStore:
    def __init__(self, root: Path) -> None:
        self._root = root

    def _path(self, sha256: str) -> Path:
        _checked(sha256)
        return self._root / sha256[:2] / sha256[2:]

    def put(self, fp: BinaryIO, sha256: str) -> None:
        path = self._path(sha256)
        if path.exists():
            return
        path.parent.mkdir(parents=True, exist_ok=True)
        fd, tmp = tempfile.mkstemp(dir=path.parent, prefix=".incoming-")
        try:
            with os.fdopen(fd, "wb") as out:
                while chunk := fp.read(CHUNK):
                    out.write(chunk)
            Path(tmp).chmod(0o440)
            Path(tmp).replace(path)
        finally:
            Path(tmp).unlink(missing_ok=True)

    def open(self, sha256: str) -> Iterator[bytes]:
        try:
            fh = self._path(sha256).open("rb")
        except FileNotFoundError:
            raise KeyError(sha256) from None
        with fh:
            while chunk := fh.read(CHUNK):
                yield chunk

    def delete(self, sha256: str) -> None:
        path = self._path(sha256)
        path.unlink(missing_ok=True)
        with contextlib.suppress(OSError):
            path.parent.rmdir()


class S3BlobStore:
    def __init__(self, client: "S3Client", bucket: str, prefix: str) -> None:
        self._s3 = client
        self._bucket = bucket
        self._prefix = prefix

    def _key(self, sha256: str) -> str:
        return f"{self._prefix}{_checked(sha256)}"

    def put(self, fp: BinaryIO, sha256: str) -> None:
        key = self._key(sha256)
        try:
            self._s3.head_object(Bucket=self._bucket, Key=key)
        except ClientError as exc:
            if exc.response["Error"]["Code"] not in {"404", "NoSuchKey", "NotFound"}:
                raise
        else:
            return
        self._s3.upload_fileobj(fp, self._bucket, key, ExtraArgs={"ChecksumAlgorithm": "SHA256"})

    def open(self, sha256: str) -> Iterator[bytes]:
        try:
            body = self._s3.get_object(Bucket=self._bucket, Key=self._key(sha256))["Body"]
        except ClientError as exc:
            if exc.response["Error"]["Code"] in {"404", "NoSuchKey", "NotFound"}:
                raise KeyError(sha256) from None
            raise
        try:
            yield from body.iter_chunks(CHUNK)
        finally:
            body.close()

    def delete(self, sha256: str) -> None:
        self._s3.delete_object(Bucket=self._bucket, Key=self._key(sha256))


def make_blob_store(settings: Settings) -> BlobStore:
    url = settings.blob_store_url
    if url.startswith("s3://"):
        bucket, _, prefix = url.removeprefix("s3://").partition("/")
        client = boto3.client("s3", endpoint_url=settings.blob_store_s3_endpoint)
        return S3BlobStore(client, bucket, f"{prefix.strip('/')}/" if prefix.strip("/") else "")
    if url.startswith("file:"):
        return FileBlobStore(Path(url.removeprefix("file:")))
    raise ValueError("IMLADRIS_BLOB_STORE_URL must start with file: or s3://")
