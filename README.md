# Automatio for PHP

A small PHP client for the [Automatio](https://automatio.ai) agent. Give the agent a goal in plain words and read its answer, search the web, read a page as Markdown, or take a screenshot. No dependencies besides `ext-curl` and `ext-json`. PHP 7.4 or newer.

```bash
composer require automatio/automatio-php
```

Make an API key at [automatio.ai/integrations](https://automatio.ai/integrations?tab=api-keys). Tasks need a key with agent runs switched on. New accounts start with 1,000 free credits, without a card.

```php
use Automatio\Client;

$automatio = new Client(getenv('AUTOMATIO_API_KEY'));

// In a console command or a queue worker: start a task and wait for it, here at most ten minutes.
$task = $automatio->runTask('Which three heat pump makers led the German market in 2025? Name your sources.', 600);

echo $task->isCompleted() ? $task->result : "Status: {$task->status}";
```

## In a web request

A task takes from ten seconds to many minutes, so a page never waits for it. Start it, keep its id, and look again later:

```php
$key = Client::newIdempotencyKey();              // keep it with your record before the call
$task = $automatio->startTask($goal, $key);      // the same key again returns the same task
$id = $task->id;

$task = $automatio->getTask($id);                // every 3 to 5 seconds, or from a cron job
if ($task->hasEnded()) {
    echo Automatio\Markdown::toHtml((string) $task->result);   // escaped, safe to show
}
```

`status` is `running`, `completed`, `failed`, `cancelled` or `awaiting_input`. For the last one, `$task->question()` holds what the agent asks. There is no call that stops a task.

## Search, read, screenshot

```php
foreach ($automatio->search('open source heat pump controllers', ['country' => 'de']) as $result) {
    echo $result['title'], ' ', $result['url'], PHP_EOL;
}

echo $automatio->readPage('https://example.com')['content'];

echo $automatio->screenshot('https://example.com', ['fullPage' => true])['screenshotUrl'];
```

The link to a screenshot stops working at its `expiresAt`, so save the picture if you need it later.

## Errors

Every refused or failed call throws `Automatio\AutomatioException`. Its message is a sentence for the person who made the call, for example that the key has no credits left and what to do about it. `getStatus()` is the HTTP status, or 0 when no answer came back.

`$automatio->key()` tests a key and costs nothing.

## A research panel for your admin area

`Automatio\Desk` with `resources/desk.js` and `resources/desk.css` is a complete panel: research a question, write a draft, check a text, read a page. Your route checks the permission and the CSRF token and passes the posted fields on:

```php
$desk = new Automatio\Desk($automatio, $apiKey, (string) $userId, function (string $title, string $html, string $markdown): array {
    $page = createUnpublishedPage($title, $html);
    return ['url' => $page->editUrl(), 'message' => 'Saved as a draft.'];
});

header('Content-Type: application/json');
echo json_encode($desk->handle($_POST));
```

```html
<link rel="stylesheet" href="/vendor/automatio/desk.css">
<div data-automatio-desk data-url="/admin/automatio" data-draft="1" data-fields='{"_token":"..."}'></div>
<script src="/vendor/automatio/desk.js"></script>
```

The key stays on the server, and a person can read only the tasks they started. Our plugins for content systems use this panel.

## Your own HTTP client

Pass a callable as the second argument to send the requests yourself; `Client::__construct` describes it.

## Development

`composer test` runs the tests without a network, `composer stan` the static analysis. `php examples/live.php <key file>` calls the real API.

Calls spend credits of the key's owner; prices are in the [API documentation](https://automatio.ai/api-docs). Questions: support@automatio.ai.
