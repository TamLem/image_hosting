<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use App\Services\Media\UploadAuthorization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateApiClient extends Command
{
    protected $signature = 'image-service:api-client:create
        {--name= : Human-readable client name}
        {--client-id= : Stable service client identifier}
        {--disabled : Create the client disabled}';

    protected $description = 'Create a database-backed service API client';

    public function handle(UploadAuthorization $authorization): int
    {
        $name = $this->option('name');

        if (! is_string($name) || $name === '') {
            $name = $this->ask('Client name');
        }

        $clientId = $this->option('client-id');

        if (! is_string($clientId) || $clientId === '') {
            $clientId = Str::slug((string) $name).'-'.Str::lower(Str::random(8));
        }

        $validator = Validator::make(
            ['name' => $name, 'client_id' => $clientId],
            [
                'name' => ['required', 'string', 'max:120'],
                'client_id' => [
                    'required',
                    'string',
                    'max:120',
                    'regex:/^[A-Za-z0-9._:-]+$/',
                    Rule::unique(ApiClient::class, 'client_id'),
                ],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $secret = $authorization->generateToken();

        ApiClient::query()->create([
            'name' => $name,
            'client_id' => $clientId,
            'secret_hash' => $authorization->hashToken($secret),
            'enabled' => ! $this->option('disabled'),
        ]);

        $this->info('Created API client.');
        $this->line("Client ID: {$clientId}");
        $this->line("Bearer token: {$secret}");
        $this->warn('Store this bearer token now. It will not be shown again.');

        return self::SUCCESS;
    }
}
