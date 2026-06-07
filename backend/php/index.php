<?php
use Slim\Factory\AppFactory;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

require __DIR__ . '/vendor/autoload.php';

require __DIR__ . '/controllers/TransazioniController.php';
require __DIR__ . '/controllers/BilancioController.php';

$app = AppFactory::create();

$app->add(function (Request $request, RequestHandler $handler) {
    $response = $handler->handle($request);
    $origin = $request->getHeaderLine('Origin');
    $allowedOrigins = ['http://localhost:3000'];

    if (in_array($origin, $allowedOrigins, true)) {
        $response = $response->withHeader('Access-Control-Allow-Origin', $origin);
    } else {
        $response = $response->withHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    return $response
        ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Accept, Authorization')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->withHeader('Access-Control-Allow-Credentials', 'true');
});

$app->options('/{routes:.+}', function ($request, $response) {
    return $response;
});

$app->get('/accounts/{idA}/transactions', "TransazioniController:index");
$app->get('/accounts/{idA}/transactions/{idT}', "TransazioniController:show");
$app->post('/accounts/{idA}/deposits', "TransazioniController:register");
$app->post('/accounts/{idA}/withdrawals', "TransazioniController:withdrawls");
$app->put('/accounts/{idA}/transactions/{idT}', "TransazioniController:changeDescription");
$app->delete('/accounts/{idA}/transactions/{idT}', "TransazioniController:delete");

$app->get('/accounts/{idA}/balance', "BilancioController:index");

$app->get('/accounts/{idA}/balance/convert/fiat', "BilancioController:convertFiat");
$app->get('/accounts/{idA}/balance/convert/crypto', "BilancioController:convertCrypto");

$app->run();
