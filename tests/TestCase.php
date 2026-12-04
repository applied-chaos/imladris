<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** @var array{private: string, public: string}|null */
    private static ?array $passportKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $keys = self::$passportKeys ??= self::generatePassportKeys();
        config(['passport.private_key' => $keys['private'], 'passport.public_key' => $keys['public']]);
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function generatePassportKeys(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'])) {
            throw new RuntimeException('Could not generate a test signing key.');
        }

        return ['private' => $private, 'public' => $details['key']];
    }
}
