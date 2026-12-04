<?php

declare(strict_types=1);

use App\Evidence\MultipartUploads;
use App\Evidence\S3MultipartUploads;
use Aws\Credentials\CredentialsInterface;
use Aws\S3\S3Client;

function publicSigner(?string $key, ?string $secret): S3Client
{
    config([
        'evidence.disk' => 's3',
        'evidence.public_endpoint' => 'https://s3.example.org',
        'filesystems.disks.s3' => [
            'driver' => 's3', 'key' => $key, 'secret' => $secret, 'region' => 'eu-west-2',
            'bucket' => 'evidence', 'endpoint' => null, 'use_path_style_endpoint' => false, 'throw' => true,
        ],
    ]);
    $uploads = app(MultipartUploads::class);
    assert($uploads instanceof S3MultipartUploads);
    $signer = (new ReflectionProperty($uploads, 'signer'))->getValue($uploads);
    assert($signer instanceof S3Client);

    return $signer;
}

function signerCredentials(S3Client $signer): CredentialsInterface
{
    $credentials = $signer->getCredentials()->wait();
    assert($credentials instanceof CredentialsInterface);

    return $credentials;
}

it('signs public upload URLs with the configured key', function (): void {
    $signer = publicSigner('AKIAKEY', 'secret');

    expect(signerCredentials($signer)->getAccessKeyId())->toBe('AKIAKEY')
        ->and((string) $signer->getEndpoint())->toBe('https://s3.example.org');
});

it('lets the SDK find credentials (instance role, environment) when no key is configured', function (): void {
    putenv('AWS_ACCESS_KEY_ID=ASIAROLE');
    putenv('AWS_SECRET_ACCESS_KEY=role-secret');
    try {
        expect(signerCredentials(publicSigner(null, null))->getAccessKeyId())->toBe('ASIAROLE');
    } finally {
        putenv('AWS_ACCESS_KEY_ID');
        putenv('AWS_SECRET_ACCESS_KEY');
    }
});
