<?php

namespace Tests\Unit;

use App\Services\Mail\ImapMailService;
use PHPUnit\Framework\TestCase;

final class ImapOlderBoundaryTest extends TestCase
{
    public function test_boundary_uses_uid_even_when_cursor_was_deleted(): void
    {
        $uids = [1 => 7, 2 => 15, 3 => 33, 4 => 60];
        $lookup = fn (int $sequence) => $uids[$sequence];
        self::assertSame(2, ImapMailService::olderBoundary(4, 25, $lookup));
        self::assertSame(2, ImapMailService::olderBoundary(4, 33, $lookup));
        self::assertSame(0, ImapMailService::olderBoundary(4, 7, $lookup));
    }

    public function test_missing_probe_stops_instead_of_guessing(): void
    {
        $this->expectException(\RuntimeException::class);
        ImapMailService::olderBoundary(4, 25, fn () => 0);
    }
}