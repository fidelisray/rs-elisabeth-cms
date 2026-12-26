<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\CopyMinioBucketCommand;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Tests\TestCase;

class CopyMinioBucketCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'bucket' => 'rs-web-cms-media-bucket-staging',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'use_path_style_endpoint' => true,
            ],
        ]);
    }

    public function test_dry_run_skips_excluded_and_existing_objects_without_calling_copy_object(): void
    {
        $recorded = [];
        $command = $this->makeMockedCommand(
            sourceKeys: [
                'articles/foto rumah sakit.webp',
                'articles/existing.webp',
                'livewire-tmp/temp.png',
                'demo-presentation/demo.webp',
            ],
            targetKeys: ['articles/existing.webp'],
            recorded: $recorded,
        );
        $this->app->make(Kernel::class)->registerCommand($command);

        $this->artisan('storage:copy-minio-bucket', [
            'source' => 'rs-web-cms-media-bucket-staging',
            'target' => 'rs-web-cms-media-bucket',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('[DRY-RUN] Akan menyalin: articles/foto rumah sakit.webp')
            ->expectsOutputToContain('Akan disalin (would_copy): 1')
            ->expectsOutputToContain('Dilewati (sudah ada)     : 1')
            ->expectsOutputToContain('Dilewati (excluded)      : 2')
            ->assertExitCode(0);

        $copyCalls = array_filter($recorded, static fn (array $entry): bool => $entry['name'] === 'CopyObject');
        $this->assertCount(0, $copyCalls);
    }

    public function test_copy_command_copies_missing_objects_with_encoded_source_and_supports_overwrite(): void
    {
        $recorded = [];
        $command = $this->makeMockedCommand(
            sourceKeys: [
                'articles/foto rumah sakit.webp',
                'articles/existing.webp',
                'livewire-tmp/temp.png',
            ],
            targetKeys: ['articles/existing.webp'],
            recorded: $recorded,
        );
        $this->app->make(Kernel::class)->registerCommand($command);

        $this->artisan('storage:copy-minio-bucket', [
            'source' => 'rs-web-cms-media-bucket-staging',
            'target' => 'rs-web-cms-media-bucket',
        ])
            ->expectsOutputToContain('Tersalin (copied)        : 1')
            ->expectsOutputToContain('Dilewati (sudah ada)     : 1')
            ->expectsOutputToContain('Dilewati (excluded)      : 1')
            ->assertExitCode(0);

        $copyCalls = array_values(array_filter($recorded, static fn (array $entry): bool => $entry['name'] === 'CopyObject'));
        $this->assertCount(1, $copyCalls);
        $this->assertSame('rs-web-cms-media-bucket', $copyCalls[0]['bucket']);
        $this->assertSame('articles/foto rumah sakit.webp', $copyCalls[0]['key']);
        $this->assertSame(
            'rs-web-cms-media-bucket-staging/articles/foto%20rumah%20sakit.webp',
            $copyCalls[0]['copy_source']
        );

        // Mode --overwrite menimpa berkas yang sudah ada dan tidak menghapus sumber.
        $recordedOverwrite = [];
        $overwriteCommand = $this->makeMockedCommand(
            sourceKeys: ['articles/existing.webp'],
            targetKeys: ['articles/existing.webp'],
            recorded: $recordedOverwrite,
            expectTargetList: false,
        );
        $this->app->make(Kernel::class)->registerCommand($overwriteCommand);

        $this->artisan('storage:copy-minio-bucket', [
            'source' => 'rs-web-cms-media-bucket-staging',
            'target' => 'rs-web-cms-media-bucket',
            '--overwrite' => true,
        ])
            ->expectsOutputToContain('Tersalin (copied)        : 1')
            ->assertExitCode(0);

        $overwriteCalls = array_values(array_filter($recordedOverwrite, static fn (array $entry): bool => $entry['name'] === 'CopyObject'));
        $this->assertCount(1, $overwriteCalls);
        $this->assertSame('articles/existing.webp', $overwriteCalls[0]['key']);
    }

    public function test_copy_command_rejects_same_bucket_or_missing_bucket(): void
    {
        $this->artisan('storage:copy-minio-bucket', [
            'source' => 'same-bucket',
            'target' => 'same-bucket',
        ])->assertExitCode(1);

        $mock = new MockHandler([
            static function (CommandInterface $cmd) {
                throw new S3Exception('Not Found', $cmd, ['code' => 'NotFound', 'response' => new Response(404)]);
            },
        ]);

        $s3Client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => 'http://minio.local:9000',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'test-key', 'secret' => 'test-secret'],
            'handler' => $mock,
        ]);

        $command = new class($s3Client) extends CopyMinioBucketCommand
        {
            public function __construct(private readonly S3Client $mockClient)
            {
                parent::__construct();
            }

            protected function createS3Client(array $diskConfig): S3Client
            {
                return $this->mockClient;
            }
        };
        $this->app->make(Kernel::class)->registerCommand($command);

        $this->artisan('storage:copy-minio-bucket', [
            'source' => 'missing-source',
            'target' => 'target-bucket',
        ])->assertExitCode(1);
    }

    /**
     * @param  list<string>  $sourceKeys
     * @param  list<string>  $targetKeys
     * @param  array<int, array<string, mixed>>  $recorded
     */
    private function makeMockedCommand(
        array $sourceKeys,
        array $targetKeys,
        array &$recorded,
        bool $expectTargetList = true,
    ): CopyMinioBucketCommand {
        $mock = new MockHandler;

        // HeadBucket source + HeadBucket target
        $mock->append(new Result([]));
        $mock->append(new Result([]));

        if ($expectTargetList) {
            $mock->append(new Result([
                'Contents' => array_map(static fn (string $k): array => ['Key' => $k], $targetKeys),
                'IsTruncated' => false,
            ]));
        }

        $mock->append(new Result([
            'Contents' => array_map(static fn (string $k): array => ['Key' => $k], $sourceKeys),
            'IsTruncated' => false,
        ]));

        // Tambahkan handler CopyObject untuk setiap kemungkinan key
        foreach ($sourceKeys as $_) {
            $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
                $recorded[] = [
                    'name' => $cmd->getName(),
                    'bucket' => $cmd['Bucket'] ?? null,
                    'key' => $cmd['Key'] ?? null,
                    'copy_source' => $cmd['CopySource'] ?? null,
                ];

                return new Result([]);
            });
        }

        $s3Client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => 'http://minio.local:9000',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'test-key', 'secret' => 'test-secret'],
            'handler' => $mock,
        ]);

        return new class($s3Client) extends CopyMinioBucketCommand
        {
            public function __construct(private readonly S3Client $mockClient)
            {
                parent::__construct();
            }

            protected function createS3Client(array $diskConfig): S3Client
            {
                return $this->mockClient;
            }
        };
    }
}
