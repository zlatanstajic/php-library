<?php

$counter = $_GET['counter'] ?? null;

if (is_string($counter) && $counter !== '') {
    $requests = (int) file_get_contents($counter);
    file_put_contents($counter, (string) ($requests + 1));
}

header('Content-Type: image/png');
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
