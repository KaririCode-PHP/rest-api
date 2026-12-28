<?php

declare(strict_types=1);

use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;

// kariricode/rest-api, written by kcli add rest-api and removed by kcli remove
// rest-api. RestProblemMiddleware answers the client errors of the package
// (400, 406, 409, 412, 413, 415, 422, 428) with their exact status and header
// fields; the HTTP pipeline runs it inside Problem Details. RestApiServiceProvider, which
// binds it, is booted from the composer.json of the package.
return static fn (EnvironmentResolver $environment): array => [
    'middleware' => [
        RestProblemMiddleware::class,
    ],
];
