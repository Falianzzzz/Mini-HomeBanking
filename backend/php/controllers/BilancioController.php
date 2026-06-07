<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class BilancioController {

    public function index(Request $request, Response $response, array $args) {
      $password = "ciccio";
        $mysqli = new mysqli("my_mariadb", "root", $password, "banking");
        $idA = (int)$args['idA'];

        $stmt = $mysqli->prepare("SELECT 
            COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END), 0) - 
            COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN amount ELSE 0 END), 0) as balance 
            FROM transactions WHERE account_id = ?");
        $stmt->bind_param("i", $idA);
        $stmt->execute();
        $balance = (float)$stmt->get_result()->fetch_assoc()['balance'];

        $mysqli->close();
        $response->getBody()->write(json_encode(['balance' => $balance]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function convertFiat(Request $request, Response $response, array $args) {
        $password = "ciccio";
        $mysqli = new mysqli("my_mariadb", "root", $password, "banking");
$idA = (int)$args['idA'];

$to = strtoupper(
    trim($request->getQueryParams()['to'] ?? '')
);

// Validazione parametro
if (!$to || strlen($to) !== 3) {

    $response->getBody()->write(json_encode([
        'error' => 'Parametro TO non valido'
    ]));

    return $response
        ->withStatus(400)
        ->withHeader('Content-Type', 'application/json');
}

/*
|--------------------------------------------------------------------------
| Calcolo saldo account in EUR
|--------------------------------------------------------------------------
*/
$stmt = $mysqli->prepare("
    SELECT 
        COALESCE(
            SUM(
                CASE
                    WHEN type = 'deposit'
                        THEN amount
                    ELSE -amount
                END
            ),
            0
        ) AS balance
    FROM transactions
    WHERE account_id = ?
");

$stmt->bind_param("i", $idA);

$stmt->execute();

$result = $stmt->get_result()->fetch_assoc();

$stmt->close();

$balance = (float)($result['balance'] ?? 0);

/*
|--------------------------------------------------------------------------
| Nessuna conversione richiesta
|--------------------------------------------------------------------------
*/
if ($to === 'EUR') {

    $response->getBody()->write(json_encode([
        'original_currency'  => 'EUR',
        'target_currency'    => 'EUR',
        'exchange_rate'      => 1,
        'original_balance'   => round($balance, 2),
        'converted_balance'  => round($balance, 2)
    ]));

    return $response
        ->withHeader('Content-Type', 'application/json');
}

/*
|--------------------------------------------------------------------------
| API Cambio Valuta
|--------------------------------------------------------------------------
*/
$url = "https://api.frankfurter.app/latest?from=EUR&to={$to}";

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT => 10
]);

$raw = curl_exec($ch);

/*
|--------------------------------------------------------------------------
| Errori CURL
|--------------------------------------------------------------------------
*/
if ($raw === false) {

    $error = curl_error($ch);

    curl_close($ch);

    $response->getBody()->write(json_encode([
        'error' => 'Errore CURL',
        'details' => $error
    ]));

    return $response
        ->withStatus(500)
        ->withHeader('Content-Type', 'application/json');
}

curl_close($ch);

/*
|--------------------------------------------------------------------------
| Decodifica JSON
|--------------------------------------------------------------------------
*/
$data = json_decode($raw, true);

/*
|--------------------------------------------------------------------------
| Verifica risposta API
|--------------------------------------------------------------------------
*/
if (
    !$data ||
    !isset($data['rates']) ||
    !isset($data['rates'][$to])
) {

    $response->getBody()->write(json_encode([
        'error' => 'Conversione non disponibile',
        'api_response' => $raw
    ]));

    return $response
        ->withStatus(400)
        ->withHeader('Content-Type', 'application/json');
}

/*
|--------------------------------------------------------------------------
| Conversione finale
|--------------------------------------------------------------------------
*/
$rate = (float)$data['rates'][$to];

$convertedBalance = round(
    $balance * $rate,
    2
);

/*
|--------------------------------------------------------------------------
| Risposta finale
|--------------------------------------------------------------------------
*/
$response->getBody()->write(json_encode([
    'original_currency' => 'EUR',
    'target_currency' => $to,
    'exchange_rate' => $rate,
    'original_balance' => round($balance, 2),
    'converted_balance' => $convertedBalance
]));

return $response
    ->withHeader('Content-Type', 'application/json');
    }

    public function convertCrypto(Request $request, Response $response, array $args) {
        $password = "ciccio";
        $mysqli = new mysqli("my_mariadb", "root", $password, "banking");
$idA = (int)$args['idA'];

$crypto = strtoupper(
    trim($request->getQueryParams()['to'] ?? '')
);

if (!$crypto) {

    $response->getBody()->write(json_encode([
        'error' => 'Crypto mancante'
    ]));

    return $response
        ->withStatus(400)
        ->withHeader('Content-Type', 'application/json');
}

/*
|--------------------------------------------------------------------------
| Recupero saldo
|--------------------------------------------------------------------------
*/
$stmt = $mysqli->prepare("
    SELECT 
        COALESCE(
            SUM(
                CASE
                    WHEN type = 'deposit'
                        THEN amount
                    ELSE -amount
                END
            ),
            0
        ) AS balance
    FROM transactions
    WHERE account_id = ?
");

$stmt->bind_param("i", $idA);

$stmt->execute();

$result = $stmt->get_result()->fetch_assoc();

$stmt->close();

$balance = (float)$result['balance'];

/*
|--------------------------------------------------------------------------
| Binance pair
|--------------------------------------------------------------------------
*/
$symbol = $crypto . "EUR";

/*
|--------------------------------------------------------------------------
| Binance API
|--------------------------------------------------------------------------
*/
$url = "https://api.binance.com/api/v3/ticker/price?symbol={$symbol}";

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false
]);

$raw = curl_exec($ch);

curl_close($ch);

$data = json_decode($raw, true);

/*
|--------------------------------------------------------------------------
| Verifica crypto
|--------------------------------------------------------------------------
*/
if (
    !$data ||
    !isset($data['price'])
) {

    $response->getBody()->write(json_encode([
        'error' => 'Crypto non trovata',
        'response' => $raw
    ]));

    return $response
        ->withStatus(400)
        ->withHeader('Content-Type', 'application/json');
}

/*
|--------------------------------------------------------------------------
| Conversione
|--------------------------------------------------------------------------
*/
$price = (float)$data['price'];

$cryptoAmount = round(
    $balance / $price,
    8
);

/*
|--------------------------------------------------------------------------
| Output
|--------------------------------------------------------------------------
*/
$response->getBody()->write(json_encode([
    'account_id' => $idA,
    'fiat_currency' => 'EUR',
    'crypto_currency' => $crypto,
    'fiat_balance' => round($balance, 2),
    'crypto_price_eur' => $price,
    'crypto_amount' => $cryptoAmount
]));

return $response
    ->withHeader('Content-Type', 'application/json');
    }
}