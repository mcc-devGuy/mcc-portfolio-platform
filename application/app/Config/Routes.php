<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->match(['get', 'post'], 'register', 'Auth::register');
$routes->match(['get', 'post'], 'login', 'Auth::login');
$routes->post('logout', 'Auth::logout');
$routes->get('verify-email', 'Auth::verifyEmail');
$routes->match(['get', 'post'], 'forgot-password', 'Auth::forgotPassword');
$routes->match(['get', 'post'], 'reset-password', 'Auth::resetPassword');

$routes->get('(:segment)', 'Home::index/$1');
