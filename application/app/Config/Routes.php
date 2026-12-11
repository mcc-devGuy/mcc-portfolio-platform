<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Public account entry points. CSRF remains mandatory for state changes.
$routes->match(['get', 'post'], 'register', 'Auth::register', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'login', 'Auth::login', ['filter' => 'csrf']);
$routes->post('logout', 'Auth::logout', ['filter' => 'csrf']);
$routes->get('mfa/challenge', 'AccountMfa::challenge');
$routes->post('mfa/challenge', 'AccountMfa::challenge', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'verify-email', 'Auth::verifyEmail', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'forgot-password', 'Auth::forgotPassword', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'reset-password', 'Auth::resetPassword', ['filter' => 'csrf']);

// Central platformAuth URI filters protect every account/* and workspace/*
// route, including routes added later. Controller checks remain defence-in-depth.
$routes->match(['get', 'post'], 'workspace/personal', 'Workspace::personal', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'workspace/business', 'Workspace::business', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'workspace/invite', 'Workspace::invite', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'workspace/invitation/accept', 'Workspace::acceptInvitation', ['filter' => 'csrf']);

$routes->get('account/identities', 'AccountIdentities::index');
$routes->get('account/notifications', 'AccountNotifications::index');
$routes->post('account/notifications/preferences', 'AccountNotifications::preferences', ['filter' => 'csrf']);
$routes->post('account/notifications/(:num)/read', 'AccountNotifications::read/$1', ['filter' => 'csrf']);
$routes->post('account/notifications/read-all', 'AccountNotifications::readAll', ['filter' => 'csrf']);

// Customer support is protected by the central account authentication filter.
// It deliberately does not use the privileged support-agent permission chain.
$routes->get('account/support', 'CustomerSupport::index');
$routes->post('account/support', 'CustomerSupport::create', ['filter' => 'csrf']);
$routes->post('account/support/(:num)/messages', 'CustomerSupport::reply/$1', ['filter' => 'csrf']);

// Protected support queue. Every request is checked by auth, MFA and the
// support-specific permission map; mutations additionally require CSRF.
$routes->get('support/console', 'SupportConsole::index');
$routes->get('support/agents', 'SupportCases::agents');
$routes->get('support/cases', 'SupportCases::index');
$routes->get('support/cases/(:num)', 'SupportCases::show/$1');
$routes->get('support/cases/(:num)/messages', 'SupportCases::messages/$1');
$routes->post('support/cases/(:num)/messages', 'SupportCases::reply/$1', ['filter' => 'csrf']);
$routes->get('support/cases/(:num)/notes', 'SupportCases::notes/$1');
$routes->post('support/cases/(:num)/notes', 'SupportCases::addNote/$1', ['filter' => 'csrf']);
$routes->post('support/cases/(:num)/assign', 'SupportCases::assign/$1', ['filter' => 'csrf']);
$routes->post('support/cases/(:num)/status', 'SupportCases::status/$1', ['filter' => 'csrf']);

// The console is a protected browser page; its API calls are independently
// checked against the permission assigned to each resource.
$routes->get('platform-admin/console', 'PlatformAdminConsole::index');

// Platform administration API. URI filters enforce authentication, MFA and
// resource-specific platform permissions; mutations also require CSRF.
$routes->get('platform-admin/users', 'PlatformAdmin::users');
$routes->get('platform-admin/organisations', 'PlatformAdmin::organisations');
$routes->get('platform-admin/organisations', 'PlatformAdmin::organisations');
$routes->get('platform-admin/roles', 'PlatformAdmin::roles');
$routes->get('platform-admin/roles/assignments', 'PlatformAdmin::roleAssignments');
$routes->get('platform-admin/audit', 'PlatformAdmin::audit');
$routes->post('platform-admin/roles/assign', 'PlatformAdmin::assignRole', ['filter' => 'csrf']);
$routes->post('platform-admin/roles/revoke', 'PlatformAdmin::revokeRole', ['filter' => 'csrf']);
$routes->get('account/sessions', 'AccountSessions::index');
$routes->get('account/mfa', 'AccountMfa::index');
$routes->post('account/mfa/setup', 'AccountMfa::setup', ['filter' => 'csrf']);
$routes->post('account/mfa/confirm', 'AccountMfa::confirm', ['filter' => 'csrf']);
$routes->post('account/mfa/disable', 'AccountMfa::disable', ['filter' => 'csrf']);
$routes->post('account/sessions/(:num)/revoke', 'AccountSessions::revoke/$1', ['filter' => 'csrf']);
$routes->post('account/sessions/revoke-others', 'AccountSessions::revokeOthers', ['filter' => 'csrf']);
$routes->post('account/sessions/revoke-all', 'AccountSessions::revokeAll', ['filter' => 'csrf']);
$routes->post('account/identities/(:segment)/connect', 'AccountIdentities::connect/$1', ['filter' => 'csrf']);
$routes->get('account/identities/(:segment)/callback', 'AccountIdentities::callback/$1');
$routes->post('account/identities/(:segment)/unlink', 'AccountIdentities::unlink/$1', ['filter' => 'csrf']);

// OIDC sign-in initiation is public; its callback must remain reachable by
// signed-out browsers and validates state, nonce, PKCE and provider claims.
$routes->post('auth/external/(:segment)', 'ExternalAuthentication::start/$1', ['filter' => 'csrf']);
$routes->get('auth/external/(:segment)/callback', 'ExternalAuthentication::callback/$1');

$routes->get('(:segment)', 'Home::index/$1');
