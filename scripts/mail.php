<?php

declare(strict_types=1);

/*
 * Prints the newest message Mailpit caught, links and all.
 *
 * `make mail` is the half of "I invited somebody" that nobody should have to think
 * about: the mail goes to the catcher, and this is the shortest path from there to the
 * link the invitation page lives behind. It talks to Mailpit's HTTP API from inside the
 * mailpit container, so nothing here depends on PHP being installed on the host.
 */

$api = getenv('MAILPIT_API') ?: 'http://127.0.0.1:8025';

$json = static function (string $url): array {
    $body = @file_get_contents($url);

    if ($body === false) {
        fwrite(STDERR, sprintf("mail: nothing answered at %s\n", $url));
        exit(1);
    }

    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
};

$list = $json($api.'/api/v1/messages?limit=1');

$messages = $list['messages'] ?? [];

if ($messages === []) {
    fwrite(STDERR, "mail: Mailpit has no messages yet\n");
    exit(1);
}

$message = $json($api.'/api/v1/message/'.$messages[0]['ID']);

printf("To:      %s\n", implode(', ', array_map(
    static fn (array $to): string => (string) $to['Address'],
    $message['To'] ?? [],
)));
printf("Subject: %s\n\n", (string) ($message['Subject'] ?? ''));
printf("%s\n", (string) ($message['Text'] ?? ''));
