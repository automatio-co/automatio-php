<?php

declare(strict_types=1);

namespace Automatio\Tests;

use Automatio\Client;
use Automatio\Desk;
use PHPUnit\Framework\TestCase;

final class DeskTest extends TestCase
{
    private const INTENT = '0123456789abcdef0123456789abcdef';

    public function testAsksLooksAndSavesADraft(): void
    {
        $done = [200, ['jobId' => 'job-1', 'status' => 'completed', 'result' => "# Heat pumps\n\nText with a [source](https://a.example)."]];
        $api = new FakeApi(
            [202, ['jobId' => 'job-1', 'status' => 'running']],
            [200, ['jobId' => 'job-1', 'status' => 'running']],
            $done,
            $done
        );
        $saved = [];
        $desk = new Desk(new Client('k', $api), 'k', '7', static function (string $title, string $html, string $markdown) use (&$saved): array {
            $saved = [$title, $html, $markdown];
            return ['url' => '/edit/1'];
        });

        $asked = $desk->handle(['do' => 'ask', 'kind' => 'draft', 'text' => 'Heat pumps', 'intent' => self::INTENT]);
        self::assertTrue($asked['ok']);
        self::assertStringContainsString('Heat pumps', $api->calls[0]['body']['goal']);
        self::assertSame('running', $desk->handle(['do' => 'look', 'ref' => $asked['ref']])['status']);

        $seen = $desk->handle(['do' => 'look', 'ref' => $asked['ref']]);
        self::assertSame('Heat pumps', $seen['title']);
        self::assertStringContainsString('<h2>Heat pumps</h2>', $seen['html']);

        $draft = $desk->handle(['do' => 'draft', 'ref' => $asked['ref'], 'html' => '<script>1</script>']);
        self::assertSame('/edit/1', $draft['url']);
        self::assertSame('Heat pumps', $saved[0]);
        self::assertStringNotContainsString('Heat pumps', $saved[1]);
        self::assertStringNotContainsString('script', $saved[1]);
    }

    /** A task once began its answer with "I have everything confirmed. Here is the product description". */
    public function testARemarkBeforeTheDraftIsNotAPartOfIt(): void
    {
        $remark = "I have everything confirmed. Here is the article.\n\n";
        $article = "# Heat pumps\n\nText with a [source](https://a.example).";
        foreach ([
            $remark . "=== TEXT ===\n" . $article,
            $remark . "**=== TEXT ===**\r\n\n" . $article . "\n",
            "=== TEXT ===\n" . $article,
            $article,
            $article . "\n\n=== TEXT ===\n",
        ] as $result) {
            $done = [200, ['jobId' => 'job-1', 'status' => 'completed', 'result' => $result]];
            $saved = [];
            $desk = new Desk(new Client('k', new FakeApi([202, ['jobId' => 'job-1', 'status' => 'running']], $done, $done)), 'k', '7', static function (string $title, string $html, string $markdown) use (&$saved): array {
                $saved = [$title, $html, $markdown];
                return [];
            });
            $ref = $desk->handle(['do' => 'ask', 'kind' => 'draft', 'text' => 'Heat pumps', 'intent' => self::INTENT])['ref'];
            $seen = $desk->handle(['do' => 'look', 'ref' => $ref]);
            self::assertSame('Heat pumps', $seen['title']);
            self::assertSame($article, $seen['markdown']);
            $desk->handle(['do' => 'draft', 'ref' => $ref]);
            self::assertSame(['Heat pumps', "<p>Text with a <a href=\"https://a.example\" target=\"_blank\" rel=\"noopener noreferrer nofollow\">source</a>.</p>", 'Text with a [source](https://a.example).'], $saved);
        }
        self::assertStringContainsString("holds only === TEXT ===", Desk::goal('draft', 'Heat pumps'));
    }

