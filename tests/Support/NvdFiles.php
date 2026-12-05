<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Nvd\NvdCve;
use App\Nvd\NvdFeeds;
use Illuminate\Support\Carbon;
use Illuminate\Testing\PendingCommand;

/** NVD feed files on disk: a directory `nvd:mirror --file` can read. */
final class NvdFiles
{
    public const string FIXTURES = __DIR__.'/../Fixtures/reference';

    /** @var list<string> */
    private static array $made = [];

    /** The year the single yearly feed of a test run is named after. */
    public static function year(): string
    {
        config(['nvd.first_year' => (int) Carbon::now()->format('Y')]);

        return Carbon::now()->format('Y');
    }

    /**
     * @param  array<string, string>  $feeds  feed name (`nvdcve-2.0-2026`, `nvdcve-2.0-modified`) to JSON text
     */
    public static function directory(array $feeds): string
    {
        $dir = sys_get_temp_dir().'/nvd-test-'.bin2hex(random_bytes(6));
        mkdir($dir);
        self::$made[] = $dir;
        foreach ($feeds as $name => $json) {
            file_put_contents("{$dir}/{$name}.json.gz", gzencode($json) ?: '');
            file_put_contents("{$dir}/{$name}.meta", "lastModifiedDate:2024-03-02T00:00:03-05:00\nsha256:".strtoupper(hash('sha256', $json))."\n");
        }

        return $dir;
    }

    /**
     * A modified feed of synthetic CVEs written record by record, so building it never holds the feed in memory.
     *
     * @return array{string, int} the directory and the uncompressed size
     */
    public static function streamed(int $count): array
    {
        $dir = sys_get_temp_dir().'/nvd-test-'.bin2hex(random_bytes(6));
        mkdir($dir);
        self::$made[] = $dir;
        $name = NvdFeeds::MODIFIED;
        $gz = gzopen("{$dir}/{$name}.json.gz", 'wb6') ?: throw new \RuntimeException('gzopen');
        $hash = hash_init('sha256');
        $size = 0;
        $write = static function (string $chunk) use ($gz, $hash, &$size): void {
            gzwrite($gz, $chunk);
            hash_update($hash, $chunk);
            $size += strlen($chunk);
        };
        $write('{"format":"NVD_CVE","version":"2.0","vulnerabilities":[');
        for ($i = 1; $i <= $count; $i++) {
            $write(($i > 1 ? ',' : '').json_encode(['cve' => self::cve(sprintf('CVE-2024-%05d', $i))], JSON_THROW_ON_ERROR));
        }
        $write(']}');
        gzclose($gz);
        file_put_contents("{$dir}/{$name}.meta", 'sha256:'.hash_final($hash)."\n");

        return [$dir, $size];
    }

    /** @param array<string, mixed> $arguments */
    public static function artisan(string $command, array $arguments = []): PendingCommand
    {
        $run = \Pest\Laravel\artisan($command, $arguments);
        assert($run instanceof PendingCommand);

        return $run;
    }

    public static function cleanup(): void
    {
        foreach (self::$made as $dir) {
            array_map(unlink(...), glob("{$dir}/*") ?: []);
            @rmdir($dir);
        }
        self::$made = [];
    }

    public static function fixture(string $name = 'nvd-feed.json'): string
    {
        return (string) file_get_contents(self::FIXTURES."/{$name}");
    }

    /** The fixture feed under the modified feed's name. */
    public static function modifiedOnly(?string $json = null): string
    {
        return self::directory([NvdFeeds::MODIFIED => $json ?? self::fixture()]);
    }

    /**
     * A feed of `$count` synthetic CVEs, as JSON text.
     *
     * @param  array<string, mixed>  $overrides  merged into every CVE
     */
    public static function synthetic(int $count, string $modified = '2024-03-01T10:00:00.000', array $overrides = []): string
    {
        $items = [];
        for ($i = 1; $i <= $count; $i++) {
            $items[] = ['cve' => self::cve(sprintf('CVE-2024-%05d', $i), $modified, $overrides)];
        }

        return json_encode(['format' => 'NVD_CVE', 'version' => '2.0', 'vulnerabilities' => $items], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function cve(string $id, string $modified = '2024-03-01T10:00:00.000', array $overrides = []): array
    {
        return [
            'id' => $id, 'published' => '2024-01-01T00:00:00.000', 'lastModified' => $modified, 'vulnStatus' => 'Analyzed',
            'descriptions' => [['lang' => 'en', 'value' => "Synthetic {$id} ".str_repeat('lorem ipsum ', 25)]],
            'metrics' => ['cvssMetricV31' => [['type' => 'Primary', 'cvssData' => ['version' => '3.1', 'vectorString' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:N/A:N', 'baseScore' => 7.5]]]],
            'weaknesses' => [['description' => [['lang' => 'en', 'value' => 'CWE-79']]]],
            'configurations' => [['nodes' => [['cpeMatch' => [['vulnerable' => true, 'criteria' => "cpe:2.3:a:vendor:product_{$id}:1.0:*:*:*:*:*:*:*"]]]]]],
            ...$overrides,
        ];
    }

    /** @param array<string, mixed> $cve */
    public static function mirror(array $cve): NvdCve
    {
        return NvdCve::parse($cve) ?? throw new \LogicException('Not a CVE');
    }
}
