<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\FederatedIdentityService;
use App\Libraries\Platform\OidcProviderClient;
use App\Libraries\Platform\PlatformAuthenticationService;
use Config\FederatedIdentity as FederatedIdentityConfig;
use RuntimeException;
use Throwable;

/**
 * Sign-in is permitted only for an identity already linked by an authenticated
 * McCarney account. It never creates users or links accounts by email.
 */
final class ExternalAuthentication extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    private function identities(): FederatedIdentityService
    {
        return new FederatedIdentityService(db_connect());
    }

    public function start(string $provider)
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }

        if ($this->auth()->authenticatedUserId() !== null) {
            return redirect()->to('/');
        }

        try {
            $settings = $this->providerSettings($provider);
            $state = bin2hex(random_bytes(32));
            $nonce = bin2hex(random_bytes(32));
            $settings['redirect_uri'] = rtrim((string) env('app.baseURL'), '/')
                . '/auth/external/' . rawurlencode($provider) . '/callback';

            $request = $this->client($provider, $settings)
                ->createAuthorizationRequest($state, $nonce);

            service('session')->set('oidc_signin_' . $provider, [
                'state' => $state,
                'nonce' => $nonce,
                'code_verifier' => $request['code_verifier'],
                'created_at' => time(),
            ]);

            return redirect()->to($request['url']);
        } catch (Throwable $e) {
            log_message('warning', 'External sign-in start failed for {provider}: {message}', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);
            return redirect()->to('/login?external=unavailable');
        }
    }

    public function callback(string $provider)
    {
        $sessionKey = 'oidc_signin_' . $provider;
        $pending = service('session')->get($sessionKey);
        service('session')->remove($sessionKey);

        if (! is_array($pending)
            || ! isset($pending['state'], $pending['nonce'], $pending['code_verifier'], $pending['created_at'])
            || ! is_int($pending['created_at'])
            || $pending['created_at'] < time() - 600
            || $pending['created_at'] > time() + 30) {
            return redirect()->to('/login?external=failed');
        }

        try {
            if ($this->request->getGet('error') !== null) {
                throw new RuntimeException('The identity provider cancelled sign-in.');
            }

            $settings = $this->providerSettings($provider);
            $settings['redirect_uri'] = rtrim((string) env('app.baseURL'), '/')
                . '/auth/external/' . rawurlencode($provider) . '/callback';

            $claims = $this->client($provider, $settings)->completeAuthorization(
                (string) $this->request->getGet('code'),
                (string) $this->request->getGet('state'),
                (string) $pending['state'],
                (string) $pending['nonce'],
                (string) $pending['code_verifier'],
            );

            // Resolve strictly by provider+subject. Provider email is deliberately
            // not passed to the account lookup and cannot trigger auto-linking.
            $userId = $this->identities()->authenticateLinkedIdentity($provider, $claims['sub']);
            if ($userId === null || ! $this->auth()->loginWithPlatformUserId(
                $userId,
                $provider,
                (string) $this->request->getIPAddress(),
            )) {
                throw new RuntimeException('No active McCarney account is linked to this identity.');
            }

            $mfa = new \App\Libraries\Platform\PlatformMfaService(db_connect(), service('session'));
            return redirect()->to($mfa->hasPendingLoginChallenge() ? '/mfa/challenge' : '/');
        } catch (Throwable $e) {
            log_message('warning', 'External sign-in callback failed for {provider}: {message}', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);
            return redirect()->to('/login?external=failed');
        }
    }

    private function providerSettings(string $provider): array
    {
        if (! in_array($provider, ['google', 'microsoft'], true)) {
            throw new RuntimeException('Unknown identity provider.');
        }
        $config = config(FederatedIdentityConfig::class);
        $settings = $config->providers[$provider] ?? null;
        if (! is_array($settings) || empty($settings['enabled'])) {
            throw new RuntimeException('This identity provider is not configured.');
        }
        return $settings;
    }

    private function client(string $provider, array $settings): OidcProviderClient
    {
        return new OidcProviderClient($provider, $settings, service('curlrequest'));
    }
}
