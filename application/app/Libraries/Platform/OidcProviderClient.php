<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use RuntimeException;
use Throwable;

/**
 * Minimal OIDC Authorization Code + PKCE client for explicitly configured providers.
 *
 * The provider key selects a server-side allow-listed configuration. No endpoint,
 * issuer, audience, or redirect URI is accepted from a browser request.
 */
final class OidcProviderClient
{
    public function __construct(
        private readonly string $provider,
        private readonly array $config,
        private readonly object $http,
    ) {
        if (! in_array($provider, ['google', 'microsoft'], true)
            || empty($config['enabled'])
            || empty($config['client_id'])
            || empty($config['client_secret'])
            || empty($config['discovery_url'])
            || empty($config['redirect_uri'])) {
            throw new RuntimeException('This identity provider is not configured.');
        }
    }

    /** @return array{url:string,code_verifier:string} */
    public function createAuthorizationRequest(string $state, string $nonce): array
    {
        $verifier = self::base64UrlEncode(random_bytes(32));
        $challenge = self::base64UrlEncode(hash('sha256', $verifier, true));
        $metadata = $this->discovery();
        $endpoint = (string) ($metadata['authorization_endpoint'] ?? '');
        $this->assertTrustedHttpsUrl($endpoint);

        $query = http_build_query([
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'response_type' => 'code',
            'response_mode' => 'query',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return ['url' => $endpoint . '?' . $query, 'code_verifier' => $verifier];
    }

    /**
     * Exchange and validate an authorization response. Returns only verified
     * identity claims; bearer tokens are never returned or persisted.
     *
     * @return array{sub:string,email:?string,email_verified:bool}
     */
    public function completeAuthorization(
        string $code,
        string $returnedState,
        string $expectedState,
        string $expectedNonce,
        string $codeVerifier,
    ): array {
        if ($code === '' || $expectedState === '' || $expectedNonce === ''
            || ! hash_equals($expectedState, $returnedState)) {
            throw new RuntimeException('The identity-provider response could not be validated.');
        }

        $metadata = $this->discovery();
        $tokenEndpoint = (string) ($metadata['token_endpoint'] ?? '');
        $jwksUri = (string) ($metadata['jwks_uri'] ?? '');
        $this->assertTrustedHttpsUrl($tokenEndpoint);
        $this->assertTrustedHttpsUrl($jwksUri);

        $response = $this->http->post($tokenEndpoint, [
            'timeout' => 12,
            'allow_redirects' => false,
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => http_build_query([
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->config['redirect_uri'],
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'code_verifier' => $codeVerifier,
            ], '', '&', PHP_QUERY_RFC3986),
        ]);

        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('The identity provider rejected the authorisation code.');
        }

        $tokenData = json_decode($response->getBody(), true, 32, JSON_THROW_ON_ERROR);
        $idToken = $tokenData['id_token'] ?? null;
        if (! is_string($idToken) || $idToken === '') {
            throw new RuntimeException('The identity provider did not return an ID token.');
        }

        $jwksResponse = $this->http->get($jwksUri, [
            'timeout' => 12,
            'allow_redirects' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);
        if ($jwksResponse->getStatusCode() !== 200) {
            throw new RuntimeException('The identity provider signing keys could not be retrieved.');
        }
        $jwks = json_decode($jwksResponse->getBody(), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($jwks) || ! isset($jwks['keys']) || ! is_array($jwks['keys'])) {
            throw new RuntimeException('The identity provider signing keys are invalid.');
        }

        $jwtParts = explode('.', $idToken);
        $headerJson = count($jwtParts) === 3 ? base64_decode(strtr($jwtParts[0], '-_', '+/')) : false;
        $jwtHeader = is_string($headerJson) ? json_decode($headerJson, true) : null;
        if (! is_array($jwtHeader) || ($jwtHeader['alg'] ?? null) !== 'RS256') {
            throw new RuntimeException('The identity-provider ID token uses an unsupported signing algorithm.');
        }

        try {
            $claims = JWT::decode($idToken, JWK::parseKeySet($jwks));
        } catch (Throwable $e) {
            throw new RuntimeException('The identity-provider ID token signature or time claims are invalid.', 0, $e);
        }

        $issuer = (string) ($metadata['issuer'] ?? '');
        $expectedIssuer = (string) ($this->config['expected_issuer'] ?? '');
        if ($issuer === '' || $expectedIssuer === '' || ! hash_equals($expectedIssuer, $issuer)
            || ! isset($claims->iss) || ! hash_equals($expectedIssuer, (string) $claims->iss)) {
            throw new RuntimeException('The identity-provider issuer did not match.');
        }

        $audiences = isset($claims->aud) ? (array) $claims->aud : [];
        if (! in_array($this->config['client_id'], $audiences, true)) {
            throw new RuntimeException('The identity-provider audience did not match.');
        }
        if (isset($claims->azp) && ! hash_equals($this->config['client_id'], (string) $claims->azp)) {
            throw new RuntimeException('The identity-provider authorised party did not match.');
        }
        if (count($audiences) > 1 && ! isset($claims->azp)) {
            throw new RuntimeException('The identity-provider authorised party was missing.');
        }
        if (! isset($claims->nonce) || ! hash_equals($expectedNonce, (string) $claims->nonce)) {
            throw new RuntimeException('The identity-provider nonce did not match.');
        }
        if (! isset($claims->iat) || ! is_numeric($claims->iat) || (int) $claims->iat > time() + 60) {
            throw new RuntimeException('The identity-provider issued-at claim is invalid.');
        }
        if (! isset($claims->sub) || ! is_string($claims->sub) || $claims->sub === '' || strlen($claims->sub) > 255) {
            throw new RuntimeException('The identity provider subject is invalid.');
        }

        $emailVerified = ($claims->email_verified ?? false) === true;
        $email = $emailVerified && isset($claims->email) && is_string($claims->email)
            && filter_var($claims->email, FILTER_VALIDATE_EMAIL)
            ? mb_strtolower($claims->email, 'UTF-8')
            : null;

        return ['sub' => $claims->sub, 'email' => $email, 'email_verified' => $emailVerified];
    }

    private function discovery(): array
    {
        $this->assertTrustedHttpsUrl((string) $this->config['discovery_url']);
        $response = $this->http->get($this->config['discovery_url'], [
            'timeout' => 12,
            'allow_redirects' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('The identity provider discovery document is unavailable.');
        }
        $metadata = json_decode($response->getBody(), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($metadata) || empty($metadata['issuer'])
            || empty($metadata['authorization_endpoint']) || empty($metadata['token_endpoint'])
            || empty($metadata['jwks_uri'])) {
            throw new RuntimeException('The identity provider discovery document is incomplete.');
        }
        return $metadata;
    }

    private function assertTrustedHttpsUrl(string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $trusted = $this->config['trusted_hosts'] ?? [];
        if (($parts['scheme'] ?? '') !== 'https' || $host === ''
            || ! in_array($host, $trusted, true)
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new RuntimeException('The identity provider returned an untrusted endpoint.');
        }
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
