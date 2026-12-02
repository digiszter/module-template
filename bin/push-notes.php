<?php

// An outside middleware's side of the integration contract's HTTPS form, on synthetic data: it pushes notes of
// example_notes.note_feed to an installation and reads each note's outcome. A sender keeps a note until it is
// acknowledged (accepted or duplicate), sends a transient one again after its retry_after (a bounded number of times),
// drops a permanent one and reconciles an uncertain one. Run it against the installation's address and the bound
// instance's token (a file: never on the command line):
//
//   php bin/push-notes.php https://school.example.org default /run/secrets/example_notes_feed_token
//
// Without the module installed it is a plain PHP script: no Composer, no extension beyond the standard ones.
declare(strict_types=1);

[$self, $base, $instance, $tokenFile] = array_pad($argv, 4, '');
if ($base === '' || $instance === '' || $tokenFile === '' || !is_readable($tokenFile)) {
    fwrite(STDERR, "usage: php $self <base url> <instance> <token file>\n");
    exit(2);
}
$token = trim((string) file_get_contents($tokenFile));
$url = rtrim($base, '/').'/api/integration/v1/example_notes.note_feed/'.$instance;
$now = (new DateTimeImmutable('now'))->format(DATE_RFC3339);
$pending = [
    'demo-1' => ['id' => 'demo-1', 'occurred_at' => $now, 'data' => ['title' => 'Mintajegyzet a középső rendszerből', 'for_parents' => false]],
    'demo-2' => ['id' => 'demo-2', 'occurred_at' => $now, 'data' => ['title' => 'Mintajegyzet a szülőknek', 'for_parents' => true]],
];

for ($attempt = 1; $pending !== [] && $attempt <= 5; $attempt++) {
    $body = json_encode(['version' => '1.0', 'messages' => array_values($pending)], JSON_THROW_ON_ERROR);
    $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 15,
        'header' => "Content-Type: application/json\r\nX-Integration-Token: $token\r\n", 'content' => $body]]);
    $answer = @file_get_contents($url, false, $context);
    $status = (int) (preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m) === 1 ? $m[1] : 0);
    $retryAfter = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (stripos($header, 'Retry-After:') === 0) {
            $retryAfter = (int) trim(substr($header, 12));
        }
    }
    if ($status !== 200) {
        // the whole request was refused: 429 and 503 are passing, the rest is the sender's or the binding's fault
        echo "request $attempt: HTTP $status ".trim((string) $answer)."\n";
        if (!in_array($status, [429, 503], true) && $status !== 0) {
            exit(1);
        }
        sleep(min(60, max($retryAfter, 2 ** $attempt)));
        continue;
    }
    $wait = 0;
    foreach (json_decode((string) $answer, true)['results'] ?? [] as $result) {
        $id = (string) ($result['id'] ?? '');
        echo "$id: {$result['outcome']}".(isset($result['reason']) ? " ({$result['reason']})" : '')."\n";
        if ($result['outcome'] !== 'transient') {
            // acknowledged, refused for good, or uncertain (reconciled by hand): no blind resend
            unset($pending[$id]);
        } else {
            $wait = max($wait, (int) ($result['retry_after'] ?? 0));
        }
    }
    if ($pending !== []) {
        sleep(min(60, max($wait, 2 ** $attempt)));
    }
}
exit($pending === [] ? 0 : 1);
