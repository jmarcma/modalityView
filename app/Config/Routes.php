<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');
$routes->get('/consultar-wl', 'Home::consultarWL');
$routes->post('/consultar-wl', 'Home::consultarWL');
$routes->get('/consultar-wl/test', 'Home::consultarWLTest'); // TEST amb dades mock
$routes->get('/modalitats', 'Home::modalitats');
$routes->post('/modalitats/save', 'Home::saveModalitat');
$routes->get('/evolutius', 'Home::evolutius');
$routes->post('/evolutius/upload-pdf', 'Home::uploadPDF');

// Rutes Muse ECG
$routes->get('/muse-ecg', 'MuseECGController::index');
$routes->get('/muse-ecg/create', 'MuseECGController::create');
$routes->post('/muse-ecg/store', 'MuseECGController::store');
$routes->get('/muse-ecg/view/(:num)', 'MuseECGController::view/$1');
$routes->get('/muse-ecg/edit/(:num)', 'MuseECGController::edit/$1');
$routes->post('/muse-ecg/update/(:num)', 'MuseECGController::update/$1');
$routes->get('/muse-ecg/export', 'MuseECGController::export');
$routes->get('/muse-ecg/api', 'MuseECGController::api');

// Rutes Anonimitzador
$routes->get('/anonymize', 'AnonymizeController::index');
$routes->get('/anonymize/browse', 'AnonymizeController::browseDirectory');
$routes->post('/anonymize/process', 'AnonymizeController::anonymizeStudy');
$routes->get('/anonymize/download', 'AnonymizeController::download');
$routes->get('/anonymize/logs', 'AnonymizeController::logs');
$routes->get('/anonymize/getLogs', 'AnonymizeController::getLogs');

// API endpoints
$routes->get('/api/search-machines', 'Home::searchMachines');
$routes->get('/api/get-aets-by-machine', 'Home::getAETsByMachine');
$routes->get('/api/get-all-aets', 'Home::getAllAETs');
$routes->get('/api/get-machine-description', 'Home::getMachineDescription');
$routes->get('/api/get-machines-by-aet', 'Home::getMachinesByAET');
