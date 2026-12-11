<?php

/**
 * Subscription routes (recurring deliveries). Loaded from Routes.php.
 * Every route needs the api-access-key header. Customer routes need only that plus
 * the customer's userId (time-slots not even that);
 * staff routes (admin/...) also need a staff Bearer token from POST nutrition/auth/login.
 * Static paths (time-slots, preview, my, admin/...) come before (:segment).
 *
 * @var \CodeIgniter\Router\RouteCollection $routes
 */
$routes->group('subscriptions', ['namespace' => 'App\Controllers\Subscriptions'], function ($routes) {
    // Browsers send a preflight before PUT / PATCH / DELETE and Authorization headers.
    $routes->options('(:any)', 'Subscriptions::timeSlots');
    $routes->options('/', 'Subscriptions::timeSlots');

    // Staff
    $routes->get('admin/time-slots', 'Admin::timeSlots');
    $routes->post('admin/time-slots', 'Admin::createTimeSlot');
    $routes->patch('admin/time-slots/(:segment)', 'Admin::updateTimeSlot/$1');
    $routes->get('admin/holidays', 'Admin::holidays');
    $routes->post('admin/holidays', 'Admin::addHoliday');
    $routes->delete('admin/holidays/(:segment)', 'Admin::removeHoliday/$1');
    $routes->get('admin/deliveries', 'Admin::deliveries');
    $routes->post('admin/scheduler/run', 'Admin::runScheduler');

    // Store app (storeId + api-access-key, like the store order APIs)
    $routes->get('store/time-slots', 'Store::timeSlots');
    $routes->patch('store/time-slots/(:segment)', 'Store::setTimeSlot/$1');
    $routes->get('store/counts', 'Store::counts');
    $routes->get('store', 'Store::index');
    $routes->get('store/(:segment)', 'Store::show/$1');
    $routes->patch('store/(:segment)/accept', 'Store::accept/$1');
    $routes->patch('store/(:segment)/reject', 'Store::reject/$1');

    // Customers
    $routes->get('time-slots', 'Subscriptions::timeSlots'); // time slots + weekdays + plan sizes, for the subscribe screen
    $routes->get('tomorrow', 'Subscriptions::tomorrow');
    $routes->post('preview', 'Subscriptions::preview');
    $routes->get('my', 'Subscriptions::mine');
    $routes->post('/', 'Subscriptions::create');
    $routes->get('(:segment)', 'Subscriptions::show/$1');
    $routes->put('(:segment)', 'Subscriptions::update/$1');
    $routes->patch('(:segment)/pause', 'Subscriptions::pause/$1');
    $routes->patch('(:segment)/resume', 'Subscriptions::resume/$1');
    $routes->patch('(:segment)/cancel', 'Subscriptions::cancel/$1');
    $routes->post('(:segment)/skip', 'Subscriptions::skip/$1');
    $routes->post('(:segment)/unskip', 'Subscriptions::unskip/$1');
    $routes->post('(:segment)/payment/confirm', 'Subscriptions::confirmPayment/$1');
    $routes->get('(:segment)/calendar', 'Subscriptions::calendar/$1');
    $routes->get('(:segment)/deliveries', 'Subscriptions::deliveries/$1');
});
