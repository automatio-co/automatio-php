<?php

declare(strict_types=1);

namespace Automatio\Tests;

use Automatio\AutomatioException;
use Automatio\Client;
use Automatio\Task;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testStartsATaskWithTheKeyAndTheIdempotencyKey(): void
    {
        $api = new FakeApi([202, ['jobId' => 'job-1', 'status' => 'running']]);
        $task = (new Client(" test-key\n", $api, 'demo/1.0'))->startTask('Find it', 'once', ['conversationId' => 'c-1', 'model' => '']);

        self::assertSame('job-1', $task->id);
        self::assertFalse($task->hasEnded());
        self::assertSame('POST', $api->calls[0]['method']);
        self::assertSame('https://automatio.ai/api/v1/agent', $api->calls[0]['url']);
        self::assertSame('Bearer test-key', $api->calls[0]['headers']['Authorization']);
        self::assertStringContainsString('demo/1.0', $api->calls[0]['headers']['User-Agent']);
        self::assertSame(['goal' => 'Find it', 'idempotencyKey' => 'once', 'conversationId' => 'c-1'], $api->calls[0]['body']);
    }

    public function testRunTaskRepeatsALostStartWithTheSameKey(): void
    {
        $api = new FakeApi(
            null,
            [202, ['jobId' => 'job-1', 'status' => 'running']],
            [200, ['jobId' => 'job-1', 'status' => 'completed', 'result' => 'Done', 'creditsSpent' => 12.5]]
        );
        $task = (new Client('k', $api))->runTask('Find it', 10);

        self::assertTrue($task->isCompleted());
        self::assertSame('Done', $task->result);
        self::assertSame(12.5, $task->creditsSpent);
        self::assertSame($api->calls[0]['body']['idempotencyKey'], $api->calls[1]['body']['idempotencyKey']);
    }

    public function testRunTaskDoesNotRepeatARefusal(): void
    {
        $api = new FakeApi([402, ['error' => 'No credits left', 'code' => 'no_credits', 'remedy' => ['action' => 'Add credits.']]]);
        try {
            (new Client('k', $api))->runTask('Find it');
            self::fail('No exception');
        } catch (AutomatioException $e) {
            self::assertSame(402, $e->getStatus());
            self::assertSame('no_credits', $e->getReason());
            self::assertSame('No credits left. Add credits.', $e->getMessage());
            self::assertTrue($e->wasRefused());
        }
        self::assertCount(1, $api->calls);
    }

    public function testATaskIdCannotLeaveItsPath(): void
    {
        $api = new FakeApi([200, ['status' => 'completed']]);
        $task = (new Client('k', $api))->getTask('../me?x=1');
        self::assertSame('https://automatio.ai/api/v1/agent/..%2Fme%3Fx%3D1', $api->calls[0]['url']);
        self::assertTrue($task->hasEnded());
    }

    public function testDataTools(): void
    {
        $api = new FakeApi(
            [200, ['success' => true, 'data' => ['results' => [['title' => 'A', 'url' => 'https://a.example']]]]],
            [200, ['success' => true, 'data' => ['url' => 'https://a.example', 'title' => 'A', 'content' => '# A']]],
            [200, ['success' => true, 'data' => ['screenshotUrl' => 'https://pictures.example/a.png']]]
        );
        $client = new Client('k', $api);
        self::assertSame('A', $client->search('a', ['country' => 'de'])[0]['title']);
        self::assertSame('# A', $client->readPage('https://a.example')['content']);
        self::assertSame('https://pictures.example/a.png', $client->screenshot('https://a.example', ['fullPage' => true])['screenshotUrl']);
        self::assertSame(['query' => 'a', 'country' => 'de'], $api->calls[0]['body']);
        self::assertSame(['url' => 'https://a.example', 'fullPage' => true], $api->calls[2]['body']);
    }

    public function testWithoutAKeyNothingIsSent(): void
    {
        $api = new FakeApi();
        try {
            (new Client('  ', $api))->key();
            self::fail('No exception');
        } catch (AutomatioException $e) {
            self::assertSame(401, $e->getStatus());
        }
        self::assertSame([], $api->calls);
    }

    public function testAnAnswerThatIsNotJsonIsAnError(): void
    {
        $this->expectException(AutomatioException::class);
        $this->expectExceptionMessage('code 502');
        (new Client('k', new FakeApi([502, '<html>Bad gateway</html>'])))->key();
    }

    public function testTheQuestionOfATaskThatWaits(): void
    {
        $task = new Task(['jobId' => 'j', 'status' => 'awaiting_input', 'awaitingInput' => ['input' => ['question' => 'Which city?']]]);
        self::assertTrue($task->hasEnded());
        self::assertSame('Which city?', $task->question());
        self::assertNull((new Task(['status' => 'running']))->question());
    }
}
