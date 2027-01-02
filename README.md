# KaririCode RestApi

[![CI](https://github.com/KaririCode-PHP/rest-api/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/rest-api/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/rest-api)](https://packagist.org/packages/kariricode/rest-api)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

REST API conventions for PHP: negotiation, HAL and JSON:API, conditional requests, PATCH and problem details.

Around its own work, every REST handler repeats the same HTTP decisions: which
format the client accepts, whether it already holds this version, whether its
change would overwrite someone else's, how large a body to read, and which
status explains a mistake. This library makes each decision a part that your
handler calls. Use it for a public JSON API with entity tags and 304 answers, a
JSON:API or HAL backend, an endpoint that two editors may change at once, or a
large list that clients walk page by page.

It needs no framework and no running service: a handler is an ordinary PSR-15
handler, and Composer installs the PSR-7 messages and the hypermedia renderers.
Routing, storage, authentication and business rules stay yours.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Content negotiation](#content-negotiation)
- [Responses](#responses)
- [Request content](#request-content)
- [Patches](#patches)
- [Conditional requests](#conditional-requests)
- [Problem details](#problem-details)
- [Pages](#pages)
- [Page cursors](#page-cursors)
- [Discovery and deprecation](#discovery-and-deprecation)
- [Service provider](#service-provider)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Upgrading](#upgrading)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

The package gives you parts, not a base controller and not generated endpoints.
A handler reads the request with one part, does its work, and writes the answer
with another, so its code shows what it does
([ADR-001](docs/adr/ADR-001-the-conventions-as-parts-a-handler-calls.md)). A
mistake of the client is an exception that knows its status and header fields,
and one middleware turns it into problem details.

| You want to | Use | See |
|---|---|---|
| serve one resource as HAL, HAL-FORMS, JSON:API or plain JSON | the responder | [Responses](#responses) |
| answer 304 to a client that already holds the resource | entity tags and dates | [Responses](#responses) |
| stop a client from overwriting a change it has not read | preconditions | [Conditional requests](#conditional-requests) |
| accept a JSON body without trusting its size, type or depth | the body readers | [Request content](#request-content) |
| accept a partial update | JSON Merge Patch or JSON Patch | [Patches](#patches) |
| page a list, or walk a long one | page links or signed cursors | [Pages](#pages), [Page cursors](#page-cursors) |
| start a report and let the client follow it | a 202 with its monitor | [Responses](#responses) |
| retire a version of the API | the deprecation middleware | [Discovery and deprecation](#discovery-and-deprecation) |
| offer a format of your own, such as CSV | the negotiator alone | [Content negotiation](#content-negotiation) |

**Boundaries.** The parts read and write PSR-7 messages, so they fit any PSR-15
application. Your application routes the request, decides who may do what, checks
the values against its rules, and stores the result. The neighbouring packages
are [router](https://github.com/KaririCode-PHP/router) for the routes,
[validator](https://github.com/KaririCode-PHP/validator) for the values,
[query-filter](https://github.com/KaririCode-PHP/query-filter) for filters and
sorts, and [openapi](https://github.com/KaririCode-PHP/openapi) for the
description of the API.

## Features

**Answering**

- **Content negotiation.** The Accept header chooses among the types you offer,
  by the specificity and weight rules of RFC 9110. A header that does not parse
  is disregarded; nothing acceptable is 406. It works for any media type, not
  only the four built-in formats. [Content negotiation](#content-negotiation)
- **Four formats from one resource.** HAL is the default; HAL-FORMS adds the
  forms that tell a client how to send a change; JSON:API and plain JSON are
  chosen by the client. You may offer fewer. [Responses](#responses),
  [Forms](#forms)
- **Success statuses.** 200, 201 with its Location, 202 with a monitor and
  Retry-After, 204, and 304. [Responses](#responses)
- **Validators and cache policy.** Each representation carries a strong ETag and,
  when you give the date, Last-Modified. A policy says do not store, validate
  before each use, or fresh for some seconds, private when asked.
  [Responses](#responses)

**Reading**

- **JSON bodies.** An allow list of media types, UTF-8 only, a byte limit counted
  while reading and a depth limit. An integer beyond PHP's range stays a string.
  [Request content](#request-content)
- **JSON:API documents.** One resource or a list, read into resource objects
  under the same limits. [Request content](#request-content)
- **PATCH.** JSON Merge Patch for members to change or remove, JSON Patch for
  ordered operations with tests. A JSON Patch applies whole or not at all.
  [Patches](#patches)
- **Conditional requests.** If-Match, If-None-Match and the two date fields, in
  the order of RFC 9110. An option answers 428 to a PUT, PATCH or DELETE without
  a precondition. [Conditional requests](#conditional-requests)

**Collections**

- **Page links.** First, previous, next and last for pages by number and size,
  keeping the filters of the request. [Pages](#pages)
- **Page cursors.** Signed positions for a keyset walk over integer sort keys,
  each bound to a scope (collection, filter, sort, caller) and to a lifetime. A
  typed scope names the tenant, the principal and the grants, and a key ring lets
  keys rotate without breaking open walks. [Page cursors](#page-cursors)

**Around the handlers**

- **Problem details.** A middleware answers the client errors that the package
  throws with their exact status, header fields and code, as RFC 9457 JSON.
  [Problem details](#problem-details), [Errors](#errors)
- **API catalog.** A handler for `/.well-known/api-catalog` that lists the APIs
  of a host and their descriptions.
  [Discovery and deprecation](#discovery-and-deprecation)
- **Deprecation notices.** A middleware that writes Deprecation, Sunset and the
  link to your policy. [Discovery and deprecation](#discovery-and-deprecation)

| Integration | How |
|---|---|
| PSR-7, PSR-15, PSR-17 | requests, handlers, middleware and response factories; kariricode/http is the default implementation |
| kariricode/hateoas | the resources, collections, forms and links that a response renders |
| kariricode/query-filter | optional: reads the rest of the query beside a [page cursor](#page-cursors) |
| A KaririCode container | optional: a [service provider](#service-provider) shares one setup of the parts |
| `kcli` | optional: `kcli add rest-api` and `kcli make:resource`; see [Service provider](#service-provider) |

## Requirements

PHP ^8.4 with ext-json; `kariricode/http` ^6.0.1 or ^7.0 (PSR-7, PSR-15,
PSR-17; Composer installs 6.3.0 or later, the first that accepts Exception 3),
`kariricode/hateoas` ^3.2 (the representations, their forms and the
JSON:API reader), `kariricode/exception` ^3.0 (the family bases and the
registry of the REST block of codes) and `kariricode/contract` ^2.16 (the
service provider)
([ADR-004](docs/adr/ADR-004-dependencies-and-the-formats.md)).

## Installation

```bash
composer require kariricode/rest-api
```

## Usage

A handler returns an order as the client asks for it. The same `Resource`
is HAL by default, JSON:API for `application/vnd.api+json`, and the HAL
object for `application/json`; a client that sends back the ETag it holds
gets 304. Save this as a file beside `vendor/` and run it:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Responder;

$order = new Resource(['total' => 120.5, 'status' => 'paid'], [new Link('self', '/orders/7')], type: 'orders', id: '7');
$responder = new Responder();

$response = $responder->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'application/vnd.api+json']), $order);

echo $response->getStatusCode(), ' ', $response->getHeaderLine('Content-Type'), "\n";
// 200 application/vnd.api+json
assert($response->getHeaderLine('Content-Type') === 'application/vnd.api+json');
echo $response->getHeaderLine('Vary'), ' ', $response->getHeaderLine('ETag'), "\n";
// Accept "lyZPMmApTGV9hBVosRcZGtWvno8Larfx5MmkGoP4f5k"
echo $response->getBody(), "\n";
// {"jsonapi":{"version":"1.1"},"data":{"type":"orders","id":"7","attributes":{"total":120.5,"status":"paid"},"links":{"self":"/orders/7"}}}

$again = $responder->ok(new ServerRequest('GET', '/orders/7', [
    'Accept' => 'application/vnd.api+json',
    'If-None-Match' => $response->getHeaderLine('ETag'),
]), $order);

echo $again->getStatusCode(), ' ', $again->getHeaderLine('ETag'), "\n";
// 304 "lyZPMmApTGV9hBVosRcZGtWvno8Larfx5MmkGoP4f5k"
assert($again->getStatusCode() === 304);
```

## Content negotiation

`Negotiator` chooses among the media types the server offers, in its order
of preference. For each type, the most specific range of the Accept header
that matches it gives its weight, and a weight of 0 is not acceptable; the
highest weight wins, then the type a more specific range named, then the
one offered first:

```php
use KaririCode\RestApi\Core\Negotiator;
use KaririCode\RestApi\ValueObject\MediaType;

$negotiator = new Negotiator([
    new MediaType('application', 'hal+json'),
    new MediaType('application', 'json'),
    new MediaType('text', 'csv', ['header' => 'present']),
]);

echo $negotiator->negotiate('application/json;q=0.9, text/*;q=0.5')?->essence, "\n";
// application/json
echo $negotiator->negotiate('*/*;q=0.1, text/csv;header=present')?->essence, "\n";
// text/csv
var_dump($negotiator->negotiate('image/png'));
// NULL: nothing offered is acceptable, so the answer is 406
echo $negotiator->negotiate('text/html;level')?->essence, "\n";
// application/hal+json: a header out of the grammar is disregarded
```

An Accept field longer than 8 KiB, with more than 64 members, or with one
member out of the grammar is disregarded as a whole, as RFC 9110 §12.5.1
allows: the first offered type is sent. `MediaType::parse()` reads a
Content-Type field, and returns null for one out of the grammar.

## Responses

`Responder` negotiates among its formats (by default HAL, HAL-FORMS,
JSON:API and JSON, in that order), renders the resource or collection with
kariricode/hateoas, and writes `Content-Type`, `Vary: Accept`, a strong
`ETag` of the content and, when the handler gives the date of the last
change, `Last-Modified`:

```php
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\Exception\RequestRejectedException;

$order = new Resource(['total' => 120.5], [new Link('self', '/orders/7')], type: 'orders', id: '7');
$responder = new Responder([Format::Hal, Format::Json]);

$response = $responder->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'application/json']), $order, new DateTimeImmutable('2026-12-16 07:00:00-03:00'));
echo $response->getHeaderLine('Content-Type'), ' | ', $response->getHeaderLine('Last-Modified'), "\n";
// application/json | Wed, 16 Dec 2026 10:00:00 GMT

$created = $responder->created(new ServerRequest('POST', '/orders'), $order, '/orders/7');
echo $created->getStatusCode(), ' ', $created->getHeaderLine('Location'), "\n";
// 201 /orders/7

try {
    $responder->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'text/html']), $order);
} catch (RequestRejectedException $e) {
    echo $e->status->code(), ' ', $e->getMessage(), "\n";
    // 406 [REST_4500] The resource is available as "application/hal+json", "application/json"; the Accept header allows none of them.
}
```

For a GET or a HEAD, `ok()` evaluates the request's preconditions against
the ETag and the date it writes: a client that holds the representation
gets 304, and an If-Match that does not hold gets 412. A handler that
changes a resource checks the preconditions before the change, with
`Preconditions::assert()`.

A `CachePolicy` labels the response for caches, on the 200 and on the 304:
`noStore()`, `revalidate()` (stored, validated before each use) or
`fresh($seconds)`, each `private` when asked. Without one, a cache may
compute a freshness of its own from Last-Modified, so choose one. Work that
goes on after the response answers 202 with its status and the URI of its
monitor; a change with nothing to return answers 204:

```php
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\ValueObject\CachePolicy;

$responder = new Responder([Format::Hal, Format::Json]);
$order = new Resource(['total' => 120.5], [new Link('self', '/orders/7')], type: 'orders', id: '7');

$response = $responder->ok(new ServerRequest('GET', '/orders/7'), $order, cache: CachePolicy::fresh(60, private: true));
echo $response->getHeaderLine('Cache-Control'), "\n";
// private, max-age=60

$job = new Resource(['state' => 'running'], [new Link('self', '/jobs/9')]);
$accepted = $responder->accepted(new ServerRequest('POST', '/reports'), $job, '/jobs/9', retryAfter: 5);
echo $accepted->getStatusCode(), ' ', $accepted->getHeaderLine('Location'), ' ', $accepted->getHeaderLine('Retry-After'), "\n";
// 202 /jobs/9 5

echo $responder->noContent()->getStatusCode(), "\n";
// 204
```

### Forms

A resource tells the client how to send a change with a form: the method,
the content type and the fields, with their rules. A client that prefers
`application/prs.hal-forms+json` receives them as HAL-FORMS `_templates`;
a representation without forms is written as HAL, under
`application/hal+json`, since a HAL-FORMS document must have them
([ADR-012](docs/adr/ADR-012-hal-forms-and-json-api-request-documents.md)):

```php
use KaririCode\Hateoas\Core\Form\Property;
use KaririCode\Hateoas\Core\Form\Template;
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Responder;

$responder = new Responder();
$request = new ServerRequest('GET', '/orders/7', ['Accept' => 'application/prs.hal-forms+json']);
$order = (new Resource(['total' => 120.5, 'status' => 'open'], [new Link('self', '/orders/7')]))
    ->withTemplate('default', new Template('PATCH', [new Property('status', required: true)]));

$response = $responder->ok($request, $order);
echo $response->getHeaderLine('Content-Type'), "\n";
// application/prs.hal-forms+json
echo $response->getBody(), "\n";
// {"total":120.5,"status":"open","_links":{"self":{"href":"/orders/7"}},"_templates":{"default":{"method":"PATCH","properties":[{"name":"status","required":true}]}}}

echo $responder->ok($request, new Resource(['total' => 120.5], [new Link('self', '/orders/7')]))->getHeaderLine('Content-Type'), "\n";
// application/hal+json
```

## Request content

`JsonBody` reads the content of a request as a JSON object or array:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Exception\RequestRejectedException;

$body = new JsonBody(maxBytes: 65_536, maxDepth: 8);
$request = (new ServerRequest('POST', '/orders', ['Content-Type' => 'application/json; charset=UTF-8']))
    ->withBody(Stream::fromString('{"customer": 3, "lines": [{"sku": "A-1", "quantity": 2}], "ref": 12345678901234567890}'));

$order = $body->read($request);
var_dump($order['ref']);
// string(20) "12345678901234567890": beyond PHP's integers, read as a string

try {
    $body->read($request->withHeader('Content-Type', 'text/plain'));
} catch (RequestRejectedException $e) {
    echo $e->status->code(), ' Accept: ', $e->headers['Accept'], "\n";
    // 415 Accept: application/json
}
```

The media type must be one the reader is given (`application/json` by
default) or, unless `structuredSuffix: false`, any `application/*+json`,
such as `application/merge-patch+json`; its charset, when given, UTF-8. A
content coding is refused with 415 and `Accept-Encoding: identity`. A
declared Content-Length beyond `maxBytes` (1 MiB by default) is refused
before reading, and so is content that passes it while it is read, whatever
the header said (413). The content must parse, as an object or an array no
deeper than `maxDepth` (64 by default), the root counted (400).

JSON:API content (`application/vnd.api+json`) takes no media type
parameter but `ext` and `profile`, and no extension, since the package
applies none: anything else is 415 with `Accept: application/vnd.api+json`
(JSON:API 1.1). On the Accept side, a JSON:API profile the server does not
apply is ignored, and an extension makes the instance unacceptable.

`JsonApiBody` reads a JSON:API document into the resources it holds, as
kariricode/hateoas's `JsonApiReader` reads them: `resource()` the one
resource object of a POST or a PATCH, with its attributes as state and
its relationships as embedded resources, `resources()` a list:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\JsonApiBody;

$request = (new ServerRequest('POST', '/orders', ['Content-Type' => 'application/vnd.api+json']))
    ->withBody(Stream::fromString('{"data":{"type":"orders","attributes":{"total":120.5},"relationships":{"customer":{"data":{"type":"customers","id":"3"}}}}}'));

$order = (new JsonApiBody())->resource($request);
echo $order->type, ' ', $order->state['total'], "\n";
// orders 120.5
var_dump(array_keys($order->embedded));
// array(1) { [0]=> string(8) "customer" }: the relationship, as the resource it identifies
```

The media type must be `application/vnd.api+json`, with the parameters
above; the coding and the limits are those of `JsonBody` (415, 413, 400).
A document out of the rules of JSON:API, such as a resource object
without a type, is kariricode/hateoas's HA_4445, of the Protocol family,
which kariricode/http's `ProblemDetailsMiddleware` answers with 400. The
handler compares the resource object's type and, for a PATCH, its id with
the endpoint, and answers 409 when they differ, as JSON:API 1.1 asks.

## Patches

`PatchBody` reads the content of a PATCH, chooses the format by its
Content-Type, and applies it to the resource the handler holds, in the
shape json_decode gives with associative arrays:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\PatchBody;

$patch = new PatchBody();
$order = ['status' => 'open', 'lines' => [['sku' => 'A-1', 'quantity' => 2]], 'note' => 'gift'];

$merge = (new ServerRequest('PATCH', '/orders/7', ['Content-Type' => 'application/merge-patch+json']))
    ->withBody(Stream::fromString('{"status": "paid", "note": null}'));
$paid = $patch->apply($merge, $order);
// $paid === ['status' => 'paid', 'lines' => [['sku' => 'A-1', 'quantity' => 2]]]

$operations = (new ServerRequest('PATCH', '/orders/7', ['Content-Type' => 'application/json-patch+json']))
    ->withBody(Stream::fromString('[{"op": "test", "path": "/status", "value": "open"}, {"op": "add", "path": "/lines/-", "value": {"sku": "B-7", "quantity": 1}}]'));
$lines = $patch->apply($operations, $order)['lines'];
// $lines === [['sku' => 'A-1', 'quantity' => 2], ['sku' => 'B-7', 'quantity' => 1]]
```

A merge patch merges member by member, null removing one; `{}` changes
nothing, `[]` replaces. A JSON Patch is read whole against RFC 6902 before
any operation runs, then applied in order; when one fails, none applies.
The mistakes have the statuses of RFC 5789 §2.2: another format is 415 with
`Accept-Patch`; a malformed patch is 400 (4507); a location that does not
exist or a test that does not hold is 409 (4521); a result that is not an
object or array, and a JSON Patch that asks for more work than one request
may ([Limits](#limits)), is 422 (4508). The handler checks the rules of the
resource on the result before it stores it. `$patch->mediaTypes` is the list
for Accept-Patch, which kariricode/http's `RouterRequestHandler` writes on
the 204 of OPTIONS when it is given the list.

## Conditional requests

`Preconditions` evaluates the preconditions of a request against the
current entity tag and modification date of the resource, in the order RFC
9110 §13.2.2 sets. With `requireForUnsafe`, a PUT, PATCH or DELETE must
carry one:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\ValueObject\EntityTag;

$preconditions = new Preconditions(requireForUnsafe: true);
$current = new EntityTag('v7');

var_dump($preconditions->evaluate(new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v7"']), $current) === Outcome::Proceed);
// bool(true)

try {
    $preconditions->assert(new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v6"']), $current);
} catch (PreconditionFailedException $e) {
    echo $e->status->code(), "\n";
    // 412: the order changed since the client read it
}

try {
    $preconditions->assert(new ServerRequest('DELETE', '/orders/7'), $current);
} catch (RequestRejectedException $e) {
    echo $e->status->code(), "\n";
    // 428: the client must say which version it deletes
}
```

`EntityTag::ofContent()` gives the strong tag of some bytes, the SHA-256 of
them in base64url; a version number makes a tag too, as above. If-Match
compares strongly, If-None-Match weakly. Dates are read in the three
formats of RFC 9110 and compared to the second; one that does not parse is
ignored, as the RFC asks. A malformed If-Match or If-None-Match is refused
with 400 rather than guessed at, since a wrong reading could let a change
through.

## Problem details

`RestProblemMiddleware` answers the client errors of the package as RFC
9457 problem details, with their exact status and the header fields that
status needs, in the shape kariricode/http's `ProblemDetailsMiddleware`
writes. Pipe it inside that middleware, which answers every other failure:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

$createOrder = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $order = (new JsonBody())->read($request);

        throw new LogicException('not reached: the content is XML');
    }
};

$response = (new RestProblemMiddleware())->process(new ServerRequest('POST', '/orders', ['Content-Type' => 'application/xml']), $createOrder);

echo $response->getStatusCode(), ' ', $response->getHeaderLine('Content-Type'), "\n";
// 415 application/problem+json
echo $response->getBody(), "\n";
// {"type":"about:blank","title":"Unsupported Media Type","status":415,"detail":"The request content must be \"application/json\", in UTF-8.","code":"REST_4501"}
```

`detail` and `code` are what kariricode/exception's `Failure` gives the
exception: a 412 shows the text of the Conflict family, never its own.

## Pages

`RequestPageLinks` writes `self`, `first`, `prev`, `next` and `last` for a
page on the path of the request, keeping its query, such as the filters
kariricode/query-filter reads:

```php
use KaririCode\Hateoas\Core\Pagination\Page;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Integration\Http\RequestPageLinks;

$request = (new ServerRequest('GET', '/orders?filter[status]=paid&page[number]=2'))
    ->withQueryParams(['filter' => ['status' => 'paid'], 'page' => ['number' => '2']]);

foreach ((new RequestPageLinks())->links($request, new Page(number: 2, size: 20, total: 45)) as $link) {
    echo $link->rel, ' ', rawurldecode($link->href), "\n";
}
// self /orders?filter[status]=paid&page[number]=2&page[size]=20
// first /orders?filter[status]=paid&page[number]=1&page[size]=20
// prev /orders?filter[status]=paid&page[number]=1&page[size]=20
// next /orders?filter[status]=paid&page[number]=3&page[size]=20
// last /orders?filter[status]=paid&page[number]=3&page[size]=20
```

The links go into a kariricode/hateoas `ResourceCollection`, which
`Responder` writes like a resource.

## Page cursors

`Cursors` issues the cursors of a keyset walk (`page[after]` and
`page[before]` of the JSON:API "Cursor Pagination" profile) and reads them
back: each holds the sort keys of the row it falls on, sealed with
HMAC-SHA-256 under a key only the server holds, bound to a scope and
dated. `RequestCursor` reads the cursor of a request, gives the rest of
the query to the reader of the filter, the sort and `page[size]`, and
writes the hrefs of `next` and `prev`
([ADR-013](docs/adr/ADR-013-page-cursors.md)):

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Integration\Http\RequestCursor;

// In production the key is a secret of 32 bytes or more from configuration, the same on every server.
$cursors = new Cursors(key: random_bytes(32), lifetime: 900);
$scope = 'GET /orders filter[status]=paid sort=-created_at,id caller=7';
$now = new DateTimeImmutable('2026-12-18T12:00:00Z');

// The last row of the page had created_at 1734000000 and id 42.
$next = $cursors->issue(keys: [1734000000, 42], scope: $scope, now: $now);
$request = (new ServerRequest('GET', '/orders?filter[status]=paid&page[size]=20'))
    ->withQueryParams(['filter' => ['status' => 'paid'], 'page' => ['after' => $next, 'size' => '20']]);
$requestCursor = new RequestCursor($cursors);

$cursor = $requestCursor->read($request, scope: $scope, now: $now);
echo $cursor?->edge->parameter(), ' ', implode(',', $cursor?->keys ?? []), "\n";   // page[after] 1734000000,42
echo json_encode($requestCursor->query($request)), "\n";   // {"filter":{"status":"paid"},"page":{"size":"20"}}
echo rawurldecode($requestCursor->href($request, CursorEdge::Before, 'c')), "\n";   // /orders?filter[status]=paid&page[size]=20&page[before]=c
```

A cursor changed by the client, issued for another scope or past its
lifetime is an `InvalidCursorException`, REST_4509, which
`RestProblemMiddleware` answers with 400; both parameters together, a
range, are refused the same way. The scope names everything the walk
depends on (the collection, the filter, the sort and the caller), the
same when a cursor is issued and when it is read. With
kariricode/query-filter, the keys become its `SeekBoundary`, `page[after]`
its forward `SeekDirection` and `page[before]` its backward one, and
`query()` is what its `QueryParser` reads; after the page, the keys of the
last row go into `next` when its `SeekResult` has more, and those of the
first row into `prev`.

### Keep a walk with one tenant during key rotation

Authorize each request first. Derive the audience from the authenticated
session and the filter and sort from the effective query. Include the unique
tie-breaker. An empty filter means that no filter applies.

```php
use KaririCode\RestApi\Core\CursorKeyRing;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\ValueObject\CursorAudience;
use KaririCode\RestApi\ValueObject\CursorScope;

$audience = new CursorAudience(tenant: 'shop-1', principal: '7', authorization: 'grants-2');
$scope = new CursorScope(resource: 'orders', audience: $audience, filter: 'status=paid', sort: 'id');
$now = new DateTimeImmutable('2026-12-18T12:00:00Z');
// Demo keys only. Load the same provisioned keys on every replica.
$old = new Cursors(random_bytes(32), 900);
$token = $old->issue(keys: [42], scope: $scope, now: $now);
$ring = new CursorKeyRing(active: new Cursors(random_bytes(32), 900), retired: [$old]);
$cursor = $ring->read(cursor: $token, edge: CursorEdge::After, scope: $scope, now: $now);
echo $cursor->keys[0], "\n";   // 42
```

Pass the ring to `new RequestCursor($ring)` for HTTP. Existing string scopes
remain supported. A change to the effective scope ends the walk. Replace the
ring on every worker to revoke a key. See [scope encoding](docs/adr/ADR-014-cursor-scope.md)
and [rotation steps](docs/adr/ADR-015-cursor-key-rotation.md).

## Discovery and deprecation

`ApiCatalog` answers `/.well-known/api-catalog` (RFC 9727) with the APIs of
the host and the links that describe them; a client that knows only the
host finds the OpenAPI document of each one:

```php
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Integration\Http\ApiCatalog;

$catalog = new ApiCatalog('https://api.example.com/.well-known/api-catalog', [
    'https://api.example.com/v1' => [
        new Link('service-desc', 'https://api.example.com/v1/openapi.json', type: 'application/vnd.oai.openapi+json'),
        new Link('service-doc', 'https://api.example.com/docs', type: 'text/html'),
        new Link('status', 'https://api.example.com/v1/health'),
    ],
]);

$response = $catalog->handle(new ServerRequest('GET', ApiCatalog::PATH));
echo $response->getHeaderLine('Content-Type'), "\n";
// application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"
echo $response->getBody(), "\n";
// {"linkset":[{"anchor":"https://api.example.com/.well-known/api-catalog","item":[{"href":"https://api.example.com/v1"}]},
//  {"anchor":"https://api.example.com/v1","service-desc":[{"href":"https://api.example.com/v1/openapi.json","type":"application/vnd.oai.openapi+json"}],
//  "service-doc":[{"href":"https://api.example.com/docs","type":"text/html"}],"status":[{"href":"https://api.example.com/v1/health"}]}]}
```

Route it for GET and HEAD at `ApiCatalog::PATH`. It carries a Link to itself
with `rel="api-catalog"` and a strong ETag (304 for a client that holds
it); `$catalog->link` is that Link value, for the API's root resource and
other responses. Give the root resource a `service-desc` link to the same
description.

`DeprecationMiddleware` tells the clients of the routes it guards that they
are deprecated, and when they stop answering:

```php
use KaririCode\RestApi\Integration\Http\DeprecationMiddleware;

$deprecated = new DeprecationMiddleware(
    deprecatedAt: new DateTimeImmutable('2027-01-01 00:00:00 UTC'),
    sunsetAt: new DateTimeImmutable('2027-07-01 00:00:00 UTC'),
    policy: 'https://developer.example.com/deprecation',
);
// Deprecation: @1798761600
// Sunset: Thu, 01 Jul 2027 00:00:00 GMT
// Link: <https://developer.example.com/deprecation>; rel="deprecation"
```

A sunset before the deprecation is a setting out of range (4570).

## Service provider

`RestApiServiceProvider` binds one setup of the parts into a container of
kariricode/contract, so every handler asks for the same formats, limits and
rules:

```php
// illustrative: $container is the application's BindableContainer
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Provider\RestApiServiceProvider;

$container->register(new RestApiServiceProvider(
    jsonBody: new JsonBody(maxBytes: 65_536),
    preconditions: new Preconditions(requireForUnsafe: true),
));
```

It binds `Responder`, `JsonBody`, `Preconditions`, `RestProblemMiddleware`,
`PatchBody`, `JsonApiBody` and `RequestPageLinks` as instances. The cursors,
the API catalog and the deprecation middleware need a key, addresses or dates
of yours, so the application binds them itself. `composer.json` declares the
provider under `extra.kariricode.providers`, so kariricode/framework 6.1 boots
it with the defaults when the package is installed; an application that builds
it with its own parts, as above, passes that instance, which takes the place
of the declared class.

In an application that `kcli new` created, `kcli add rest-api` writes
`config/packages/rest-api.php`, which puts `RestProblemMiddleware` in the
HTTP pipeline, inside Problem Details. `kcli make:resource Book
--fields=title:string,price:int` then writes a resource on these parts:
`/books` lists with pages and adds, `/books/{id}` shows with an ETag,
updates with a merge patch or a JSON Patch and removes, and every body goes
through a flow that answers 422 with one entry per invalid field.

## Limits

- `Preconditions` compares the request with the tag you pass, before your write.
  Two requests can pass the check together, so make the write itself conditional
  in the store (`UPDATE … WHERE version = ?`) when that matters.
- `requireForUnsafe` asks for a precondition, not for If-Match: an
  If-None-Match with any tag that does not match, If-Match: `*`, or a valid
  If-Unmodified-Since when you pass no modification date, lets the change
  proceed. A POST is never asked for one.
- `Responder` writes the hash of the content it renders as the ETag. Two formats
  share a tag only when their content is the same, as that of HAL and JSON is;
  JSON:API has its own. It takes no tag of yours for a 200 or a 201. Compare
  If-Match with the tag of the same representation, or set the `ETag` of the
  response yourself when your tags are version numbers.
- `Responder::ok()` renders the representation to hash it, so a 304 costs
  the rendering; a handler that knows the version of a resource cheaply
  evaluates `Preconditions` with that tag first.
- The formats are those of kariricode/hateoas: HAL, HAL-FORMS, JSON:API
  and JSON; no JSON:API extension is applied. A client that asks only for
  HAL-FORMS, of a representation without forms, receives HAL.
- `JsonApiBody` does not compare a resource object with the route; the
  handler does, and answers 409. A document that breaks the rules of JSON:API
  is an exception of kariricode/hateoas, which `RestProblemMiddleware` lets
  through: keep `ProblemDetailsMiddleware` around it.
- A patched resource is held as PHP arrays: an object whose member names
  are 0 to n-1 in order reads as an array, and the empty array as an
  object.
- The operations of one JSON Patch may copy as many bytes, as JSON, as
  `maxBytes` allows the patch, and at least 1 MiB. A location, with the value
  that an operation puts there, has at most 512 levels. What the
  operations move and build again is limited too, at 100 times the copies. A
  patch beyond that is 422 (4508): the client splits it, or sends the value.
- `maxBytes` counts the bytes of the content, not the memory that PHP needs for
  the decoded value: up to about 90 times as much in `JsonBody` and
  `JsonApiBody`, and 180 times in `PatchBody` (PHP 8.4). With a `memory_limit`
  of 128 MB, set a lower `maxBytes`, such as 512 KiB, where a client may send
  JSON.
- Compressed request content is refused; a client sends it plain.
- `Responder` writes strong ETags only.
- Page links are offset pages, by number and size; cursor pages read
  `page[after]` or `page[before]`, never both, with integer keys and no
  snapshot. The sort keys in a cursor are signed, not encrypted: the client can
  read them. A cursor does not authorize anyone; check access on every page.
- `DeprecationMiddleware` marks the responses a handler returns, not a failure
  thrown past it.

The reasons are in [SPEC-001 §9](docs/spec/SPEC-001-rest-api.md#9-known-limits)
and in the decision records:
[ADR-003](docs/adr/ADR-003-preconditions-and-content-are-read-strictly.md) for
preconditions and entity tags,
[ADR-011](docs/adr/ADR-011-deprecation-and-the-api-catalog.md) for deprecation,
[ADR-013](docs/adr/ADR-013-page-cursors.md) for cursors.

## Architecture

| Path | Files | Role |
|---|---|---|
| `src/Core` | 12 | `Negotiator`, `Responder`, `JsonBody`, `JsonApiBody`, `PatchBody`, `Preconditions`, `Cursors`, `CursorKeyRing`, and `AcceptHeader`, `HttpDate`, `Content` and `JsonPatch` (`@internal`) |
| `src/ValueObject` | 8 | `MediaType`, `EntityTag`, `CachePolicy`, `Cursor`, `CursorAudience`, `CursorScope`, and `MediaRange` and `EntityTags` (`@internal`) |
| `src/Enum` | 4 | `Format`, `PatchFormat`, `Outcome`, `CursorEdge` |
| `src/Exception` | 16 | `RestCode`, the marker `RestException`, the interface `RequestRejectedException`, and thirteen final exceptions, one per code |
| `src/Integration/Http` | 5 | `RestProblemMiddleware`, `RequestPageLinks`, `RequestCursor`, `DeprecationMiddleware`, `ApiCatalog` |
| `src/Provider` | 1 | `RestApiServiceProvider` |
| `tests` | 26 | Unit, Conformance |

Details: [docs/README.md](docs/README.md). Quality gates and measured
results: [QD-V4110](docs/quality/QD-V4110-COMPLIANCE.md). Working on the
package: [CONTRIBUTING.md](CONTRIBUTING.md). Security policy:
[SECURITY.md](SECURITY.md).

## Ecosystem

```text
request ─▶ RestProblemMiddleware ─▶ handler ─┬─ JsonBody ─▶ array
  (kariricode/http PSR-7, PSR-15)            ├─ JsonApiBody ─▶ Resource · 400 / 413 / 415
                                             ├─ PatchBody(array) ─▶ array · 400 / 409 / 415 / 422
                                             ├─ Preconditions ─▶ 412 / 428
                                             └─ Responder(Resource) ─▶ 200 / 201 / 202 / 204 / 304 / 406
                                                  ├─ Negotiator(Accept) ─▶ Format
                                                  └─ kariricode/hateoas ─▶ HAL, HAL-FORMS, JSON:API, JSON
kariricode/exception ^3.0   family bases · Failure · REST 4500–4599
```

kariricode/http carries the messages and answers other failures with its
`ProblemDetailsMiddleware`; kariricode/hateoas holds the representations;
kariricode/router routes to the handlers, and kariricode/validator checks
the decoded content against the business rules.

## Errors

Codes come from block 4500–4599, which `CODE-BLOCKS.md` of
`kariricode/exception` registers for kariricode/rest-api under the prefix
REST. Each code has its own final class, built only by its named
constructors, one per rule
([ADR-006](docs/adr/ADR-006-one-class-per-failure.md)), on the
kariricode/exception base of its family. `$e->errorCode` is the `RestCode`
case and `getCode()` its integer; `$e->status` is the HTTP status that
answers it and `$e->headers` the fields it needs. Messages start with
`[REST_45xx]`, name the rule and the server's own values, and never repeat
what the client sent (Specification E-047). Every class implements
`RestException`; the interface `RequestRejectedException` (4500–4509)
keeps the name of the 1.x class, so a `catch` of it keeps working
([ADR-005](docs/adr/ADR-005-exceptions-and-the-rest-code-block.md)).

| Code | `RestCode` case | Exception | Interface | Family | Status | Named constructors |
|---|---|---|---|---|---|---|
| REST_4500 | `NotAcceptable` | `NotAcceptableException` | `RequestRejectedException` | Protocol | 406 | `noneAccepted()` |
| REST_4501 | `UnsupportedMediaType` | `UnsupportedMediaTypeException` | `RequestRejectedException` | Protocol | 415, with `Accept` (and `Accept-Patch` for a PATCH) | `notAccepted()`, `notAPatch()`, `jsonApiParameters()` |
| REST_4502 | `ContentTooLarge` | `ContentTooLargeException` | `RequestRejectedException` | Protocol | 413 | `aboveLimit()` |
| REST_4503 | `MalformedContent` | `MalformedContentException` | `RequestRejectedException` | Protocol | 400 | `incompleteBody()`, `notJson()`, `tooDeep()`, `notObjectOrArray()` |
| REST_4504 | `PreconditionRequired` | `PreconditionRequiredException` | `RequestRejectedException` | Protocol | 428 | `ifMatchMissing()` |
| REST_4505 | `UnsupportedContentCoding` | `UnsupportedContentCodingException` | `RequestRejectedException` | Protocol | 415, with `Accept-Encoding` | `encoded()` |
| REST_4506 | `MalformedPrecondition` | `MalformedPreconditionException` | `RequestRejectedException` | Protocol | 400 | `notEntityTags()` |
| REST_4507 | `MalformedPatch` | `MalformedPatchException` | `RequestRejectedException` | Protocol | 400 | `notOperations()`, `operationOutOfGrammar()`, `notAPointer()`, `moveIntoItsChildren()` |
| REST_4508 | `UnprocessablePatch` | `UnprocessablePatchException` | `RequestRejectedException` | Validation | 422 | `notAContainer()`, `beyondTheLimits()` |
| REST_4509 | `InvalidCursor` | `InvalidCursorException` | `RequestRejectedException` | Protocol | 400 | `notIssued()`, `ofAnotherScope()`, `expired()`, `rangeNotSupported()` |
| REST_4520 | `PreconditionFailed` | `PreconditionFailedException` | — | Conflict | 412 | `failed()` |
| REST_4521 | `PatchConflict` | `PatchConflictException` | — | Conflict | 409 | `locationMissing()`, `testFailed()` |
| REST_4570 | `InvalidSetting` | `RestConfigurationException` | — | Configuration | 500 | `entityTagOutOfGrammar()`, `mediaTypeOutOfGrammar()`, `mediaTypeParametersOutOfGrammar()`, `offeredNotMediaTypes()`, `formatsNotFormats()`, `jsonBodyLimits()`, `mediaTypesNotMediaTypes()`, `cacheSecondsOutOfRange()`, `retryAfterNegative()`, `patchFormatsNotPatchFormats()`, `patchBodyLimits()`, `sunsetBeforeDeprecation()`, `catalogNotLinks()`, `cursorSettings()`, `cursorKeys()`, `cursorAudience()`, `cursorScope()`, `cursorKeyRing()` |

```php
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Exception\RestCode;
use KaririCode\RestApi\Exception\RestConfigurationException;

try {
    new JsonBody(maxBytes: 0);
} catch (RestConfigurationException $e) {
    var_dump($e->errorCode === RestCode::InvalidSetting);   // bool(true)
    echo $e->getMessage(), "\n";   // [REST_4570] JsonBody has a maxBytes of 1 or more and a maxDepth from 1 to 512.
}
```

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | REST 4500–4599 |

The documents it follows, and their editions: RFC 9110 (HTTP Semantics),
RFC 9111 (caching), RFC 6585 (428), RFC 9457 (problem details), RFC 8259
(JSON), RFC 6839 (`+json`), RFC 5789 (PATCH), RFC 7396 (JSON Merge Patch),
RFC 6902 and RFC 6901 (JSON Patch, JSON Pointer), JSON:API 1.1 (`ext`,
`profile` and request documents), HAL-FORMS (working draft, September
2025), RFC 9745 and RFC 8594 (Deprecation, Sunset), and RFC 9727,
RFC 9264 and RFC 8631 (the API catalog) ([SPEC-001 §1](docs/spec/SPEC-001-rest-api.md#1-scope)). The
ASVS 5.0 requirements the package touches, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 40 `@api` types are covered: within 2.x, a release does not remove or
rename a type, a public method, a public property, a constant or an enum
case, and does not change a signature in a way that breaks a caller
(KaririCode Specification 4.11.0 §32.3). The promise also covers the codes of
`RestCode`, the statuses and header fields of each exception, and the
choices of the negotiation. There is one exception, for security: since 2.4.0
`PatchBody` answers 422 (4508) to a JSON Patch that asks for more work than the
[Limits](#limits) allow, which 2.3.1 applied. The same answer goes to one that
would write a value that JSON cannot hold, such as a NAN of the resource
([ADR-010](docs/adr/ADR-010-patch-documents.md)). Message texts are not part of
the promise;
`Core\AcceptHeader`, `Core\HttpDate`, `Core\Content`, `Core\JsonPatch`,
`ValueObject\MediaRange` and `ValueObject\EntityTags` are `@internal`.

## Upgrading

### From 1.x

2.0.0 gives each failure its own final class (ADR-006) and requires
kariricode/http ^6.0.1 and kariricode/hateoas ^3.0. The codes, the
statuses and the header fields keep their values.

| 1.x | 2.0 |
|---|---|
| `RequestRejectedException::notAcceptable()`, `unsupportedMediaType()` | `NotAcceptableException::noneAccepted()`, `UnsupportedMediaTypeException::notAccepted()` |
| `RequestRejectedException::contentTooLarge()`, `unsupportedContentCoding()` | `ContentTooLargeException::aboveLimit()`, `UnsupportedContentCodingException::encoded()` |
| `RequestRejectedException::malformedContent($rule)` | `MalformedContentException::notJson()`, `tooDeep($limit)`, `notObjectOrArray()` |
| `RequestRejectedException::malformedPrecondition()`, `preconditionRequired()` | `MalformedPreconditionException::notEntityTags()`, `PreconditionRequiredException::ifMatchMissing()` |
| `RestConfigurationException::invalidSetting($setting, $rule)` | `RestConfigurationException::entityTagOutOfGrammar()`, `mediaTypeOutOfGrammar()`, `mediaTypeParametersOutOfGrammar()`, `offeredNotMediaTypes()`, `formatsNotFormats()`, `jsonBodyLimits()`, `mediaTypesNotMediaTypes()` |
| `PreconditionFailedException::failed()` | unchanged |

- `RequestRejectedException` is an interface now: a `catch` of it keeps
  working, and so do `$e->status` and `$e->headers`.
- The media types in the messages of 4500 and 4501 are quoted.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`): `devkit.php` pins them, `devkit.lock` locks what they install,
and they run the configs committed at the root; `require-dev` is empty.
Install once the `kcode` release that [ci.yml](.github/workflows/ci.yml) pins
by version and SHA-256, then:

```bash
composer install    # the runtime, from composer.lock
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer security   # clean checkout and owner documents per CONTRIBUTING.md
composer check      # quality checks through mutation
composer coverage   # line coverage, 90% domain and 80% overall
composer sbom       # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind   # the rest-api-request lane against its baseline (Valgrind; ADR-007)
```

| Composer script | Runs | Checks |
|---|---|---|
| `cs-check`, `cs-fix` | `kcode cs:fix --check`, `kcode cs:fix` | PER Coding Style 3.0 |
| `phpstan` | `kcode run phpstan analyse` | PHPStan at level max, no baseline |
| `psalm` | `kcode run psalm` | Psalm at error level 1, no baseline |
| `complexity` | `kcode complexity` | the budgets of Spec §13 |
| `perf-audit` | `kcode perf:audit` | the loops of Spec §13.3 |
| `perf-cachegrind` | `kcode perf:cachegrind` | the instructions of the `rest-api-request` lane, within 1% of its baseline (§13.4) |
| `test`, `test-unit`, `test-conformance` | `kcode test` | every suite, or one |
| `mutation` | `kcode run infection` | MSI and covered MSI of at least 80%, over the unit suite |
| `check` | the scripts above, in CI order | every gate |
| `security` | `composer security-basic` and `kcode security:scan` | [six providers and rejection tests](CONTRIBUTING.md#security-and-assurance) |
| `sbom` | `kcode sbom` | a CycloneDX 1.5 SBOM |
| `assure` | `kcode assure` | the gates of `check` and the dependency audit, as one decision |

`kcode spec:check` checks `composer.json` and the root configs against the
Specification, `kcode docs:examples:run` runs the PHP examples of this
README, and `kcode docs:verify`, `docs:lint` and `docs:references` check the
documentation, its links and their anchors.

## Documentation

- [SPEC-001: kariricode/rest-api 2.x](docs/spec/SPEC-001-rest-api.md)
- [Architecture decision records](docs/adr) (15)
- [QD-V4110-COMPLIANCE: kariricode/rest-api 2.4.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/rest-api](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/rest-api](docs/quality/QD-V460-COMPLIANCE.md)
- [KaririCode\RestApi — Documentation](docs/README.md)

## Security

The package reads what a client controls in full: the Accept, If-Match and
date fields, the Content-Type, and the content. Each field is read by its
grammar within a size limit; content is counted as it is read and decoded
within a depth limit; a malformed precondition is refused rather than
guessed at; and messages never repeat what the client sent. Responses
carry a Content-Type that matches what they hold (ASVS 5.0 V4.1.1), and
JSON is built with `json_encode()`, never by hand (V1.2.3). See
[SECURITY.md](SECURITY.md) for the threat model.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/rest-api/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