    public function testWithoutTheLineTheWholeAnswerStays(): void
    {
        $result = "Heat pumps\n===\n\nThe text === TEXT === goes on.";
        $desk = new Desk(new Client('k', new FakeApi([202, ['jobId' => 'j']], [200, ['status' => 'completed', 'result' => $result]])), 'k', '7');
        $ref = $desk->handle(['do' => 'ask', 'kind' => 'draft', 'text' => 'x', 'intent' => self::INTENT])['ref'];
        self::assertSame($result, $desk->handle(['do' => 'look', 'ref' => $ref])['markdown']);
    }

    public function testTheSameIntentIsTheSameTaskAndAnotherPersonHasTheirOwn(): void
    {
        $started = [202, ['jobId' => 'job-1', 'status' => 'running']];
        $api = new FakeApi($started, $started, $started);
        $client = new Client('k', $api);
        $ask = ['do' => 'ask', 'kind' => 'research', 'text' => 'x', 'intent' => self::INTENT];
        (new Desk($client, 'k', '7'))->handle($ask);
        (new Desk($client, 'k', '7'))->handle($ask);
        (new Desk($client, 'k', '8'))->handle($ask);
        self::assertSame($api->calls[0]['body']['idempotencyKey'], $api->calls[1]['body']['idempotencyKey']);
        self::assertNotSame($api->calls[0]['body']['idempotencyKey'], $api->calls[2]['body']['idempotencyKey']);
    }

    public function testATaskOfAnotherPersonIsRefusedWithoutACall(): void
    {
        $api = new FakeApi([202, ['jobId' => 'job-1', 'status' => 'running']]);
        $client = new Client('k', $api);
        $ref = (new Desk($client, 'k', '7'))->handle(['do' => 'ask', 'text' => 'x', 'intent' => self::INTENT])['ref'];
        foreach ([$ref, 'job-1', 'job-1.', '.', ''] as $value) {
            $answer = (new Desk($client, 'k', '8'))->handle(['do' => 'look', 'ref' => $value]);
            self::assertFalse($answer['ok']);
            self::assertFalse($answer['again']);
        }
        self::assertCount(1, $api->calls);
    }

    public function testRefusesBadInputWithoutACall(): void
    {
        $api = new FakeApi();
        $desk = new Desk(new Client('k', $api), 'k', '7');
        foreach ([
            [],
            ['do' => 'ask', 'text' => ' ', 'intent' => self::INTENT],
            ['do' => 'ask', 'text' => 'x', 'intent' => 'short'],
            ['do' => 'ask', 'text' => ['x'], 'intent' => self::INTENT],
            ['do' => 'ask', 'text' => str_repeat('x', Desk::MAX_TEXT + 1), 'intent' => self::INTENT],
            ['do' => 'read', 'text' => 'file:///etc/passwd'],
            ['do' => 'draft', 'ref' => 'x.y'],
        ] as $input) {
            self::assertFalse($desk->handle($input)['ok']);
        }
        self::assertSame([], $api->calls);
    }

    public function testALostConnectionMayBeRepeatedAndARefusalNot(): void
    {
        $desk = new Desk(new Client('k', new FakeApi(null, [401, ['error' => 'Unknown key']])), 'k', '7');
        $ask = ['do' => 'ask', 'text' => 'x', 'intent' => self::INTENT];
        self::assertTrue($desk->handle($ask)['again']);
        $refused = $desk->handle($ask);
        self::assertFalse($refused['again']);
        self::assertSame('Unknown key.', $refused['message']);
    }

    public function testSaysWhyThereIsNoAnswer(): void
    {
        foreach ([
            [['status' => 'failed', 'result' => null], 'did not finish'],
            [['status' => 'cancelled'], 'stopped'],
            [['status' => 'awaiting_input', 'awaitingInput' => ['input' => ['question' => 'Which city?']]], 'Which city?'],
            [['status' => 'completed', 'resultWithheld' => 'google_data'], 'Read it in Automatio'],
        ] as [$task, $words]) {
            $desk = new Desk(new Client('k', new FakeApi([202, ['jobId' => 'j']], [200, $task])), 'k', '7');
            $ref = $desk->handle(['do' => 'ask', 'text' => 'x', 'intent' => self::INTENT])['ref'];
            self::assertStringContainsString($words, $desk->handle(['do' => 'look', 'ref' => $ref])['message']);
        }
    }
}
