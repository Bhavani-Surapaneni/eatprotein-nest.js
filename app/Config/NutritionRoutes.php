<?php

/**
 * Nutrition intelligence routes (ported from the NestJS nutrition service).
 * Loaded from Routes.php. Every route needs the api-access-key header;
 * admin, expert and diary routes also need `Authorization: Bearer <token>`
 * from POST nutrition/auth/login or nutrition/auth/firebase.
 *
 * @var \CodeIgniter\Router\RouteCollection $routes
 */
$routes->group('nutrition', ['namespace' => 'App\Controllers\Nutrition'], function ($routes) {
    // Browsers send a preflight before PUT / PATCH / DELETE and Authorization headers.
    $routes->options('(:any)', 'Account::me');

    $routes->post('auth/login', 'Account::login');
    $routes->post('auth/firebase', 'Account::firebase');
    $routes->get('auth/me', 'Account::me');

    // Apps (public)
    $routes->get('products', 'Products::batch');
    $routes->get('products/(:num)', 'Products::show/$1');
    $routes->get('products/(:num)/portion', 'Products::portion/$1');
    $routes->get('products/(:num)/recipes', 'RecipeIdeas::forProduct/$1');
    $routes->get('recipes/(:num)', 'RecipeIdeas::show/$1');
    $routes->get('foods', 'Products::foods');
    $routes->post('meals/calculate', 'Products::calculateMeal');
    $routes->post('targets', 'Products::targets');
    $routes->post('protein-calculator', 'Calculator::calculate');
    // One API (login only): calculate and save SELF or a family member (relation), and list everyone
    // with the day's protein intake. `result` is always an array.
    $routes->post('protein', 'ProteinPlan::save');
    $routes->get('protein', 'ProteinPlan::index');
    $routes->get('storefront/stores/(:num)/products', 'Shopfront::products/$1');
    $routes->get('storefront/stores/(:num)/products/(:num)', 'Shopfront::product/$1/$2');

    // Admin and nutrition experts
    $routes->put('products/(:num)', 'Products::save/$1');
    $routes->get('products/(:num)/score-history', 'Products::history/$1');
    $routes->post('score/preview', 'Products::preview');
    $routes->get('admin/worklist', 'Admin::worklist');
    $routes->get('admin/lookup/barcode/(:segment)', 'Admin::lookupBarcode/$1');
    $routes->post('admin/lookup', 'Admin::lookup');
    $routes->post('admin/estimate-from-ingredients', 'Admin::estimate');
    $routes->post('admin/ai-assess', 'Admin::aiAssess');
    $routes->post('admin/products/(:num)/auto-fill', 'Admin::autoFill/$1');
    $routes->get('admin/auto-fill/batch', 'Admin::batchProgress');
    $routes->post('admin/auto-fill/batch', 'Admin::startBatch');
    $routes->post('admin/auto-fill/batch/cancel', 'Admin::cancelBatch');
    $routes->get('admin/products/(:num)', 'Admin::product/$1');
    $routes->get('admin/products/(:num)/sources', 'Admin::sources/$1');
    $routes->delete('admin/products/(:num)/sources/(:num)', 'Admin::unlinkSource/$1/$2');
    $routes->get('admin/products/(:num)/shop-details', 'Admin::shopDetails/$1');
    $routes->put('admin/products/(:num)/shop-details', 'Admin::saveShopDetails/$1');
    $routes->get('admin/intelligence/summary', 'Admin::summary');
    $routes->post('admin/intelligence/rescore', 'Admin::rescore');
    $routes->get('admin/intelligence/compare', 'Admin::compare');
    $routes->get('admin/rules', 'Admin::rules');
    $routes->get('admin/data-quality', 'Admin::dataQuality');

    $routes->get('admin/reviews', 'Reviews::index');
    $routes->get('admin/reviews/(:num)', 'Reviews::history/$1');
    $routes->post('admin/reviews/(:num)/approve', 'Reviews::approve/$1');
    $routes->post('admin/reviews/(:num)/reject', 'Reviews::reject/$1');

    $routes->get('admin/combo-products', 'ComboPacks::products');
    $routes->post('admin/combos/preview', 'ComboPacks::preview');
    $routes->get('admin/combos/(:num)', 'ComboPacks::show/$1');
    $routes->put('admin/combos/(:num)', 'ComboPacks::save/$1');
    $routes->delete('admin/combos/(:num)', 'ComboPacks::remove/$1');

    $routes->get('admin/recipes', 'RecipeIdeas::index');
    $routes->post('admin/recipes', 'RecipeIdeas::create');
    $routes->patch('admin/recipes/(:num)', 'RecipeIdeas::update/$1');
    $routes->delete('admin/recipes/(:num)', 'RecipeIdeas::remove/$1');

    // Unified API for the signed-in user (profile, targets, ring, family, planner,
    // settings): one read, and every write as { action, data }. The routes below
    // stay until the apps have moved over.
    $routes->get('me', 'MyNutrition::index');
    $routes->post('me', 'MyNutrition::command');

    // A family member's photo from a signed link (no api-access-key: the link is the key).
    $routes->get('photo/(:num)', 'FamilyPhoto::show/$1');

    // The signed-in user's diary
    $routes->get('me/profile', 'Me::profile');
    $routes->put('me/profile', 'Me::saveProfile');
    $routes->get('me/targets', 'Me::targets');
    $routes->get('me/health-summary', 'Me::healthSummary');
    $routes->get('me/day', 'Me::day');
    $routes->get('me/trends', 'Me::trends');
    $routes->get('me/recommendations', 'Me::recommendations');
    $routes->post('me/logs', 'Me::log');
    $routes->post('me/logs/meal', 'Me::logMeal'); // all foods of one meal in one call
    $routes->patch('me/logs/(:segment)', 'Me::updateLog/$1');
    $routes->delete('me/logs/(:segment)', 'Me::removeLog/$1');

    // Food scanner (customer app): suggestions only, logged with POST me/logs (also by name + protein typed by hand)
    $routes->get('scan/search', 'Scanner::search');
    $routes->post('scan/photo', 'Scanner::photo');

    // Family Protein Planner (the signed-in user's family)
    $routes->get('me/family', 'Family::index');
    $routes->get('me/family/planner', 'Family::planner');
    $routes->get('me/family/progress', 'Family::progress'); // Today / This week / This month per member
    $routes->get('me/family/(:num)/logs', 'Family::memberLogs/$1');
    $routes->post('me/family', 'Family::add');
    $routes->put('me/family/goal', 'Family::goal');
    $routes->patch('me/family/(:num)', 'Family::edit/$1');
    $routes->delete('me/family/(:num)', 'Family::remove/$1');
    $routes->post('me/family/(:num)/photo', 'Family::uploadPhoto/$1');
    $routes->delete('me/family/(:num)/photo', 'Family::removePhoto/$1');

    // Recommended Protein Packs on the planner (admins)
    $routes->get('admin/family-packs', 'FamilyPackAdmin::index');
    $routes->put('admin/family-packs', 'FamilyPackAdmin::save');
});
