<?php

namespace Tests\Unit;

use App\Services\Mail\MailContentService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MailContentSizeTest extends TestCase
{
    public function test_accepts_reported_size_at_limit(): void
    {
        MailContentService::checkSize('2097152');
        $this->addToAssertionCount(1);
    }

    public function test_refuses_large_messages_before_fetch(): void
    {
        $this->assertRejectedSize(2097153, 413);
    }

    public function test_refuses_unknown_size(): void
    {
        $this->assertRejectedSize(null, 409);
    }

    private function assertRejectedSize(mixed $size, int $status): void
    {
        try {
            MailContentService::checkSize($size);
            $this->fail('Expected mail preview to be rejected.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }
}