<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('taalim:storage-setup')]
#[Description('Create the private and public buckets if missing (local SeaweedFS / any S3)')]
class StorageSetup extends Command
{
    public function handle(): int
    {
        foreach (['media' => false, 'public_media' => true] as $disk => $public) {
            $config = config("filesystems.disks.{$disk}");
            $client = new S3Client([
                'version' => 'latest',
                'region' => $config['region'] ?: 'us-east-1',
                'endpoint' => $config['endpoint'] ?: null,
                'use_path_style_endpoint' => (bool) $config['use_path_style_endpoint'],
                'credentials' => ['key' => $config['key'], 'secret' => $config['secret']],
            ]);

            $bucket = $config['bucket'];
            if (! $client->doesBucketExistV2($bucket)) {
                $client->createBucket(['Bucket' => $bucket]);
                $this->info("Created bucket {$bucket}");
            } else {
                $this->line("Bucket {$bucket} exists");
            }

            if ($public) {
                try {
                    $client->putBucketPolicy(['Bucket' => $bucket, 'Policy' => json_encode([
                        'Version' => '2012-10-17',
                        'Statement' => [[
                            'Effect' => 'Allow', 'Principal' => '*', 'Action' => ['s3:GetObject'],
                            'Resource' => ["arn:aws:s3:::{$bucket}/*"],
                        ]],
                    ])]);
                } catch (\Throwable $e) {
                    $this->warn("Could not set a public-read policy on {$bucket} ({$e->getMessage()}). Make it public in the provider's console.");
                }
            }
        }

        return self::SUCCESS;
    }
}
