<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * OIDC client settings. Secrets are supplied only through server environment.
 */
final class FederatedIdentity extends BaseConfig
{
    public array $providers = [];

    public function __construct()
    {
        parent::__construct();

        $baseUrl = rtrim((string) env('app.baseURL'), '/');
        $googleId = trim((string) env('MCC_OIDC_GOOGLE_CLIENT_ID'));
        $googleSecret = trim((string) env('MCC_OIDC_GOOGLE_CLIENT_SECRET'));
        $tenantId = trim((string) env('MCC_OIDC_MICROSOFT_TENANT_ID'));
        $microsoftId = trim((string) env('MCC_OIDC_MICROSOFT_CLIENT_ID'));
        $microsoftSecret = trim((string) env('MCC_OIDC_MICROSOFT_CLIENT_SECRET'));

        $this->providers = [
            'google' => [
                'enabled' => $googleId !== '' && $googleSecret !== '' && $baseUrl !== '',
                'client_id' => $googleId,
                'client_secret' => $googleSecret,
                'discovery_url' => 'https://accounts.google.com/.well-known/openid-configuration',
                'expected_issuer' => 'https://accounts.google.com',
                'redirect_uri' => $baseUrl . '/account/identities/google/callback',
                'trusted_hosts' => ['accounts.google.com', 'oauth2.googleapis.com', 'www.googleapis.com'],
            ],
            'microsoft' => [
                'enabled' => $tenantId !== '' && $microsoftId !== '' && $microsoftSecret !== '' && $baseUrl !== '',
                'client_id' => $microsoftId,
                'client_secret' => $microsoftSecret,
                'discovery_url' => 'https://login.microsoftonline.com/' . rawurlencode($tenantId) . '/v2.0/.well-known/openid-configuration',
                'expected_issuer' => 'https://login.microsoftonline.com/' . $tenantId . '/v2.0',
                'redirect_uri' => $baseUrl . '/account/identities/microsoft/callback',
                'trusted_hosts' => ['login.microsoftonline.com'],
            ],
        ];
    }
}
