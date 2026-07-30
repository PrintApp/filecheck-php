<?php

declare(strict_types=1);

namespace Filecheck\Tests\Support;

use Filecheck\FilecheckClient;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const SK = 'sk_0123456789abcdef0123456789abcdef';

    protected MockTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
    }

    protected function client(array $options = []): FilecheckClient
    {
        return new FilecheckClient(self::SK, $options + [
            'transport' => $this->transport,
            'sleeper' => static function (int $ms): void {
                // no-op in tests
            },
        ]);
    }

    /** Build a terminal job body with given task outcomes and summary policy. */
    protected static function verifyJobBody(array $outcomes, ?string $onFail, array $overrides = []): string
    {
        $job = MockTransport::fixtureJson('job.full.json')['job'];
        $taskTemplate = $job['tasks'][0];
        $job['status'] = 'done';
        $job['tasks'] = [];
        foreach ($outcomes as $i => $outcome) {
            $task = $taskTemplate;
            $task['id'] = "task_{$i}";
            $task['outcome'] = $outcome;
            $job['tasks'][] = $task;
        }
        $job['summary']['policy'] = $onFail === null ? null : ['onFail' => $onFail];
        $job = array_merge($job, $overrides);

        return json_encode(['job' => $job], JSON_THROW_ON_ERROR);
    }
}
