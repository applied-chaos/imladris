import io
from collections.abc import Iterator
from pathlib import Path

import boto3
import pytest
from moto import mock_aws

from imladris.server.blobs import BlobStore, FileBlobStore, S3BlobStore, hash_stream

DATA = b"evidence bytes" * 1000


@pytest.fixture(params=["file", "s3"])
def store(request: pytest.FixtureRequest, tmp_path: Path) -> Iterator[BlobStore]:
    if request.param == "file":
        yield FileBlobStore(tmp_path / "blobs")
        return
    with mock_aws():
        client = boto3.client("s3", region_name="us-east-1")
        client.create_bucket(Bucket="evidence")
        yield S3BlobStore(client, "evidence", "imladris/")


def test_content_round_trips_under_its_hash(store: BlobStore) -> None:
    sha, size = hash_stream(io.BytesIO(DATA))

    store.put(io.BytesIO(DATA), sha)

    assert size == len(DATA)
    assert b"".join(store.open(sha)) == DATA


def test_putting_the_same_hash_again_is_a_no_op(store: BlobStore) -> None:
    sha, _ = hash_stream(io.BytesIO(DATA))
    store.put(io.BytesIO(DATA), sha)

    store.put(io.BytesIO(b"never read"), sha)

    assert b"".join(store.open(sha)) == DATA


def test_unknown_hash_is_a_key_error(store: BlobStore) -> None:
    with pytest.raises(KeyError):
        b"".join(store.open("0" * 64))


@pytest.mark.parametrize("bad", ["../../etc/passwd", "AB" * 32, "ab"])
def test_only_lowercase_sha256_names_are_accepted(store: BlobStore, bad: str) -> None:
    with pytest.raises(ValueError, match="SHA-256"):
        store.put(io.BytesIO(b"x"), bad)
    with pytest.raises(ValueError, match="SHA-256"):
        b"".join(store.open(bad))
