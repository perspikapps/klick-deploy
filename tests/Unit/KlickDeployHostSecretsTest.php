<?php

namespace {
    require_once __DIR__ . '/DeployerTaskStubs.php';
    require_once __DIR__ . '/../../src/tasks/set_env.php';

    it('resolves host secrets from %VAR% references', function () {
        $resolved = \Deployer\resolveHostSecrets([
            'MAIL_PASSWORD' => '%MAIL_PASSWORD%',
            'APP_KEY' => '%APP_KEY%',
        ], fn(string $name): string|false => match ($name) {
            'APP_KEY' => 'base64:secret-key',
            'MAIL_PASSWORD' => 'mail secret',
            default => false,
        });

        expect($resolved)->toBe([
            'MAIL_PASSWORD' => [
                'value' => 'mail secret',
                'encrypted' => false,
                'source' => 'MAIL_PASSWORD',
            ],
            'APP_KEY' => [
                'value' => 'base64:secret-key',
                'encrypted' => false,
                'source' => 'APP_KEY',
            ],
        ]);
    });

    it('fails on unsupported %env()% reference syntax', function () {
        expect(fn() => \Deployer\resolveHostSecrets([
            'APP_KEY' => '%env()%',
        ], fn(string $name): string|false => false))
            ->toThrow(RuntimeException::class, 'Invalid %env() reference for host secret [APP_KEY].');
    });

    it('fails on invalid %VAR% reference syntax', function () {
        expect(fn() => \Deployer\resolveHostSecrets([
            'APP_KEY' => '%APP_KEY',
        ], fn(string $name): string|false => false))
            ->toThrow(RuntimeException::class, 'Invalid %VAR% reference for host secret [APP_KEY].');
    });

    it('treats keyed scalar values as encrypted inline secrets', function () {
        $resolved = \Deployer\resolveHostSecrets([
            'APP_KEY' => 'encrypted-app-key',
        ], fn(string $name): string|false => match ($name) {
            'DEPLOY_APP_KEY' => 'plain-app-key',
            default => false,
        });

        expect($resolved)->toBe([
            'APP_KEY' => [
                'value' => 'encrypted-app-key',
                'encrypted' => true,
                'source' => 'secret',
            ],
        ]);
    });

    it('falls back to current environment when inline secret is not provided', function () {
        $resolved = \Deployer\resolveHostSecrets([
            'APP_KEY' => [
                'secret' => '',
                'env' => 'DEPLOY_APP_KEY',
            ],
            'MAIL_PASSWORD' => [
                'env' => 'DEPLOY_MAIL_PASSWORD',
            ],
        ], fn(string $name): string|false => match ($name) {
            'DEPLOY_APP_KEY' => 'plain-app-key',
            'DEPLOY_MAIL_PASSWORD' => 'plain-mail-password',
            default => false,
        });

        expect($resolved)->toBe([
            'APP_KEY' => [
                'value' => 'plain-app-key',
                'encrypted' => false,
                'source' => 'DEPLOY_APP_KEY',
            ],
            'MAIL_PASSWORD' => [
                'value' => 'plain-mail-password',
                'encrypted' => false,
                'source' => 'DEPLOY_MAIL_PASSWORD',
            ],
        ]);
    });

    it('fails when a declared host secret environment variable is missing', function () {
        expect(fn() => \Deployer\resolveHostSecrets([
            'MISSING_SECRET' => null,
        ], fn(string $name): string|false => false))
            ->toThrow(RuntimeException::class, 'Missing environment variable [MISSING_SECRET] for host secret [MISSING_SECRET].');
    });

    it('normalizes secret values for dotenv files without collapsing them', function () {
        expect(\Deployer\normalizeSecretEnvFileValue(" line one\nline two "))
            ->toBe('"line one\\nline two"');
    });

    it('normalizes standard env values for dotenv files', function () {
        expect(\Deployer\normalizeEnvFileValue(" hello\nworld "))
            ->toBe('"hello world"');
    });
}
