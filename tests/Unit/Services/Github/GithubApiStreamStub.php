<?php

declare(strict_types=1);

namespace App\Tests\Unit\Services\Github;

/** Read-only stream wrapper, so `file_get_contents` can be tested without a network. */
final class GithubApiStreamStub
{
    /** @var array<string, string> path => body */
    public static array $answers = [];

    /** @var resource|null set by PHP */
    public $context;

    private string $unread = '';

    public function stream_open(string $url): bool
    {
        $path = ltrim((string) parse_url($url, \PHP_URL_PATH), '/');
        $this->unread = self::$answers[$path] ?? '';

        return isset(self::$answers[$path]);
    }

    public function stream_read(int $count): string
    {
        $chunk = substr($this->unread, 0, $count);
        $this->unread = substr($this->unread, strlen($chunk));

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return '' === $this->unread;
    }

    /** @return array{} */
    public function stream_stat(): array
    {
        return [];
    }
}
