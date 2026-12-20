<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services\Github;

use App\Services\Github\FileGetContentsGithubApiClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

final class FileGetContentsGithubApiClientTest extends TestCase
{
    /**
     * Guard against accidental path-traversal in the repo identifier. The
     * client is only called with the hardcoded 'janmikes/sendvery' today,
     * but the public method must reject anything that isn't a valid
     * `<owner>/<repo>` pair so a future caller can't smuggle arbitrary
     * path segments into the GitHub API URL.
     */
    public function testRejectsRepoWithPathTraversal(): void
    {
        $client = new FileGetContentsGithubApiClient(new NullLogger());

        self::assertFalse($client->fetchRepoStats('../../users'));
        self::assertFalse($client->fetchRepoStats('janmikes/sendvery/../../users'));
        self::assertFalse($client->fetchRepoStats('janmikes/sendvery?foo=bar'));
        self::assertFalse($client->fetchRepoStats('janmikes/sendvery#fragment'));
        self::assertFalse($client->fetchRepoStats('janmikes sendvery'));
        self::assertFalse($client->fetchRepoStats(''));
        self::assertFalse($client->fetchRepoStats('justone'));
        self::assertFalse($client->fetchRepoStats('too/many/segments'));
    }

    public function testReadsStats(): void
    {
        $client = new FileGetContentsGithubApiClient(new NullLogger(), self::apiAnswering([
            'repos/janmikes/sendvery' => '{"stargazers_count":7,"forks_count":1,"default_branch":"main"}',
            'repos/janmikes/sendvery/branches/main' => '{"commit":{"commit":{"committer":{"date":"2026-12-20T10:00:00Z"}}}}',
        ]));

        self::assertSame([
            'stars' => 7,
            'forks' => 1,
            'last_commit_at' => '2026-12-20T10:00:00Z',
            'default_branch' => 'main',
        ], $client->fetchRepoStats('janmikes/sendvery'));
    }

    /** @param array<string, string> $answers */
    #[DataProvider('provideUnusableAnswers')]
    public function testUnusableAnswersFail(array $answers): void
    {
        $client = new FileGetContentsGithubApiClient(new NullLogger(), self::apiAnswering($answers));

        self::assertFalse($client->fetchRepoStats('janmikes/sendvery'));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function provideUnusableAnswers(): iterable
    {
        $repo = '{"stargazers_count":7,"forks_count":1,"default_branch":"main"}';

        yield 'repo without its fields' => [['repos/janmikes/sendvery' => '{"id":1}']];
        yield 'branch refused' => [['repos/janmikes/sendvery' => $repo]];
        yield 'branch without a commit date' => [['repos/janmikes/sendvery' => $repo, 'repos/janmikes/sendvery/branches/main' => '{"name":"main"}']];
    }

    /** The cron alert of 2026-12-20 could not say why it failed: the server's shared quota was used up. */
    public function testARefusalIsLoggedWithGithubsReason(): void
    {
        $logger = new class () extends AbstractLogger {
            /** @var list<mixed> */
            public array $reasons = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->reasons[] = $context['reason'] ?? null;
            }
        };
        $refused = new FileGetContentsGithubApiClient($logger, self::apiAnswering([
            'repos/janmikes/sendvery' => '{"message":"API rate limit exceeded for 192.0.2.1."}',
        ]));
        self::assertFalse($refused->fetchRepoStats('janmikes/sendvery'));

        $unreachable = new FileGetContentsGithubApiClient($logger, self::apiAnswering([]));

        self::assertFalse($unreachable->fetchRepoStats('janmikes/sendvery'));
        self::assertSame(['API rate limit exceeded for 192.0.2.1.', 'no JSON answer'], $logger->reasons);
    }

    /**
     * Base URL of an API that answers from memory; anything not listed is unreachable.
     *
     * @param array<string, string> $answers path => body
     */
    private static function apiAnswering(array $answers): string
    {
        GithubApiStreamStub::$answers = $answers;

        if (!in_array('github-stub', stream_get_wrappers(), true)) {
            stream_wrapper_register('github-stub', GithubApiStreamStub::class);
        }

        return 'github-stub://api';
    }
}
