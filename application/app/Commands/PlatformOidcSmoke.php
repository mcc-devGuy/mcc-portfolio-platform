<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\OidcProviderClient;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Tests OIDC request construction without real provider credentials or network calls. */
final class PlatformOidcSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:oidc-smoke';
    protected $description = 'Smoke-test OIDC discovery handling and PKCE authorization request construction.';
    protected $usage = 'platform:oidc-smoke';

    public function run(array $params)
    {
        $metadata = [
            'issuer' => 'https://accounts.google.com',
            'authorization_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_endpoint' => 'https://oauth2.googleapis.com/token',
            'jwks_uri' => 'https://www.googleapis.com/oauth2/v3/certs',
        ];
        $http = new class($metadata) {
            public function __construct(private array $metadata) {}
            public function get(string $url, array $options = [])
            {
                return new class(json_encode($this->metadata, JSON_THROW_ON_ERROR)) {
                    public function __construct(private string $body) {}
                    public function getStatusCode(): int { return 200; }
                    public function getBody(): string { return $this->body; }
                };
            }
        };

        try {
            $client = new OidcProviderClient('google', [
                'enabled' => true,
                'client_id' => 'ci-client-id',
                'client_secret' => 'ci-client-secret',
                'discovery_url' => 'https://accounts.google.com/.well-known/openid-configuration',
                'expected_issuer' => 'https://accounts.google.com',
                'redirect_uri' => 'https://platform.example.test/account/identities/google/callback',
                'trusted_hosts' => ['accounts.google.com', 'oauth2.googleapis.com', 'www.googleapis.com'],
            ], $http);

            $request = $client->createAuthorizationRequest(str_repeat('a', 64), str_repeat('b', 64));
            $parts = parse_url($request['url']);
            parse_str((string) ($parts['query'] ?? ''), $query);

            if (($parts['scheme'] ?? '') !== 'https'
                || ($parts['host'] ?? '') !== 'accounts.google.com'
                || ($query['response_type'] ?? '') !== 'code'
                || ($query['code_challenge_method'] ?? '') !== 'S256'
                || ($query['state'] ?? '') !== str_repeat('a', 64)
                || ($query['nonce'] ?? '') !== str_repeat('b', 64)
                || ($query['redirect_uri'] ?? '') !== 'https://platform.example.test/account/identities/google/callback'
                || ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $request['code_verifier'])
                || ! preg_match('/^[A-Za-z0-9_-]{43}$/', (string) ($query['code_challenge'] ?? ''))) {
                throw new RuntimeException('The OIDC authorization request or PKCE values are invalid.');
            }

            $badMetadata = $metadata;
            $badMetadata['authorization_endpoint'] = 'https://attacker.example.test/authorize';
            $badHttp = new class($badMetadata) {
                public function __construct(private array $metadata) {}
                public function get(string $url, array $options = [])
                {
                    return new class(json_encode($this->metadata, JSON_THROW_ON_ERROR)) {
                        public function __construct(private string $body) {}
                        public function getStatusCode(): int { return 200; }
                        public function getBody(): string { return $this->body; }
                    };
                }
            };
            $badClient = new OidcProviderClient('google', [
                'enabled' => true,
                'client_id' => 'ci-client-id',
                'client_secret' => 'ci-client-secret',
                'discovery_url' => 'https://accounts.google.com/.well-known/openid-configuration',
                'expected_issuer' => 'https://accounts.google.com',
                'redirect_uri' => 'https://platform.example.test/account/identities/google/callback',
                'trusted_hosts' => ['accounts.google.com', 'oauth2.googleapis.com', 'www.googleapis.com'],
            ], $badHttp);

            try {
                $badClient->createAuthorizationRequest(str_repeat('c', 64), str_repeat('d', 64));
                throw new RuntimeException('An untrusted authorization endpoint was accepted.');
            } catch (RuntimeException $e) {
                if ($e->getMessage() === 'An untrusted authorization endpoint was accepted.') {
                    throw $e;
                }
            }

            CLI::write('OIDC authorization and PKCE smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        }
    }
}
