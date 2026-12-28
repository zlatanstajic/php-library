<?php

/**
 * Pest bootstrap
 */

/**
 * Create an empty, unique working directory for a test and return its path.
 *
 * Fixtures are always generated at run time - the library ships no binary
 * test data.
 */
function temp_dir(string $prefix = 'phplib'): string
{
    $path = sys_get_temp_dir().'/'.$prefix.'_'.bin2hex(random_bytes(6)).'/';

    mkdir($path, 0777, true);

    return $path;
}

/**
 * Recursively remove a directory created by temp_dir().
 */
function remove_dir(string $path): void
{
    if (! is_dir($path)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($path);
}

/**
 * A 1x1 transparent PNG, written to $path. Keeps image tests off the network.
 */
function write_png(string $path): string
{
    file_put_contents($path, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
    ));

    return $path;
}

/**
 * Run a local HTTP server that serves a 1x1 PNG and records each request.
 */
function with_image_server(Closure $test): void
{
    $dir = temp_dir('image-server');
    $counter = $dir.'requests.txt';
    file_put_contents($counter, '0');

    $socket = stream_socket_server('tcp://127.0.0.1:0', $error_code, $error_message);

    if (! is_resource($socket)) {
        remove_dir($dir);
        throw new RuntimeException('Could not reserve a local image fixture port: '.$error_message);
    }

    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    $server = proc_open(
        [PHP_BINARY, '-S', $address, __DIR__.'/Core/Files/image-router.php'],
        [2 => ['pipe', 'w']],
        $pipes,
    );

    if (! is_resource($server)) {
        remove_dir($dir);
        throw new RuntimeException('Could not start the image fixture server.');
    }

    try {
        stream_set_timeout($pipes[2], 5);
        $deadline = microtime(true) + 5;
        $startup = '';

        while (microtime(true) < $deadline && ($line = fgets($pipes[2])) !== false) {
            if (preg_match('~Development Server \((http://127\.0\.0\.1:\d+)\) started~', $line, $matches)) {
                $test($matches[1].'/image.png?counter='.rawurlencode($counter), $counter);

                return;
            }

            $startup .= $line;
        }

        throw new RuntimeException('The image fixture server did not report its address: '.trim($startup));
    } finally {
        proc_terminate($server);
        fclose($pipes[2]);
        proc_close($server);
        remove_dir($dir);
    }
}

/**
 * Return the number of requests received by the image fixture.
 */
function image_server_requests(string $counter): int
{
    return (int) file_get_contents($counter);
}
