<?php

use PHP_Library\Core\Services\Web_Service;

function with_web_service_server(Closure $test): void
{
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:0', __DIR__.'/web-service-router.php'],
        [2 => ['pipe', 'w']],
        $pipes,
    );

    if (! is_resource($server)) {
        throw new RuntimeException('Could not start the HTTP fixture server.');
    }

    try {
        stream_set_timeout($pipes[2], 5);
        $deadline = microtime(true) + 5;
        $startup = '';

        // PHP can emit warnings before the server announces its address.
        while (microtime(true) < $deadline && ($line = fgets($pipes[2])) !== false) {
            if (preg_match('~Development Server \((http://127\.0\.0\.1:\d+)\) started~', $line, $matches)) {
                $test($matches[1]);

                return;
            }

            $startup .= $line;
        }

        throw new RuntimeException('The HTTP fixture server did not report its address: '.trim($startup));
    } finally {
        proc_terminate($server);
        fclose($pipes[2]);
        proc_close($server);
    }
}

it('starts clean with no url', function () {
    $service = new Web_Service;

    expect($service->has_errors())->toBeFalse();
});

it('refuses an empty url and records an error rather than throwing', function () {
    $service = new Web_Service;
    $service->set_url('');

    expect($service->has_errors())->toBeTrue()
        ->and($service->get_error())->toContain('Please set URL');
});

it('accepts a url without complaint', function () {
    $service = new Web_Service;
    $service->set_url('https://example.com');

    expect($service->has_errors())->toBeFalse();
});

it('returns false when no url has been set', function () {
    expect((new Web_Service)->response())->toBeFalse();
});

it('drives the cURL-unavailable branch through testing mode', function () {
    // is_function_available() reports FALSE under testing, then pops the error,
    // so the failure path is exercised without disabling the extension.
    $service = new Web_Service;
    $service->turn_on();

    $service->response();

    expect($service->has_errors())->toBeFalse();
});

it('returns the HTTP status and raw response body', function () {
    with_web_service_server(function (string $url) {
        expect(new Web_Service($url)->response(['user_agent' => 'fixture-agent']))->toBe([
            'status' => true,
            'code' => 200,
            'response' => '{"method":"GET","type":null,"agent":"fixture-agent","body":""}',
        ]);
    });
});

it('posts JSON and decodes the reply', function () {
    with_web_service_server(function (string $url) {
        expect(new Web_Service($url)->response(['data' => ['name' => 'example']]))->toBe([
            'status' => true,
            'code' => 200,
            'response' => [
                'method' => 'POST',
                'type' => 'application/json',
                'agent' => null,
                'body' => '{"name":"example"}',
            ],
        ]);
    });
});

it('includes response headers and omits the body when requested', function () {
    with_web_service_server(function (string $url) {
        $response = new Web_Service($url)->response(['header' => true, 'no_body' => true]);

        expect($response['code'])->toBe(200)
            ->and($response['response'])->toContain("X-Fixture: web-service\r\n")
            ->toEndWith("\r\n\r\n");
    });
});

it('reports a non-200 code as unavailable and keeps the body', function () {
    with_web_service_server(function (string $url) {
        expect(new Web_Service($url.'/missing')->response())->toBe([
            'status' => false,
            'code' => 404,
            'response' => 'missing',
        ]);
    });
});

it('reaches a live endpoint', function () {
    $response = new Web_Service('https://example.com')->response();

    expect($response['code'])->toBe(200)
        ->and($response['status'])->toBeTrue();
})->skip(! getenv('PHPLIB_NETWORK'), 'set PHPLIB_NETWORK=1 to run live HTTP tests');
