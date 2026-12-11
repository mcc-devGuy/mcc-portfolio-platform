<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Public account entry points. CSRF remains mandatory for state changes.
$routes->match(['get', 'post'], 'register', 'Auth::register', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'login', 'Auth::login', ['filter' => 'csrf']);
$routes->post('logout', 'Auth::logout', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'verify-email', 'Auth::verifyEmail', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'forgot-password', 'Auth::forgotPassword', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'reset-password', 'Auth::resetPassword', ['filter' => 'csrf']);

// Workspace operations always require an active, registered platform session.
$routes->match(['get', 'post'], 'workspace/personal', 'Workspace::personal', ['filter' => ['platformAuth', 'csrf']]);
$routes->match(['get', 'post'], 'workspace/business', 'Workspace::business', ['filter' => ['platformAuth', 'csrf']]);
$routes->match(['get', 'post'], 'workspace/invite', 'Workspace::invite', ['filter' => ['platformAuth', 'csrf']]);
$routes->match(['get', 'post'], 'workspace/invitation/accept', 'Workspace::acceptInvitation', ['filter' => ['platformAuth', 'csrf']]);

// Every account route, including the OIDC linking callback, requires the
// existing authenticated McCarney account. Provider sign-in callbacks below
// remain public because the provider response is what establishes a session.
$routes->get('account/identities', 'AccountIdentities::index', ['filter' => 'platformAuth']);
$routes->get('account/sessions', 'AccountSessions::index', ['filter' => 'platformAuth']);
$routes->post('account/sessions/(:num)/revoke', 'AccountSessions::revoke/$1', ['filter' => ['platformAuth', 'csrf']]);
$routes->post('account/sessions/revoke-others', 'AccountSessions::revokeOthers', ['filter' => ['platformAuth', 'csrf']]);
$routes->post('account/sessions/revoke-all', 'AccountSessions::revokeAll', ['filter' => ['platformAuth', 'csrf']]);
$routes->post('account/identities/(:segment)/connect', 'AccountIdentities::connect/$1', ['filter' => ['platformAuth', 'csrf']]);
$routes->get('account/identities/(:segment)/callback', 'AccountIdentities::callback/$1', ['filter' => 'platformAuth']);
$routes->post('account/identities/(:segment)/unlink', 'AccountIdentities::unlink/$1', ['filter' => ['platformAuth', 'csrf']]);

// OIDC sign-in initiation is public; its callback must remain reachable by
// signed-out browsers and validates state, nonce, PKCE and provider claims.
$routes->post('auth/external/(:segment)', 'ExternalAuthentication::start/$1', ['filter' => 'csrf']);
$routes->get('auth/external/(:segment)/callback', 'ExternalAuthentication::callback/$1');

$routes->get('(:segment)', 'Home::index/$1');
