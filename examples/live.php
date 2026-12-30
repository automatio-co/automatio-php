<?php

/**
 * Calls the real API. It costs a few credits, and with a second argument it also runs one task.
 *
 *   php examples/live.php <file with a key for the data tools> [<file with a key for tasks>]
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Automatio\Client;

$client = new Client((string) file_get_contents($argv[1]));
echo 'Key works: ', isset($client->key()['key']) ? 'yes' : 'no', PHP_EOL;
echo 'Search: ', count($client->search('Packagist PHP package repository')), ' results', PHP_EOL;
echo 'Read: ', $client->readPage('https://example.com')['title'], PHP_EOL;
echo 'Screenshot: ', parse_url($client->screenshot('https://example.com')['screenshotUrl'], PHP_URL_HOST), PHP_EOL;

if (isset($argv[2])) {
    $task = (new Client((string) file_get_contents($argv[2])))->runTask('Open https://example.com and tell me the heading of the page. Answer with the heading only.', 300);
    echo 'Task: ', $task->status, ', ', trim((string) $task->result), PHP_EOL;
}
