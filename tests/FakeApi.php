<?php

declare(strict_types=1);

namespace Automatio\Tests;

use Automatio\AutomatioException;

/** Answers in place of the network and keeps what was sent. */
final class FakeApi
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: mixed}> */
    public $calls = [];

    /** @var list<array{0: int, 1: mixed}|null> */
    private $answers;

    /** @param array{0: int, 1: mixed}|null ...$answers null is a broken connection */
    public function __construct(?array ...$answers)
    {
        $this->answers = array_values($answers);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{0: int, 1: string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body === null ? null : json_decode($body, true)];
        $answer = array_shift($this->answers);
        if ($answer === null) {
            throw new AutomatioException('Automatio could not be reached: test.');
        }
        return [$answer[0], is_string($answer[1]) ? $answer[1] : (string) json_encode($answer[1])];
    }
}
