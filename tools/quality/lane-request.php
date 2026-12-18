<?php

declare(strict_types=1);

/*
 * Instruction lane rest-api-request (KaririCode Specification 4.8.1
 * §13.4, ADR-007): the work the package adds to the requests of a REST
 * handler. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass serves 100 requests, built
 * before the passes: half read an order (content negotiation of an Accept
 * header with three media types, HAL rendering of a resource with three
 * links, the ETag, and one in five revalidated with If-None-Match to a
 * 304), half update one (a JSON body read within its limits and an
 * If-Match checked against the current entity tag).
 */

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\ValueObject\EntityTag;

require __DIR__ . '/../../vendor/autoload.php';

const LANE_REQUESTS = 100;

$responder = new Responder();
$jsonBody = new JsonBody();
$preconditions = new Preconditions(requireForUnsafe: true);
$streams = new HttpFactory();
$order = new Resource(
    ['total' => 120.5, 'status' => 'paid', 'items' => [['sku' => 'A-1', 'quantity' => 2], ['sku' => 'B-7', 'quantity' => 1]]],
    [new Link('self', '/orders/7'), new Link('customer', '/customers/42'), new Link('payment', '/orders/7/payment')],
    type: 'orders',
    id: '7',
);
$first = $responder->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'application/hal+json']), $order);
$etag = $first->getHeaderLine('ETag');
$current = new EntityTag('v7');
$requests = [];

for ($request = 0; $request < LANE_REQUESTS; ++$request) {
    $requests[] = $request % 2 === 0
        ? new ServerRequest('GET', '/orders/7', ['Accept' => 'application/vnd.api+json;q=0.5, application/hal+json, */*;q=0.1'] + ($request % 10 === 0 ? ['If-None-Match' => $etag] : []))
        : (new ServerRequest('PUT', '/orders/7', ['Content-Type' => 'application/json', 'If-Match' => '"v7"']))
            ->withBody($streams->createStream('{"status":"refunded","reason":"customer asked","amount":' . (120 + $request) . '}'));
}

$passes = max(1, (int) ($argv[1] ?? 1));
$bytes = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $bytes = 0;

    foreach ($requests as $request) {
        if ($request->getMethod() === 'GET') {
            $bytes += strlen((string) $responder->ok($request, $order)->getBody());

            continue;
        }

        $preconditions->assert($request, $current);
        $bytes += count($jsonBody->read($request));
    }
}

// 40 bodies of HAL (10 of the 50 reads revalidate to an empty 304), and 50 bodies of 3 fields.
if ($bytes !== 40 * strlen((string) $first->getBody()) + 50 * 3) {
    fwrite(STDERR, "rest-api-request: a lane total is off\n");
    exit(1);
}
