<?php

namespace Tests\Unit;

use App\Console\Commands\SetupMinioStorageCommand;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use FilesystemIterator;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Psr\Http\Message\RequestInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class SetupMinioStorageCommandTest extends TestCase
{
    public function test_public_read_policy_whitelists_only_public_module_prefixes_and_excludes_dynamic_forms(): void
    {
        $policy = SetupMinioStorageCommand::buildPublicReadPolicy('rse-media-bucket');

        $this->assertSame('2012-10-17', $policy['Version']);
        $this->assertCount(1, $policy['Statement']);

        $statement = $policy['Statement'][0];
        $this->assertSame('Allow', $statement['Effect']);
        $this->assertSame('*', $statement['Principal']);
        $this->assertSame('s3:GetObject', $statement['Action']);

        $resources = $statement['Resource'];
        $this->assertIsArray($resources);
        $this->assertNotContains('arn:aws:s3:::rse-media-bucket/*', $resources);
        $this->assertNotContains('arn:aws:s3:::rse-media-bucket/dynamic-forms/*', $resources);

        foreach (SetupMinioStorageCommand::PUBLIC_MEDIA_PREFIXES as $prefix) {
            $this->assertContains("arn:aws:s3:::rse-media-bucket/{$prefix}/*", $resources);
        }
        $this->assertCount(count(SetupMinioStorageCommand::PUBLIC_MEDIA_PREFIXES), $resources);
    }

    public function test_every_filament_public_media_directory_is_registered_in_public_media_prefixes(): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path('Filament'), FilesystemIterator::SKIP_DOTS)
        );

        $foundDirectories = [];

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (preg_match_all("/->(?:directory|fileAttachmentsDirectory)\\(\\s*'([^']+)'\\s*\\)/", $source, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[1] as $index => $dirMatch) {
                    $fullOffset = (int) $matches[0][$index][1];
                    $precedingChain = substr($source, max(0, $fullOffset - 160), min(160, $fullOffset));
                    if (preg_match("/->disk\\(\\s*'local'\\s*\\)/", $precedingChain) === 1) {
                        continue;
                    }

                    $topLevelPrefix = explode('/', trim($dirMatch[0], '/'))[0];
                    if ($topLevelPrefix !== '') {
                        $foundDirectories[$topLevelPrefix] = $file->getPathname();
                    }
                }
            }
        }

        $this->assertNotEmpty($foundDirectories);

        foreach (array_keys($foundDirectories) as $directoryPrefix) {
            $this->assertContains(
                $directoryPrefix,
                SetupMinioStorageCommand::PUBLIC_MEDIA_PREFIXES,
                "Folder media publik [{$directoryPrefix}] pada Filament belum didaftarkan di SetupMinioStorageCommand::PUBLIC_MEDIA_PREFIXES."
            );
        }
    }

    public function test_s3_private_config_falls_back_to_public_minio_settings_when_private_env_vars_are_empty_strings(): void
    {
        $envVars = [
            'MINIO_ACCESS_KEY' => 'pub-key',
            'MINIO_SECRET_KEY' => 'pub-secret',
            'MINIO_REGION' => 'ap-southeast-1',
            'MINIO_BUCKET' => 'rs-public-bucket',
            'MINIO_ENDPOINT' => 'http://127.0.0.1:9000',
            'MINIO_PRIVATE_ACCESS_KEY' => '',
            'MINIO_PRIVATE_SECRET_KEY' => '',
            'MINIO_PRIVATE_REGION' => '',
            'MINIO_PRIVATE_BUCKET' => '',
            'MINIO_PRIVATE_ENDPOINT' => '',
        ];

        $previous = [];
        foreach ($envVars as $key => $value) {
            $previous[$key] = [
                'getenv' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env_val' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server_val' => $_SERVER[$key] ?? null,
            ];

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            $config = require config_path('filesystems.php');
            $private = $config['disks']['s3_private'];

            $this->assertSame('pub-key', $private['key']);
            $this->assertSame('pub-secret', $private['secret']);
            $this->assertSame('ap-southeast-1', $private['region']);
            $this->assertSame('rs-public-bucket', $private['bucket']);
            $this->assertSame('http://127.0.0.1:9000', $private['endpoint']);
            $this->assertArrayNotHasKey('url', $private);
            $this->assertSame('private', $private['visibility']);
        } finally {
            foreach ($previous as $key => $state) {
                if ($state['getenv'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$state['getenv']}");
                }

                if ($state['env_exists']) {
                    $_ENV[$key] = $state['env_val'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['server_exists']) {
                    $_SERVER[$key] = $state['server_val'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    public function test_resolve_bucket_plan_detects_isolated_and_shared_bucket_modes(): void
    {
        config([
            'filesystems.media_disk' => 's3',
            'filesystems.dynamic_form_private_disk' => 's3_private',
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'bucket' => 'pub-bucket',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'same-key',
                'secret' => 'same-secret',
                'use_path_style_endpoint' => true,
            ],
            'filesystems.disks.s3_private' => [
                'driver' => 's3',
                'bucket' => 'priv-bucket',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'same-key',
                'secret' => 'same-secret',
                'use_path_style_endpoint' => true,
            ],
        ]);

        $planSameIam = SetupMinioStorageCommand::resolveBucketPlan();
        $this->assertTrue($planSameIam['is_isolated']);
        $this->assertFalse($planSameIam['uses_separate_client']);

        config(['filesystems.disks.s3_private.key' => 'separate-key']);
        $planSeparateIam = SetupMinioStorageCommand::resolveBucketPlan();
        $this->assertTrue($planSeparateIam['is_isolated']);
        $this->assertTrue($planSeparateIam['uses_separate_client']);

        config([
            'filesystems.disks.s3_private.bucket' => 'pub-bucket',
            'filesystems.disks.s3_private.key' => 'same-key',
        ]);
        $planShared = SetupMinioStorageCommand::resolveBucketPlan();
        $this->assertFalse($planShared['is_isolated']);
        $this->assertFalse($planShared['uses_separate_client']);
    }

    public function test_setup_minio_command_provisions_both_public_and_private_buckets_in_isolated_mode(): void
    {
        config([
            'filesystems.media_disk' => 's3',
            'filesystems.dynamic_form_private_disk' => 's3_private',
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'bucket' => 'rs-web-cms-media-bucket-staging',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'key-1',
                'secret' => 'secret-1',
                'use_path_style_endpoint' => true,
            ],
            'filesystems.disks.s3_private' => [
                'driver' => 's3',
                'bucket' => 'rs-web-cms-private-bucket-staging',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'key-1',
                'secret' => 'secret-1',
                'use_path_style_endpoint' => true,
            ],
        ]);

        $recorded = [];
        $mock = new MockHandler;
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];
            throw new S3Exception('Not Found', $cmd, ['code' => 'NotFound', 'response' => new Response(404)]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];

            return new Result([]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];

            return new Result([]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];
            throw new S3Exception('Not Found', $cmd, ['code' => 'NotFound', 'response' => new Response(404)]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];

            return new Result([]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = ['name' => $cmd->getName(), 'bucket' => $cmd['Bucket'] ?? null];
            throw new S3Exception('NoSuchBucketPolicy', $cmd, ['code' => 'NoSuchBucketPolicy', 'response' => new Response(404)]);
        });

        $s3Client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => 'http://minio.local:9000',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'key-1', 'secret' => 'secret-1'],
            'handler' => $mock,
        ]);

        $command = new class($s3Client) extends SetupMinioStorageCommand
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

        $this->artisan('storage:setup-minio')
            ->expectsOutputToContain('Setup MinIO 2 Bucket Terpisah selesai.')
            ->assertExitCode(0);

        $this->assertSame([
            ['name' => 'HeadBucket', 'bucket' => 'rs-web-cms-media-bucket-staging'],
            ['name' => 'CreateBucket', 'bucket' => 'rs-web-cms-media-bucket-staging'],
            ['name' => 'PutBucketPolicy', 'bucket' => 'rs-web-cms-media-bucket-staging'],
            ['name' => 'HeadBucket', 'bucket' => 'rs-web-cms-private-bucket-staging'],
            ['name' => 'CreateBucket', 'bucket' => 'rs-web-cms-private-bucket-staging'],
            ['name' => 'DeleteBucketPolicy', 'bucket' => 'rs-web-cms-private-bucket-staging'],
        ], $recorded);
    }

    public function test_setup_minio_command_warns_and_never_deletes_policy_in_shared_bucket_mode(): void
    {
        config([
            'filesystems.media_disk' => 's3',
            'filesystems.dynamic_form_private_disk' => 's3_private',
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'bucket' => 'shared-bucket',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'key-1',
                'secret' => 'secret-1',
                'use_path_style_endpoint' => true,
            ],
            'filesystems.disks.s3_private' => [
                'driver' => 's3',
                'bucket' => 'shared-bucket',
                'endpoint' => 'http://minio.local:9000',
                'region' => 'us-east-1',
                'key' => 'key-1',
                'secret' => 'secret-1',
                'use_path_style_endpoint' => true,
            ],
        ]);

        $recorded = [];
        $mock = new MockHandler;
        $mock->append(static function (CommandInterface $cmd, RequestInterface $req) use (&$recorded) {
            $recorded[] = $cmd->getName();

            return new Result([]);
        });
        $mock->append(static function (CommandInterface $cmd) use (&$recorded) {
            $recorded[] = $cmd->getName();

            return new Result([]);
        });

        $s3Client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => 'http://minio.local:9000',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'key-1', 'secret' => 'secret-1'],
            'handler' => $mock,
        ]);

        $command = new class($s3Client) extends SetupMinioStorageCommand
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

        $this->artisan('storage:setup-minio')
            ->expectsOutputToContain('PERINGATAN: MINIO_PRIVATE_BUCKET belum dipisahkan')
            ->assertExitCode(0);

        $this->assertSame(['HeadBucket', 'PutBucketPolicy'], $recorded);
        $this->assertNotContains('DeleteBucketPolicy', $recorded);
    }
}
