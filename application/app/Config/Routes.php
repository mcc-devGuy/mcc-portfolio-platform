<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->match(['get', 'post'], 'register', 'Auth::register', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'login', 'Auth::login', ['filter' => 'csrf']);
$routes->post('logout', 'Auth::logout', ['filter' => 'csrf']);
$routes->get('verify-email', 'Auth::verifyEmail');
$routes->match(['get', 'post'], 'forgot-password', 'Auth::forgotPassword', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'reset-password', 'Auth::resetPassword', ['filter' => 'csrf']);

$routes->get('(:segment)', 'Home::index/$1');
