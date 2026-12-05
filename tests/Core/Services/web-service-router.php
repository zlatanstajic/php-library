<?php

if ($_SERVER['REQUEST_URI'] === '/missing') {
    http_response_code(404);
    echo 'missing';

    return;
}

header('Content-Type: application/json');
header('X-Fixture: web-service');

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'body' => file_get_contents('php://input'),
]);
