<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\FederatedIdentityService;
use App\Libraries\Platform\OidcProviderClient;
use App\Libraries\Platform\PlatformAuthenticationService;
use Config\FederatedIdentity as FederatedIdentityConfig;
use RuntimeException;
use Throwable;

final class AccountIdentities extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    private function identities(): FederatedIdentityService
    {
        return new FederatedIdentityService(db_connect());
    }

    public function index()
    {
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $config = config(FederatedIdentityConfig::class);
        $linked = $this->identities()->listLinkedIdentities($userId);

        return view('account/identities', [
            'linkedIdentities' => $linked,
            'providers' => array_map(
                static fn (string $key, array $provider): array => [
                    'key' => $key,
                    'enabled' => (bool) ($provider['enabled'] ?? false),
                ],
                array_keys($config->providers),
                array_values($config->providers),
            ),
            'message' => (string) $this->request->getGet('status'),
        ]);
    }

    public function connect(string $provider)
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        try {
            $client = $this->client($provider);
            $challenge = $this->identities()->createLinkChallenge($userId, $provider);
            $request = $client->createAuthorizationRequest($challenge['state'], $challenge['nonce']);

            service('session')->set('oidc_link_' . $provider, [
                'user_id' => $userId,
                'state' => $challenge['state'],
                'nonce' => $challenge['nonce'],
                'code_verifier' => $request['code_verifier'],
            ]);

            return redirect()->to($request['url']);
        } catch (Throwable $e) {
            log_message('warning', 'OIDC link start failed for {provider}: {message}', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);
            return redirect()->to('/account/identities?status=provider-unavailable');
        }
    }

    public function callback(string $provider)
    {
        $userId = $this->auth()->authenticatedUserId();
        $sessionKey = 'oidc_link_' . $provider;
        $pending = service('session')->get($sessionKey);
        service('session')->remove($sessionKey);

        if ($userId === null || ! is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== $userId
            || ! isset($pending['state'], $pending['nonce'], $pending['code_verifier'])) {
            return redirect()->to('/account/identities?status=link-expired');
        }

        try {
            $code = (string) $this->request->getGet('code');
            $returnedState = (string) $this->request->getGet('state');
            if ($this->request->getGet('error') !== null) {
                throw new RuntimeException('The identity provider cancelled the link flow.');
            }

            $claims = $this->client($provider)->completeAuthorization(
                $code,
                $returnedState,
                (string) $pending['state'],
                (string) $pending['nonce'],
                (string) $pending['code_verifier'],
            );

            $linked = $this->identities()->completeLink(
                $userId,
                $provider,
                $claims['sub'],
                $claims['email'],
                $claims['email_verified'],
                (string) $pending['state'],
                (string) $pending['nonce'],
            );
            if (! $linked) {
                throw new RuntimeException('The identity could not be linked to this account.');
            }

            return redirect()->to('/account/identities?status=linked');
        } catch (Throwable $e) {
            log_message('warning', 'OIDC callback failed for {provider}: {message}', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);
            return redirect()->to('/account/identities?status=link-failed');
        }
    }

    public function unlink(string $provider)
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        try {
            if (! $this->identities()->unlinkIdentity($userId, $provider)) {
                return redirect()->to('/account/identities?status=unlink-blocked');
            }
            return redirect()->to('/account/identities?status=unlinked');
        } catch (Throwable $e) {
            log_message('warning', 'OIDC unlink failed for {provider}: {message}', [
                'provider' => $provider,
                'message' => $e->getMessage(),
            ]);
            return redirect()->to('/account/identities?status=unlink-failed');
        }
    }

    private function client(string $provider): OidcProviderClient
    {
        $config = config(FederatedIdentityConfig::class);
        $settings = $config->providers[$provider] ?? null;
        if (! is_array($settings)) {
            throw new RuntimeException('Unknown identity provider.');
        }
        return new OidcProviderClient($provider, $settings, service('curlrequest'));
    }
}
